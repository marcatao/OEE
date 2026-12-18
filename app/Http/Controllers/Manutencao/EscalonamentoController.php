<?php

namespace App\Http\Controllers\Manutencao;

use App\Http\Controllers\Controller;
use App\Services\Manutencao\EscalonamentoManutencao;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Alerta de escalonamento no portal (Gestor de Manutenção e Diretor Industrial; 18/12/2026): o quadro fixo do layout
 * consulta os avisos em aberto e marca "Ciente". Regra única: EscalonamentoManutencao.
 */
class EscalonamentoController extends Controller
{
    public function __construct(private readonly EscalonamentoManutencao $escalonamento) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['itens' => $this->escalonamento->alertasPara($request->user())]);
    }

    public function ciente(Request $request, int $escalonamento): JsonResponse|RedirectResponse
    {
        $this->escalonamento->ciente($request->user(), $escalonamento, 'portal');
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'itens' => $this->escalonamento->alertasPara($request->user())]);
        }

        return back()->with('ok', 'Ciente registrado.');
    }
}
