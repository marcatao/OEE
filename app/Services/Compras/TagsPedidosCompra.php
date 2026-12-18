<?php

namespace App\Services\Compras;

use App\Models\Compras\TagPedidoCompra;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tags dos pedidos de compra (pedido do usuário em 18/12/2026): várias por pedido, incluídas uma a uma; a mesma tag
 * (sem diferença de maiúsculas e acentos) não entra duas vezes no mesmo pedido; remover = removido_em/por (nunca apaga).
 * O apelido continua sendo do ITEM (fornecedor + produto, App\Services\Compras\ApelidosCompras).
 */
final class TagsPedidosCompra
{
    public const MAX = 40;

    public static function chave(string $filial, string $numero): string
    {
        return rtrim($filial).'|'.rtrim($numero);
    }

    private static function comparavel(string $tag): string
    {
        return Str::lower(Str::ascii($tag));
    }

    public static function normalizar(?string $tag): string
    {
        return mb_substr(trim(preg_replace('/\s+/', ' ', (string) $tag)), 0, self::MAX);
    }

    /**
     * Tags ativas dos pedidos (objetos com c7_filial e c7_num), na ordem em que foram incluídas.
     *
     * @return array<string, list<array{id: int, tag: string}>> "filial|número" => tags
     */
    public function dosPedidos(iterable $pedidos): array
    {
        $chaves = collect($pedidos)->map(fn ($p) => self::chave((string) $p->c7_filial, (string) $p->c7_num))->unique();
        $mapa = [];
        foreach ($chaves->map(fn ($c) => explode('|', $c, 2)[1])->unique()->chunk(500) as $bloco) {
            TagPedidoCompra::whereNull('removido_em')->whereIn('c7_num', $bloco->values()->all())->orderBy('id')->get()
                ->each(function ($t) use (&$mapa, $chaves) {
                    $chave = self::chave($t->c7_filial, $t->c7_num);
                    if ($chaves->contains($chave)) {
                        $mapa[$chave][] = ['id' => (int) $t->id, 'tag' => (string) $t->tag];
                    }
                });
        }

        return $mapa;
    }

    /** Tags já usadas (sugestões ao digitar), da mais usada para a menos usada. */
    public function sugestoes(int $limite = 200): array
    {
        return TagPedidoCompra::whereNull('removido_em')->select('tag', DB::raw('COUNT(*) AS usos'))
            ->groupBy('tag')->orderByDesc('usos')->orderBy('tag')->limit($limite)->pluck('tag')->all();
    }

    /** Inclui uma tag no pedido. Devolve false se o pedido já tinha essa tag. */
    public function incluir(string $filial, string $numero, string $tag): bool
    {
        $tag = self::normalizar($tag);
        if ($tag === '') {
            throw new \InvalidArgumentException('Informe a tag.');
        }
        if (! DB::table('pedidos_compra_protheus')->where('c7_filial', $filial)->where('c7_num', $numero)->exists()) {
            throw new \InvalidArgumentException('Pedido de compra não encontrado.');
        }

        return DB::transaction(function () use ($filial, $numero, $tag) {
            $existentes = TagPedidoCompra::whereNull('removido_em')->where('c7_filial', $filial)->where('c7_num', $numero)
                ->lockForUpdate()->pluck('tag');
            if ($existentes->contains(fn ($t) => self::comparavel($t) === self::comparavel($tag))) {
                return false;
            }
            // Reaproveita a grafia de uma tag igual já usada em outro pedido (evita "Telefonia" e "telefonia").
            $igual = TagPedidoCompra::whereNull('removido_em')->where('tag', $tag)->value('tag')
                ?? collect($this->sugestoes(1000))->first(fn ($t) => self::comparavel($t) === self::comparavel($tag));
            TagPedidoCompra::create(['c7_filial' => $filial, 'c7_num' => $numero, 'tag' => $igual ?? $tag]);

            return true;
        });
    }

    /** Remove (marca como removida) uma tag. */
    public function remover(int $id): ?TagPedidoCompra
    {
        $tag = TagPedidoCompra::whereNull('removido_em')->find($id);
        $tag?->update(['removido_em' => now(), 'removido_por_id' => Auth::id()]);

        return $tag;
    }
}
