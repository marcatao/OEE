<?php

namespace App\Services\Estoque;

use App\Models\CentroCusto;
use App\Models\Estoque\MovimentoEstoque;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Relatório de consumo do Estoque por centro de custo (Tecnologia › Estoque › Relatório; pedido do usuário em
 * 14/12/2026). Consumo = saídas por OS menos as devoluções, no período, pelo centro de custo DA OS (o setor que
 * recebeu); valor = quantidade × o valor unitário gravado no movimento (o do dia da saída). Unidade = a do produto.
 */
final class RelatorioConsumoEstoque
{
    /**
     * @return array{centros: list<array{codigo: string, descricao: ?string, quantidade: int, valor: float,
     *   produtos: list<array{produto: string, quantidade: int, valor: float}>}>, quantidade: int, valor: float}
     */
    public function porCentroCusto(CarbonImmutable $deUtc, CarbonImmutable $ateUtc, ?string $unidade, array $unidadesVisiveis): array
    {
        $linhas = MovimentoEstoque::query()
            ->join('estoque_produtos as p', 'p.id', '=', 'estoque_movimentacoes.produto_id')
            ->join('ordens_servico as o', 'o.id', '=', 'estoque_movimentacoes.ordem_servico_id')
            ->whereIn('estoque_movimentacoes.tipo', ['saida_os', 'devolucao'])
            ->where('estoque_movimentacoes.criado_em', '>=', $deUtc)->where('estoque_movimentacoes.criado_em', '<', $ateUtc)
            ->when($unidade, fn ($q, $u) => $q->whereIn('p.unidade', [$u, 'ambos']), fn ($q) => $q->whereIn('p.unidade', [...$unidadesVisiveis, 'ambos']))
            ->groupBy('o.centro_custo', 'p.id', 'p.descricao')
            ->select('o.centro_custo', 'p.id', 'p.descricao',
                DB::raw('SUM(-estoque_movimentacoes.quantidade) as quantidade'),
                DB::raw('SUM(-estoque_movimentacoes.quantidade * COALESCE(estoque_movimentacoes.valor_unitario, 0)) as valor'))
            ->get();

        $centros = [];
        foreach ($linhas as $l) {
            $qtd = (int) $l->quantidade;
            if ($qtd === 0 && (float) $l->valor === 0.0) {
                continue; // tudo devolvido
            }
            $cc = trim((string) $l->centro_custo);
            $centros[$cc] ??= ['codigo' => $cc, 'descricao' => null, 'quantidade' => 0, 'valor' => 0.0, 'produtos' => []];
            $centros[$cc]['quantidade'] += $qtd;
            $centros[$cc]['valor'] += (float) $l->valor;
            $centros[$cc]['produtos'][] = ['produto' => $l->descricao, 'quantidade' => $qtd, 'valor' => (float) $l->valor];
        }
        $nomes = CentroCusto::withoutGlobalScopes()->whereIn('ctt_custo', array_keys($centros))->get()
            ->mapWithKeys(fn ($c) => [trim((string) $c->ctt_custo) => $c->descricao()]);
        foreach ($centros as $cc => &$c) {
            $c['descricao'] = $nomes[$cc] ?? null;
            usort($c['produtos'], fn ($a, $b) => [$b['valor'], $b['quantidade']] <=> [$a['valor'], $a['quantidade']]);
        }
        unset($c);
        $centros = array_values($centros);
        // Do maior para o menor gasto (empate: mais unidades).
        usort($centros, fn ($a, $b) => [$b['valor'], $b['quantidade']] <=> [$a['valor'], $a['quantidade']]);

        return ['centros' => $centros, 'quantidade' => array_sum(array_column($centros, 'quantidade')),
            'valor' => array_sum(array_column($centros, 'valor'))];
    }
}
