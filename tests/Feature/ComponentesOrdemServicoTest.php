<?php

namespace Tests\Feature;

use App\Models\CentroCusto;
use App\Models\Linha;
use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\AtivoManutencao;
use App\Models\Manutencao\ComponenteManutencao;
use App\Models\Manutencao\ComponenteOs;
use App\Models\Manutencao\Mantenedor;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Maquina;
use App\Models\Planta;
use App\Models\Usuario;
use App\Services\Manutencao\ComponentesOrdemServico;
use App\Services\Notificacoes\NotificacoesUsuario;
use App\Support\AcessoOs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CalendarioDeTeste;
use Tests\TestCase;

/**
 * Componentes da OS (pedido do usuário em 04/12/2026): cadastro por unidade, tipo de hora do mantenedor (homem ×
 * máquina), box na OS (incluir, andamento, prazo, prioridade, cancelar, excluir, horas por componente que somam na OS),
 * conclusão só com todos em 100% ou cancelados, aviso de prazo vencido e Compras no Protheus fora da tela da OS.
 */
class ComponentesOrdemServicoTest extends TestCase
{
    use CalendarioDeTeste;
    use RefreshDatabase;

    private AreaExecutante $mecanica;

    private Maquina $injetora;

    private Usuario $adm;

    private Usuario $joao;

    private Mantenedor $mJoao;

    private Mantenedor $torno;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-02 15:00', config('oee.fuso_exibicao'))->utc());
        AcessoOs::limparCache();
        $planta = Planta::create(['codigo' => 'P', 'nome' => 'Planta']);
        $linha = Linha::create(['planta_id' => $planta->id, 'codigo' => 'L', 'nome' => 'Linha']);
        $this->injetora = Maquina::create(['linha_id' => $linha->id, 'codigo' => 'INJ-01', 'nome' => 'Injetora 01', 'ativo' => true]);
        $this->mecanica = AreaExecutante::create(['codigo' => 'MEC', 'nome' => 'Mecânica', 'unidade' => 'manutencao']);
        $this->adm = $this->usuario(['admin_producao'], 'adm@empresa.com');
        $this->joao = $this->usuario(['mantenedor_producao'], 'joao@empresa.com');
        $this->mJoao = Mantenedor::create(['nome' => 'João', 'usuario_id' => $this->joao->id] + $this->jornadaGravada());
        $this->mJoao->definirAreas([$this->mecanica->id]);
        // Hora máquina: um equipamento cadastrado como mantenedor (sem login).
        $this->torno = Mantenedor::create(['nome' => 'Torno CNC', 'tipo_hora' => 'maquina'] + $this->jornadaGravada());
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

    private function os(): OrdemServico
    {
        $os = OrdemServico::create(['unidade' => 'manutencao', 'tipo' => 'corretiva', 'titulo' => 'Reforma da injetora', 'area_executante_id' => $this->mecanica->id,
            'maquina_id' => $this->injetora->id, 'prioridade' => 'baixa', 'descricao' => 'Reforma geral', 'status' => 'aberta', 'responsavel_id' => $this->mJoao->id]);
        $os->mantenedores()->attach($this->mJoao->id, ['criado_em' => now()]);

        return $os;
    }

    private function componente(string $codigo, string $unidade = 'manutencao'): ComponenteManutencao
    {
        return ComponenteManutencao::withoutGlobalScopes()->create(['codigo' => $codigo, 'descricao' => "Componente {$codigo}", 'unidade' => $unidade,
            'maquina_id' => $this->injetora->id]);
    }

    public function test_tipo_de_hora_do_mantenedor_nasce_hora_homem(): void
    {
        // Mantenedor gravado sem o campo (como os que já existiam): hora homem pelo padrão da coluna.
        $id = DB::table('os_mantenedores')->insertGetId(['nome' => 'Antigo', 'unidade' => 'manutencao', 'ativo' => true, 'intervalo_min' => 60]);
        $this->assertSame('homem', Mantenedor::withoutGlobalScopes()->find($id)->tipo_hora);
        $this->assertSame('Hora homem', $this->mJoao->fresh()->rotuloTipoHora());
        $this->assertTrue($this->torno->fresh()->horaMaquina());

        $this->actingAs($this->adm)->get('/oee/ordens-de-servico/cadastros/mantenedores')->assertOk()->assertSee('Hora máquina')->assertSee('Hora homem');
        $this->get("/oee/ordens-de-servico/cadastros/mantenedores/{$this->mJoao->id}/editar")->assertOk()->assertSee('name="tipo_hora"', false);
    }

