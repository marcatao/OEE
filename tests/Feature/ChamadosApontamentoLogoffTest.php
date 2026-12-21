<?php

namespace Tests\Feature;

use App\Models\Aplicativo\TokenAplicativo;
use App\Models\CentroCusto;
use App\Models\Linha;
use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\HistoricoOs;
use App\Models\Manutencao\Mantenedor;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Maquina;
use App\Models\Planta;
use App\Models\RegistroLogin;
use App\Models\Usuario;
use App\Services\Aplicativo\LoginAplicativo;
use App\Services\Manutencao\FilaApontamento;
use App\Services\Seguranca\LogoffAutomatico;
use App\Support\AcessoOs;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CalendarioDeTeste;
use Tests\TestCase;

/**
 * Pedido do usuário de 21/12/2026 (2º, prévia aprovada): Local opcional, detalhe da SS só leitura no app, toque do
 * celular do Gestor/Diretor só pelo escalonamento, "Apontar como" por unidade e check das áreas, mantenedores da
 * unidade na OS, motivo de não remover, data/hora da conclusão e logoff automático.
 */
class ChamadosApontamentoLogoffTest extends TestCase
{
    use CalendarioDeTeste;
    use RefreshDatabase;

    private const VERIFICADOR = 'segredo-do-app-com-pelo-menos-quarenta-e-tres-caracteres-123';

    private Maquina $injetora;

    private AreaExecutante $mecanica;

    private AreaExecutante $eletrica;

    private AreaExecutante $senai;

    private Usuario $solicitante;

    private Usuario $joao;

    private Mantenedor $mJoao;

    private Mantenedor $mZeca;

    protected function setUp(): void
    {
        parent::setUp();
        config(['oee.app.tolerancia_horario_min' => 0]);
        AcessoOs::limparCache();
        CentroCusto::create(['ctt_custo' => '1001', 'ctt_desc01' => 'INJECAO']);
        $planta = Planta::create(['codigo' => 'P', 'nome' => 'Planta']);
        $linha = Linha::create(['planta_id' => $planta->id, 'codigo' => 'L', 'nome' => 'Linha']);
        $this->injetora = Maquina::create(['linha_id' => $linha->id, 'codigo' => 'INJ-01', 'nome' => 'Injetora 01', 'ativo' => false, 'centro_custo' => '1001']);
        $this->mecanica = AreaExecutante::create(['codigo' => 'MEC', 'nome' => 'Mecânica', 'unidade' => 'manutencao']);
        $this->eletrica = AreaExecutante::create(['codigo' => 'ELE', 'nome' => 'Elétrica', 'unidade' => 'manutencao']);
        $this->senai = AreaExecutante::create(['codigo' => 'SEN', 'nome' => 'SENAI', 'unidade' => 'manutencao']);
        $this->solicitante = $this->usuario(['solicitante_manutencao'], 'ana@alumbra.com.br', '1001');
        $this->joao = $this->usuario(['mantenedor_producao'], 'joao@alumbra.com.br');
        $this->mJoao = Mantenedor::create(['nome' => 'João', 'usuario_id' => $this->joao->id] + $this->jornadaGravada());
        $this->mJoao->areas()->attach($this->mecanica->id);
        $this->mZeca = Mantenedor::create(['nome' => 'Zeca'] + $this->jornadaGravada());
        $this->mZeca->areas()->attach($this->eletrica->id);
    }

