<?php

namespace App\Http\Controllers\Manutencao;

use App\Http\Controllers\Controller;
use App\Models\Estoque\ItemEstoqueOs;
use App\Models\Manutencao\OrdemServico;
use App\Services\Estoque\EstoqueOrdemServico;
use App\Support\AcessoOs;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Quadro "Estoque" da tela da OS: incluir e remover consumíveis (regra única EstoqueOrdemServico, a mesma do app). */
class EstoqueOsController extends Controller
{
    public function __construct(private EstoqueOrdemServico $estoque) {}

    public function store(Request $request, int $ordem): RedirectResponse
    {
        $os = AcessoOs::filtrar(OrdemServico::query(), $request->user())->findOrFail($ordem);
        $dados = $request->validate([
            'produto_id' => ['required', 'integer'],
            'quantidade' => ['required', 'integer', 'min:1', 'max:100000'],
        ], ['produto_id.required' => 'Escolha o produto do estoque.', 'quantidade.required' => 'Informe a quantidade.',
            'quantidade.min' => 'Informe uma quantidade maior que zero.', 'quantidade.integer' => 'A quantidade é um número inteiro.']);
        $item = $this->estoque->incluir($os, (int) $dados['produto_id'], (int) $dados['quantidade'], $request->user());

        return redirect()->to(route('os.ordens.show', $os).'#estoque')
            ->with('ok', "{$item->quantidade} × {$item->produto->descricao} baixado(s) do estoque.");
    }

    public function destroy(Request $request, int $item): RedirectResponse
    {
        $i = ItemEstoqueOs::validos()->findOrFail($item);
        // Só de OS que o usuário enxerga.
        $os = AcessoOs::filtrar(OrdemServico::query(), $request->user())->findOrFail($i->ordem_servico_id);
        $this->estoque->remover($i, $request->user());

        return redirect()->to(route('os.ordens.show', $os).'#estoque')->with('ok', 'Item removido e devolvido ao estoque.');
    }
}