    public function test_cadastro_de_componentes_por_unidade(): void
    {
        $this->actingAs($this->adm)->get('/oee/ordens-de-servico/cadastros/componentes')->assertOk()->assertSee('Nenhum componente encontrado');
        $base = ['unidade' => 'manutencao', 'codigo' => 'red-01', 'descricao' => 'Redutor da rosca', 'maquina_id' => $this->injetora->id, 'ativo' => '1'];
        $this->post('/oee/ordens-de-servico/cadastros/componentes', $base)->assertRedirect('/oee/ordens-de-servico/cadastros/componentes');
        $c = ComponenteManutencao::where('codigo', 'RED-01')->firstOrFail();
        $this->assertSame([(int) $this->injetora->id, 'manutencao'], [(int) $c->maquina_id, $c->unidade]);
        $this->post('/oee/ordens-de-servico/cadastros/componentes', $base)->assertSessionHasErrors('codigo'); // código único
        $this->get('/oee/ordens-de-servico/cadastros/componentes')->assertSee('RED-01')->assertSee('Injetora 01');
        // Campo Máquina (17/12/2026): as da abertura de SS, ativas e inativas liberadas, com a situação no nome.
        (new Maquina)->forceFill(['codigo' => 'INJ-09', 'nome' => 'Injetora 09', 'ativo' => false, 'r_e_c_n_o_' => 9, 'liberado_ss' => true, 'unidade' => 'manutencao'])->saveQuietly();
        AcessoOs::limparCache();
        $this->get('/oee/ordens-de-servico/cadastros/componentes/novo')->assertOk()
            ->assertSee('Injetora 01 (INJ-01) (ativa)')->assertSee('Injetora 09 (INJ-09) (inativa)');
        // Unidade só a que o administrador tem: Tecnologia recusada para o administrador de produção.
        $this->post('/oee/ordens-de-servico/cadastros/componentes', ['codigo' => 'X-1', 'unidade' => 'tecnologia'] + $base)->assertSessionHasErrors('unidade');
        // Desativar não exclui.
        $this->put("/oee/ordens-de-servico/cadastros/componentes/{$c->id}", ['ativo' => '0'] + $base)->assertRedirect();
        $this->assertDatabaseHas('os_componentes', ['id' => $c->id, 'ativo' => false]);

        // Componente de outra unidade não aparece para quem não a tem; mantenedor não cadastra.
        $this->componente('TI-01', 'tecnologia');
        $this->get('/oee/ordens-de-servico/cadastros/componentes?situacao=inativos')->assertSee('RED-01')->assertDontSee('TI-01');
        $this->actingAs($this->joao)->get('/oee/ordens-de-servico/cadastros/componentes')->assertForbidden();
    }

    public function test_box_equipamento_e_componentes_por_unidade(): void
    {
        // Pedido do usuário em 17/12/2026: rótulo do equipamento conforme a SS e sem "Componentes" na Tecnologia.
        $os = $this->os();
        $this->actingAs($this->adm)->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk()
            ->assertSee('<dt>Máquina</dt>', false)->assertSee('id="componentes"', false);
        $ativo = AtivoManutencao::create(['codigo' => 'AC-01', 'descricao' => 'Ar-condicionado', 'unidade' => 'manutencao']);
        $os->forceFill(['maquina_id' => null, 'ativo_manutencao_id' => $ativo->id])->saveQuietly();
        $this->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk()->assertSee('<dt>Ativo</dt>', false)->assertSee('AC-01');

        $ti = AreaExecutante::create(['codigo' => 'TI', 'nome' => 'Suporte', 'unidade' => 'tecnologia']);
        $adminTi = $this->usuario(['admin_tecnologia'], 'ti@empresa.com');
        $osTi = OrdemServico::withoutGlobalScopes()->create(['unidade' => 'tecnologia', 'tipo' => 'corretiva', 'titulo' => 'Notebook', 'area_executante_id' => $ti->id,
            'prioridade' => 'baixa', 'descricao' => 'Não liga', 'status' => 'aberta']);
        AcessoOs::limparCache();
        $this->actingAs($adminTi)->get("/oee/ordens-de-servico/ordens/{$osTi->id}")->assertOk()
            ->assertSee('<dt>Inventário de TI</dt>', false)->assertDontSee('id="componentes"', false);
    }

