<?php

namespace App\Services;

use App\Models\ApontamentoEstado;
use App\Models\Maquina;
use App\Models\OrdemProducao;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Divisão de um apontamento PRODUZINDO em duas OPs (pedido do usuário em 04/12/2026): o operador esqueceu de trocar a OP
 * na hora. Ao editar o apontamento e ENCURTAR o horário final (legenda do tipo produzindo), o restante do horário vira
 * um apontamento novo, colado no editado (1 s depois), com a mesma legenda e a OP informada.
 * - Os ciclos do IoT são repartidos pelo tempo de cada parte (as peças = ciclos × cavidades do molde da OP de cada uma);
 * - a parte nova tem observação "Troca de OP …" (ponto de corte para o integrador, como a troca de OP da Timeline);
 * - depois: Contagem IoT das duas OPs, status das OPs, OP atual da máquina e metas por hora do dia (MetaPorHora) refeitos.
 */
final class DivisaoApontamentoOp
{
    public function __construct(private PecasProduzidas $pecas) {}

    /**
     * Cria a segunda parte. $parte1 já foi gravada com o fim novo; $fimAntes = o fim que ela tinha (null = estava em
     * aberto, e a parte nova continua em aberto); $ciclosAntes = os ciclos do apontamento inteiro.
     */
    public function dividir(ApontamentoEstado $parte1, ?CarbonInterface $fimAntes, ?int $ciclosAntes, OrdemProducao $op, string $quem): ApontamentoEstado
    {
        $inicio2 = CarbonImmutable::parse($parte1->fim)->addSecond();
        $fimTotal = $fimAntes ? CarbonImmutable::parse($fimAntes)->getTimestamp() + 1 : max(CarbonImmutable::now()->getTimestamp(), $inicio2->getTimestamp() + 1);
        $s1 = max(1, CarbonImmutable::parse($parte1->fim)->getTimestamp() + 1 - CarbonImmutable::parse($parte1->inicio)->getTimestamp());
        $s2 = max(1, $fimTotal - $inicio2->getTimestamp());

        $parte2 = new ApontamentoEstado([
            'maquina_id' => $parte1->maquina_id,
            'legenda_id' => $parte1->legenda_id,
            'ordem_producao_id' => $op->id,
            'inicio' => $inicio2,
            'fim' => $fimAntes,
            'referencia' => $parte1->referencia,
            'observacao' => mb_substr('Troca de OP (divisão do apontamento no portal por '.$quem.'; OP anterior '
                .($parte1->ordemProducao?->numero ?? 'sem OP').')', 0, 500),
        ]);
        // Mesmos dados do IoT do trecho (o ciclo médio vale para as duas partes).
        $parte2->forceFill([
            'ciclo_medio' => $parte1->ciclo_medio,
            'ciclo_medio_ms' => $parte1->ciclo_medio_ms,
            'iot_dispositivo_id' => $parte1->iot_dispositivo_id,
            'iot_canal' => $parte1->iot_canal,
        ]);
        if ($ciclosAntes !== null) {
            $c1 = (int) round($ciclosAntes * $s1 / ($s1 + $s2));
            $parte1->forceFill(['ciclos' => $c1])->saveQuietly();
            $parte2->forceFill(['ciclos' => $ciclosAntes - $c1]);
        }
        $parte2->save();

        // Peças de cada parte (a nova com as cavidades do molde da OP dela) e a Contagem IoT das duas OPs.
        $this->pecas->aplicar($parte1);
        $this->pecas->aplicar($parte2);
        foreach (array_unique(array_filter([(int) $parte1->ordem_producao_id, (int) $op->id])) as $id) {
            $this->pecas->recalcularOp($id);
        }

        return $parte2;
    }

    /** Metas por hora do dia da divisão (MetaPorHora pela OP de cada momento, gravadas em metas_producao_horas). */
    public function recalcularMetas(int $maquinaId, CarbonInterface $quando): void
    {
        $maquina = Maquina::withoutGlobalScopes()->with('ordemProducao')->find($maquinaId);
        if ($maquina) {
            $dia = CarbonImmutable::parse($quando)->setTimezone(HorarioApontamento::fuso())->startOfDay();
            app(ProducaoPorHora::class)->montar(new Collection([$maquina]), $dia);
        }
    }
}
