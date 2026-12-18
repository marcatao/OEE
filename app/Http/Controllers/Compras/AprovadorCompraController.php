<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Controller;
use App\Models\Sincronizacao;
use App\Models\Usuario;
use App\Services\Compras\AprovadoresCompras;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Compras › Aprovadores: vínculo dos aprovadores do Protheus (alçada SCR) com os usuários do portal. */
class AprovadorCompraController extends Controller
{
    public function index(Request $request, AprovadoresCompras $aprovadores): View
    {
        $busca = mb_substr(trim((string) $request->query('busca', '')), 0, 60);
        $vinculo = in_array($request->query('vinculo'), ['com', 'sem'], true) ? (string) $request->query('vinculo') : '';
        $todos = $aprovadores->lista();

        return view('compras.aprovadores.index', [
            'lista' => $aprovadores->lista($busca, $vinculo),
            'totais' => ['todos' => $todos->count(), 'com' => $todos->filter(fn ($a) => $a['usuario'])->count(),
                'sem' => $todos->reject(fn ($a) => $a['usuario'])->count(),
                'sem_aguardando' => $todos->reject(fn ($a) => $a['usuario'])->where('aguardando', '>', 0)->count()],
            'busca' => $busca,
            'vinculo' => $vinculo,
            'usuarios' => Usuario::where('ativo', true)->orderBy('nome')->get(['id', 'nome', 'email', 'id_protheus']),
            'ultimaSincronizacao' => Sincronizacao::where('chave', 'pedidos_compra_protheus')->where('situacao', 'sucesso')
                ->latest('iniciado_em')->value('iniciado_em'),
        ]);
    }

    public function vincular(Request $request, AprovadoresCompras $aprovadores): RedirectResponse
    {
        $dados = $request->validate([
            'codigo' => ['required', 'string', 'max:10'],
            'usuario_id' => ['nullable', 'integer'],
        ]);
        try {
            $mudou = $aprovadores->vincular($dados['codigo'], isset($dados['usuario_id']) ? (int) $dados['usuario_id'] : null);
        } catch (\InvalidArgumentException $e) {
            return back()->with('erro', $e->getMessage());
        }

        return redirect()->to(url()->previous(route('compras.aprovadores')).'#aprovador-'.$dados['codigo'])
            ->with('ok', $mudou ? 'Vínculo do aprovador salvo.' : 'Nenhuma alteração no vínculo.');
    }
}
