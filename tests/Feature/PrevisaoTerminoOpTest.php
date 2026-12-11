<?php

namespace Tests\Feature;

use App\Models\Linha;
use App\Models\Maquina;
use App\Models\OrdemProducao;
use App\Models\Planta;
use App\Models\Usuario;
use App\Services\HorarioApontamento;
use App\Services\MetaProducao;
use App\Services\PrevisaoTerminoOp;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CalendarioDeTeste;
use Tests\Concerns\IotDeTeste;
use Tests\TestCase;

/** Previsão de término da OP: falta produzir ÷ meta, encaixado nos turnos e dias de trabalho da máquina. */
class PrevisaoTerminoOpTest extends TestCase
{
    use CalendarioDeTeste;
    use IotDeTeste;
    use RefreshDatabase;

    /** @var array<int, ?float> meta (pç/min) por OP */
    private array $metas = [];

    private Linha $linha;

    protected function setUp(): void
    {
        parent::setUp();
        // Meta fixa por OP (a conta da meta pela estrutura tem testes próprios).
        $metas = &$this->metas;
        $this->app->instance(MetaProducao::class, new class($metas) extends MetaProducao
        {
            public function __construct(private array &$m) {}

            public function porMinuto($op, $em = null): ?float
            {
                return $op ? ($this->m[(int) $op->id] ?? null) : null;
            }
        });
        $planta = Planta::create(['codigo' => 'P', 'nome' => 'Planta']);
        $this->linha = Linha::create(['planta_id' => $planta->id, 'codigo' => 'L', 'nome' => 'Linha']);
    }

    /** Hora local de Brasília → instante (UTC). */
    private function local(string $quando): CarbonImmutable
    {
        return CarbonImmutable::parse($quando, HorarioApontamento::fuso())->utc();
    }

    private function op(float $qtd, float $quje = 0, float $real = 0, ?float $meta = 10, string $status = 'andamento'): OrdemProducao
    {
        static $n = 0;
        $n++;
        $op = OrdemProducao::create(['numero' => sprintf('%06d01001', $n), 'c2_num' => sprintf('%06d', $n), 'c2_item' => '01', 'c2_sequen' => '001',
            'c2_produto' => 'PA1', 'c2_quant' => $qtd, 'c2_quje' => $quje, 'quantidade_real' => $real, 'status' => $status]);
        $this->metas[(int) $op->id] = $meta;

        return $op;
    }

    /** Máquina ativa com a OP, segunda a sexta 06:00–22:00 (calendário de teste, sem feriados). */
    private function maquina(string $codigo, ?OrdemProducao $op): Maquina
    {
        return Maquina::create(['codigo' => $codigo, 'nome' => $codigo, 'linha_id' => $this->linha->id, 'ativo' => true,
            'ordem_producao_id' => $op?->id] + $this->jornadaGravada());
    }

    private function previsao(OrdemProducao $op, string $agora): array
    {
        return app(PrevisaoTerminoOp::class)->daOp($op->fresh(), $this->local($agora));
    }

    public function test_encaixa_nos_turnos_e_desconta_o_maior_produzido(): void
    {
        // 10.000 da OP − 1.200 (Contagem IoT, maior que o C2_QUJE de 1.000) = 8.800 pç; a 10 pç/min = 880 min.
        $op = $this->op(10000, 1000, 1200);
        $this->maquina('INJ-01', $op);
        // Quarta 02/12 10:00: até 22:00 são 720 min; faltam 160 → quinta 06:00 + 2 h 40 = 08:40.
        $p = $this->previsao($op, '2026-12-02 10:00');
        $this->assertSame('prevista', $p['situacao']);
        $this->assertSame([8800.0, 1200.0], [$p['saldo'], $p['produzido']]);
        $this->assertSame('2026-12-03 08:40', $p['termina_em']->setTimezone(HorarioApontamento::fuso())->format('Y-m-d H:i'));
        $this->assertSame('~22 h 40 min', $p['texto']);
        $this->assertEqualsWithDelta(880, $p['minutos_producao'], 0.01);
        $this->assertStringContainsString('qui 03/12 às 08:40', $p['detalhe']);
        $this->assertStringContainsString('na INJ-01', $p['detalhe']);
    }

    public function test_fim_de_semana_e_noite_ficam_fora(): void
    {
        $op = $this->op(3000); // 300 min a 10 pç/min
        $this->maquina('INJ-01', $op);
        // Sexta 04/12 20:00: 120 min até 22:00; sábado e domingo sem jornada; segunda 06:00 + 180 min = 09:00.
        $p = $this->previsao($op, '2026-12-04 20:00');
        $this->assertSame('2026-12-07 09:00', $p['termina_em']->setTimezone(HorarioApontamento::fuso())->format('Y-m-d H:i'));
        $this->assertSame('~2 dias e 13 h', $p['texto']);
        // Fora do turno (madrugada de quarta): começa às 06:00.
        $p = $this->previsao($op, '2026-12-02 03:00');
        $this->assertSame('2026-12-02 11:00', $p['termina_em']->setTimezone(HorarioApontamento::fuso())->format('Y-m-d H:i'));
    }

    public function test_duas_maquinas_somam_o_ritmo(): void
    {
        $op = $this->op(1200); // 120 min numa máquina, 60 min em duas
        $this->maquina('INJ-01', $op);
        $this->maquina('INJ-02', $op);
        $p = $this->previsao($op, '2026-12-02 10:00');
        $this->assertSame('2026-12-02 11:00', $p['termina_em']->setTimezone(HorarioApontamento::fuso())->format('Y-m-d H:i'));
        $this->assertSame(['INJ-01', 'INJ-02'], $p['maquinas']);
        $this->assertStringContainsString('em 2 máquinas', $p['detalhe']);
    }

