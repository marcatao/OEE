<?php

namespace App\Http\Controllers\Portaria;

use App\Http\Controllers\Controller;
use App\Models\Portaria\MovimentoGestor;
use App\Models\Usuario;
use App\Services\Portaria\OperacaoPortaria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Portaria › Gestores: escolhe o gestor; a tela sabe se ele está dentro ou fora e traz o veículo e a placa. */
class GestoresController extends Controller
{
    public function index(Request $request, OperacaoPortaria $operacao): View
    {
        $fuso = config('oee.fuso_exibicao');
        $inicioDia = now($fuso)->startOfDay()->utc();
        $gestor = $request->filled('gestor') ? OperacaoPortaria::pessoas()->whereKey((int) $request->query('gestor'))->first() : null;
        $aberto = $gestor ? $operacao->gestorNaEmpresa($gestor->id) : null;
        $ultimo = $gestor ? $operacao->ultimoGestor($gestor->id) : null;

        return view('portaria.gestores', [
            'pessoas' => OperacaoPortaria::pessoas()->get(['id', 'nome', 'setor']),
            'gestor' => $gestor,
            'aberto' => $aberto,
            'ultimo' => $ultimo,
            // Fluxo do dia (no fuso local) + quem ainda está na empresa de outros dias.
            'fluxo' => MovimentoGestor::with('gestor')->where(fn ($q) => $q->where('DT_IN', '>=', $inicioDia)->orWhere('STATUS', 0))
                ->orderByDesc('DT_IN')->limit(300)->get(),
        ]);
    }

    public function registrar(Request $request, OperacaoPortaria $operacao): RedirectResponse
    {
        $movimento = $operacao->movimentoGestor($request->input('gestor_id'), $request->only(['veiculo', 'placa']), $request->user());
        $nome = Usuario::whereKey($movimento->ID_FUNC)->value('nome');

        return redirect()->route('portaria.gestores')
            ->with('ok', ((int) $movimento->STATUS === 0 ? 'Entrada' : 'Saída')." de {$nome} registrada.");
    }
}
