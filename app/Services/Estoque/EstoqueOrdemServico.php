<?php

namespace App\Services\Estoque;

use App\Models\Estoque\ItemEstoqueOs;
use App\Models\Estoque\ProdutoEstoque;
use App\Models\Manutencao\OrdemServico;
use App\Models\Usuario;
use App\Services\Manutencao\FluxoOrdemServico;
use App\Support\AcessoOs;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Quadro "Estoque" da OS — regra ÚNICA do portal e do app (pedido do usuário em 10/12/2026):
 * - produtos ATIVOS do estoque da unidade da OS e os de "Todas", com a quantidade disponível;
 * - incluir baixa o estoque NA HORA (nunca mais do que o disponível) e registra no histórico do produto com a OS;
 * - remover o item, ou cancelar a OS, devolve ao estoque (histórico); o item fica marcado como removido, nunca apagado;
 * - com a OS fechada, só consulta. Só quem executa a OS (AcessoOs::podeExecutar) inclui e remove.
 * O valor (quantidade × valor unitário do momento) soma no custo da OS (CustoOrdemServico, linha "Estoque").
 */
final class EstoqueOrdemServico
{
    public function __construct(private MovimentacaoEstoque $movimentacao, private FluxoOrdemServico $fluxo) {}

    /** @return Collection<int, ProdutoEstoque> produtos que a OS pode usar */
    public function produtosParaOs(OrdemServico $os): Collection
    {
        return ProdutoEstoque::withoutGlobalScopes()->ativos()->whereIn('unidade', [$os->unidade, 'ambos'])
            ->orderBy('descricao')->orderBy('id')->get();
    }

    /** @return Collection<int, ItemEstoqueOs> itens na OS (não removidos), os mais recentes primeiro */
    public function itens(OrdemServico $os): Collection
    {
        return ItemEstoqueOs::validos()->where('ordem_servico_id', $os->id)->with(['produto', 'criadoPor'])
            ->orderByDesc('id')->get();
    }

    public function podeMexer(Usuario $u, OrdemServico $os): bool
    {
        return $os->estaAberta() && AcessoOs::podeExecutar($u, $os);
    }

    public function incluir(OrdemServico $os, int $produtoId, int $quantidade, Usuario $u): ItemEstoqueOs
    {
        $this->exigirPodeMexer($u, $os);
        $produto = $this->produtosParaOs($os)->first(fn ($p) => (int) $p->id === $produtoId)
            ?? throw ValidationException::withMessages(['produto_id' => 'Escolha um produto ativo do estoque da unidade desta OS.']);
        if ($quantidade < 1) {
            throw ValidationException::withMessages(['quantidade' => 'Informe uma quantidade maior que zero.']);
        }

        return DB::transaction(function () use ($os, $produto, $quantidade, $u) {
            $mov = $this->movimentacao->saidaOs($produto, $quantidade, $os, $u);
            $item = ItemEstoqueOs::create(['ordem_servico_id' => $os->id, 'produto_id' => $produto->id, 'quantidade' => $quantidade,
                'valor_unitario' => $mov->valor_unitario, 'movimento_saida_id' => $mov->id]);
            $this->fluxo->registrar($os, null, 'estoque_incluido', $os->status, $os->status,
                "{$quantidade} × {$produto->descricao} (estoque: sobram {$mov->saldo})", $u);

            return $item;
        });
    }

    public function remover(ItemEstoqueOs $item, Usuario $u): void
    {
        $os = $item->ordemServico()->firstOrFail();
        $this->exigirPodeMexer($u, $os);
        DB::transaction(fn () => $this->devolver($item, $os, $u, 'Item removido da OS'));
    }

    /** Cancelar a OS devolve TODOS os itens dela ao estoque (chamado dentro da transação do cancelamento). */
    public function devolverTudo(OrdemServico $os, ?Usuario $u): int
    {
        $itens = ItemEstoqueOs::validos()->where('ordem_servico_id', $os->id)->get();
        foreach ($itens as $item) {
            $this->devolver($item, $os, $u, "Cancelamento da {$os->numeroFormatado()}");
        }

        return $itens->count();
    }

    /** @return array{valor: float, itens: int, sem_valor: int} */
    public function custo(OrdemServico $os): array
    {
        $itens = ItemEstoqueOs::validos()->where('ordem_servico_id', $os->id)->get();

        return ['valor' => round($itens->sum(fn ($i) => (float) $i->valorTotal()), 2), 'itens' => $itens->count(),
            'sem_valor' => $itens->whereNull('valor_unitario')->count()];
    }

    private function devolver(ItemEstoqueOs $item, OrdemServico $os, ?Usuario $u, string $motivo): void
    {
        // Relê travado: dois cliques em "Remover" não devolvem duas vezes.
        $atual = ItemEstoqueOs::whereKey($item->id)->lockForUpdate()->first();
        if (! $atual || $atual->removido_em !== null) {
            return;
        }
        $mov = $this->movimentacao->devolucaoOs($atual->produto()->firstOrFail(), (int) $atual->quantidade, $os, $u, $motivo);
        $atual->forceFill(['removido_em' => now(), 'removido_por_id' => $u?->id, 'motivo_remocao' => mb_substr($motivo, 0, 200),
            'movimento_devolucao_id' => $mov->id])->save();
        $this->fluxo->registrar($os, null, 'estoque_devolvido', $os->status, $os->status,
            "{$atual->quantidade} × {$atual->produto?->descricao} devolvido(s) ao estoque ({$motivo})", $u);
    }

    private function exigirPodeMexer(Usuario $u, OrdemServico $os): void
    {
        AcessoOs::exigirAberta($os);
        abort_unless(AcessoOs::podeExecutar($u, $os), 403, 'Esta OS não é de uma área executante que você atende.');
    }
}
