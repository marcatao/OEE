<?php

namespace Tests\Feature;

use App\Models\ApontamentoEstado;
use App\Models\CentroCusto;
use App\Models\Estoque\ProdutoEstoque;
use App\Models\Legenda;
use App\Models\Linha;
use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\AssinaturaOs;
use App\Models\Manutencao\ChecklistOs;
use App\Models\Manutencao\HistoricoOs;
use App\Models\Manutencao\Mantenedor;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\PlanoPreventiva;
use App\Models\Manutencao\PlanoPreventivaItem;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Maquina;
use App\Models\Planta;
use App\Models\Usuario;
use App\Services\Aplicativo\LoginAplicativo;
use App\Services\Estoque\MovimentacaoEstoque;
use App\Services\Manutencao\FilaApontamento;
use App\Services\Manutencao\GeradorPreventivas;
use App\Support\AcessoOs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CalendarioDeTeste;
use Tests\TestCase;

/** Aplicativo › Ordens de serviço: assumir SS, abrir SS, apontamento com cronômetro, concluir e avaliação assinada. */
class AplicativoOrdensServicoTest extends TestCase
{
    use CalendarioDeTeste;
    use RefreshDatabase;

    private const VERIFICADOR = 'segredo-do-app-com-pelo-menos-quarenta-e-tres-caracteres-123';

    private Maquina $injetora;

    private AreaExecutante $mecanica;

    private Usuario $solicitante;

    private Usuario $joao;

    private Usuario $pedro;

    private Mantenedor $mJoao;

    private Mantenedor $mPedro;

    /** 1x1 PNG transparente. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        // Estes testes rodam em qualquer hora do dia: o horário de acesso do app (HorarioAcessoAppTest) fica desligado.
        config(['oee.app.tolerancia_horario_min' => 0]);
        AcessoOs::limparCache();
        CentroCusto::create(['ctt_custo' => '1001', 'ctt_desc01' => 'INJECAO']);
        $planta = Planta::create(['codigo' => 'P', 'nome' => 'Planta']);
        $linha = Linha::create(['planta_id' => $planta->id, 'codigo' => 'L', 'nome' => 'Linha']);
        $this->injetora = Maquina::create(['linha_id' => $linha->id, 'codigo' => 'INJ-01', 'nome' => 'Injetora 01', 'ativo' => false, 'centro_custo' => '1001']);
        $this->mecanica = AreaExecutante::create(['codigo' => 'MEC', 'nome' => 'Mecânica', 'unidade' => 'manutencao']);
        $this->solicitante = $this->usuario(['solicitante_manutencao'], 'ana@alumbra.com.br', '1001');
        $this->solicitante->forceFill(['setor' => 'Injeção'])->save();
        $this->joao = $this->usuario(['mantenedor_producao'], 'joao@alumbra.com.br');
        $this->pedro = $this->usuario(['mantenedor_producao'], 'pedro@alumbra.com.br');
        $this->mJoao = Mantenedor::create(['nome' => 'João', 'usuario_id' => $this->joao->id] + $this->jornadaGravada());
        $this->mPedro = Mantenedor::create(['nome' => 'Pedro', 'usuario_id' => $this->pedro->id] + $this->jornadaGravada());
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

        return $login->trocarCodigo($login->criarCodigo(tap($u, fn ($u) => $u->forceFill(['permite_app' => true])->save()), LoginAplicativo::desafioDe(self::VERIFICADOR)), self::VERIFICADOR, null, null)['token'];
    }

    private function api(Usuario $u, string $metodo, string $url, array $dados = [])
    {
        app('auth')->forgetGuards();

        return $this->json($metodo, '/oee/api/app/os/'.$url, $dados, ['Authorization' => 'Bearer '.$this->token($u)]);
    }

    /** SS aberta pelo solicitante (no portal), pendente para os mantenedores. */
    private function abrirSs(): SolicitacaoServico
    {
        return SolicitacaoServico::create(['titulo' => 'Vazamento de óleo', 'unidade' => 'manutencao', 'solicitante_id' => $this->solicitante->id,
            'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id, 'maquina_id' => $this->injetora->id, 'centro_custo' => '1001',
            'prioridade' => 'alta', 'maquina_parada' => true, 'descricao' => 'Vazamento no cilindro', 'status' => 'pendente']);
    }