    private function usuario(array $perfis, string $email, ?string $cc = null): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$email}", 'nome' => ucfirst(strtok($email, '@')), 'email' => $email, 'local_escritorio' => $cc]);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    private function token(Usuario $u): string
    {
        $login = app(LoginAplicativo::class);
        $u->forceFill(['permite_app' => true])->save();

        return $login->trocarCodigo($login->criarCodigo($u, LoginAplicativo::desafioDe(self::VERIFICADOR)), self::VERIFICADOR, null, null)['token'];
    }

    private function api(Usuario $u, string $metodo, string $url, array $dados = [], ?string $token = null)
    {
        app('auth')->forgetGuards();

        return $this->json($metodo, '/oee/api/app/'.$url, $dados, ['Authorization' => 'Bearer '.($token ?? $this->token($u))]);
    }

    private function abrirSs(array $extra = []): SolicitacaoServico
    {
        return SolicitacaoServico::create($extra + ['titulo' => 'Vazamento de óleo', 'unidade' => 'manutencao', 'solicitante_id' => $this->solicitante->id,
            'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id, 'maquina_id' => $this->injetora->id, 'centro_custo' => '1001',
            'prioridade' => 'alta', 'maquina_parada' => true, 'descricao' => 'Vazamento no cilindro', 'status' => 'pendente']);
    }

    private function os(AreaExecutante $area, array $mantenedores = [], string $status = 'aberta'): OrdemServico
    {
        $o = OrdemServico::create(['unidade' => 'manutencao', 'tipo' => 'corretiva', 'maquina_id' => $this->injetora->id,
            'area_executante_id' => $area->id, 'prioridade' => 'baixa', 'descricao' => 'x', 'status' => $status,
            'responsavel_id' => $mantenedores[0] ?? null]);
        foreach ($mantenedores as $id) {
            $o->incluirMantenedor($id);
        }

        return $o;
    }

    public function test_local_opcional_na_abertura_da_ss(): void
    {
        $this->actingAs($this->solicitante)->get('/oee/ordens-de-servico/solicitacoes/nova')->assertOk()
            ->assertSee('Local (opcional)')->assertSee('Não é obrigatório: preencha só se o serviço for num lugar específico');
    }

    public function test_celular_do_gestor_e_do_diretor_so_toca_pelo_escalonamento(): void
    {
        $gestor = $this->usuario(['gestor_manutencao', 'mantenedor_producao'], 'gestor@alumbra.com.br');
        $mGestor = Mantenedor::create(['nome' => 'Gestor', 'usuario_id' => $gestor->id] + $this->jornadaGravada());
        $mGestor->areas()->attach($this->mecanica->id);
        $ss = $this->abrirSs();

        // O mantenedor comum continua com o toque de SS nova; o gestor (também mantenedor) não.
        $this->assertSame([$ss->id], collect($this->api($this->joao, 'GET', 'os/alerta')->json('pendentes'))->pluck('id')->all());
        $this->assertSame([], $this->api($gestor, 'GET', 'os/alerta')->json('pendentes'));
        $this->assertSame([], $this->api($gestor, 'GET', 'os/resumo')->json('alerta'));
        // O sino do portal do gestor continua mostrando a SS (não é o celular).
        $this->assertNotEmpty($this->api($gestor, 'GET', 'os/resumo')->json('pendentes'));
        // Antes da meta: nenhum aviso de escalonamento para ele.
        $this->assertSame([], $this->api($gestor, 'GET', 'escalonamentos')->json('itens'));
    }

    public function test_apontar_como_por_unidade_e_todas_as_os_das_minhas_areas(): void
    {
        $kaiqueU = $this->usuario(['mantenedor_producao'], 'kaique@alumbra.com.br');
        $kaique = Mantenedor::create(['nome' => 'Kaique', 'usuario_id' => $kaiqueU->id] + $this->jornadaGravada());
        $kaique->areas()->attach([$this->senai->id, $this->eletrica->id]);
        $ti = AreaExecutante::create(['codigo' => 'TI', 'nome' => 'Suporte', 'unidade' => 'tecnologia']);
        Mantenedor::create(['nome' => 'Tito TI', 'unidade' => 'tecnologia'] + $this->jornadaGravada())->areas()->attach($ti->id);

        // "Apontar como": todos os ativos da unidade (qualquer área), sem os da Tecnologia.
        $this->assertSame(['Kaique', 'João', 'Zeca'], FilaApontamento::opcoes($kaiqueU)->pluck('nome')->all());

        $senaiDoZeca = $this->os($this->senai, [$this->mZeca->id]);
        $eletricaSemNinguem = $this->os($this->eletrica);
        $eletricaDoZeca = $this->os($this->eletrica, [$this->mZeca->id]);
        $mecanicaDoJoao = $this->os($this->mecanica, [$this->mJoao->id]);
        $ids = fn ($r) => $r->viewData('ordens')->pluck('id')->map(fn ($i) => (int) $i)->sort()->values()->all();

        $padrao = $this->actingAs($kaiqueU)->get('/oee/ordens-de-servico/minhas?mantenedor=');
        $padrao->assertOk()->assertSee('Todas as OS das minhas áreas executantes')->assertSee('name="areas"', false);
        $this->assertSame([$eletricaSemNinguem->id], $ids($padrao));
        $todas = $this->get('/oee/ordens-de-servico/minhas?mantenedor=&areas=1');
        $this->assertSame([$senaiDoZeca->id, $eletricaSemNinguem->id, $eletricaDoZeca->id], $ids($todas));
        $this->assertNotContains((int) $mecanicaDoJoao->id, $ids($todas));

        // App: o mesmo filtro e as áreas do escolhido.
        $r = $this->api($kaiqueU, 'GET', 'os/ordens?areas=1')->assertOk();
        $this->assertEqualsCanonicalizing([$senaiDoZeca->id, $eletricaSemNinguem->id, $eletricaDoZeca->id], collect($r->json('ordens'))->pluck('id')->all());
        $this->assertSame(['Elétrica', 'SENAI'], $r->json('apontar_como.escolhido.areas'));
    }

    public function test_mantenedores_da_unidade_na_os_e_motivo_de_nao_remover(): void
    {
        $ti = AreaExecutante::create(['codigo' => 'TI', 'nome' => 'Suporte', 'unidade' => 'tecnologia']);
        $mTi = Mantenedor::create(['nome' => 'Tito TI', 'unidade' => 'tecnologia'] + $this->jornadaGravada());
        $mTi->areas()->attach($ti->id);
        $os = $this->os($this->mecanica, [$this->mJoao->id]);

        // Portal: a lista para incluir traz o Zeca (Elétrica) e não o da Tecnologia; incluir o Zeca funciona.
        $pagina = $this->actingAs($this->joao)->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk()
            ->assertSee('Mantenedores (todas as áreas da');
        $this->assertSame(['João', 'Zeca'], $pagina->viewData('mantenedoresParaIncluir')->pluck('nome')->sort()->values()->all());
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/distribuir", ['mantenedores' => [$this->mJoao->id, $mTi->id]])->assertSessionHasErrors('mantenedores');
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/distribuir", ['mantenedores' => [$this->mJoao->id, $this->mZeca->id]])->assertSessionHasNoErrors();
        $this->assertSame('Mecânica', $os->fresh()->areaExecutante->nome);

        // App: "Adicionar mantenedor" com as áreas; o da Tecnologia é recusado.
        $os2 = $this->os($this->mecanica, [$this->mJoao->id]);
        $r = $this->api($this->joao, 'GET', "os/ordens/{$os2->id}")->assertOk();
        $this->assertSame([['id' => (int) $this->mZeca->id, 'nome' => 'Zeca', 'areas' => 'Elétrica']], $r->json('mantenedores_disponiveis'));
        $this->api($this->joao, 'POST', "os/ordens/{$os2->id}/mantenedores", ['mantenedor_id' => $mTi->id])->assertStatus(422);
        $this->api($this->joao, 'POST', "os/ordens/{$os2->id}/mantenedores", ['mantenedor_id' => $this->mZeca->id])->assertOk();

        // Remover: apontando agora × já tem apontamento × sem apontamento.
        $ap = ApontamentoHoras::create(['ordem_servico_id' => $os2->id, 'mantenedor_id' => $this->mZeca->id, 'inicio' => now()->subMinutes(30)]);
        app('auth')->forgetGuards();
        $this->actingAs($this->joao)->post("/oee/ordens-de-servico/ordens/{$os2->id}/mantenedores/{$this->mZeca->id}/remover")
            ->assertSessionHasErrors(['mantenedor_id' => 'Zeca está apontando nesta OS agora e não pode ser removido. Encerre o apontamento antes.']);
        $this->api($this->joao, 'GET', "os/ordens/{$os2->id}")->assertJsonPath('mantenedores.1.motivo_nao_remover', fn ($m) => str_contains($m, 'apontando nesta OS agora'));
        $ap->forceFill(['fim' => now()->subMinutes(5), 'minutos_normais' => 25, 'minutos_extras' => 0])->save();
        app('auth')->forgetGuards();
        $this->actingAs($this->joao)->post("/oee/ordens-de-servico/ordens/{$os2->id}/mantenedores/{$this->mZeca->id}/remover")
            ->assertSessionHasErrors(['mantenedor_id' => 'Zeca já tem apontamento nesta OS (0:25) e não pode ser removido.']);
        $this->get("/oee/ordens-de-servico/ordens/{$os2->id}")->assertSee('Remover (indisponível: já tem apontamento nesta OS');
    }

    public function test_concluir_com_data_hora_da_conclusao(): void
    {
        $os = $this->os($this->mecanica, [$this->mJoao->id], 'em_execucao');
        $os->forceFill(['criado_em' => now()->subDays(3)])->save();
        ApontamentoHoras::create(['ordem_servico_id' => $os->id, 'mantenedor_id' => $this->mJoao->id, 'inicio' => now()->subDays(2)->subHour(),
            'fim' => now()->subDays(2), 'minutos_normais' => 60, 'minutos_extras' => 0]);
        $fuso = config('oee.fuso_exibicao');
        $local = fn (CarbonImmutable $d) => $d->setTimezone($fuso)->format('Y-m-d\TH:i');

        $this->actingAs($this->joao)->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk()->assertSee('Data/hora da conclusão')->assertSee('name="concluida_em"', false);
        $url = "/oee/ordens-de-servico/ordens/{$os->id}/acao";
        $this->post($url, ['acao' => 'concluir', 'concluida_em' => $local(CarbonImmutable::now()->addHours(2))])
            ->assertSessionHasErrors(['concluida_em' => 'A data/hora da conclusão não pode ser no futuro.']);
        $this->post($url, ['acao' => 'concluir', 'concluida_em' => $local(CarbonImmutable::now()->subDays(2)->subHours(3))])
            ->assertSessionHasErrors('concluida_em');
        $escolhida = CarbonImmutable::now()->subDay()->startOfMinute();
        $this->post($url, ['acao' => 'concluir', 'observacao' => 'Trocado o retentor', 'concluida_em' => $local($escolhida)])->assertSessionHasNoErrors();
        $os->refresh();
        $this->assertSame('concluida', $os->status);
        $this->assertSame($escolhida->getTimestamp(), $os->concluida_em->getTimestamp());
        $h = HistoricoOs::where('ordem_servico_id', $os->id)->where('acao', 'concluir')->firstOrFail();
        $this->assertStringContainsString('Concluída por Joao; conclusão informada: '.$escolhida->setTimezone($fuso)->format('d/m/Y H:i'), $h->observacao);

        // App: o mesmo campo (ISO) e a mesma regra; sem ele = como antes.
        $os2 = $this->os($this->mecanica, [$this->mJoao->id], 'em_execucao');
        $os2->forceFill(['criado_em' => now()->subDays(3)])->save();
        $this->api($this->joao, 'GET', "os/ordens/{$os2->id}")->assertJsonPath('conclusao_minimo', fn ($v) => $v !== null);
        $this->api($this->joao, 'POST', "os/ordens/{$os2->id}/acao", ['acao' => 'concluir', 'concluida_em' => now()->addDay()->toIso8601String()])->assertStatus(422);
        $quando = CarbonImmutable::now()->subHours(5)->startOfMinute();
        $this->api($this->joao, 'POST', "os/ordens/{$os2->id}/acao", ['acao' => 'concluir', 'concluida_em' => $quando->toIso8601String()])->assertOk();
        $this->assertSame($quando->getTimestamp(), $os2->fresh()->concluida_em->getTimestamp());
    }

    public function test_logoff_automatico_no_portal_e_no_app(): void
    {
        $fuso = config('oee.fuso_exibicao');
        $this->travelTo(CarbonImmutable::parse('2026-12-22 17:00', $fuso));
        $this->joao->forceFill(['logoff_automatico' => '17:30'])->save();
        $token = $this->token($this->joao);

        // Antes do horário: tudo normal.
        $desde = now()->getTimestamp();
        $this->actingAs($this->joao)->withSession([LogoffAutomatico::SESSAO_DESDE => $desde])->get('/oee/perfil')->assertOk();
        $this->api($this->joao, 'GET', 'eu', [], $token)->assertOk();

        // Passou das 17:30: o portal sai e volta para a entrada; o app recebe 401 e o token é revogado.
        $this->travelTo(CarbonImmutable::parse('2026-12-22 17:31', $fuso));
        app('auth')->forgetGuards();
        $this->actingAs($this->joao)->withSession([LogoffAutomatico::SESSAO_DESDE => $desde])->get('/oee/perfil')
            ->assertRedirect(route('inicio'));
        $this->assertGuest();
        $this->api($this->joao, 'GET', 'eu', [], $token)->assertStatus(401)->assertJsonPath('erro', 'logoff_automatico');
        $this->assertNotNull(TokenAplicativo::where('usuario_id', $this->joao->id)->value('revogado_em'));
        $this->assertSame(2, RegistroLogin::where('evento', LogoffAutomatico::EVENTO)->where('usuario_id', $this->joao->id)->count());

        // Entrou de novo depois do horário: fica até as 17:30 do dia seguinte.
        $novo = $this->token($this->joao);
        $this->api($this->joao, 'GET', 'eu', [], $novo)->assertOk();
        app('auth')->forgetGuards();
        $this->actingAs($this->joao)->withSession([LogoffAutomatico::SESSAO_DESDE => now()->getTimestamp()])->get('/oee/perfil')->assertOk();

        // Histórico de logins: filtro e texto próprios; o painel não conta como entrada nem recusa.
        $admin = $this->usuario(['admin_tecnologia'], 'ti@alumbra.com.br');
        app('auth')->forgetGuards();
        $this->actingAs($admin)->get('/oee/cadastros/logins/acessos?resultado=logoff')->assertOk()->assertSee('Logoff automático (portal, horário 17:30)');

        // Cadastro do usuário: campo opcional; vazio = sem logoff.
        $this->get("/oee/cadastros/logins/usuarios/{$this->joao->id}/editar")->assertOk()->assertSee('Logoff automático (hh:mm)');
    }

    public function test_detalhe_da_ss_so_leitura_no_app(): void
    {
        $rejeitada = $this->abrirSs(['status' => 'rejeitada', 'motivo_rejeicao' => 'Duplicada']);
        HistoricoOs::create(['solicitacao_id' => $rejeitada->id, 'acao' => 'rejeitada', 'status_novo' => 'rejeitada', 'observacao' => 'Duplicada',
            'usuario_id' => $this->joao->id]);
        $os = $this->os($this->mecanica, [$this->mJoao->id], 'concluida');
        $aprovada = $this->abrirSs(['status' => 'aprovada']);
        $os->forceFill(['solicitacao_id' => $aprovada->id])->save();

        // Solicitante: "Meus chamados" lista todas e cada SS abre o detalhe.
        $chamados = $this->api($this->solicitante, 'GET', 'os/chamados')->assertOk();
        $this->assertEqualsCanonicalizing([$rejeitada->id, $aprovada->id], collect($chamados->json('ss'))->pluck('id')->all());
        $this->api($this->solicitante, 'GET', "os/solicitacoes/{$rejeitada->id}")->assertOk()
            ->assertJsonPath('motivo_rejeicao', 'Duplicada')->assertJsonPath('historico.0.texto', fn ($t) => str_contains($t, 'Duplicada'))
            ->assertJsonPath('ordem', null);
        $this->api($this->solicitante, 'GET', "os/solicitacoes/{$aprovada->id}")->assertOk()
            ->assertJsonPath('ordem.numero', $os->numeroFormatado());

        // Quem não vê a SS: 404.
        $outro = $this->usuario(['solicitante_manutencao'], 'bia@alumbra.com.br', '9999');
        $this->api($outro, 'GET', "os/solicitacoes/{$rejeitada->id}")->assertNotFound();
    }
}
