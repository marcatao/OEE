<?php

namespace App\Services\Compras;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Notas de entrada e títulos a pagar dos pedidos de compra (pedido do usuário em 18/12/2026; cópias da SD1/SF1 e da SE2
 * pela procedure dbo.sp_sincronizar_notas_pedidos_compra). Regra ÚNICA:
 *   - nota do pedido = itens da SD1 com D1_PEDIDO = C7_NUM na mesma filial; valor lançado = D1_TOTAL + D1_VALIPI;
 *   - títulos da nota = SE2 com E2_PREFIXO = F1_PREFIXO, E2_NUM = F1_DUPL, E2_FORNECE + E2_LOJA da nota (filial do
 *     pedido, compartilhada ou a filial "pai"); pago = E2_VALOR − E2_SALDO;
 *   - nota com itens de MAIS de um pedido: o pago do pedido é a parte dele na nota (valor dos itens do pedido ÷ valor dos
 *     itens com pedido da nota) — os títulos aparecem inteiros, com a observação.
 */
final class NotasTitulosPedidos
{
    /**
     * @param  iterable<object>  $pedidos  com c7_filial e c7_num
     * @return array<string, array{notas: list<array>, titulos: list<array>, valor_nf: float, pago: float, a_pagar: float}>
     *                                                                                                                      "filial|número" => dados (só os pedidos que têm nota)
     */
    public function dosPedidos(iterable $pedidos): array
    {
        $chaves = collect($pedidos)->map(fn ($p) => rtrim((string) $p->c7_filial).'|'.rtrim((string) $p->c7_num))->unique();
        if ($chaves->isEmpty()) {
            return [];
        }

        $linhas = collect();
        foreach ($chaves->map(fn ($c) => explode('|', $c, 2)[1])->unique()->chunk(500) as $bloco) {
            $linhas = $linhas->merge(DB::table('notas_entrada_compra')->whereIn('d1_pedido', $bloco->values()->all())->get());
        }
        $linhas = $linhas->filter(fn ($d) => $chaves->contains(rtrim((string) $d->d1_filial).'|'.rtrim((string) $d->d1_pedido)));
        if ($linhas->isEmpty()) {
            return [];
        }

        $nota = fn ($d) => implode('|', array_map(fn ($c) => rtrim((string) $c), [$d->d1_filial, $d->d1_doc, $d->d1_serie, $d->d1_fornece, $d->d1_loja]));
        $valor = fn ($d) => (float) $d->d1_total + (float) $d->d1_valipi;

        // Valor de cada nota com TODOS os itens com pedido (para repartir o pago quando a nota é de mais de um pedido).
        $docs = $linhas->pluck('d1_doc')->unique()->values();
        $todas = collect();
        foreach ($docs->chunk(500) as $bloco) {
            $todas = $todas->merge(DB::table('notas_entrada_compra')->whereIn('d1_doc', $bloco->all())->get());
        }
        $totalNota = $todas->groupBy($nota)->map(fn ($g) => (float) $g->sum($valor));

        // Títulos das notas.
        $dupls = $linhas->pluck('f1_dupl')->map(fn ($d) => rtrim((string) $d))->filter()->unique()->values();
        $titulos = collect();
        foreach ($dupls->chunk(500) as $bloco) {
            $titulos = $titulos->merge(DB::table('titulos_pagar_compra')->whereIn('e2_num', $bloco->all())->get());
        }

        $resultado = [];
        foreach ($linhas->groupBy(fn ($d) => rtrim((string) $d->d1_filial).'|'.rtrim((string) $d->d1_pedido)) as $chave => $doPedido) {
            $notas = [];
            $titulosPedido = [];
            $pago = 0.0;
            $aPagar = 0.0;
            foreach ($doPedido->groupBy($nota) as $chaveNota => $itens) {
                $d = $itens->first();
                $valorPedido = (float) $itens->sum($valor);
                $total = (float) ($totalNota[$chaveNota] ?? $valorPedido);
                $parte = $total > 0 ? min(1, $valorPedido / $total) : 1;
                $daNota = $this->titulosDaNota($titulos, $d);
                $pagoNota = (float) $daNota->sum(fn ($t) => max(0, (float) $t->e2_valor - (float) $t->e2_saldo));
                $saldoNota = (float) $daNota->sum(fn ($t) => (float) $t->e2_saldo);
                $pago += $pagoNota * $parte;
                $aPagar += $saldoNota * $parte;
                $notas[] = [
                    'doc' => rtrim((string) $d->d1_doc), 'serie' => rtrim((string) $d->d1_serie),
                    'emissao' => (string) $d->d1_emissao, 'lancamento' => (string) $d->d1_dtdigit,
                    'valor' => $valorPedido, 'total_nota' => $total, 'compartilhada' => $parte < 0.9999,
                    'sem_titulo' => trim((string) $d->f1_dupl) === '',
                ];
                foreach ($daNota->sortBy(fn ($t) => $t->e2_vencrea.$t->e2_parcela) as $t) {
                    $titulosPedido[] = [
                        'nota' => rtrim((string) $d->d1_doc).(trim((string) $d->d1_serie) !== '' ? '/'.rtrim((string) $d->d1_serie) : ''),
                        'prefixo' => rtrim((string) $t->e2_prefixo), 'numero' => rtrim((string) $t->e2_num),
                        'parcela' => rtrim((string) $t->e2_parcela), 'tipo' => rtrim((string) $t->e2_tipo),
                        'emissao' => (string) $t->e2_emissao, 'vencimento' => (string) $t->e2_vencrea,
                        'baixa' => (string) $t->e2_baixa, 'valor' => (float) $t->e2_valor, 'saldo' => (float) $t->e2_saldo,
                        'pago' => max(0, (float) $t->e2_valor - (float) $t->e2_saldo), 'historico' => trim((string) $t->e2_hist),
                        'compartilhada' => $parte < 0.9999,
                    ];
                }
            }
            $resultado[$chave] = [
                'notas' => $notas, 'titulos' => $titulosPedido, 'valor_nf' => (float) $doPedido->sum($valor),
                'pago' => round($pago, 2), 'a_pagar' => round($aPagar, 2),
            ];
        }

        return $resultado;
    }

    /** Títulos da nota (prefixo + número + fornecedor + loja; filial da nota, compartilhada ou a filial "pai"). */
    private function titulosDaNota(Collection $titulos, object $d): Collection
    {
        if (trim((string) $d->f1_dupl) === '') {
            return collect();
        }
        $filial = rtrim((string) $d->d1_filial);

        return $titulos->filter(function ($t) use ($d, $filial) {
            $fe2 = rtrim((string) $t->e2_filial);

            return rtrim((string) $t->e2_num) === rtrim((string) $d->f1_dupl)
                && rtrim((string) $t->e2_prefixo) === rtrim((string) $d->f1_prefixo)
                && rtrim((string) $t->e2_fornece) === rtrim((string) $d->d1_fornece)
                && rtrim((string) $t->e2_loja) === rtrim((string) $d->d1_loja)
                && ($fe2 === '' || $fe2 === $filial || str_starts_with($filial, $fe2));
        })->values();
    }
}
