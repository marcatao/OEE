<?php

namespace Tests\Feature;

use App\Models\Grupo;
use App\Models\Legenda;
use App\Models\Linha;
use App\Models\Maquina;
use App\Models\OrdemProducao;
use App\Models\PerdaOp;
use App\Models\Planta;
use App\Models\Usuario;
use App\Services\DetalheCalculoMaquina;
use App\Services\MetaProducao;
use App\Services\PanoramaMaquinas;
use App\Services\Periodo;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CalendarioDeTeste;
use Tests\Concerns\IotDeTeste;
use Tests\TestCase;

/**
 * Dashboard por máquina com filtro retroativo (OPs do período) e "como chegamos neste número" (calculado só ao clicar):
 * os registros do detalhe somam exatamente os valores do cartão (PanoramaMaquinas).
 */
class DetalheCalculoMaquinaTest extends TestCase
{
    use CalendarioDeTeste;
    use IotDeTeste;
    use RefreshDatabase;

    private Maquina $maquina;

    private OrdemProducao $op1;

    private OrdemProducao $op2;

    private Legenda $parada;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-17 10:00', config('oee.fuso_exibicao'))->utc()); // terça; "ontem" = segunda 16/11
        $planta = Planta::create(['codigo' => 'P', 'nome' => 'Planta']);
        $linha = Linha::create(['planta_id' => $planta->id, 'codigo' => 'L', 'nome' => 'Linha 1']);
        $this->maquina = Maquina::create(['codigo' => 'INJ-01', 'nome' => 'Injetora 01', 'linha_id' => $linha->id, 'ativo' => true]
            + $this->jornadaGravada() + $this->iotGravado());
        $produzindo = Legenda::create(['codigo' => '1', 'descricao' => 'Produzindo', 'tipo' => 'produzindo', 'cor' => '#2e7d32']);
        $this->parada = Legenda::create(['codigo' => '31', 'descricao' => 'Manutenção corretiva', 'tipo' => 'parada', 'cor' => '#c62828']);
        $op = fn ($n) => OrdemProducao::create(['numero' => "0000{$n}01001", 'c2_num' => "0000{$n}", 'c2_item' => '01', 'c2_sequen' => '001',
            'c2_produto' => "PA-{$n}", 'c2_datrf' => '', 'status' => 'andamento', 'c2_quant' => 10000]);
        $this->op1 = $op(11);
        $this->op2 = $op(22);
        // Meta fixa: OP 1 = 50 pç/min; OP 2 sem meta (fica fora da performance).
        $metas = [(int) $this->op1->id => 50.0];
        $this->app->instance(MetaProducao::class, new class($metas) extends MetaProducao
        {
            public function __construct(private array $m) {}

            public function porMinuto($op, $em = null): ?float
            {
                return $op ? ($this->m[(int) $op->id] ?? null) : null;
            }
        });

        // Ontem: 08:00–08:59:59 produzindo a OP 1 (2.400 pç); 09:00–09:29:59 parada; 09:30–10:29:59 produzindo a OP 2 (1.500 pç).
        $fuso = config('oee.fuso_exibicao');
        foreach ([['08:00:00', '08:59:59', $produzindo, $this->op1, 600, 4], ['09:00:00', '09:29:59', $this->parada, $this->op1, null, null],
            ['09:30:00', '10:29:59', $produzindo, $this->op2, 1500, 1]] as [$ini, $fim, $leg, $o, $ciclos, $cav]) {
            DB::table('apontamentos_estado')->insert(['maquina_id' => $this->maquina->id, 'legenda_id' => $leg->id, 'ordem_producao_id' => $o->id,
                'inicio' => Carbon::parse("2026-11-16 {$ini}", $fuso)->utc(), 'fim' => Carbon::parse("2026-11-16 {$fim}", $fuso)->utc(),
                'ciclos' => $ciclos, 'cavidades' => $cav, 'pecas' => $ciclos ? $ciclos * $cav : null, 'observacao' => '[IoT] x',
                'criado_em' => now(), 'atualizado_em' => now()]);
        }
        // Hoje a máquina está com a OP 2.
        $this->maquina->update(['ordem_producao_id' => $this->op2->id, 'situacao' => 'produzindo']);
        PerdaOp::forceCreate(['ordem_producao_id' => $this->op1->id, 'maquina_id' => $this->maquina->id, 'dia' => '2026-11-16', 'quantidade' => 100, 'turno' => 1]);
        PerdaOp::forceCreate(['ordem_producao_id' => $this->op1->id, 'maquina_id' => $this->maquina->id, 'dia' => '2026-11-16', 'quantidade' => 900, 'excluido_em' => now()]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function usuario(array $permissoes, string $email = 'gerente@empresa.com'): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$email}", 'nome' => 'Gerente', 'email' => $email]);
        $u->definirPerfis(['operador']);
        $grupo = Grupo::create(['nome' => 'G '.$email, 'ativo' => true]);
        $grupo->definirPermissoes($permissoes);
        $grupo->usuarios()->attach($u->id);