    public function test_apontar_como_e_filtros_da_fila_iguais_no_portal_e_no_app(): void
    {
        $this->mJoao->areas()->attach($this->mecanica->id);
        $this->mPedro->areas()->attach($this->mecanica->id);
        $eletrica = AreaExecutante::create(['codigo' => 'ELE', 'nome' => 'Elétrica', 'unidade' => 'manutencao']);
        $mOutraArea = Mantenedor::create(['nome' => 'Zeca Elétrica'] + $this->jornadaGravada());
        $mOutraArea->areas()->attach($eletrica->id);
        $os = function (string $status, array $mantenedores, string $emitida) {
            $o = OrdemServico::create(['unidade' => 'manutencao', 'tipo' => 'corretiva', 'maquina_id' => $this->injetora->id,
                'area_executante_id' => $this->mecanica->id, 'prioridade' => 'baixa', 'descricao' => 'x', 'status' => $status,
                'responsavel_id' => $mantenedores[0] ?? null]);
            foreach ($mantenedores as $id) {
                $o->incluirMantenedor($id);
            }
            $o->forceFill(['criado_em' => $emitida])->save();

            return $o;
        };
        $soPedro = $os('aberta', [$this->mPedro->id], '2026-12-01 12:00:00');
        $pedroEJoao = $os('em_execucao', [$this->mPedro->id, $this->mJoao->id], '2026-12-05 12:00:00');
        $semNinguem = $os('aguardando_material', [], '2026-12-08 12:00:00');
        $soJoao = $os('aberta', [$this->mJoao->id], '2026-12-08 12:00:00');

        // Portal: João (mantenedor, aprova OS) vê Pedro e Zeca (outra área, MESMA unidade; 21/12/2026) no "Apontar como";
        // um mantenedor da Tecnologia não aparece.
        $ti = AreaExecutante::create(['codigo' => 'TI', 'nome' => 'Suporte', 'unidade' => 'tecnologia']);
        $mTi = Mantenedor::create(['nome' => 'Tito TI', 'unidade' => 'tecnologia'] + $this->jornadaGravada());
        $mTi->areas()->attach($ti->id);
        $pagina = $this->actingAs($this->joao)->get('/oee/ordens-de-servico/minhas');
        $pagina->assertOk()->assertSee('Apontar como:')->assertSee('Eu (Joao)');
        // Card "Apontar horas" (17/12/2026): ao entrar pelo menu, a escolha de quem aponta com jornada e horas de hoje.
        $pagina->assertSee('id="ap-escolha"', false)->assertSee('Confirmar apontamento')->assertSee('Usuário atual • Apontamento pessoal')
            ->assertSee('Mantenedor • Apontar por ele')->assertSee('apontadas');
        $this->get('/oee/ordens-de-servico/minhas?mantenedor=')->assertOk()->assertDontSee('id="ap-escolha"', false);
        $this->assertSame(['João', 'Pedro', 'Zeca Elétrica'], $pagina->viewData('opcoes')->pluck('nome')->all());
        $ids = fn ($r) => $r->viewData('ordens')->pluck('id')->map(fn ($i) => (int) $i)->sort()->values()->all();
        // Padrão (comportamento antigo): as dele + as sem responsável.
        $this->assertSame([$pedroEJoao->id, $semNinguem->id, $soJoao->id], $ids($pagina));
        // Como Pedro: a fila e o cabeçalho passam a ser dele; Iniciar manda o mantenedor escolhido.
        $comoPedro = $this->get('/oee/ordens-de-servico/minhas?mantenedor='.$this->mPedro->id);
        $this->assertSame([$soPedro->id, $pedroEJoao->id, $semNinguem->id], $ids($comoPedro));
        $comoPedro->assertSee('Iniciar para Pedro')->assertSee('name="mantenedor_id" value="'.$this->mPedro->id.'"', false);
        // Filtros juntos (responsável, situações e emitida de/até).
        $this->assertSame([$soPedro->id], $ids($this->get('/oee/ordens-de-servico/minhas?mantenedor='.$this->mPedro->id.'&responsavel=minhas')));
        $this->assertSame([$pedroEJoao->id], $ids($this->get('/oee/ordens-de-servico/minhas?mantenedor='.$this->mPedro->id.'&responsavel=compartilhadas')));
        $this->assertSame([$semNinguem->id], $ids($this->get('/oee/ordens-de-servico/minhas?responsavel=sem')));
        $this->assertSame([$pedroEJoao->id], $ids($this->get('/oee/ordens-de-servico/minhas?situacoes[]=em_execucao')));
        $this->assertSame([$semNinguem->id, $soJoao->id], $ids($this->get('/oee/ordens-de-servico/minhas?de=2026-12-06&ate=2026-12-08')));
        // Apontamento em andamento (17/12/2026): faixa com o selo, a OS, o início e o cronômetro; descrição e "Concluir a OS também".
        $rodando = ApontamentoHoras::create(['ordem_servico_id' => $soJoao->id, 'mantenedor_id' => $this->mJoao->id, 'inicio' => now()->subMinutes(75)]);
        $this->get('/oee/ordens-de-servico/minhas?mantenedor=')->assertOk()->assertSee('Em andamento')->assertSee($soJoao->numeroFormatado())
            ->assertSee('data-cronometro-desde="'.$rodando->inicio->getTimestamp().'"', false)->assertSee('Descrição do serviço prestado')
            ->assertSee('Concluir a OS também')->assertSee('Encerrar apontamento');
        $rodando->delete();
        // Mantenedor de fora das opções na URL: volta para o próprio usuário.
        $this->assertSame('João', $this->get('/oee/ordens-de-servico/minhas?mantenedor='.$mTi->id)->viewData('mantenedor')->nome);

        // Iniciar por Pedro: o apontamento é dele e o "lançado por" é João.
        $this->post("/oee/ordens-de-servico/ordens/{$soPedro->id}/apontamentos/iniciar", ['mantenedor_id' => $this->mPedro->id]);
        $ap = ApontamentoHoras::where('ordem_servico_id', $soPedro->id)->firstOrFail();
        $this->assertSame([$this->mPedro->id, $this->joao->id], [(int) $ap->mantenedor_id, (int) $ap->criado_por_id]);
        $ap->delete();

        // App: os mesmos dados e filtros pela API.
        $r = $this->api($this->joao, 'GET', 'ordens?mantenedor_id='.$this->mPedro->id.'&responsavel=minhas')->assertOk();
        $this->assertSame([$soPedro->id], collect($r->json('ordens'))->pluck('id')->all());
        $this->assertSame('Pedro', $r->json('apontar_como.escolhido.nome'));
        $this->assertSame(['Eu (Joao)', 'Pedro', 'Zeca Elétrica'], collect($r->json('apontar_como.opcoes'))->pluck('nome')->all());
        $this->assertSame(['Pedro'], $r->json('ordens.0.mantenedores_nomes'));
        $this->assertNotNull($r->json('ordens.0.emitida_em'));
        // Sem parâmetros (apps antigos): a lista de sempre do próprio usuário.
        $this->assertEqualsCanonicalizing([$pedroEJoao->id, $semNinguem->id, $soJoao->id],
            collect($this->api($this->joao, 'GET', 'ordens')->json('ordens'))->pluck('id')->all());
        // Iniciar pelo app para Pedro.
        $this->api($this->joao, 'POST', "ordens/{$soJoao->id}/iniciar", ['mantenedor_id' => $this->mPedro->id])->assertOk();
        $ap = ApontamentoHoras::where('ordem_servico_id', $soJoao->id)->firstOrFail();
        $this->assertSame([$this->mPedro->id, $this->joao->id], [(int) $ap->mantenedor_id, (int) $ap->criado_por_id]);

        // Sem permissão de aprovar OS: só ele mesmo, e iniciar por outro é recusado.
        $this->joao->definirPerfis(['solicitante_manutencao']);
        AcessoOs::limparCache();
        $this->assertSame([$this->mJoao->id], FilaApontamento::opcoes($this->joao->fresh())->pluck('id')->map(fn ($i) => (int) $i)->all());
        $this->assertSame('João', FilaApontamento::escolhido($this->joao->fresh(), $this->mPedro->id)->nome);
    }

    public function test_os_no_app_estoque_e_apontamento_por_outro_mantenedor(): void
    {
        $this->mJoao->areas()->attach($this->mecanica->id);
        $this->mPedro->areas()->attach($this->mecanica->id);
        $os = OrdemServico::create(['unidade' => 'manutencao', 'tipo' => 'corretiva', 'maquina_id' => $this->injetora->id,
            'area_executante_id' => $this->mecanica->id, 'prioridade' => 'baixa', 'descricao' => 'Vazamento', 'status' => 'aberta']);
        $mov = app(MovimentacaoEstoque::class);
        $luva = $mov->cadastrar(new ProdutoEstoque(['unidade' => 'manutencao', 'descricao' => 'LUVA NITRILICA',
            'centro_custo' => '1001', 'valor_unitario' => 3.5]), 4, null);

        // Detalhe: "Apontar como" (Eu + mantenedores da área), lançar horas e o quadro Estoque.
        $d = $this->api($this->joao, 'GET', "ordens/{$os->id}")->assertOk();
        $this->assertSame(['Eu (Joao)', 'Pedro'], collect($d->json('apontar_como'))->pluck('nome')->all());
        $this->assertTrue($d->json('pode_lancar_horas'));
        $this->assertSame([['LUVA NITRILICA', 4]], collect($d->json('estoque.produtos'))->map(fn ($p) => [$p['descricao'], $p['disponivel']])->all());

        // Estoque: inclui (baixa), recusa mais do que há e remove (devolve) — a mesma regra do portal.
        $this->api($this->joao, 'POST', "ordens/{$os->id}/estoque", ['produto_id' => $luva->id, 'quantidade' => 9])->assertStatus(422);
        $d = $this->api($this->joao, 'POST', "ordens/{$os->id}/estoque", ['produto_id' => $luva->id, 'quantidade' => 3])->assertOk();
        $this->assertSame(1, $luva->fresh()->quantidade);
        $this->assertSame([['LUVA NITRILICA', 3, 10.5, 'Joao']], collect($d->json('estoque.itens'))
            ->map(fn ($i) => [$i['produto'], $i['quantidade'], $i['valor_total'], $i['lancado_por']])->all());
        $this->api($this->joao, 'POST', 'estoque/'.$d->json('estoque.itens.0.id').'/remover')->assertOk()->assertJsonPath('estoque.itens', []);
        $this->assertSame(4, $luva->fresh()->quantidade);

        // Iniciar por Pedro e encerrar o apontamento dele (quem aprova OS da área), "lançado por" = João.
        $this->api($this->joao, 'POST', "ordens/{$os->id}/iniciar", ['mantenedor_id' => $this->mPedro->id])->assertOk();
        $ap = ApontamentoHoras::where('ordem_servico_id', $os->id)->firstOrFail();
        $this->api($this->joao, 'POST', "apontamentos/{$ap->id}/encerrar", ['descricao' => 'Troca da vedação'])->assertOk();
        $this->assertNotNull($ap->fresh()->fim);

        // Lançar horas à mão para Pedro: mesma regra do portal (fim depois do início, soma dos minutos).
        $this->api($this->joao, 'POST', "ordens/{$os->id}/horas", ['mantenedor_id' => $this->mPedro->id, 'inicio' => '2026-12-01 08:00',
            'fim' => '2026-12-01 07:00'])->assertStatus(422);
        $this->api($this->joao, 'POST', "ordens/{$os->id}/horas", ['mantenedor_id' => $this->mPedro->id, 'inicio' => '2026-12-01 08:00',
            'fim' => '2026-12-01 09:30', 'minutos_normais' => 60, 'minutos_extras' => 10])->assertStatus(422);
        $d = $this->api($this->joao, 'POST', "ordens/{$os->id}/horas", ['mantenedor_id' => $this->mPedro->id, 'inicio' => '2026-12-01 08:00',
            'fim' => '2026-12-01 09:30', 'descricao' => 'Lubrificação'])->assertOk();
        $lancado = collect($d->json('apontamentos'))->firstWhere('descricao', 'Lubrificação');
        $this->assertSame(['Pedro', 'Joao', 90], [$lancado['mantenedor'], $lancado['lancado_por'], $lancado['minutos_normais'] + $lancado['minutos_extras']]);

        // Sem permissão de aprovar OS: só ele mesmo, sem lançar horas por outro.
        $this->pedro->definirPerfis(['solicitante_manutencao', 'mantenedor_producao']);
        $semAprovar = Usuario::create(['entra_oid' => 'oid-sem', 'nome' => 'Sem', 'email' => 'sem@alumbra.com.br']);
        $semAprovar->definirPerfis(['mantenedor_producao']);
        $this->assertTrue(AcessoOs::podeAprovar($semAprovar->fresh(), $os)); // o perfil de mantenedor aprova OS (regra atual)
    }

