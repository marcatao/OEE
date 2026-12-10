<?php

namespace App\Http\Controllers;

use App\Models\Maquina;
use App\Models\OrdemProducao;
use App\Models\Usuario;
use App\Services\OperadorResponsavel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Aba "Operadores" da OP: indicar o operador responsável de uma máquina que está com a OP (ou deixar sem). Regra única
 * em App\Services\OperadorResponsavel (a mesma do aplicativo). Mesma permissão do apontamento real.
 */
class OperadorResponsavelController extends Controller
{
    public function store(Request $request, OrdemProducao $ordem, OperadorResponsavel $responsaveis): RedirectResponse
    {
        $dados = $request->validate([
            'maquina_id' => ['required', 'integer'],
            'usuario_id' => ['nullable', 'integer'],
        ]);
        // só máquina que o usuário enxerga (escopo de unidade) e que está com esta OP
        $maquina = Maquina::whereKey((int) $dados['maquina_id'])->where('ordem_producao_id', $ordem->id)->first();
        if (! $maquina) {
            return back()->with('erro', 'Esta máquina não está mais com a OP '.$ordem->numero.'. Atualize a tela.')->withFragment('aba-operadores');
        }
        $operador = empty($dados['usuario_id']) ? null : Usuario::find((int) $dados['usuario_id']);
        if (! empty($dados['usuario_id']) && ! $operador) {
            return back()->withErrors(['usuario_id' => 'Usuário não encontrado.'])->withFragment('aba-operadores');
        }
        $responsaveis->indicar($maquina, $operador, $request->user());

        return redirect()->to(route('ordens-producao.show', $ordem).'#aba-operadores')->with('ok', $operador
            ? "{$operador->nome} é o operador responsável de {$maquina->nome} até o fim do turno."
            : "{$maquina->nome} ficou sem operador responsável: quem apontar primeiro no turno assume.");
    }
}
