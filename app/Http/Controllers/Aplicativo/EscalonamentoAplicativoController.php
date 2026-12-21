<?php

namespace App\Http\Controllers\Aplicativo;

use App\Http\Controllers\Controller;
use App\Services\Manutencao\EscalonamentoManutencao;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Escalonamento no aplicativo (0.31.0+; Gestor de Manutenção e Diretor Industrial): consultado a cada toque do alarme —
 * vazio = parar de tocar. "Ciente" grava para a pessoa (a mesma regra do portal: EscalonamentoManutencao). Só os
 * avisos que tocam no celular (`alertasParaCelular`: check da área "somente máquina parada", 21/12/2026).
 */
class EscalonamentoAplicativoController extends Controller
{
    public function __construct(private readonly EscalonamentoManutencao $escalonamento) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['itens' => $this->escalonamento->alertasParaCelular($request->user())]);
    }

    public function ciente(Request $request, int $escalonamento): JsonResponse
    {
        $this->escalonamento->ciente($request->user(), $escalonamento, 'app');

        return response()->json(['ok' => true, 'itens' => $this->escalonamento->alertasParaCelular($request->user())]);
    }
}
