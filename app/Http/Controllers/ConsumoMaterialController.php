<?php

namespace App\Http\Controllers;

use App\Models\ConsumoMaterial;
use App\Models\ConsumoMaterialItem;
use App\Models\OrdemProducao;
use App\Services\ConsumoMateriais;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Aba "Consumo manual" da tela da OP (pedido do usuário em 08/12/2026): o consumo de materiais apontado no aplicativo.
 * Editar e excluir (permissão apontamentos, a mesma do app) e aprovar o envio ao Protheus (permissão
 * consumo_materiais_aprovar; o envio em si vem depois). Regra única em App\Services\ConsumoMateriais.
 */
class ConsumoMaterialController extends Controller
{
    public function __construct(private ConsumoMateriais $consumos) {}

    public function update(Request $request, int $consumo): RedirectResponse
    {
        $registro = ConsumoMaterial::findOrFail($consumo); // escopo de unidade do usuário
        $regras = ['itens' => ['required', 'array', 'max:200'], 'itens.*.produto' => ['required', 'string', 'max:30'],
            'observacao' => ['nullable', 'string', 'max:500']];
        foreach ([...ConsumoMaterialItem::CONSUMO, ...ConsumoMaterialItem::SAIDAS] as $c) {
            // Vírgula ou ponto; nada de sinal (negativo).
            $regras["itens.*.{$c}"] = ['nullable', 'string', 'max:20', 'regex:/^[0-9.,\s]*$/'];
        }
        $dados = $request->validate($regras, ['itens.*.*.regex' => 'Use só números (kg), sem sinal.', 'itens.required' => 'Informe a quantidade de pelo menos um produto.']);
        $this->consumos->editar($registro, $request->user(), $dados);

        return $this->voltar($registro, 'Apontamento de consumo alterado.');
    }

    public function destroy(Request $request, int $consumo): RedirectResponse
    {
        $registro = ConsumoMaterial::findOrFail($consumo);
        $this->consumos->excluir($registro, $request->user());

        return $this->voltar($registro, 'Apontamento de consumo excluído (fica na lista como excluído e sai do resumo).');
    }

    /** Aprova o envio ao Protheus de todos os pendentes da OP (ou dos ids marcados). */
    public function aprovar(Request $request, OrdemProducao $ordem): RedirectResponse
    {
        $dados = $request->validate(['ids' => ['nullable', 'array', 'max:500'], 'ids.*' => ['integer']]);
        $quantos = $this->consumos->aprovar($ordem, $request->user(), $dados['ids'] ?? null);

        return redirect()->to(route('ordens-producao.show', $ordem).'#aba-consumo')
            ->with('ok', $quantos.' '.($quantos === 1 ? 'apontamento aprovado' : 'apontamentos aprovados').' para o envio ao Protheus.');
    }

    public function desfazerAprovacao(int $consumo): RedirectResponse
    {
        $registro = ConsumoMaterial::findOrFail($consumo);
        $this->consumos->desfazerAprovacao($registro);

        return $this->voltar($registro, 'Aprovação desfeita: o apontamento voltou para pendente.');
    }

    private function voltar(ConsumoMaterial $c, string $mensagem): RedirectResponse
    {
        return redirect()->to(route('ordens-producao.show', (int) $c->ordem_producao_id).'#aba-consumo')->with('ok', $mensagem);
    }
}