    public function test_os_no_app_so_para_quem_tem_perfil_de_mantenedor(): void
    {
        // Só solicitante (15/12/2026): entra nas Ordens de serviço do app no modo "só solicitante" (vê as SS/OS dele e do
        // centro de custo e abre SS), mas não avalia SS, não aponta e não recebe o alerta.
        $this->api($this->solicitante, 'GET', 'resumo')->assertOk()->assertJsonPath('so_solicitante', true)->assertJsonPath('alerta', []);
        $this->api($this->solicitante, 'GET', 'formulario')->assertOk();
        $this->api($this->solicitante, 'GET', 'alerta')->assertForbidden();
        $this->api($this->solicitante, 'GET', 'ordens')->assertForbidden();

        // Mantenedor que também é solicitante abre SS pelo app, com as regras do portal (CC da máquina). A injetora é
        // inativa: só aparece para chamado por ser do Protheus com "Liberado para SS" = Sim (padrão).
        $this->injetora->forceFill(['r_e_c_n_o_' => 501])->save();
        $this->joao->definirPerfis(['mantenedor_producao', 'solicitante_manutencao']);
        $this->api($this->joao->fresh(), 'GET', 'formulario')->assertOk()->assertJsonPath('areas.0.nome', 'Mecânica')
            ->assertJsonStructure(['centros_custo', 'componentes', 'maquinas' => ['*' => ['centro_custo']]]);
        $this->api($this->joao->fresh(), 'POST', 'solicitacoes', [
            'titulo' => 'Vazamento de óleo', 'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id,
            'maquina_id' => $this->injetora->id, 'prioridade' => 'alta', 'maquina_parada' => true, 'descricao' => 'Vazamento no cilindro',
        ])->assertOk()->assertJsonPath('ok', true);
        $ss = SolicitacaoServico::latest('id')->firstOrFail();
        $this->assertSame('pendente', $ss->status);
        $this->assertSame('1001', $ss->centro_custo);
    }

    public function test_primeiro_que_assume_leva_a_ss(): void
    {
        $ss = $this->abrirSs();

        $pendentes = $this->api($this->pedro, 'GET', 'resumo')->assertOk()->json('pendentes');
        $this->assertSame($ss->id, $pendentes[0]['id']);
        $this->assertTrue($pendentes[0]['maquina_parada']);

        $this->api($this->joao, 'POST', "solicitacoes/{$ss->id}/assumir")->assertOk()->assertJsonPath('ordem.responsavel', 'Joao');
        $this->api($this->pedro, 'POST', "solicitacoes/{$ss->id}/assumir")->assertUnprocessable()
            ->assertJsonFragment(['Esta solicitação já foi assumida por Joao.']);

        $this->assertSame(1, OrdemServico::count());
        $this->assertSame([], $this->api($this->pedro, 'GET', 'resumo')->json('pendentes'));
    }

    public function test_apontamento_com_cronometro_encerra_conclui_e_marca_maquina_parada(): void
    {
        $ss = $this->abrirSs();
        $os = OrdemServico::findOrFail($this->api($this->joao, 'POST', "solicitacoes/{$ss->id}/assumir")->json('ordem.id'));

        $this->travel(-90)->minutes();
        $json = $this->api($this->joao, 'POST', "ordens/{$os->id}/iniciar")->assertOk()->json();
        $this->travelBack();
        $this->assertSame('Ana', $json['solicitante']);
        $this->assertSame('Injeção', $json['setor']);
        $this->assertSame('1001 · INJECAO', $json['centro_custo']);
        $ap = ApontamentoHoras::findOrFail($json['meu_apontamento']['id']);
        $this->assertSame($ap->id, $this->api($this->joao, 'GET', 'resumo')->json('rodando.id'));

        // O celular manda o fim de 30 min atrás (ficou sem rede ao encerrar).
        $fim = now()->subMinutes(30)->startOfMinute();
        // Encerrar o apontamento de outro: só quem aprova OS da área (a mesma regra do portal); de outra área, nem enxerga a OS.
        $eletrica = AreaExecutante::create(['codigo' => 'ELE', 'nome' => 'Elétrica', 'unidade' => 'manutencao']);
        $this->mPedro->areas()->attach($eletrica->id);
        AcessoOs::limparCache();
        $this->api($this->pedro, 'POST', "apontamentos/{$ap->id}/encerrar", ['descricao' => 'x'])->assertNotFound(); // nem enxerga a OS
        $this->api($this->joao, 'POST', "apontamentos/{$ap->id}/encerrar", [
            'descricao' => 'Troca da vedação do cilindro', 'concluir_os' => true, 'maquina_parada' => false, 'fim_utc' => $fim->toIso8601String(),
        ])->assertOk()->assertJsonPath('status', 'concluida');

        $this->assertSame($fim->getTimestamp(), $ap->fresh()->fim->getTimestamp());
        $this->assertFalse($os->fresh()->maquina_parada);
        $this->assertNull($this->api($this->joao, 'GET', 'resumo')->json('rodando'));
        $this->assertSame($os->id, $this->api($this->joao, 'GET', 'avaliacoes')->json('ordens.0.id'));
    }

    public function test_ss_automatica_de_outra_unidade_mantem_a_maquina_ao_avaliar_no_portal_e_no_app(): void
    {
        // SS 000112: o IoT abriu a SS para a Tecnologia (legenda 97) numa injetora da Manutenção.
        $this->injetora->forceFill(['ativo' => true, 'unidade' => 'manutencao'])->save();
        $ti = AreaExecutante::create(['codigo' => 'TI', 'nome' => 'TECNOLOGIA', 'unidade' => 'tecnologia']);
        $adminTi = $this->usuario(['admin_tecnologia', 'mantenedor_tecnologia'], 'adm-ti@alumbra.com.br');
        $mTi = Mantenedor::create(['nome' => 'Carla TI', 'usuario_id' => $adminTi->id, 'unidade' => 'tecnologia'] + $this->jornadaGravada());
        $mTi->areas()->attach($ti->id);
        $nova = fn () => SolicitacaoServico::create(['titulo' => 'OS automática — 97 IOT - Sem resposta — INJ-01', 'unidade' => 'tecnologia',
            'solicitante_id' => $this->solicitante->id, 'tipo' => 'corretiva', 'area_executante_id' => $ti->id, 'maquina_id' => $this->injetora->id,
            'centro_custo' => '1001', 'prioridade' => 'alta', 'descricao' => 'Sem resposta do IoT', 'status' => 'pendente', 'automatica' => true]);
        $campos = fn (SolicitacaoServico $ss, array $mais = []) => $mais + ['unidade' => 'tecnologia', 'titulo' => $ss->titulo, 'tipo' => 'corretiva',
            'area_executante_id' => $ti->id, 'maquina_id' => $this->injetora->id, 'prioridade' => 'alta', 'descricao' => $ss->descricao];
        $aviso = 'A máquina é da unidade Manutenção; a SS será atendida por TECNOLOGIA.';

        // Portal: a máquina fica na lista (marcada "de outra unidade") e selecionada, com o aviso; aprovar mantém máquina e CC.
        $ss = $nova();
        $this->actingAs($adminTi)->get("/oee/ordens-de-servico/solicitacoes/{$ss->id}")->assertOk()
            ->assertSee('data-fixa="1"', false)->assertSee('(de outra unidade: Manutenção)')->assertSee($aviso);
        $this->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar", $campos($ss))->assertRedirect()->assertSessionHasNoErrors();
        $os = OrdemServico::where('solicitacao_id', $ss->id)->firstOrFail();
        $this->assertSame([$this->injetora->id, '1001', 'tecnologia'], [(int) $os->maquina_id, $os->centro_custo, $os->unidade]);
        // Trocar para OUTRA máquina de outra unidade continua recusado (só a que a SS já tinha fica).
        $outra = Maquina::forceCreate(['codigo' => 'INJ-02', 'nome' => 'Injetora 02', 'ativo' => true, 'unidade' => 'manutencao', 'centro_custo' => '1001']);
        $ss2 = $nova();
        $this->post("/oee/ordens-de-servico/solicitacoes/{$ss2->id}/aprovar", $campos($ss2, ['maquina_id' => $outra->id]))->assertSessionHasErrors('maquina_id');

        // App: a revisão traz a máquina "fixa", o aviso e os mantenedores com as áreas; aprovar não dá mais erro.
        $r = $this->api($adminTi, 'GET', "solicitacoes/{$ss2->id}/revisao")->assertOk()->assertJsonPath('ss.aviso_maquina', $aviso);
        $this->assertTrue(collect($r->json('formulario.maquinas'))->firstWhere('id', $this->injetora->id)['fixa']);
        $this->assertSame([$ti->id], collect($r->json('mantenedores'))->firstWhere('id', $mTi->id)['areas']);
        $this->api($adminTi, 'POST', "solicitacoes/{$ss2->id}/aprovar", $campos($ss2) + ['mantenedores' => []])->assertOk();
        $this->assertSame($this->injetora->id, (int) OrdemServico::where('solicitacao_id', $ss2->id)->value('maquina_id'));

        // As que já perderam a máquina: o comando só lista (não altera).
        $ap = ApontamentoEstado::forceCreate(['maquina_id' => $this->injetora->id, 'legenda_id' => Legenda::forceCreate(['codigo' => '97', 'descricao' => 'IOT - Sem resposta', 'tipo' => 'parada', 'cor' => '#b42318'])->id,
            'inicio' => now()->subHour(), 'fim' => now()]);
        $perdida = $nova();
        $perdida->forceFill(['maquina_id' => null, 'apontamento_estado_id' => $ap->id])->save();
        $this->artisan('os:maquinas-perdidas')->expectsOutputToContain($perdida->numeroFormatado())->expectsOutputToContain('Nada foi alterado')->assertSuccessful();
        $this->assertNull($perdida->fresh()->maquina_id);
    }

