<?php

namespace Tests\Feature;

use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\EscalonamentoOs;
use App\Models\Manutencao\HistoricoOs;
use App\Models\Manutencao\Mantenedor;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Usuario;
use App\Services\Aplicativo\LoginAplicativo;
use App\Services\Manutencao\EscalonamentoManutencao;
use App\Services\Manutencao\FluxoOrdemServico;
use App\Support\AcessoOs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CalendarioDeTeste;
use Tests\TestCase;

/**
 * Pedido do usuário em 18/12/2026 (prévia aprovada): menu novo (Ordens de serviço, Manutenção, Ferramentaria,
 * Tecnologia), perfis Gestor de Manutenção e Diretor Industrial, escalonamento gestor → diretor (atendimento e reparo),
 * "Apontar como" sem travar, Apontamentos em tempo real e a conclusão da OS com mantenedor sem apontamento.
 */
class MenuEscalonamentoTempoRealTest extends TestCase
{
    use CalendarioDeTeste;
    use RefreshDatabase;

    private const VERIFICADOR = 'segredo-do-app-com-pelo-menos-quarenta-e-tres-caracteres-123';

    private AreaExecutante $mecanica;

    protected function setUp(): void
    {
        parent::setUp();
        config(['oee.app.tolerancia_horario_min' => 0]);
        AcessoOs::limparCache();
        $this->mecanica = AreaExecutante::create(['codigo' => 'MEC', 'nome' => 'Mecânica', 'unidade' => 'manutencao',
            'meta_atendimento_min' => 1, 'meta_reparo_min' => 2, 'escalar_diretor_atendimento_min' => 1, 'escalar_diretor_reparo_min' => 3]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function usuario(array $perfis, string $email): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$email}", 'nome' => ucfirst(strtok($email, '@')), 'email' => $email]);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    private function ss(Usuario $solicitante): SolicitacaoServico
    {
        return SolicitacaoServico::create(['titulo' => 'Vazamento de óleo', 'unidade' => 'manutencao', 'solicitante_id' => $solicitante->id,
            'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id, 'prioridade' => 'alta', 'descricao' => 'Vazamento',
            'status' => 'pendente']);
    }

    private function os(array $dados = []): OrdemServico
    {
        return OrdemServico::create($dados + ['unidade' => 'manutencao', 'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id,
            'prioridade' => 'baixa', 'descricao' => 'Troca de rolamento', 'titulo' => 'Troca de rolamento', 'status' => 'em_execucao']);
    }

    private function menu(Usuario $u): string
    {
        AcessoOs::limparCache();

        return $this->actingAs($u)->get('/oee/integra')->assertOk()->getContent();
    }

    // ---------- 1) Menu ----------

    public function test_menu_na_ordem_nova_e_blocos_de_unidade_abrem_filtrados(): void
    {
        $html = $this->menu($this->usuario(['admin_producao'], 'adm@empresa.com'));
        $ordem = array_map(fn ($b) => strpos($html, 'data-bloco="'.$b.'"'), ['dashboards', 'producao', 'ordens-servico', 'manutencao', 'tecnologia']);
        $this->assertNotContains(false, $ordem);
        $this->assertSame($ordem, collect($ordem)->sort()->values()->all(), 'Blocos fora da ordem pedida.');
        // Bloco Manutenção: as mesmas telas, filtradas pela unidade.
        $this->assertStringContainsString('/oee/ordens-de-servico/solicitacoes?unidade=manutencao', $html);
        $this->assertStringContainsString('/oee/ordens-de-servico/preventivas?unidade=manutencao', $html);
        $this->assertStringContainsString('/oee/ordens-de-servico/apontamentos-em-tempo-real', $html);
        // Tecnologia: o administrador de Produção só vê "Meus equipamentos".
        $tecnologia = substr($html, strpos($html, 'data-bloco="tecnologia"'), 3000);
        $this->assertStringContainsString('Meus equipamentos', $tecnologia);
        $this->assertStringNotContainsString('unidade=tecnologia', $tecnologia);
    }

    public function test_usuario_sem_perfil_ve_so_meus_equipamentos_na_tecnologia(): void
    {
        $html = $this->menu($this->usuario([], 'semperfil@empresa.com'));
        $this->assertStringContainsString('data-bloco="tecnologia"', $html);
        $this->assertStringNotContainsString('data-bloco="ordens-servico"', $html);
        $this->assertStringNotContainsString('data-bloco="manutencao"', $html);
        $inicio = strpos($html, 'data-bloco="tecnologia"');
        $bloco = substr($html, $inicio, strpos($html, 'data-bloco=', $inicio + 10) - $inicio);
        $this->assertSame(1, substr_count($bloco, 'class="menu-link"'));
        $this->assertStringContainsString('Meus equipamentos', $bloco);
        $this->get('/oee/tecnologia/meus-equipamentos')->assertOk();
    }

    public function test_admin_de_tecnologia_ve_o_bloco_tecnologia_completo_e_a_tela_abre_no_bloco_certo(): void
    {
        $u = $this->usuario(['admin_tecnologia'], 'ti@empresa.com');
        $html = $this->menu($u);
        $bloco = substr($html, strpos($html, 'data-bloco="tecnologia"'), 9000);
        foreach (['Painel de TI (TV)', 'Inventário de TI', 'Estoque', 'Meus equipamentos', 'solicitacoes?unidade=tecnologia', 'minhas?unidade=tecnologia'] as $t) {
            $this->assertStringContainsString($t, $bloco);
        }
        $this->assertStringNotContainsString('data-bloco="manutencao"', $html);
        // A lista de SS aberta pelo bloco Tecnologia deixa esse bloco aberto e o item destacado.
        $pagina = $this->get('/oee/ordens-de-servico/solicitacoes?unidade=tecnologia')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-bloco="tecnologia"\s+data-modulo-atual/', $pagina);
        $this->assertStringContainsString('Módulo Tecnologia', $pagina);
    }

    // ---------- 5) Apontar como ----------

    public function test_apontar_como_nao_trava_e_nao_aparece_com_apontamento_rodando(): void
    {
        $u = $this->usuario(['mantenedor_producao'], 'joao@empresa.com');
        $m = Mantenedor::create(['nome' => 'João', 'usuario_id' => $u->id] + $this->jornadaGravada());
        $html = $this->actingAs($u)->get('/oee/ordens-de-servico/minhas')->assertOk()->getContent();
        $this->assertStringContainsString('id="ap-escolha"', $html);
        $this->assertStringContainsString('data-ap-fechar', $html);
        $this->assertStringContainsString('d.show()', $html);
        $this->assertStringNotContainsString('d.showModal()', $html);
        // Vindo do bloco Manutenção (só a unidade no endereço) o card ainda abre; depois de escolhido, não.
        $this->get('/oee/ordens-de-servico/minhas?unidade=manutencao')->assertSee('id="ap-escolha"', false);
        $this->get('/oee/ordens-de-servico/minhas?unidade=manutencao&escolhido=1')->assertDontSee('id="ap-escolha"', false);

        ApontamentoHoras::create(['ordem_servico_id' => $this->os()->id, 'mantenedor_id' => $m->id, 'inicio' => now()->subMinutes(10)]);
        $this->get('/oee/ordens-de-servico/minhas')->assertOk()->assertDontSee('id="ap-escolha"', false);
    }

    // ---------- 4) Escalonamento ----------

    public function test_escalonamento_de_atendimento_gestor_depois_diretor_com_ciente_e_historico(): void
    {
        $gestor = $this->usuario(['gestor_manutencao'], 'gestor@empresa.com');
        $diretor = $this->usuario(['diretor_industrial'], 'diretor@empresa.com');
        $solicitante = $this->usuario(['solicitante_manutencao'], 'ana@empresa.com');
        $servico = app(EscalonamentoManutencao::class);
        Carbon::setTestNow('2026-12-18 12:00:00');
        $ss = $this->ss($solicitante);

        // Antes do prazo: nada para os dois.
        $servico->conferir();
        $this->assertSame([], $servico->alertasPara($gestor));
        $this->assertSame([], $servico->alertasPara($diretor));

        // Passou a meta de atendimento (1 min): só o gestor.
        Carbon::setTestNow('2026-12-18 12:02:00');
        $this->assertSame(1, $servico->conferir()['avisados']);
        $this->assertCount(1, $servico->alertasPara($gestor));
        $this->assertSame([], $servico->alertasPara($diretor));
        $this->actingAs($gestor)->get('/oee/integra')->assertSee('data-escalonamentos', false)->assertSee('SS '.str_pad((string) $ss->id, 6, '0', STR_PAD_LEFT).' sem atendimento');
        $this->actingAs($diretor)->get('/oee/integra')->assertDontSee('data-escalonamento-id', false);

        // "Ciente" do gestor (portal): some para ele e vai para o histórico.
        $id = $this->actingAs($gestor)->getJson('/oee/ordens-de-servico/escalonamentos')->assertOk()->json('itens.0.id');
        $this->postJson("/oee/ordens-de-servico/escalonamentos/{$id}/ciente")->assertOk()->assertJsonCount(0, 'itens');
        $this->assertTrue(HistoricoOs::where('solicitacao_id', $ss->id)->where('acao', 'escalonamento')->exists());
        $this->assertTrue(HistoricoOs::where('solicitacao_id', $ss->id)->where('acao', 'escalonamento_ciente')->exists());

        // Passou o "Escalar diretor — atendimento" (1 min) depois do aviso ao gestor: o diretor recebe.
        Carbon::setTestNow('2026-12-18 12:03:00');
        $servico->conferir();
        $this->assertCount(1, $servico->alertasPara($diretor));
        $this->assertStringContainsString('Escalado ao Diretor Industrial', $servico->alertasPara($diretor)[0]['titulo']);

        // Atendida (1º apontamento): resolve para todos.
        $os = $this->os(['solicitacao_id' => $ss->id]);
        $ss->forceFill(['status' => 'aprovada'])->save();
        $m = Mantenedor::create(['nome' => 'Zé'] + $this->jornadaGravada());
        ApontamentoHoras::create(['ordem_servico_id' => $os->id, 'mantenedor_id' => $m->id, 'inicio' => now()]);
        $servico->conferir();
        $this->assertSame([], $servico->alertasPara($diretor));
        $this->assertSame(2, EscalonamentoOs::where('tipo', 'atendimento')->whereNotNull('resolvido_em')->count());
    }

    public function test_escalonamento_de_reparo_e_aplicativo_com_ciente(): void
    {
        $gestor = $this->usuario(['gestor_manutencao'], 'gestor@empresa.com');
        $diretor = $this->usuario(['diretor_industrial'], 'diretor@empresa.com');
        $servico = app(EscalonamentoManutencao::class);
        Carbon::setTestNow('2026-12-18 08:00:00');
        $os = $this->os(['maquina_parada' => true]); // o toque no celular (check padrão da área) só com máquina parada
        $m = Mantenedor::create(['nome' => 'Zé'] + $this->jornadaGravada());
        ApontamentoHoras::create(['ordem_servico_id' => $os->id, 'mantenedor_id' => $m->id, 'inicio' => now(), 'fim' => now()->addMinute()]);

        Carbon::setTestNow('2026-12-18 08:01:30');
        $servico->conferir();
        $this->assertSame([], $servico->alertasPara($gestor)); // meta de reparo 2 min ainda não passou

        Carbon::setTestNow('2026-12-18 08:03:00');
        $servico->conferir();
        $this->assertSame('reparo', $servico->alertasPara($gestor)[0]['tipo']);
        $this->assertSame([], $servico->alertasPara($diretor));

        // Aplicativo do gestor: a lista que toca e o "Ciente".
        $token = $this->token($gestor);
        $itens = $this->json('GET', '/oee/api/app/escalonamentos', [], ['Authorization' => 'Bearer '.$token])->assertOk()->json('itens');
        $this->assertCount(1, $itens);
        app('auth')->forgetGuards();
        $this->json('POST', '/oee/api/app/escalonamentos/'.$itens[0]['id'].'/ciente', [], ['Authorization' => 'Bearer '.$token])
            ->assertOk()->assertJsonCount(0, 'itens');
        $this->assertTrue(HistoricoOs::where('ordem_servico_id', $os->id)->where('observacao', 'like', '%aplicativo%')->exists());

        // Escalar diretor — reparo = 3 min depois do aviso ao gestor.
        Carbon::setTestNow('2026-12-18 08:06:00');
        $servico->conferir();
        $this->assertCount(1, $servico->alertasPara($diretor));

        // Concluída: o aviso encerra.
        $os->forceFill(['status' => 'concluida'])->save();
        $servico->conferir();
        $this->assertSame([], $servico->alertasPara($diretor));
    }

    public function test_area_sem_meta_ou_de_outra_unidade_nao_escala_e_outros_perfis_nao_recebem(): void
    {
        $gestor = $this->usuario(['gestor_manutencao'], 'gestor@empresa.com');
        $adm = $this->usuario(['admin_producao'], 'adm@empresa.com');
        $this->mecanica->update(['meta_atendimento_min' => null]);
        $ti = AreaExecutante::create(['codigo' => 'SIS', 'nome' => 'Sistemas', 'unidade' => 'tecnologia', 'meta_atendimento_min' => 1]);
        Carbon::setTestNow('2026-12-18 12:00:00');
        $this->ss($adm);
        SolicitacaoServico::create(['titulo' => 'PC', 'unidade' => 'tecnologia', 'solicitante_id' => $adm->id, 'tipo' => 'corretiva',
            'area_executante_id' => $ti->id, 'prioridade' => 'alta', 'descricao' => 'x', 'status' => 'pendente']);
        Carbon::setTestNow('2026-12-18 13:00:00');
        app(EscalonamentoManutencao::class)->conferir();
        $this->assertSame(0, EscalonamentoOs::count());
        $this->actingAs($adm)->getJson('/oee/ordens-de-servico/escalonamentos')->assertForbidden();
        $this->actingAs($gestor)->getJson('/oee/ordens-de-servico/escalonamentos')->assertOk();
    }

    public function test_areas_executantes_gravam_os_tempos_de_escalar_ao_diretor(): void
    {
        $this->actingAs($this->usuario(['admin_producao'], 'adm@empresa.com'))
            ->get('/oee/ordens-de-servico/cadastros/areas')->assertOk()->assertSee('Escalonamento diretor (+hh:mm)');
        $this->put('/oee/ordens-de-servico/cadastros/areas/'.$this->mecanica->id, ['unidade' => 'manutencao', 'codigo' => 'MEC', 'nome' => 'Mecânica',
            'ativo' => 1, 'meta_atendimento' => '00:30', 'meta_reparo' => '04:00', 'escalar_diretor_atendimento' => '01:00',
            'escalar_diretor_reparo' => '04:30'])->assertRedirect();
        $a = $this->mecanica->fresh();
        $this->assertSame([60, 270], [$a->escalar_diretor_atendimento_min, $a->escalar_diretor_reparo_min]);
    }

    public function test_perfis_novos_aparecem_no_cadastro_do_usuario(): void
    {
        $alvo = $this->usuario([], 'alvo@empresa.com');
        $this->actingAs($this->usuario(['admin_tecnologia'], 'ti@empresa.com'))
            ->get('/oee/cadastros/logins/usuarios/'.$alvo->id.'/editar')->assertOk()->assertSee('Gestor de Manutenção')->assertSee('Diretor Industrial');
    }

    // ---------- 6) Tempo real ----------

    public function test_tempo_real_com_duas_pessoas_apontando_e_periodo_com_finalizados(): void
    {
        $gestor = $this->usuario(['gestor_manutencao'], 'gestor@empresa.com');
        $a = Mantenedor::create(['nome' => 'Rodrigo Ferreira', 'matricula' => '48155'] + $this->jornadaGravada());
        $b = Mantenedor::create(['nome' => 'Amanda Martins'] + $this->jornadaGravada());
        $c = Mantenedor::create(['nome' => 'Rafaela Dias'] + $this->jornadaGravada());
        $os = $this->os(['centro_custo' => '3020']);
        ApontamentoHoras::create(['ordem_servico_id' => $os->id, 'mantenedor_id' => $a->id, 'inicio' => now()->subMinutes(30)]);
        ApontamentoHoras::create(['ordem_servico_id' => $os->id, 'mantenedor_id' => $b->id, 'inicio' => now()->subMinutes(10)]);
        ApontamentoHoras::create(['ordem_servico_id' => $os->id, 'mantenedor_id' => $c->id, 'inicio' => now()->subMinutes(90), 'fim' => now()->subMinutes(60)]);

        $this->actingAs($gestor)->get('/oee/ordens-de-servico/apontamentos-em-tempo-real')->assertOk()
            ->assertSee('Apontamentos em Tempo Real')->assertSee('2</span> apontando agora', false)
            ->assertSee('Rodrigo Ferreira')->assertSee('Matrícula: #48155')->assertSee('Amanda Martins')->assertDontSee('<strong>Rafaela Dias</strong>', false)
            ->assertSee($os->numeroFormatado())->assertSee('Mecânica');
        $hoje = now(config('oee.fuso_exibicao'))->format('Y-m-d');
        $this->get("/oee/ordens-de-servico/apontamentos-em-tempo-real?de={$hoje}&ate={$hoje}")->assertOk()
            ->assertSee('<strong>Rafaela Dias</strong>', false)->assertSee('finalizado')->assertSee('3 no período');
        $this->get('/oee/ordens-de-servico/apontamentos-em-tempo-real?parcial=1')->assertOk()->assertDontSee('<html', false);
        // Sem a permissão: 403.
        $this->actingAs($this->usuario(['solicitante_manutencao'], 'sol@empresa.com'))
            ->get('/oee/ordens-de-servico/apontamentos-em-tempo-real')->assertForbidden();
    }

    // ---------- 7) Concluir OS ----------

    public function test_conclusao_so_bloqueia_com_apontamento_rodando_de_outra_pessoa(): void
    {
        $fluxo = app(FluxoOrdemServico::class);
        $a = Mantenedor::create(['nome' => 'João'] + $this->jornadaGravada());
        $b = Mantenedor::create(['nome' => 'Amanda'] + $this->jornadaGravada());
        $os = $this->os(['responsavel_id' => $a->id]);
        $os->incluirMantenedor($a->id);
        $os->incluirMantenedor($b->id);
        ApontamentoHoras::create(['ordem_servico_id' => $os->id, 'mantenedor_id' => $a->id, 'inicio' => now()->subHour(), 'fim' => now()->subMinutes(5)]);

        // Amanda vinculada sem apontamento: não impede, só avisa.
        $this->assertSame([], $fluxo->impedimentosConcluir($os, $a->id));
        $this->assertStringContainsString('Amanda', implode(' ', $fluxo->avisosConcluir($os, $a->id)));

        // Apontamento RODANDO da Amanda: impede.
        ApontamentoHoras::create(['ordem_servico_id' => $os->id, 'mantenedor_id' => $b->id, 'inicio' => now()->subMinutes(3)]);
        $this->assertStringContainsString('apontamento aberto', implode(' ', $fluxo->impedimentosConcluir($os->fresh(), $a->id)));
    }

    private function token(Usuario $u): string
    {
        $login = app(LoginAplicativo::class);

        return $login->trocarCodigo($login->criarCodigo(tap($u, fn ($u) => $u->forceFill(['permite_app' => true])->save()), LoginAplicativo::desafioDe(self::VERIFICADOR)), self::VERIFICADOR, null, null)['token'];
    }
}
