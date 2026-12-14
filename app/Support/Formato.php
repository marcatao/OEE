<?php

namespace App\Support;

/**
 * Formatação dos números das telas (padrão brasileiro). "Sem dados" aparece como travessão, nunca 0%.
 */
final class Formato
{
    public static function pct(?float $valor, int $casas = 1): string
    {
        return $valor === null ? '—' : number_format($valor * 100, $casas, ',', '.').'%';
    }

    /** Valor de 0 a 100 para os medidores (CSS --pct). */
    public static function pct100(?float $valor): float
    {
        return $valor === null ? 0 : round(max(min($valor, 1), 0) * 100, 1);
    }

    /** Faixas do OEE: ≥ 85% classe mundial (bom), 60–85% típico (médio), < 60% baixo (ruim). */
    public static function nivel(?float $valor): string
    {
        return match (true) {
            $valor === null => 'nivel-sem',
            $valor >= 0.85 => 'nivel-bom',
            $valor >= 0.60 => 'nivel-medio',
            default => 'nivel-ruim',
        };
    }

    public static function inteiro(int|float $valor): string
    {
        return number_format($valor, 0, ',', '.');
    }

    /** 1234.5 → "R$ 1.234,50"; null → "—". */
    public static function moeda(?float $valor, int $casas = 2): string
    {
        return $valor === null ? '—' : 'R$ '.number_format($valor, $casas, ',', '.');
    }

    /**
     * Quantidade com as casas decimais do Protheus (os campos de quantidade dele têm até 6): até 6 casas, sem zeros
     * sobrando. 0.000604 → "0,000604"; 1234.5 → "1.234,5"; 2 → "2".
     */
    public static function quantidade(?float $valor): string
    {
        if ($valor === null) {
            return '—';
        }
        $texto = rtrim(rtrim(number_format($valor, 6, ',', '.'), '0'), ',');

        return $texto === '-0' ? '0' : $texto;
    }

    /** Divergência do custo com a meta: 0.123 → "+12,3%"; -0.05 → "−5,0%". */
    public static function divergencia(?float $valor): string
    {
        if ($valor === null) {
            return '—';
        }

        return ($valor > 0 ? '+' : ($valor < 0 ? '−' : '')).number_format(abs($valor) * 100, 1, ',', '.').'%';
    }

    /** Classe da divergência: acima da meta além da tolerância (ruim), abaixo (bom) ou dentro. */
    public static function nivelDivergencia(?float $valor): string
    {
        $tolerancia = (float) config('oee.custo_tolerancia', 0.05);

        return match (true) {
            $valor === null => 'div-sem',
            $valor > $tolerancia => 'div-acima',
            $valor < -$tolerancia => 'div-abaixo',
            default => 'div-dentro',
        };
    }

    /** 135.5 → "2 h 16 min"; 40 → "40 min". */
    public static function minutos(float $minutos): string
    {
        $total = (int) round($minutos);
        $h = intdiv($total, 60);
        $m = $total % 60;

        return $h > 0 ? "{$h} h ".str_pad((string) $m, 2, '0', STR_PAD_LEFT).' min' : "{$m} min";
    }

    /** Duração com os segundos ("38 s", "1 min 14 s", "1 h 19 min 38 s"): para conferir apontamentos. */
    public static function segundos(int|float $segundos): string
    {
        $total = max(0, (int) round($segundos));
        $h = intdiv($total, 3600);
        $m = intdiv($total % 3600, 60);
        $s = $total % 60;
        if ($h > 0) {
            return "{$h} h ".str_pad((string) $m, 2, '0', STR_PAD_LEFT).' min '.str_pad((string) $s, 2, '0', STR_PAD_LEFT).' s';
        }

        return $m > 0 ? "{$m} min ".str_pad((string) $s, 2, '0', STR_PAD_LEFT).' s' : "{$s} s";
    }
}
