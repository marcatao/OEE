<?php

namespace App\Services\Manutencao;

use App\Models\Manutencao\OrdemServico;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Situação de uma OS de preventiva (regra ÚNICA do calendário da PAMP, do painel e da lista "OS de preventiva"):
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

    /**
     * Filtro "Situação" do painel (15/12/2026): vale para o painel e para as duas tabelas. "Em aberto" do painel = em
     * aberto + programadas (abertas que ainda não venceram).
     */
    public const FILTROS_PAINEL = ['abertas_atrasadas' => 'Em aberto + Atrasadas', 'em_aberto' => 'Em aberto', 'feita' => 'Concluídas', 'atrasada' => 'Atrasadas', 'todas' => 'Todas'];

    public const FILTRO_PADRAO = 'abertas_atrasadas';

    /** Dias à frente do card "Vencem nos próximos N dias". */
    public const DIAS_VENCENDO = 7;

    /** Meses do gráfico "Evolução das preventivas" (o atual e os anteriores). */
    public const MESES_EVOLUCAO = 6;

    /** Situações de `de()` que cada filtro aceita (o PAMP e o painel usam). @return list<string> */
    public static function situacoesDoFiltro(string $filtro): array
    {
        return match ($filtro) {
            'abertas_atrasadas' => ['aberta', 'programada', 'atrasada'],
            'em_aberto' => ['aberta', 'programada'],
            'todas' => ['aberta', 'programada', 'atrasada', 'feita'],
            default => [$filtro],
        };
    }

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
            'abertas_atrasadas' => $consulta->whereIn('ordens_servico.status', $abertos),
            'em_aberto' => $consulta->whereIn('ordens_servico.status', $abertos)
                ->where(fn ($q) => $q->whereNull('ordens_servico.prevista_para')->orWhere('ordens_servico.prevista_para', '>=', $hoje)),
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
     * Painel da tela de preventivas (15/12/2026): cards (em aberto = em aberto + programadas; atrasadas; concluídas no mês
     * atual pela data de conclusão; vencem nos próximos DIAS_VENCENDO dias = abertas com a data prevista de hoje até lá),
     * a atrasada mais antiga e a evolução dos últimos MESES_EVOLUCAO meses (OS previstas em cada mês, pela situação de hoje).
     *
     * @return array<string, mixed>
     */
    public static function painel(Builder $base, ?CarbonImmutable $hoje = null): array
    {
        $hoje ??= self::hoje();
        $fuso = config('oee.fuso_exibicao');
        $inicioMes = $hoje->startOfMonth();
        $maisAntiga = self::filtrar((clone $base), 'atrasada', $hoje)->min('ordens_servico.prevista_para');

        $primeiroMes = $inicioMes->subMonths(self::MESES_EVOLUCAO - 1);
        $previstas = (clone $base)->where('ordens_servico.status', '<>', 'cancelada')
            ->where('ordens_servico.prevista_para', '>=', $primeiroMes->format('Y-m-d'))
            ->where('ordens_servico.prevista_para', '<', $inicioMes->addMonth()->format('Y-m-d'))
            ->get(['ordens_servico.id', 'ordens_servico.status', 'ordens_servico.prevista_para']);
        $evolucao = [];
        for ($i = 0; $i < self::MESES_EVOLUCAO; $i++) {
            $evolucao[$primeiroMes->addMonths($i)->format('Y-m')] = ['mes' => $primeiroMes->addMonths($i), 'feita' => 0, 'em_aberto' => 0, 'atrasada' => 0];
        }
        foreach ($previstas as $os) {
            $chave = $os->prevista_para->format('Y-m');
            $sit = self::de($os, $hoje);
            if (isset($evolucao[$chave])) {
                $evolucao[$chave][in_array($sit, ['aberta', 'programada'], true) ? 'em_aberto' : $sit]++;
            }
        }

        return [
            'em_aberto' => self::filtrar((clone $base), 'em_aberto', $hoje)->count(),
            'atrasada' => self::filtrar((clone $base), 'atrasada', $hoje)->count(),
            'feita_mes' => (clone $base)->whereIn('ordens_servico.status', self::FEITAS)
                ->where('ordens_servico.concluida_em', '>=', CarbonImmutable::parse($inicioMes->format('Y-m-d'), $fuso)->utc())
                ->where('ordens_servico.concluida_em', '<', CarbonImmutable::parse($inicioMes->addMonth()->format('Y-m-d'), $fuso)->utc())->count(),
            'vencendo' => (clone $base)->whereIn('ordens_servico.status', OrdemServico::STATUS_ABERTOS)
                ->where('ordens_servico.prevista_para', '>=', $hoje->format('Y-m-d'))
                ->where('ordens_servico.prevista_para', '<', $hoje->addDays(self::DIAS_VENCENDO + 1)->format('Y-m-d'))->count(),
            'atrasada_desde' => $maisAntiga ? CarbonImmutable::parse(substr((string) $maisAntiga, 0, 10)) : null,
            'evolucao' => array_values($evolucao),
            'mes' => $inicioMes,
            'vencendo_ate' => $hoje->addDays(self::DIAS_VENCENDO),
        ];
    }

    /** @return array{0: string, 1: string} hoje e amanhã como 'Y-m-d' */
    private static function limites(?CarbonImmutable $hoje): array
    {
        $hoje ??= self::hoje();

        return [$hoje->format('Y-m-d'), $hoje->addDay()->format('Y-m-d')];
    }
}