    public function test_box_de_componentes_horas_e_conclusao(): void
    {
        $os = $this->os();
        $red = $this->componente('RED-01');
        $painel = $this->componente('PAINEL');
        $ti = $this->componente('TI-01', 'tecnologia');

        $this->actingAs($this->joao)->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk()->assertSee('id="componentes"', false)
            ->assertSee('RED-01 — Componente RED-01')->assertDontSee('TI-01');
        // Incluir: só da unidade da OS e sem repetir.
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/componentes", ['componente_id' => $ti->id, 'prioridade' => 'alta'])->assertSessionHasErrors('componente_id');
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/componentes", ['componente_id' => $red->id, 'prioridade' => 'alta', 'prazo' => '2026-12-10'])->assertRedirect();
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/componentes", ['componente_id' => $red->id, 'prioridade' => 'baixa'])->assertSessionHasErrors('componente_id');
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/componentes", ['componente_id' => $painel->id, 'prioridade' => 'media'])->assertRedirect();
        $coRed = ComponenteOs::where('componente_id', $red->id)->firstOrFail();
        $coPainel = ComponenteOs::where('componente_id', $painel->id)->firstOrFail();
        $this->assertSame(['alta', '2026-12-10', 0, 'andamento'], [$coRed->prioridade, $coRed->prazo->format('Y-m-d'), $coRed->percentual, $coRed->situacao]);

        // Horas: o João aponta as dele; o administrador aponta a hora máquina do torno. Tudo soma no total da OS.
        // Só mantenedor ativo da unidade da OS.
        $deTi = Mantenedor::create(['nome' => 'Técnico TI', 'unidade' => 'tecnologia'] + $this->jornadaGravada());
        $this->post("/oee/ordens-de-servico/componentes-os/{$coRed->id}/horas", ['mantenedor_id' => $deTi->id,
            'inicio' => '2026-12-02T08:00', 'fim' => '2026-12-02T09:00'])->assertSessionHasErrors('mantenedor_id');
        $this->post("/oee/ordens-de-servico/componentes-os/{$coRed->id}/horas", ['mantenedor_id' => $this->mJoao->id,
            'inicio' => '2026-12-02T09:00', 'fim' => '2026-12-02T08:00'])->assertSessionHasErrors('fim');
        $this->post("/oee/ordens-de-servico/componentes-os/{$coRed->id}/horas", ['mantenedor_id' => $this->mJoao->id,
            'inicio' => '2026-12-02T08:00', 'fim' => '2026-12-02T10:00', 'descricao' => 'Troca do rolamento'])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->adm)->post("/oee/ordens-de-servico/componentes-os/{$coRed->id}/horas", ['mantenedor_id' => $this->torno->id,
            'inicio' => '2026-12-02T10:00', 'fim' => '2026-12-02T10:30'])->assertSessionHasNoErrors();
        $this->assertSame(2, ApontamentoHoras::where('ordem_componente_id', $coRed->id)->count());
        $this->assertSame(150, (int) $os->fresh()->total_minutos); // 2 h homem + 30 min máquina
        $this->assertSame('em_execucao', $os->fresh()->status);    // primeiras horas: a OS entra em atendimento
        $this->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk()->assertSee('Apontamentos deste componente (2)')
            ->assertSee('Troca do rolamento')->assertSee('hora máquina');

        // Concluir a OS: bloqueado com componente abaixo de 100%.
        $concluir = fn () => $this->post("/oee/ordens-de-servico/ordens/{$os->id}/acao", ['acao' => 'concluir', 'observacao' => 'Feito']);
        $this->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertSee('O componente RED-01 — Componente RED-01 está em 0%');
        $concluir()->assertSessionHasErrors('concluir');