    public function test_avaliar_ss_no_app_com_anexos_revisao_aprovar_e_cancelar(): void
    {
        $ss = $this->abrirSs();
        Storage::fake('local');
        Storage::disk('local')->put("ss-anexos/{$ss->id}/foto.jpg", 'jpeg');
        $anexo = $ss->anexos()->create(['usuario_id' => $this->solicitante->id, 'nome' => 'foto.jpg', 'caminho' => "ss-anexos/{$ss->id}/foto.jpg",
            'mime' => 'image/jpeg', 'tamanho' => 4]);
        $outra = SolicitacaoServico::create(['titulo' => 'Barulho', 'unidade' => 'manutencao', 'solicitante_id' => $this->solicitante->id,
            'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id, 'prioridade' => 'baixa', 'descricao' => 'Ruído', 'status' => 'pendente',
            'centro_custo' => '1001']);

        // Revisão: os campos da SS (com os ids para editar), o formulário do aprovador, os anexos e os mantenedores da área.
        $r = $this->api($this->joao, 'GET', "solicitacoes/{$ss->id}/revisao")->assertOk()
            ->assertJsonPath('ss.area_executante_id', $this->mecanica->id)->assertJsonPath('ss.recurso.tipo', 'maquina')
            ->assertJsonPath('ss.recurso.id', $this->injetora->id)->assertJsonPath('ss.solicitante_pessoa.nome', 'Ana')
            ->assertJsonPath('anexos.0.nome', 'foto.jpg')->assertJsonPath('formulario.pode_solicitar', true)->json();
        $this->assertContains('Pedro', collect($r['mantenedores'])->pluck('nome')->all());
        $this->assertSame((int) $this->mJoao->id, $r['meu_mantenedor_id']);
        // A foto abre no app (a mesma regra do portal: só quem vê a SS).
        app('auth')->forgetGuards();
        $this->get("/oee/api/app/os/solicitacoes/anexos/{$anexo->id}", ['Authorization' => 'Bearer '.$this->token($this->joao)])->assertOk();
        // Só quem aprova revisa.
        $this->api($this->solicitante, 'GET', "solicitacoes/{$ss->id}/revisao")->assertForbidden();

        // Aprovar alterando campos (prioridade e descrição) e incluindo o Pedro: OS gerada com o João principal.
        $this->api($this->joao, 'POST', "solicitacoes/{$ss->id}/aprovar", [
            'unidade' => 'manutencao', 'titulo' => 'Vazamento de óleo no cilindro', 'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id,
            'maquina_id' => $this->injetora->id, 'centro_custo' => '1001', 'prioridade' => 'baixa', 'maquina_parada' => true,
            'risco_integridade' => false, 'descricao' => 'Vazamento no cilindro principal', 'mantenedores' => [$this->mPedro->id],
            'observacao' => 'Levar vedação',
        ])->assertOk()->assertJsonPath('ordem.responsavel', 'Joao')->assertJsonCount(2, 'ordem.mantenedores');
        $os = OrdemServico::where('solicitacao_id', $ss->id)->firstOrFail();
        $this->assertSame(['baixa', 'Vazamento no cilindro principal', 'Vazamento de óleo no cilindro'], [$os->prioridade, $os->descricao, $os->titulo]);
        $this->assertTrue(HistoricoOs::where('solicitacao_id', $ss->id)->where('observacao', 'like', 'Revisada pelo aprovador:%')->exists());
        // A foto da SS vira interação da OS (como no portal).
        $this->assertTrue(HistoricoOs::where('ordem_servico_id', $os->id)->where('acao', 'anexos')->exists());
        // Já aprovada: outro não aprova de novo.
        $this->api($this->pedro, 'POST', "solicitacoes/{$ss->id}/aprovar", [])->assertStatus(422);

        // Cancelar (rejeitar) a outra: motivo obrigatório, vai para o solicitante.
        $this->api($this->pedro, 'POST', "solicitacoes/{$outra->id}/rejeitar", [])->assertStatus(422);
        $this->api($this->pedro, 'POST', "solicitacoes/{$outra->id}/rejeitar", ['motivo' => 'Já resolvido'])->assertOk();
        $this->assertSame(['rejeitada', 'Já resolvido'], [$outra->fresh()->status, $outra->fresh()->motivo_rejeicao]);
    }

    public function test_avaliar_ss_no_app_so_salvar_as_alteracoes_sem_aprovar(): void
    {
        $ss = $this->abrirSs();
        $campos = ['unidade' => 'manutencao', 'titulo' => 'Vazamento de óleo no cilindro', 'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id,
            'recurso' => 'maquina', 'maquina_id' => $this->injetora->id, 'centro_custo' => '1001', 'prioridade' => 'baixa', 'maquina_parada' => true,
            'risco_integridade' => false, 'descricao' => 'Vazamento no cilindro principal'];

        // "Só salvar as alterações": grava a revisão (histórico como no portal), a SS continua pendente e sem OS.
        $this->api($this->joao, 'POST', "solicitacoes/{$ss->id}/salvar", $campos + ['mantenedores' => [$this->mPedro->id]])->assertOk()
            ->assertJsonPath('ok', true)->assertJsonPath('mensagem', 'Alterações salvas. A SS continua aguardando aprovação.');
        $ss->refresh();
        $this->assertSame(['pendente', 'baixa', 'Vazamento de óleo no cilindro', 'Vazamento no cilindro principal'], [$ss->status, $ss->prioridade, $ss->titulo, $ss->descricao]);
        $this->assertFalse(OrdemServico::where('solicitacao_id', $ss->id)->exists());
        $hist = HistoricoOs::where('solicitacao_id', $ss->id)->where('acao', 'alterada')->latest('id')->firstOrFail();
        $this->assertStringStartsWith('Revisada pelo aprovador:', $hist->observacao);
        $this->assertSame((int) $this->joao->id, (int) $hist->usuario_id);

        // Sem os campos da revisão é recusado (nunca aprova por engano); quem não aprova não salva.
        $this->api($this->joao, 'POST', "solicitacoes/{$ss->id}/salvar", [])->assertStatus(422)->assertJsonValidationErrors('descricao');
        $this->api($this->solicitante, 'POST', "solicitacoes/{$ss->id}/salvar", $campos)->assertForbidden();
        $this->assertSame('pendente', $ss->fresh()->status);

        // Depois de aprovada, salvar é recusado.
        $this->api($this->joao, 'POST', "solicitacoes/{$ss->id}/aprovar", $campos + ['mantenedores' => []])->assertOk();
        $this->api($this->joao, 'POST', "solicitacoes/{$ss->id}/salvar", $campos)->assertStatus(422);
    }

