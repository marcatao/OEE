<?php

namespace App\Services\Biblioteca;

use App\Services\Calendario\Feriados;
use Illuminate\Support\Carbon;

/**
 * Regras de prazo e multa da Biblioteca, copiadas da Intranet antiga (INTRANET/BIBLIOTECA) e aprimoradas
 * (pedido do usuário em 14/12/2026):
 * - empréstimo de `PRAZO_DIAS` (15) dias; se a devolução cair em sábado, domingo ou FERIADO (aprimorado: a Intranet só
 *   pulava o fim de semana) vai para o próximo dia útil;
 * - prorrogação de mais `PRORROGACAO_DIAS` (15) dias a partir da devolução prevista, no máximo `MAX_PRORROGACOES`
 *   (a Intranet também deixava uma só: status "P"); não prorroga atrasado nem com outra pessoa na fila (aprimorado);
 * - multa: a Intranet cobrava R$ 1,00 já no dia da devolução e R$ 0,20 por dia a mais, contando da retirada. Aqui conta
 *   da devolução PREVISTA (respeita a prorrogação): 1º dia de atraso = `MULTA_INICIAL`, cada dia seguinte +
 *   `MULTA_POR_DIA`; a gestão pode abonar dias na devolução (a Intranet também tinha o "desconto de dias").
 *
 * DECISÃO CONFIRMADA PELO USUÁRIO EM 15/12/2026: empréstimo de 15 dias com UMA renovação de mais 15 dias (no máximo
 * 30 dias com o livro, fora o ajuste para o dia útil). Não mude estas três constantes sem um novo pedido do usuário
 * (`BibliotecaTest::test_regra_confirmada_15_dias_mais_uma_renovacao_de_15` confere).
 */
class RegrasBiblioteca
{
    /** Dias do empréstimo (confirmado em 15/12/2026). */
    public const PRAZO_DIAS = 15;

    /** Dias a mais de cada renovação, contados da devolução prevista (confirmado em 15/12/2026). */
    public const PRORROGACAO_DIAS = 15;

    /** Quantas renovações por empréstimo: UMA (confirmado em 15/12/2026). */
    public const MAX_PRORROGACOES = 1;

    public const MULTA_INICIAL = 1.00;

    public const MULTA_POR_DIA = 0.20;

    /** Aviso no sino ao leitor quando faltam até estes dias para devolver. */
    public const DIAS_AVISO_DEVOLUCAO = 2;

    public function __construct(private readonly Feriados $feriados) {}

    public function fuso(): string
    {
        return (string) config('oee.fuso_exibicao', 'America/Sao_Paulo');
    }

    /** Devolução prevista de um empréstimo que sai no dia (local). */
    public function devolucaoPrevista(Carbon $saida): Carbon
    {
        return $this->proximoDiaUtil($saida->copy()->setTimezone($this->fuso())->startOfDay()->addDays(self::PRAZO_DIAS));
    }

    /** Nova devolução prevista ao prorrogar. */
    public function devolucaoProrrogada(Carbon $prevista): Carbon
    {
        return $this->proximoDiaUtil(Carbon::parse($prevista->format('Y-m-d'), $this->fuso())->addDays(self::PRORROGACAO_DIAS));
    }

    /** O próprio dia, se útil; senão o próximo dia útil (sem sábado, domingo e feriado). */
    public function proximoDiaUtil(Carbon $dia): Carbon
    {
        $d = $dia->copy()->startOfDay();
        for ($i = 0; $i < 15 && ! $this->diaUtil($d); $i++) {
            $d->addDay();
        }

        return $d;
    }

    public function diaUtil(Carbon $dia): bool
    {
        if ($dia->isWeekend()) {
            return false;
        }
        $feriados = $this->feriados->doAno((int) $dia->year);
        $nome = $feriados[$dia->format('Y-m-d')] ?? null;

        return $nome === null || str_contains($nome, 'facultativo');
    }

    /** Multa por dias de atraso (já descontados os abonados). */
    public function multa(int $diasCobrados): float
    {
        if ($diasCobrados <= 0) {
            return 0.0;
        }

        return round(self::MULTA_INICIAL + ($diasCobrados - 1) * self::MULTA_POR_DIA, 2);
    }

    /** Texto curto da regra (telas). */
    public function textoRegras(): string
    {
        return 'Empréstimo de '.self::PRAZO_DIAS.' dias (devolução em dia útil), '.self::MAX_PRORROGACOES.' prorrogação de '
            .self::PRORROGACAO_DIAS.' dias. Atraso: R$ '.number_format(self::MULTA_INICIAL, 2, ',', '.').' no 1º dia e R$ '
            .number_format(self::MULTA_POR_DIA, 2, ',', '.').' por dia seguinte.';
    }
}