        // Excluir só sem horas; cancelar exige motivo.
        $this->delete("/oee/ordens-de-servico/componentes-os/{$coRed->id}")->assertSessionHasErrors('componente');
        $this->post("/oee/ordens-de-servico/componentes-os/{$coPainel->id}/cancelar", ['motivo' => ''])->assertSessionHasErrors('motivo');
        $this->delete("/oee/ordens-de-servico/componentes-os/{$coPainel->id}")->assertRedirect();
        $this->assertNotNull($coPainel->fresh()->excluido_em); // marcado, não apagado
        $this->assertSame(1, $os->componentes()->count());

        // 100% conclui o componente; daí a OS conclui.
        $this->put("/oee/ordens-de-servico/componentes-os/{$coRed->id}", ['prioridade' => 'alta', 'prazo' => '2026-12-10', 'percentual' => 100])->assertRedirect();
        $this->assertSame('concluido', $coRed->fresh()->situacao);
        $this->assertNotNull($coRed->fresh()->concluido_em);
        $this->put("/oee/ordens-de-servico/componentes-os/{$coRed->id}", ['prioridade' => 'alta', 'percentual' => 101])->assertSessionHasErrors('percentual');
        $concluir()->assertSessionHasNoErrors();
        $this->assertSame('concluida', $os->fresh()->status);
        // OS fechada: o box fica só para consulta.
        $this->put("/oee/ordens-de-servico/componentes-os/{$coRed->id}", ['prioridade' => 'baixa', 'percentual' => 50])->assertSessionHasErrors('os');
    }

    public function test_componente_cancelado_libera_a_conclusao(): void
    {
        $os = $this->os();
        $co = ComponenteOs::create(['ordem_servico_id' => $os->id, 'componente_id' => $this->componente('RED-01')->id, 'percentual' => 40]);
        $this->actingAs($this->adm)->post("/oee/ordens-de-servico/componentes-os/{$co->id}/cancelar", ['motivo' => 'Peça trocada inteira'])->assertRedirect();
        $this->assertSame('cancelado', $co->fresh()->situacao);
        $this->assertSame([], ComponentesOrdemServico::impedimentos($os));
        $this->post("/oee/ordens-de-servico/componentes-os/{$co->id}/reativar")->assertRedirect();
        $this->assertSame('andamento', $co->fresh()->situacao);
    }

    public function test_prazo_vencido_avisa_mantenedores_e_administradores(): void
    {
        $os = $this->os();
        $co = ComponenteOs::create(['ordem_servico_id' => $os->id, 'componente_id' => $this->componente('RED-01')->id, 'prazo' => '2026-12-01',
            'prioridade' => 'alta', 'percentual' => 30]);
        $noSino = fn (Usuario $u) => collect(app(NotificacoesUsuario::class)->para($u))->where('tipo', 'componente')->values();

        $this->assertCount(1, $noSino($this->joao));
        $this->assertCount(1, $noSino($this->adm));
        $this->assertStringContainsString('1 dia de atraso', $noSino($this->adm)[0]['texto']);
        $outro = $this->usuario(['mantenedor_tecnologia'], 'ti@empresa.com');
        $this->assertCount(0, $noSino($outro));
        $this->actingAs($this->joao)->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertSee('Atrasado 1 dia');

        // Concluído (100%) não avisa mais.
        $co->forceFill(['percentual' => 100, 'situacao' => 'concluido'])->save();
        $this->assertCount(0, $noSino($this->adm));
    }

    public function test_compras_no_protheus_fora_da_tela_da_os(): void
    {
        $os = $this->os();
        $this->actingAs($this->adm)->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk()->assertDontSee('Compras no Protheus')
            ->assertDontSee('Gerar no Protheus');
        $this->post("/oee/ordens-de-servico/pedidos-de-compra/da-ordem/{$os->id}", [])->assertNotFound();
    }

    public function test_componente_escolhido_na_ss_entra_na_os(): void
    {
        // Pedido do usuário em 09/12/2026: na SS, o campo "Componente" lista TODOS os componentes ativos da unidade (não
        // filtra pela máquina), mostra onde cada um está hoje e vale com ou sem a máquina.
        $sol = $this->usuario(['solicitante_manutencao'], 'sol@empresa.com');
        CentroCusto::create(['ctt_custo' => '1001', 'ctt_desc01' => 'INJECAO']);
        $sol->forceFill(['local_escritorio' => '1001'])->save();
        $cdt = ComponenteManutencao::withoutGlobalScopes()->create(['codigo' => 'CDT01', 'descricao' => 'CONTROLADOR DE TEMPERATURA', 'unidade' => 'manutencao',
            'maquina_id' => $this->injetora->id]);
        $avulso = ComponenteManutencao::withoutGlobalScopes()->create(['codigo' => 'RED01', 'descricao' => 'REDUTOR', 'unidade' => 'manutencao']);
        ComponenteManutencao::withoutGlobalScopes()->create(['codigo' => 'OFF01', 'descricao' => 'DESATIVADO', 'unidade' => 'manutencao', 'ativo' => false]);

        $this->actingAs($sol)->get('/oee/ordens-de-servico/solicitacoes/nova')->assertOk()
            ->assertSee('<option value="">Sem componente</option>', false)->assertDontSee('máquina geral')->assertSee('CDT01 — CONTROLADOR DE TEMPERATURA · hoje em INJ-01 Injetora 01')
            ->assertSee('RED01 — REDUTOR · avulso')->assertDontSee('OFF01')->assertDontSee('(inativo)');

        $campos = ['unidade' => 'manutencao', 'titulo' => 'Controlador', 'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id,
            'prioridade' => 'alta', 'descricao' => 'Não aquece', 'centro_custo' => '1001'];
        // (a) sem máquina + componente; (b) máquina + componente; (c) máquina sem componente.
        $this->post('/oee/ordens-de-servico/solicitacoes', $campos + ['componente_id' => $cdt->id])->assertSessionHasNoErrors();
        $a = SolicitacaoServico::latest('id')->first();
        $this->assertSame([null, (int) $cdt->id], [$a->maquina_id, (int) $a->componente_id]);
        $this->post('/oee/ordens-de-servico/solicitacoes', $campos + ['maquina_id' => $this->injetora->id, 'componente_id' => $avulso->id])->assertSessionHasNoErrors();
        $b = SolicitacaoServico::latest('id')->first();
        $this->assertSame([(int) $this->injetora->id, (int) $avulso->id], [(int) $b->maquina_id, (int) $b->componente_id]);
        $this->post('/oee/ordens-de-servico/solicitacoes', $campos + ['maquina_id' => $this->injetora->id])->assertSessionHasNoErrors();
        $this->assertNull(SolicitacaoServico::latest('id')->first()->componente_id);
        // Componente só no recurso máquina; inativo recusado.
        $off = ComponenteManutencao::withoutGlobalScopes()->where('codigo', 'OFF01')->first();
        $this->post('/oee/ordens-de-servico/solicitacoes', $campos + ['componente_id' => $off->id])->assertSessionHasErrors('componente_id');

        // Detalhe da SS e aprovação: entra no quadro "Componentes" da OS; a máquina do componente não muda.
        $this->get("/oee/ordens-de-servico/solicitacoes/{$a->id}")->assertOk()->assertSee('CONTROLADOR DE TEMPERATURA');
        $this->actingAs($this->adm)->post("/oee/ordens-de-servico/solicitacoes/{$a->id}/aprovar", ['mantenedores' => [$this->mJoao->id]])->assertRedirect();
        $os = OrdemServico::where('solicitacao_id', $a->id)->firstOrFail();
        $co = ComponenteOs::where('ordem_servico_id', $os->id)->firstOrFail();
        $this->assertSame([(int) $cdt->id, 'alta', 0], [(int) $co->componente_id, $co->prioridade, (int) $co->percentual]);
        $this->assertSame((int) $this->injetora->id, (int) $cdt->fresh()->maquina_id);
        $this->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk()->assertSee('<dt>Componente</dt>', false)->assertSee('Incluído pela SS: CDT01');
    }
}