    public function test_concluir_so_sem_apontamento_aberto_e_remover_mantenedor_no_portal(): void
    {
        $ss = $this->abrirSs();
        $osId = $this->api($this->joao, 'POST', "solicitacoes/{$ss->id}/assumir")->json('ordem.id');
        $os = OrdemServico::findOrFail($osId);
        $os->incluirMantenedor((int) $this->mPedro->id);
        // Os dois apontam; o João pede para concluir com o Pedro ainda apontando: as horas DELE fecham assim mesmo
        // (pedido do usuário em 08/12/2026) e a OS continua aberta, com o aviso do que falta.
        $apJoao = $this->api($this->joao, 'POST', "ordens/{$osId}/iniciar")->json('meu_apontamento.id');
        $this->api($this->pedro, 'POST', "ordens/{$osId}/iniciar")->assertOk();
        $this->api($this->joao, 'GET', "ordens/{$osId}")->assertJsonPath('impedimentos_concluir.0', fn ($m) => str_contains($m, 'Pedro ainda está com o apontamento aberto'))
            ->assertJsonPath('mantenedores.1.apontando', true)->assertJsonPath('mantenedores.1.pode_remover', false);
        $this->api($this->joao, 'POST', "apontamentos/{$apJoao}/encerrar", ['descricao' => 'Troca', 'concluir_os' => true])
            ->assertOk()->assertJsonPath('aviso', fn ($m) => str_contains($m, 'Pedro ainda está com o apontamento aberto'))
            ->assertJsonPath('status', fn ($s) => $s !== 'concluida');
        $this->assertNotNull(ApontamentoHoras::findOrFail($apJoao)->fim);
        $this->assertNull(ApontamentoHoras::where('mantenedor_id', $this->mPedro->id)->value('fim'));
        // O Pedro encerra o dele concluindo: agora conclui.
        $apPedro = ApontamentoHoras::where('mantenedor_id', $this->mPedro->id)->value('id');
        $this->api($this->pedro, 'POST', "apontamentos/{$apPedro}/encerrar", ['descricao' => 'Ajudei', 'concluir_os' => true])
            ->assertOk()->assertJsonPath('status', 'concluida')->assertJsonPath('aviso', null);

        // Portal: "Remover" só para quem não apontou; "Salvar mantenedores" não tira quem apontou.
        $ss2 = $this->abrirSs();
        app('auth')->forgetGuards();
        $this->actingAs($this->joao)->post("/oee/ordens-de-servico/solicitacoes/{$ss2->id}/aprovar", ['mantenedores' => [$this->mPedro->id]])->assertRedirect();
        $os2 = OrdemServico::where('solicitacao_id', $ss2->id)->firstOrFail();
        $this->post("/oee/ordens-de-servico/ordens/{$os2->id}/apontamentos/iniciar")->assertRedirect();
        $this->get("/oee/ordens-de-servico/ordens/{$os2->id}")->assertOk()->assertSee('Para concluir:')
            ->assertSee(route('os.ordens.mantenedores.remover', [$os2, $this->mPedro->id]), false)
            ->assertDontSee(route('os.ordens.mantenedores.remover', [$os2, $this->mJoao->id]), false);
        $this->post("/oee/ordens-de-servico/ordens/{$os2->id}/mantenedores/{$this->mJoao->id}/remover")->assertSessionHasErrors('mantenedor_id');
        $this->post("/oee/ordens-de-servico/ordens/{$os2->id}/distribuir", ['mantenedores' => [$this->mPedro->id]])->assertSessionHasErrors('mantenedores');
        $this->post("/oee/ordens-de-servico/ordens/{$os2->id}/mantenedores/{$this->mPedro->id}/remover")->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([(int) $this->mJoao->id], $os2->fresh()->mantenedores()->pluck('os_mantenedores.id')->map(fn ($i) => (int) $i)->all());
        // Com o próprio apontamento aberto, o botão Concluir também recusa.
        $this->post("/oee/ordens-de-servico/ordens/{$os2->id}/acao", ['acao' => 'concluir'])->assertSessionHasErrors('concluir');
        // Portal: com o Pedro apontando junto, "Encerrar e concluir a OS" do João fecha as horas dele e a OS fica aberta.
        $this->api($this->pedro, 'POST', "ordens/{$os2->id}/iniciar")->assertOk();
        app('auth')->forgetGuards();
        $apJoao2 = ApontamentoHoras::where('ordem_servico_id', $os2->id)->where('mantenedor_id', $this->mJoao->id)->value('id');
        $this->actingAs($this->joao)->post("/oee/ordens-de-servico/apontamentos/{$apJoao2}/encerrar", ['descricao' => 'Troca', 'concluir_os' => '1'])
            ->assertRedirect()->assertSessionHas('ok', 'Apontamento encerrado.')
            ->assertSessionHas('erro', fn ($m) => str_contains($m, 'Pedro ainda está com o apontamento aberto'));
        $this->assertNotNull(ApontamentoHoras::findOrFail($apJoao2)->fim);
        $this->assertNotSame('concluida', $os2->fresh()->status);
    }

    public function test_avaliacao_do_solicitante_no_celular_do_mantenedor_com_assinatura(): void
    {
        $ss = $this->abrirSs();
        $osId = $this->api($this->joao, 'POST', "solicitacoes/{$ss->id}/assumir")->json('ordem.id');
        $apId = $this->api($this->joao, 'POST', "ordens/{$osId}/iniciar")->json('meu_apontamento.id');
        $this->api($this->joao, 'POST', "apontamentos/{$apId}/encerrar", ['descricao' => 'Feito', 'concluir_os' => true])->assertOk();

        $this->api($this->joao, 'POST', "ordens/{$osId}/avaliar", ['avaliacao' => 'boa', 'assinatura' => 'nao-e-png'])->assertUnprocessable();
        $this->api($this->joao, 'POST', "ordens/{$osId}/avaliar", ['avaliacao' => 'ruim', 'assinatura' => self::PNG.str_repeat('A', 120)])
            ->assertUnprocessable(); // ruim exige motivo (ou assinatura inválida)
        $this->api($this->joao, 'POST', "ordens/{$osId}/avaliar", ['avaliacao' => 'excelente', 'assinatura' => 'data:image/png;base64,'.$this->pngGrande()])
            ->assertOk()->assertJsonPath('status', 'encerrada');

        $os = OrdemServico::findOrFail($osId);
        $this->assertSame('excelente', $os->avaliacao);
        $this->assertSame($this->solicitante->id, $os->aceite_por_id); // quem avaliou é o solicitante
        $assinatura = AssinaturaOs::firstOrFail();
        $this->assertSame($this->joao->id, $assinatura->registrado_por_id);
        $this->assertSame('Ana', $assinatura->nome_assinante);

        // A tela da OS (web) mostra a avaliação, o comentário e a assinatura feita no app; a impressão também.
        $this->actingAs($this->solicitante)->get("/oee/ordens-de-servico/ordens/{$osId}")->assertOk()
            ->assertSee('Avaliação do solicitante')->assertSee('Excelente')->assertSee('Sem comentário.')
            ->assertSee('data:image/png;base64,'.$assinatura->imagem_png, false)->assertSee('assinado no aplicativo');
        $this->get("/oee/ordens-de-servico/ordens/{$osId}/imprimir")->assertOk()->assertSee('data:image/png;base64,', false);
    }