    public function test_casos_sem_previsao(): void
    {
        // Sem máquina com a OP: indeterminado.
        $semMaquina = $this->op(1000);
        $this->maquina('INJ-09', null);
        $p = $this->previsao($semMaquina, '2026-12-02 10:00');
        $this->assertSame(['indeterminada', 'Indeterminado'], [$p['situacao'], $p['texto']]);
        $this->assertStringContainsString('não está vinculada a nenhuma máquina', $p['detalhe']);
        // Máquina INATIVA com a OP não conta.
        $inativa = $this->op(1000);
        $this->maquina('INJ-10', $inativa)->forceFill(['ativo' => false])->save();
        $this->assertSame('indeterminada', $this->previsao($inativa, '2026-12-02 10:00')['situacao']);
        // Sem meta de pç/min.
        $semMeta = $this->op(1000, meta: null);
        $this->maquina('INJ-02', $semMeta);
        $this->assertStringContainsString('não tem meta', $this->previsao($semMeta, '2026-12-02 10:00')['detalhe']);
        // Já produziu tudo.
        $pronta = $this->op(500, 500);
        $this->maquina('INJ-03', $pronta);
        $this->assertSame(['concluida', 'Quantidade atingida'], [$this->previsao($pronta, '2026-12-02 10:00')['situacao'], $this->previsao($pronta, '2026-12-02 10:00')['texto']]);
        // Encerrada no Protheus.
        $fechada = $this->op(500, 100, status: 'fechada');
        $this->assertSame('fechada', $this->previsao($fechada, '2026-12-02 10:00')['situacao']);
        // Máquina sem jornada: não há turno para encaixar.
        $semTurno = $this->op(500);
        Maquina::create(['codigo' => 'INJ-04', 'nome' => 'Sem jornada', 'linha_id' => $this->linha->id, 'ativo' => true,
            'ordem_producao_id' => $semTurno->id, 'dias_semana' => null, 'jornada_inicio' => null, 'jornada_fim' => null]);
        $this->assertStringContainsString('Sem turnos', $this->previsao($semTurno, '2026-12-02 10:00')['detalhe']);
    }

    public function test_aparece_na_op_na_lista_e_nos_paineis_das_maquinas(): void
    {
        $op = $this->op(100000); // longa: com certeza há turno à frente, qualquer que seja o dia do teste
        $maquina = $this->maquina('INJ-01', $op);
        $maquina->forceFill($this->iotGravado())->save();
        $semMaquina = $this->op(500);
        $adm = Usuario::create(['entra_oid' => 'adm-prev', 'nome' => 'Adm', 'email' => 'adm-prev@alumbra.com.br', 'perfil' => 'admin']);
        $this->actingAs($adm);

        // Tela da OP: cartão "Previsão de término"; OP sem máquina: indeterminado com o motivo.
        $this->get(route('ordens-producao.show', $op))->assertOk()->assertSee('Previsão de término')->assertSee('INJ-01');
        $this->get(route('ordens-producao.show', $semMaquina))->assertOk()->assertSee('Previsão de término')
            ->assertSee('Indeterminado')->assertSee('não está vinculada a nenhuma máquina');
        // Lista de OPs: coluna "Término estimado".
        $this->get(route('ordens-producao.index'))->assertOk()->assertSee('Término estimado')
            ->assertSee('Termina em', false)->assertSee('Prazo para terminar', false);
        // Painéis com a OP da máquina: Timeline, Produção por hora e Dashboard por máquina.
        $this->get('/oee/dashboards/timeline?parcial=1')->assertOk()->assertSee('class="prev-op prev-prevista"', false);
        $this->get(route('producao-hora'))->assertOk()->assertSee('class="prev-op prev-prevista"', false);
        $this->get(route('dashboard.maquinas'))->assertOk()->assertSee('class="prev-op prev-prevista"', false);
        $this->get(route('dashboard.maquina', $maquina))->assertOk()->assertSee('class="prev-op prev-prevista"', false);
    }

    public function test_formato_para_o_aplicativo(): void
    {
        $op = $this->op(10000, 1000, 1200);
        $this->maquina('INJ-01', $op);
        $semMaquina = $this->op(500);
        $servico = app(PrevisaoTerminoOp::class);
        $api = $servico->paraApi($op->fresh());
        $this->assertSame('prevista', $api['situacao']);
        $this->assertStringStartsWith('Termina em ~', $api['texto']);
        $this->assertNotNull($api['quando']);
        $this->assertNotNull($api['termina_em']);
        $this->assertSame(8800.0, $api['saldo']);
        $this->assertSame(['indeterminada', 'Prazo para terminar: indeterminado', null],
            [$servico->paraApi($semMaquina->fresh())['situacao'], $servico->paraApi($semMaquina->fresh())['texto'], $servico->paraApi($semMaquina->fresh())['duracao']]);
        // A mesma OP na mesma requisição é calculada uma vez (memória): o resultado não muda.
        $this->assertSame($api, $servico->paraApi($op->fresh()));
    }

    public function test_formato_da_duracao(): void
    {
        $this->assertSame(['1 min', '45 min', '1 h', '5 h 20 min', '1 dia', '1 dia e 3 h', '2 dias e 13 h', '3 dias'],
            array_map([PrevisaoTerminoOp::class, 'duracao'], [0.2, 45, 60, 320, 1440, 1440 + 180, 2 * 1440 + 13 * 60, 3 * 1440 + 10]));
    }
}
