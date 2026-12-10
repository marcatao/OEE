<?php

namespace App\Services\Manutencao;

use App\Models\Manutencao\OrdemServico;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Situação de uma OS de preventiva (regra ÚNICA do calendário da PAMP, dos contadores e da lista "OS de preventiva"):
 * - feita: concluída ou encerrada;
 * - atrasada: ainda aberta (qualquer status de fila) e a data prevista já passou;
 * - programada: gerada com antecedência e ainda não começou (status "aberta") com a data prevista depois de hoje;
 * - em aberto: as outras abertas (data de hoje ou já em execução / aguardando);
 * - cancelada: fica fora da lista e dos contadores.
 * "Hoje" é o dia no fuso local; prevista_para é uma data (sem hora).
 */
final class SituacaoPreventiva
{
    public const SITUACOES = ['atrasada' => 'Atrasada', 'aberta' => 'Em aberto', 'programada' => 'Programada', 'feita' => 'Feita'];

    public const FEITAS = ['concluida', 'encerrada'];

    public static function hoje(): CarbonImmutable
    {
        return CarbonImmutable::now(config('oee.fuso_exibicao'))->startOfDay();
    }

    /** Situação de uma OS já carregada. */
    public static function de(OrdemServico $os, ?CarbonImmutable $hoje = null): string
    {
        $hoje ??= self::hoje();
        if (in_array($os->status, self::FEITAS, true)) {
            return 'feita';
        }
        if ($os->status === 'cancelada') {
            return 'cancelada';
        }
        $prevista = $os->prevista_para ? CarbonImmutable::parse($os->prevista_para->format('Y-m-d'), config('oee.fuso_exibicao')) : null;
        if ($prevista && $prevista->lt($hoje)) {
            return 'atrasada';
        }
        if ($os->status === 'aberta' && $prevista && $prevista->gt($hoje)) {
            return 'programada';
        }

        return 'aberta';
    }

    /** Restringe a consulta de OS a uma situação (mesma regra de `de()`, em SQL: funciona no SQL Server e no SQLite). */
    public static function filtrar(Builder $consulta, string $situacao, ?CarbonImmutable $hoje = null): Builder
    {
        [$hoje, $amanha] = self::limites($hoje);
        $abertos = OrdemServico::STATUS_ABERTOS;

        return match ($situacao) {
            'feita' => $consulta->whereIn('ordens_servico.status', self::FEITAS),
            'atrasada' => $consulta->whereIn('ordens_servico.status', $abertos)->where('ordens_servico.prevista_para', '<', $hoje),
            'programada' => $consulta->where('ordens_servico.status', 'aberta')->where('ordens_servico.prevista_para', '>=', $amanha),
            'aberta' => $consulta->whereIn('ordens_servico.status', $abertos)
                ->where(fn ($q) => $q->whereNull('ordens_servico.prevista_para')->orWhere('ordens_servico.prevista_para', '>=', $hoje))
                ->where(fn ($q) => $q->where('ordens_servico.status', '<>', 'aberta')->orWhereNull('ordens_servico.prevista_para')
                    ->orWhere('ordens_servico.prevista_para', '<', $amanha)),
            default => $consulta->where('ordens_servico.status', '<>', 'cancelada'),
        };
    }

    /** Ordem da lista: atrasadas, em aberto, programadas e feitas; em cada grupo, a data prevista mais antiga primeiro. */
    public static function ordenar(Builder $consulta, ?CarbonImmutable $hoje = null): Builder
    {
        [$hoje, $amanha] = self::limites($hoje);
        $abertos = "'".implode("', '", OrdemServico::STATUS_ABERTOS)."'";

        return $consulta->orderByRaw("CASE
            WHEN ordens_servico.status IN ('concluida', 'encerrada') THEN 3
            WHEN ordens_servico.status IN ({$abertos}) AND ordens_servico.prevista_para < ? THEN 0
            WHEN ordens_servico.status = 'aberta' AND ordens_servico.prevista_para >= ? THEN 2
            ELSE 1 END", [$hoje, $amanha])
            ->orderBy('ordens_servico.prevista_para')->orderBy('ordens_servico.id');
    }

    /**
     * Quantidades para os contadores do topo: em aberto, atrasadas e programadas no mês atual.
     *
     * @return array{aberta: int, atrasada: int, programada_mes: int, mes_de: string, mes_ate: string}
     */
    public static function contadores(Builder $base, ?CarbonImmutable $hoje = null): array
    {
        $hoje ??= self::hoje();
        $de = $hoje->startOfMonth()->format('Y-m-d');
        $ate = $hoje->endOfMonth()->format('Y-m-d');

        return [
            'aberta' => self::filtrar((clone $base), 'aberta', $hoje)->count(),
            'atrasada' => self::filtrar((clone $base), 'atrasada', $hoje)->count(),
            'programada_mes' => self::filtrar((clone $base), 'programada', $hoje)
                ->whereBetween('ordens_servico.prevista_para', [$de, $hoje->endOfMonth()->format('Y-m-d 23:59:59')])->count(),
            'mes_de' => $de,
            'mes_ate' => $ate,
        ];
    }

    /** @return array{0: string, 1: string} hoje e amanhã como 'Y-m-d' */
    private static function limites(?CarbonImmutable $hoje): array
    {
        $hoje ??= self::hoje();

        return [$hoje->format('Y-m-d'), $hoje->addDay()->format('Y-m-d')];
    }
}