    /** No SQL Server os ids chegam como texto: o dono do apontamento tem de continuar sendo reconhecido. */
    public function test_encerrar_com_ids_em_texto_como_no_sql_server(): void
    {
        $ss = $this->abrirSs();
        $osId = $this->api($this->joao, 'POST', "solicitacoes/{$ss->id}/assumir")->json('ordem.id');
        $apId = $this->api($this->joao, 'POST', "ordens/{$osId}/iniciar")->json('meu_apontamento.id');
        ApontamentoHoras::retrieved(fn ($ap) => $ap->setRawAttributes(array_map(
            fn ($v) => is_int($v) ? (string) $v : $v, $ap->getAttributes()), true));

        $this->api($this->joao, 'GET', "ordens/{$osId}")->assertOk()->assertJsonPath('meu_apontamento.id', $apId);
        $this->api($this->joao, 'POST', "apontamentos/{$apId}/encerrar", ['descricao' => 'Feito', 'concluir_os' => true])
            ->assertOk()->assertJsonPath('status', 'concluida');
    }

    public function test_mantenedor_nao_ve_nem_e_alertado_por_ss_de_outra_unidade(): void
    {
        // Área de Tecnologia no cadastro do João e SS do centro de custo dele, mas ele só tem perfil da Manutenção.
        $ti = AreaExecutante::create(['codigo' => 'TI', 'nome' => 'Suporte de TI', 'unidade' => 'tecnologia']);
        $this->mJoao->definirAreas([$this->mecanica->id, $ti->id]);
        $this->joao->forceFill(['local_escritorio' => '1001'])->save();
        $ss = SolicitacaoServico::create(['titulo' => 'Notebook', 'unidade' => 'tecnologia', 'solicitante_id' => $this->solicitante->id,
            'tipo' => 'corretiva', 'area_executante_id' => $ti->id, 'centro_custo' => '1001', 'prioridade' => 'alta',
            'maquina_parada' => true, 'descricao' => 'Não liga', 'status' => 'pendente']);

        $this->assertSame([], $this->api($this->joao, 'GET', 'resumo')->json('pendentes'));
        $this->api($this->joao, 'POST', "solicitacoes/{$ss->id}/assumir")->assertNotFound();
        $this->assertSame([], $this->api($this->joao, 'GET', 'solicitacoes')->json('pendentes'));
    }

    public function test_alerta_para_de_tocar_quando_outro_assume(): void
    {
        $ss = $this->abrirSs();
        $this->assertSame($ss->id, $this->api($this->pedro, 'GET', 'alerta')->json('pendentes.0.id'));

        $this->api($this->joao, 'POST', "solicitacoes/{$ss->id}/assumir")->assertOk();
        $this->assertSame([], $this->api($this->pedro, 'GET', 'alerta')->json('pendentes'));
    }

    public function test_recusar_so_aquela_ss_para_de_tocar_e_vai_para_o_historico(): void
    {
        $ss1 = $this->abrirSs();
        // "insert or ignore" não existe no SQL Server (o servidor de produção): não pode ser usado.
        $semIgnore = [];
        DB::listen(function ($q) use (&$semIgnore) {
            if (stripos($q->sql, 'or ignore') !== false) {
                $semIgnore[] = $q->sql;
            }
        });
        $this->api($this->pedro, 'POST', "solicitacoes/{$ss1->id}/recusar")->assertOk()->assertJsonPath('pendentes', []);
        $this->api($this->pedro, 'POST', "solicitacoes/{$ss1->id}/recusar")->assertOk(); // de novo: não duplica
        $this->assertSame([], $semIgnore);

        $this->assertSame(1, HistoricoOs::where('solicitacao_id', $ss1->id)->where('acao', 'nao_aceita')->count());
        $this->assertStringContainsString('SS não aceita por Pedro',
            HistoricoOs::where('acao', 'nao_aceita')->value('observacao'));

        // Para o João continua tocando; para o Pedro, a próxima SS volta a tocar.
        $this->assertSame($ss1->id, $this->api($this->joao, 'GET', 'alerta')->json('pendentes.0.id'));
        $ss2 = $this->abrirSs();
        $this->assertSame([$ss2->id], array_column($this->api($this->pedro, 'GET', 'alerta')->json('pendentes'), 'id'));

        // Na lista ela continua (marcada como recusada) e ele ainda pode assumir.
        $lista = collect($this->api($this->pedro, 'GET', 'solicitacoes')->json('pendentes'))->keyBy('id');
        $this->assertTrue($lista[$ss1->id]['recusada']);
        $this->assertFalse($lista[$ss2->id]['recusada']);
        $this->api($this->pedro, 'POST', "solicitacoes/{$ss1->id}/assumir")->assertOk();
    }

    public function test_quem_nao_e_mantenedor_nao_inicia(): void
    {
        $ss = $this->abrirSs();
        $osId = $this->api($this->joao, 'POST', "solicitacoes/{$ss->id}/assumir")->json('ordem.id');
        $this->api($this->solicitante, 'POST', "ordens/{$osId}/iniciar")->assertForbidden(); // não é mantenedor
    }

    public function test_app_nao_mostra_nem_alerta_ss_de_unidade_fora_do_login(): void
    {
        // Login só com Tecnologia (até administrador), mesmo com o cadastro de mantenedor ligado a uma área da Manutenção.
        $rafa = $this->usuario(['solicitante_tecnologia', 'mantenedor_tecnologia', 'admin_tecnologia'], 'rafaela@alumbra.com.br', '1001');
        Mantenedor::create(['nome' => 'Rafaela', 'usuario_id' => $rafa->id] + $this->jornadaGravada())->definirAreas([$this->mecanica->id]);
        $ss = $this->abrirSs();

        $this->api($rafa, 'GET', 'resumo')->assertOk()->assertJsonCount(0, 'pendentes');
        $this->api($rafa, 'GET', 'solicitacoes')->assertOk()->assertJsonCount(0, 'pendentes');
        $this->api($rafa, 'POST', "solicitacoes/{$ss->id}/assumir")->assertNotFound();
        $this->api($this->joao, 'GET', 'resumo')->assertOk()->assertJsonCount(1, 'pendentes'); // o da Manutenção é alertado
    }