        return $u->fresh();
    }

    public function test_edicao_do_apontamento_mostra_os_ciclos_registrados(): void
    {
        $this->actingAs($this->usuario(['apontamentos']));
        $comCiclos = DB::table('apontamentos_estado')->where('ciclos', 600)->value('id');
        $this->get(route('apontamentos.edit', (int) $comCiclos))->assertOk()
            ->assertSee('600 ciclos registrados')->assertSee('600 × 4 cavidades')->assertSee('2.400 peças');
        $semCiclos = DB::table('apontamentos_estado')->whereNull('ciclos')->value('id');
        $this->get(route('apontamentos.edit', (int) $semCiclos))->assertOk()->assertDontSee('data-ciclos-apontamento', false);
    }

    private function detalhe(string $item, array $extra = [])
    {
        return $this->get(route('dashboard.maquina.detalhe', ['maquina' => $this->maquina, 'item' => $item, 'periodo' => 'ontem'] + $extra));
    }

    public function test_filtro_retroativo_mostra_as_ops_do_periodo(): void
    {
        $this->actingAs($this->usuario(['dashboard_maquina']));
        // Ontem: as duas OPs (a atual marcada), no cartão da tela da máquina e na lista.
        $this->get(route('dashboard.maquina', ['maquina' => $this->maquina, 'periodo' => 'ontem']))->assertOk()
            ->assertSee('OPs em ontem')->assertSeeInOrder(['OP 00002201001', 'atual', 'OP 00001101001'])
            ->assertSee('data-detalhe-url', false);
        $this->get(route('dashboard.maquinas', ['periodo' => 'ontem']))->assertOk()
            ->assertSee('OP 00001101001')->assertSee('OP 00002201001');
        // Hoje: a OP atual, como antes (e a lista não ganha cliques: o cartão é um link).
        $this->get(route('dashboard.maquinas'))->assertOk()->assertDontSee('OPs em')->assertDontSee('data-detalhe-url', false);
    }

    public function test_detalhes_somam_o_mesmo_que_o_cartao(): void
    {
        $periodo = Periodo::de('ontem');
        $card = app(PanoramaMaquinas::class)->montar(Maquina::whereKey($this->maquina->id)->get(), $periodo->inicio, $periodo->fim)['maquinas'][$this->maquina->id];
        $t = app(DetalheCalculoMaquina::class)->linhas($this->maquina, $periodo)['totais'];
        // Os blocos vão até o último segundo gravado (08:59:59): 2 × 3.599 s produzindo e 1.799 s parada (a regra do cartão).
        $this->assertSame([7198, 1799], [$card['segundos']['produzindo'], $card['segundos']['parada']]);
        $this->assertSame([$card['segundos']['produzindo'], $card['segundos']['parada']], [$t['produzindo'], $t['parada']]);
        $this->assertSame([$card['pecas'], $card['pecasNaMeta'], $card['pecasTodas']], [(int) round($t['pecas']), (int) round($t['pecasNaMeta']), (int) round($t['pecasTodas'])]);
        $this->assertSame([2400, 3000, 3900], [$card['pecas'], $card['pecasNaMeta'], $card['pecasTodas']]);

        $this->actingAs($this->usuario(['dashboard_maquina']));
        $this->detalhe('produzindo')->assertOk()->assertSee('2 h 00 min')->assertSee('em 2 apontamentos')->assertDontSee('Manutenção corretiva');
        $this->detalhe('legenda', ['legenda' => $this->parada->id])->assertOk()->assertSee('Legenda 31')->assertSee('30 min');
        $this->detalhe('disponibilidade')->assertOk()->assertSee('80,0%');
        $this->detalhe('performance')->assertOk()->assertSee('2.400 ÷ 3.000')->assertSee('80,0%')
            ->assertSee('Fora da performance (OP sem meta)')->assertSee('50,00 × 60,00 min')->assertSee('59 min 59 s')->assertSee('2.400,0<small class="suave"> = 600 ciclos × 4 cav.', false);
        $this->detalhe('pecas')->assertOk()->assertSee('3.900 peças')->assertSee('600 × 4');
        // Qualidade: (3.900 − 100) ÷ 3.900; a perda excluída não conta.
        $this->detalhe('qualidade')->assertOk()->assertSee('97,4%')->assertSee('(3.900 − 100) ÷ 3.900')->assertDontSee('>900<', false);
        $this->detalhe('oee')->assertOk()->assertSee('62,4%'); // 0,8 × 0,8 × 0,974
    }

    public function test_performance_so_nos_trechos_produzindo(): void
    {
        // O IoT contou 300 peças durante a parada (OP 1, com meta): ficam FORA da performance (04/12/2026), mas contam
        // nas peças e na qualidade. A parada pesa só na disponibilidade.
        DB::table('apontamentos_estado')->where('legenda_id', $this->parada->id)->update(['ciclos' => 300, 'cavidades' => 1, 'pecas' => 300]);
        $periodo = Periodo::de('ontem');
        $card = app(PanoramaMaquinas::class)->montar(Maquina::whereKey($this->maquina->id)->get(), $periodo->inicio, $periodo->fim)['maquinas'][$this->maquina->id];
        $this->assertSame([2400, 3000, 4200], [$card['pecas'], $card['pecasNaMeta'], $card['pecasTodas']]);
        $this->assertEqualsWithDelta(0.8, $card['performance'], 0.0001); // 2.400 ÷ 3.000: as 300 da parada não entram
        $this->assertEqualsWithDelta((4200 - 100) / 4200, $card['qualidade'], 0.0001);
        $t = app(DetalheCalculoMaquina::class)->linhas($this->maquina, $periodo)['totais'];
        $this->assertSame([2400, 3000], [(int) round($t['pecas']), (int) round($t['pecasNaMeta'])]);

        $this->actingAs($this->usuario(['dashboard_maquina']));
        $this->detalhe('performance')->assertOk()->assertSee('2.400 ÷ 3.000')
            ->assertSee('Fora da performance (peças contadas fora de "Produzindo")', false)->assertSee('Manutenção corretiva');
    }

    public function test_hora_do_grafico_mostra_os_apontamentos_da_hora(): void
    {
        $hora = CarbonImmutable::parse('2026-11-16 08:00', config('oee.fuso_exibicao'))->utc()->toIso8601String();
        // Quem só tem a Produção por hora também abre o detalhe da hora.
        $this->actingAs($this->usuario(['producao_hora'], 'op@empresa.com'));
        $this->detalhe('hora', ['dia' => '2026-11-16', 'hora' => $hora])->assertOk()
            ->assertSee('das 08:00 às 09:00')->assertSee('2.400,0')->assertSee('600 ciclos × 4 cav.')->assertSee('OP 00001101001');

        // Sem as permissões (Solicitante: sem Dashboard por máquina nem Produção por hora): não abre.
        $sem = Usuario::create(['entra_oid' => 'oid-sol', 'nome' => 'Sol', 'email' => 'sol@empresa.com']);
        $sem->definirPerfis(['solicitante_manutencao']);
        $this->actingAs($sem->fresh());
        $this->assertContains($this->detalhe('produzindo')->status(), [403, 404]); // nem vê a máquina (unidade) nem tem a permissão
    }

    public function test_producao_por_hora_de_dia_passado_mostra_as_ops_do_turno_e_barras_clicaveis(): void
    {
        $this->actingAs($this->usuario(['producao_hora'], 'op@empresa.com'));
        $this->get(route('producao-hora', ['dia' => '2026-11-16']))->assertOk()
            ->assertSee('OPs do turno')->assertSee('class="ph-hora', false)->assertSee('ph-clicavel', false)->assertDontSee('pç/min agora');
    }
}
