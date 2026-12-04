<?php

namespace Tests\Feature;

use App\Models\ApontamentoEstado;
use App\Models\Legenda;
use App\Models\Linha;
use App\Models\Maquina;
use App\Models\MetaHora;
use App\Models\OrdemProducao;
use App\Models\Planta;
use App\Models\Usuario;
use App\Services\MetaProducao;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CalendarioDeTeste;
use Tests\Concerns\IotDeTeste;
use Tests\TestCase;

/**
 * Apontamento real (04/12/2026): filtros (máquina com busca, dia, OP, legenda), ordenação pelos títulos e divisão de um
 * apontamento PRODUZINDO em duas OPs ao encurtar o horário final.
 */
class ApontamentoRealFiltrosDivisaoTest extends TestCase
{
    use CalendarioDeTeste;
    use IotDeTeste;
    use RefreshDatabase;

    private Maquina $injetora;

    private Maquina $prensa;

    private Legenda $produzindo;

    private Legenda $parada;

    private OrdemProducao $op1;

    private OrdemProducao $op2;

    private Usuario $adm;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-02 15:00', config('oee.fuso_exibicao'))->utc()); // quarta
        $this->app->instance(MetaProducao::class, new class extends MetaProducao
        {
            public function __construct() {}

            public function porMinuto($op, $em = null): ?float
            {
                return $op ? 10.0 : null;
            }
        });
        $planta = Planta::create(['codigo' => 'P', 'nome' => 'Planta']);
        $linha = Linha::create(['planta_id' => $planta->id, 'codigo' => 'L', 'nome' => 'Linha']);
        $this->injetora = Maquina::create(['codigo' => 'INJ-01', 'nome' => 'Injetora 01', 'linha_id' => $linha->id, 'ativo' => true] + $this->jornadaGravada() + $this->iotGravado());
        $this->prensa = Maquina::create(['codigo' => 'PRE-01', 'nome' => 'Prensa 01', 'linha_id' => $linha->id, 'ativo' => true] + $this->jornadaGravada() + $this->iotGravado());
        $this->produzindo = Legenda::create(['codigo' => '2', 'descricao' => 'Produção Normal', 'tipo' => 'produzindo', 'cor' => '#2e7d32']);
        $this->parada = Legenda::create(['codigo' => '31', 'descricao' => 'Manutenção corretiva', 'tipo' => 'parada', 'cor' => '#c62828']);
        Legenda::create(['codigo' => '98', 'descricao' => 'Parada sem motivo', 'tipo' => 'parada', 'cor' => '#ff0000']);
        $op = fn ($n) => OrdemProducao::create(['numero' => "0000{$n}01001", 'c2_num' => "0000{$n}", 'c2_item' => '01', 'c2_sequen' => '001',
            'c2_produto' => "PA-{$n}", 'c2_datrf' => '', 'status' => 'andamento', 'd_e_l_e_t_' => ' ', 'c2_quant' => 10000]);
        $this->op1 = $op(11);
        $this->op2 = $op(22);
        $this->adm = Usuario::create(['entra_oid' => 'adm', 'nome' => 'Admin', 'email' => 'adm@empresa.com', 'perfil' => 'admin']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function apontamento(Maquina $m, Legenda $l, string $ini, ?string $fim, ?OrdemProducao $op = null, ?int $ciclos = null): ApontamentoEstado
    {
        $fuso = config('oee.fuso_exibicao');
        $id = DB::table('apontamentos_estado')->insertGetId(['maquina_id' => $m->id, 'legenda_id' => $l->id, 'ordem_producao_id' => $op?->id,
            'inicio' => Carbon::parse($ini, $fuso)->utc(), 'fim' => $fim ? Carbon::parse($fim, $fuso)->utc() : null,
            'ciclos' => $ciclos, 'cavidades' => $ciclos ? 1 : null, 'pecas' => $ciclos, 'ciclo_medio' => $ciclos ? 6 : null,
            'criado_em' => now(), 'atualizado_em' => now()]);

        return ApontamentoEstado::findOrFail($id);
    }

    public function test_filtros_e_ordenacao_da_lista(): void
    {
        $this->apontamento($this->injetora, $this->produzindo, '2026-12-02 08:00:00', '2026-12-02 08:59:59', $this->op1);
        $this->apontamento($this->prensa, $this->parada, '2026-12-01 10:00:00', '2026-12-01 10:29:59', $this->op2);
        $this->apontamento($this->prensa, $this->produzindo, '2026-11-20 07:00:00', '2026-11-20 07:09:59');
        $this->actingAs($this->adm);
        $lista = fn (array $q) => $this->get(route('apontamentos.index', $q))->assertOk();

        // Máquina com busca, dia (rápidos e data), OP e legenda.
        $lista([])->assertSee('data-busca="Buscar máquina', false)->assertSee('Últimos 7 dias')->assertSee('Escolher a data…');
        $lista(['periodo' => 'hoje'])->assertSee('00001101001')->assertDontSee('00002201001');
        $lista(['periodo' => 'ontem'])->assertSee('00002201001')->assertDontSee('00001101001');
        $lista(['periodo' => '7'])->assertSee('00001101001')->assertSee('00002201001')->assertDontSee('20/11/2026');
        $lista(['periodo' => 'data', 'data' => '2026-11-20'])->assertSee('20/11/2026')->assertDontSee('00001101001');
        $lista(['data' => '2026-11-20'])->assertSee('20/11/2026'); // links antigos (só a data)
        $lista(['op' => '00002201001'])->assertSee('Manutenção corretiva')->assertDontSee('00001101001');
        $lista(['legenda_id' => $this->parada->id])->assertSee('00002201001')->assertDontSee('00001101001');
        $lista(['maquina_id' => $this->injetora->id])->assertSee('00001101001')->assertDontSee('00002201001');

        // Ordenar pelos títulos: crescente e decrescente (a seta mostra a coluna ativa).
        $lista(['ordenar' => 'maquina', 'direcao' => 'asc'])->assertSeeInOrder(['Injetora 01', 'Prensa 01', 'Prensa 01'])
            ->assertSee('aria-sort="ascending"', false);
        $lista(['ordenar' => 'maquina', 'direcao' => 'desc'])->assertSeeInOrder(['Prensa 01', 'Prensa 01', 'Injetora 01']);
        $lista(['ordenar' => 'duracao', 'direcao' => 'asc'])->assertSeeInOrder(['20/11/2026', '01/12/2026', '02/12/2026']); // 10, 30, 60 min
        $lista(['ordenar' => 'inicio', 'direcao' => 'asc'])->assertSeeInOrder(['20/11/2026', '01/12/2026', '02/12/2026']);
        $lista(['ordenar' => 'qualquer'])->assertOk(); // coluna inválida = início
    }

    public function test_dividir_apontamento_produzindo_em_duas_ops(): void
    {
        // 08:00:00–09:59:59 produzindo a OP 1 com 1.200 ciclos (o operador esqueceu de trocar às 09:00).
        $a = $this->apontamento($this->injetora, $this->produzindo, '2026-12-02 08:00:00', '2026-12-02 09:59:59', $this->op1, 1200);
        $this->injetora->update(['ordem_producao_id' => $this->op1->id]);
        $this->actingAs($this->adm);
        $dados = ['maquina_id' => $this->injetora->id, 'legenda_id' => $this->produzindo->id, 'dia' => '2026-12-02',
            'hora_inicio' => '08:00:00', 'hora_fim' => '08:59:59', 'ordem_producao' => '00001101001'];

        // A tela tem o campo (escondido até encurtar) e o servidor exige a OP do restante.
        $this->get(route('apontamentos.edit', $a))->assertOk()->assertSee('data-divisao-op', false)->assertSee('name="op_restante"', false);
        $this->put(route('apontamentos.update', $a), $dados)->assertSessionHasErrors('op_restante');
        $this->assertSame(1, ApontamentoEstado::count());

        $this->put(route('apontamentos.update', $a), $dados + ['op_restante' => '00002201001'])->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'ficou com a OP 00002201001'));
        $partes = ApontamentoEstado::where('maquina_id', $this->injetora->id)->orderBy('inicio')->get();
        $this->assertCount(2, $partes);
        $fuso = config('oee.fuso_exibicao');
        [$p1, $p2] = [$partes[0], $partes[1]];
        $this->assertSame(['08:59:59', '09:00:00', '09:59:59'], [$p1->fim->setTimezone($fuso)->format('H:i:s'),
            $p2->inicio->setTimezone($fuso)->format('H:i:s'), $p2->fim->setTimezone($fuso)->format('H:i:s')]);
        $this->assertSame([(int) $this->op1->id, (int) $this->op2->id], [(int) $p1->ordem_producao_id, (int) $p2->ordem_producao_id]);
        $this->assertSame((int) $this->produzindo->id, (int) $p2->legenda_id);
        $this->assertStringStartsWith('Troca de OP', $p2->observacao); // ponto de corte para o integrador
        // Ciclos repartidos pelo tempo (1 h cada) e a Contagem IoT das duas OPs.
        $this->assertSame([600, 600, 600, 600], [$p1->ciclos, $p2->ciclos, $p1->pecas, $p2->pecas]);
        $this->assertEquals([600, 600], [$this->op1->fresh()->quantidade_real, $this->op2->fresh()->quantidade_real]);
        // Metas por hora refeitas: 08h = OP 1, 09h = OP 2.
        $hora = fn ($h) => MetaHora::where('maquina_id', $this->injetora->id)->where('hora_inicio', Carbon::parse("2026-12-02 {$h}", $fuso)->utc())
            ->where('segundos', '>', 0)->pluck('ordem_producao_id')->map(fn ($i) => (int) $i)->all(); // OP com tempo na hora
        $this->assertSame([(int) $this->op1->id], $hora('08:00'));
        $this->assertSame([(int) $this->op2->id], $hora('09:00'));
    }

    public function test_parada_encurtada_nao_divide(): void
    {
        $a = $this->apontamento($this->injetora, $this->parada, '2026-12-02 08:00:00', '2026-12-02 09:59:59', $this->op1);
        $this->actingAs($this->adm);
        $this->put(route('apontamentos.update', $a), ['maquina_id' => $this->injetora->id, 'legenda_id' => $this->parada->id, 'dia' => '2026-12-02',
            'hora_inicio' => '08:00:00', 'hora_fim' => '08:59:59', 'ordem_producao' => '00001101001'])->assertSessionHasNoErrors();
        $this->assertSame(0, ApontamentoEstado::where('ordem_producao_id', $this->op2->id)->count());
        $this->assertFalse(ApontamentoEstado::where('observacao', 'like', 'Troca de OP%')->exists());
    }
}