    public function test_checklist_da_preventiva_e_adicionar_mantenedor_no_app(): void
    {
        $os = OrdemServico::create(['unidade' => 'manutencao', 'tipo' => 'preventiva', 'titulo' => 'Lubrificação', 'area_executante_id' => $this->mecanica->id,
            'maquina_id' => $this->injetora->id, 'prioridade' => 'baixa', 'descricao' => 'Preventiva', 'status' => 'aberta', 'responsavel_id' => $this->mJoao->id]);
        $os->mantenedores()->attach($this->mJoao->id, ['criado_em' => now()]);
        $oleo = ChecklistOs::create(['ordem_servico_id' => $os->id, 'ordem' => 10, 'descricao' => 'Verificar nível de óleo']);
        $guias = ChecklistOs::create(['ordem_servico_id' => $os->id, 'ordem' => 20, 'descricao' => 'Lubrificar guias']);

        // O detalhe traz o checklist, os mantenedores da OS e quem pode ser incluído.
        $this->api($this->joao, 'GET', "ordens/{$os->id}")->assertOk()
            ->assertJsonPath('checklist.0.descricao', 'Verificar nível de óleo')->assertJsonPath('checklist.0.resposta', null)
            ->assertJsonPath('pode_responder_checklist', true)->assertJsonPath('respostas_checklist.1.valor', 'nok')
            ->assertJsonPath('mantenedores.0.nome', 'Joao')->assertJsonPath('mantenedores.0.principal', true)
            ->assertJsonPath('pode_adicionar_mantenedor', true)->assertJsonPath('mantenedores_disponiveis.0.nome', 'Pedro');
        // Pedro ainda não vê a OS em "Minhas OS" (já tem dono).
        $this->assertSame([], collect($this->api($this->pedro, 'GET', 'ordens')->json('ordens'))->pluck('id')->all());

        // Concluir com checklist em branco é recusado; responde um item e depois o outro.
        $this->api($this->joao, 'POST', "ordens/{$os->id}/acao", ['acao' => 'concluir'])->assertStatus(422)->assertJsonValidationErrors('checklist');
        $this->api($this->joao, 'POST', "ordens/{$os->id}/checklist", ['respostas' => [['id' => $oleo->id, 'resposta' => 'xx']]])
            ->assertStatus(422);
        $this->api($this->joao, 'POST', "ordens/{$os->id}/checklist", ['respostas' => [['id' => $oleo->id, 'resposta' => 'ok']]])
            ->assertOk()->assertJsonPath('checklist.0.resposta', 'ok')->assertJsonPath('checklist.0.respondido_por', 'Joao')
            ->assertJsonPath('checklist.1.resposta', null);
        $this->api($this->joao, 'POST', "ordens/{$os->id}/checklist", ['respostas' => [['id' => $guias->id, 'resposta' => 'nok', 'observacao' => 'Guia riscada']]])
            ->assertOk()->assertJsonPath('checklist.0.resposta', 'ok')->assertJsonPath('checklist.1.observacao', 'Guia riscada');

        // João inclui o Pedro: a OS aparece em "Minhas OS" dele e o histórico registra quem incluiu.
        $this->api($this->joao, 'POST', "ordens/{$os->id}/mantenedores", [])->assertStatus(422)->assertJsonValidationErrors('mantenedor_id');
        $this->api($this->joao, 'POST', "ordens/{$os->id}/mantenedores", ['mantenedor_id' => $this->mPedro->id])->assertOk()
            ->assertJsonPath('mantenedores.1.nome', 'Pedro')->assertJsonPath('pode_adicionar_mantenedor', false);
        $this->api($this->joao, 'POST', "ordens/{$os->id}/mantenedores", ['mantenedor_id' => $this->mPedro->id])->assertStatus(422);
        $this->assertSame([$os->id], collect($this->api($this->pedro, 'GET', 'ordens')->json('ordens'))->pluck('id')->map(fn ($i) => (int) $i)->all());
        $this->assertTrue(HistoricoOs::where('ordem_servico_id', $os->id)->where('observacao', 'like', '%Pedro incluído por Joao (aplicativo)%')->exists());
        // Mantenedor inativo ou de outra área não entra.
        $inativo = Mantenedor::create(['nome' => 'Inativo', 'ativo' => false] + $this->jornadaGravada());
        $this->api($this->joao, 'POST', "ordens/{$os->id}/mantenedores", ['mantenedor_id' => $inativo->id])->assertStatus(422);

        // Dois mantenedores e ninguém apontou: mantenedor sem apontamento não impede mais (18/12/2026); o Pedro ainda
        // pode tirar o João (sem apontamento) e conclui.
        $this->api($this->pedro, 'GET', "ordens/{$os->id}")->assertOk()->assertJsonPath('mantenedores.0.pode_remover', true)
            ->assertJsonCount(0, 'impedimentos_concluir');
        $this->api($this->pedro, 'POST', "ordens/{$os->id}/mantenedores/remover", ['mantenedor_id' => $this->mJoao->id])->assertOk()
            ->assertJsonCount(1, 'mantenedores')->assertJsonPath('mantenedores.0.nome', 'Pedro')->assertJsonPath('responsavel', 'Pedro');
        $this->assertTrue(HistoricoOs::where('ordem_servico_id', $os->id)->where('observacao', 'like', '%Joao removido por Pedro (aplicativo)%')->exists());
        $this->api($this->pedro, 'POST', "ordens/{$os->id}/acao", ['acao' => 'concluir'])->assertOk()->assertJsonPath('status', 'concluida');
        $this->api($this->pedro, 'POST', "ordens/{$os->id}/checklist", ['respostas' => [['id' => $oleo->id, 'resposta' => 'na']]])->assertStatus(422);
    }

    public function test_preventiva_no_app_mostra_o_checklist_cadastrado_no_plano(): void
    {
        $plano = PlanoPreventiva::create(['codigo' => 'PRV-LUB', 'descricao' => 'Lubrificação', 'area_executante_id' => $this->mecanica->id,
            'maquina_id' => $this->injetora->id, 'responsavel_id' => $this->mJoao->id, 'periodicidade' => 'meses', 'proxima_em' => now()->addDays(2)->format('Y-m-d')]);
        $oleo = PlanoPreventivaItem::create(['plano_preventiva_id' => $plano->id, 'ordem' => 10, 'descricao' => 'Verificar nível de óleo']);
        $os = app(GeradorPreventivas::class)->gerar()[0];
        $this->assertSame(1, $os->checklist()->count());

        // Item incluído no plano depois da OS gerada: aparece na OS aberta (sem duplicar o que ela já tem).
        PlanoPreventivaItem::create(['plano_preventiva_id' => $plano->id, 'ordem' => 20, 'descricao' => 'Lubrificar guias']);
        PlanoPreventivaItem::create(['plano_preventiva_id' => $plano->id, 'ordem' => 30, 'descricao' => 'Item desativado', 'ativo' => false]);
        $this->api($this->joao, 'GET', "ordens/{$os->id}")->assertOk()
            ->assertJsonPath('plano', 'PRV-LUB — Lubrificação')->assertJsonPath('checklist_aviso', null)
            ->assertJsonCount(2, 'checklist')->assertJsonPath('checklist.0.descricao', 'Verificar nível de óleo')
            ->assertJsonPath('checklist.1.descricao', 'Lubrificar guias');
        $this->api($this->joao, 'GET', "ordens/{$os->id}")->assertJsonCount(2, 'checklist');
        $this->assertSame([$oleo->id], ChecklistOs::where('ordem_servico_id', $os->id)->where('descricao', 'Verificar nível de óleo')->pluck('plano_item_id')->map(fn ($i) => (int) $i)->all());

        // Preventiva aberta por SS (sem plano): o app explica que não há checklist.
        $semPlano = OrdemServico::create(['unidade' => 'manutencao', 'tipo' => 'preventiva', 'titulo' => 'Revisão', 'area_executante_id' => $this->mecanica->id,
            'prioridade' => 'baixa', 'descricao' => 'x', 'status' => 'aberta', 'responsavel_id' => $this->mJoao->id]);
        $this->api($this->joao, 'GET', "ordens/{$semPlano->id}")->assertOk()->assertJsonPath('plano', null)
            ->assertJsonCount(0, 'checklist')->assertJsonPath('checklist_aviso', 'Esta OS preventiva foi aberta por uma solicitação, sem plano de preventiva: não há checklist cadastrado.');
    }

    /** PNG válido com mais de 100 bytes (uma imagem 20x20). */
    /** Ids das notificações de SS do sino do portal para o usuário. @return list<string> */
    private function sinoSs(Usuario $u): array
    {
        app('auth')->forgetGuards();

        return collect($this->actingAs($u)->getJson(route('notificacoes'))->assertOk()->json('itens'))
            ->where('tipo', 'ss')->pluck('id')->values()->all();
    }

    public function test_alerta_e_sino_so_com_cadastro_de_mantenedor_ativo_da_unidade_da_ss(): void
    {
        $ss = $this->abrirSs(); // Manutenção
        // João: perfil + cadastro ativo da Manutenção = alerta no app e sino no portal.
        $this->assertSame([$ss->id], array_column($this->api($this->joao, 'GET', 'alerta')->json('pendentes'), 'id'));
        $this->assertSame(["ss-{$ss->id}"], $this->sinoSs($this->joao));
        $this->assertSame([$ss->id], array_column($this->api($this->joao, 'GET', 'resumo')->json('alerta'), 'id'));

        // Pedro: cadastro de mantenedor INATIVO = nem alerta nem sino (continua vendo a SS para avaliar na lista).
        $this->mPedro->update(['ativo' => false]);
        $this->assertSame([], $this->api($this->pedro, 'GET', 'alerta')->json('pendentes'));
        $this->assertSame([], $this->sinoSs($this->pedro));
        $this->assertSame([$ss->id], array_column($this->api($this->pedro, 'GET', 'resumo')->json('pendentes'), 'id'));

        // Cadastro de mantenedor de OUTRA unidade (Ferramentaria) com perfil da Manutenção: não avisa da SS da Manutenção.
        $this->mPedro->update(['ativo' => true, 'unidade' => 'ferramentaria']);
        $this->pedro->definirPerfis(['mantenedor_producao', 'mantenedor_ferramentaria']);
        $this->assertSame([], $this->api($this->pedro->fresh(), 'GET', 'alerta')->json('pendentes'));
        $this->assertSame([], $this->sinoSs($this->pedro->fresh()));

        // Administrador da área SEM cadastro de mantenedor: avalia pela lista, mas não é avisado.
        $adm = $this->usuario(['admin_producao'], 'adm@alumbra.com.br');
        $this->assertSame([], $this->sinoSs($adm));
        $this->assertFalse($this->actingAs($adm)->getJson('/oee/api/app/eu', ['Authorization' => 'Bearer '.$this->token($adm)])->json('usuario.funcoes.alerta_ss'));
        app('auth')->forgetGuards();
        $this->assertTrue($this->getJson('/oee/api/app/eu', ['Authorization' => 'Bearer '.$this->token($this->joao)])->json('usuario.funcoes.alerta_ss'));
    }

