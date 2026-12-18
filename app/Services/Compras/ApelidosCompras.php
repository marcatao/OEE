<?php

namespace App\Services\Compras;

use App\Models\Compras\ApelidoCompra;
use Illuminate\Support\Facades\DB;

/**
 * Apelidos das compras (pedido do usuário em 18/12/2026) — regra ÚNICA: o apelido pertence ao FORNECEDOR + LOJA +
 * PRODUTO (C7_FORNECE + C7_LOJA + C7_PRODUTO), então vale para todos os pedidos com essa combinação (ex.: a conta mensal
 * da operadora vira "Linhas de celular"). O apelido do pedido = os apelidos dos itens dele, sem repetir.
 * Gravar em branco DESATIVA (nunca apaga); gravar de novo reativa.
 */
final class ApelidosCompras
{
    public const MAX = 80;

    public static function chave(?string $fornece, ?string $loja, ?string $produto): string
    {
        return trim((string) $fornece).'|'.trim((string) $loja).'|'.trim((string) $produto);
    }

    /**
     * Apelidos ativos das combinações dos itens dados (objetos com c7_fornece, c7_loja, c7_produto).
     *
     * @return array<string, string> chave => apelido
     */
    public function mapa(iterable $itens): array
    {
        $produtos = [];
        foreach ($itens as $i) {
            $p = trim((string) $i->c7_produto);
            if ($p !== '') {
                $produtos[$p] = true;
            }
        }
        $mapa = [];
        foreach (array_chunk(array_keys($produtos), 500) as $bloco) {
            ApelidoCompra::where('ativo', true)->whereIn('produto', $bloco)->get()->each(function ($a) use (&$mapa) {
                $mapa[self::chave($a->fornecedor_cod, $a->fornecedor_loja, $a->produto)] = (string) $a->apelido;
            });
        }

        return $mapa;
    }

    /** Apelido de um item (ou null). */
    public static function doItem(array $mapa, object $i): ?string
    {
        return $mapa[self::chave($i->c7_fornece, $i->c7_loja, $i->c7_produto)] ?? null;
    }

    /**
     * Itens de um pedido para o quadro de apelidos: um por produto (o mesmo produto em vários itens = um só apelido).
     *
     * @return list<array{fornecedor: string, loja: string, produto: string, descricao: string, apelido: ?string}>
     */
    public static function itensParaEditar(iterable $itens, array $mapa): array
    {
        $lista = [];
        foreach ($itens as $i) {
            $chave = self::chave($i->c7_fornece, $i->c7_loja, $i->c7_produto);
            $lista[$chave] ??= ['fornecedor' => trim((string) $i->c7_fornece), 'loja' => trim((string) $i->c7_loja),
                'produto' => trim((string) $i->c7_produto), 'descricao' => trim((string) ($i->c7_descri ?? '')), 'apelido' => $mapa[$chave] ?? null];
        }

        return array_values($lista);
    }

    /**
     * Grava os apelidos (linhas com fornecedor, loja, produto, apelido). Devolve quantos mudaram.
     *
     * @param  list<array{fornecedor: string, loja: string, produto: string, apelido: ?string}>  $linhas
     */
    public function salvar(array $linhas): int
    {
        $mudaram = 0;
        DB::transaction(function () use ($linhas, &$mudaram) {
            foreach ($linhas as $l) {
                $chave = ['fornecedor_cod' => trim((string) $l['fornecedor']), 'fornecedor_loja' => trim((string) $l['loja']),
                    'produto' => trim((string) $l['produto'])];
                if (in_array('', $chave, true)) {
                    continue;
                }
                $apelido = mb_substr(trim(preg_replace('/\s+/', ' ', (string) ($l['apelido'] ?? ''))), 0, self::MAX);
                $atual = ApelidoCompra::where($chave)->lockForUpdate()->first();
                if ($apelido === '') {
                    if ($atual && $atual->ativo) {
                        $atual->update(['ativo' => false]);
                        $mudaram++;
                    }

                    continue;
                }
                if (! $atual) {
                    ApelidoCompra::create($chave + ['apelido' => $apelido, 'ativo' => true]);
                    $mudaram++;
                } elseif (! $atual->ativo || $atual->apelido !== $apelido) {
                    $atual->update(['apelido' => $apelido, 'ativo' => true]);
                    $mudaram++;
                }
            }
        });

        return $mudaram;
    }
}