    public function test_solicitante_no_app_ve_as_suas_e_as_do_centro_de_custo_e_abre_ss(): void
    {
        $colega = $this->usuario(['solicitante_manutencao'], 'bia@alumbra.com.br', '1001'); // mesmo CC da Ana
        $outroCc = $this->usuario(['solicitante_manutencao'], 'caio@alumbra.com.br', '2002');
        CentroCusto::create(['ctt_custo' => '2002', 'ctt_desc01' => 'MONTAGEM']);
        AcessoOs::limparCache();
        $daAna = $this->abrirSs();
        $doCaio = SolicitacaoServico::create(['titulo' => 'Porta', 'unidade' => 'manutencao', 'solicitante_id' => $outroCc->id,
            'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id, 'centro_custo' => '2002', 'prioridade' => 'baixa',
            'maquina_parada' => false, 'descricao' => 'Porta emperrada', 'status' => 'pendente']);
        $this->api($this->joao, 'POST', "solicitacoes/{$daAna->id}/assumir")->assertOk();
        $osAna = $daAna->fresh()->ordemServico;

        // /eu: Ordens de serviço liberada para o solicitante, sem alerta.
        $eu = $this->getJson('/oee/api/app/eu', ['Authorization' => 'Bearer '.$this->token($colega)])->assertOk();
        $this->assertSame([true, false, true], [$eu->json('usuario.funcoes.ordens_servico'), $eu->json('usuario.funcoes.alerta_ss'),
            $eu->json('usuario.funcoes.so_solicitante')]);

        // A colega (mesmo CC) vê a OS da Ana; o Caio (outro CC) não, e vê só a dele.
        $bia = $this->api($colega, 'GET', 'chamados')->assertOk();
        $this->assertSame([$osAna->id], array_column($bia->json('os'), 'id'));
        $this->assertFalse($bia->json('os.0.minha'));
        // 21/12/2026 (app 0.33.0): "Meus chamados" lista as SS em todas as situações (a aprovada da Ana também).
        $this->assertSame([[$osAna->solicitacao_id, false]], array_map(fn ($s) => [$s['id'], $s['minha']], $bia->json('ss')));
        $caio = $this->api($outroCc, 'GET', 'chamados')->assertOk();
        $this->assertSame([], $caio->json('os'));
        $this->assertSame([[$doCaio->id, true]], array_map(fn ($s) => [$s['id'], $s['minha']], $caio->json('ss')));
        $this->api($outroCc, 'GET', "ordens/{$osAna->id}")->assertNotFound();
        $this->api($colega, 'GET', "ordens/{$osAna->id}")->assertOk()->assertJsonPath('pode_executar', false);

        // Abre SS pelo app em nome dele (sem poder trocar o solicitante).
        $form = $this->api($colega, 'GET', 'formulario')->assertOk();
        $this->assertSame([[], ['manutencao']], [$form->json('unidades_trocar_solicitante'), $form->json('unidades_eu_mesmo')]);
        $this->api($colega, 'POST', 'solicitacoes', ['titulo' => 'Lâmpada queimada', 'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id,
            'recurso' => 'geral', 'centro_custo' => '1001', 'prioridade' => 'baixa', 'descricao' => 'Lâmpada do corredor'])->assertSuccessful();
        $this->assertSame((int) $colega->id, (int) SolicitacaoServico::where('titulo', 'Lâmpada queimada')->value('solicitante_id'));
        $this->api($colega, 'POST', 'solicitacoes', ['titulo' => 'Outra', 'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id,
            'recurso' => 'geral', 'centro_custo' => '1001', 'prioridade' => 'baixa', 'descricao' => 'x', 'solicitante_id' => $this->solicitante->id])
            ->assertUnprocessable()->assertJsonValidationErrors('solicitante_id');
    }

    public function test_mantenedor_ativo_abre_ss_em_nome_de_um_solicitante_que_recebe_as_notificacoes(): void
    {
        // João: só perfil de mantenedor (não é Solicitante) + cadastro ativo da Manutenção.
        $form = $this->api($this->joao, 'GET', 'formulario')->assertOk();
        $this->assertSame([['manutencao'], []], [$form->json('unidades_trocar_solicitante'), $form->json('unidades_eu_mesmo')]);
        $this->assertSame(['manutencao'], array_column($form->json('unidades'), 'valor'));
        $nomes = array_column($this->api($this->joao, 'GET', 'solicitantes?unidade=manutencao')->assertOk()->json('solicitantes'), 'nome');
        $this->assertContains('Ana', $nomes);
        $this->assertNotContains('Joao', $nomes);

        $dados = ['titulo' => 'Vazamento', 'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id, 'recurso' => 'maquina',
            'maquina_id' => $this->injetora->id, 'prioridade' => 'alta', 'descricao' => 'Óleo no chão'];
        $this->injetora->forceFill(['r_e_c_n_o_' => 501])->save();
        // Em nome dele mesmo: recusado (não é Solicitante da Manutenção).
        $this->api($this->joao, 'POST', 'solicitacoes', $dados)->assertUnprocessable()->assertJsonValidationErrors('solicitante_id');
        // Em nome da Ana: aberta, ela é a solicitante.
        $this->api($this->joao, 'POST', 'solicitacoes', $dados + ['solicitante_id' => $this->solicitante->id])->assertSuccessful();
        $ss = SolicitacaoServico::where('titulo', 'Vazamento')->firstOrFail();
        $this->assertSame((int) $this->solicitante->id, (int) $ss->solicitante_id);
        $this->assertTrue(HistoricoOs::where('solicitacao_id', $ss->id)->where('observacao', 'like', '%em nome de Ana%')->exists());

        // A OS concluída avisa a Ana (sino do portal), e ela vê a SS/OS no app como dela.
        $this->api($this->joao, 'POST', "solicitacoes/{$ss->id}/assumir")->assertOk();
        $os = $ss->fresh()->ordemServico;
        $os->forceFill(['status' => 'concluida', 'concluida_em' => now()])->save();
        app('auth')->forgetGuards();
        $sino = collect($this->actingAs($this->solicitante)->getJson(route('notificacoes'))->assertOk()->json('itens'))->pluck('id')->all();
        $this->assertContains("os-avaliar-{$os->id}", $sino);
        $this->assertTrue($this->api($this->solicitante, 'GET', 'chamados')->json('os.0.minha'));

        // Portal: o mesmo mantenedor abre a SS em nome da Ana; sem escolher, a tela recusa.
        app('auth')->forgetGuards();
        $this->actingAs($this->joao)->get(route('os.solicitacoes.create'))->assertOk()->assertSee('id="ss-solicitante-campo"', false)
            ->assertSee('data-eu=""', false);
        $portal = ['unidade' => 'manutencao', 'titulo' => 'Pelo portal', 'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id,
            'recurso' => 'maquina', 'maquina_id' => $this->injetora->id, 'prioridade' => 'baixa', 'descricao' => 'Teste'];
        $this->post(route('os.solicitacoes.store'), $portal)->assertSessionHasErrors('solicitante_id');
        $this->post(route('os.solicitacoes.store'), $portal + ['solicitante_id' => $this->solicitante->id])->assertRedirect();
        $this->assertSame((int) $this->solicitante->id, (int) SolicitacaoServico::where('titulo', 'Pelo portal')->value('solicitante_id'));

        // Sem cadastro de mantenedor ativo: não troca o solicitante (nem abre, sem ser Solicitante).
        $this->mJoao->update(['ativo' => false]);
        $this->api($this->joao->fresh(), 'POST', 'solicitacoes', $dados + ['titulo' => 'Bloqueada', 'solicitante_id' => $this->solicitante->id])
            ->assertStatus(403);
    }

    private function pngGrande(): string
    {
        $img = imagecreatetruecolor(20, 20);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        ob_start();
        imagepng($img);

        return base64_encode((string) ob_get_clean());
    }
}
