<?php

namespace App\Http\Controllers;

use App\Services\Notificacoes\NotificacoesUsuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Sino do topo: as notificações do usuário logado, em JSON (o navegador consulta a cada minuto). */
class NotificacaoController extends Controller
{
    public function index(Request $request, NotificacoesUsuario $notificacoes): JsonResponse
    {
        $itens = $notificacoes->para($request->user());

        return response()->json(['total' => count($itens), 'itens' => $itens,
            'sugestoes' => $notificacoes->sugestoesPendentes($request->user())])->header('Cache-Control', 'no-store');
    }

    /**
     * Tira um item do sino (pedido do usuário em 15/12/2026): o "X" (`excluida`) ou abrir o lugar dele (`aberta`).
     * Devolve a lista atualizada.
     */
    public function dispensar(Request $request, NotificacoesUsuario $notificacoes): JsonResponse
    {
        $dados = $request->validate([
            'id' => ['required', 'string', 'max:190'],
            'motivo' => ['nullable', 'in:excluida,aberta'],
        ]);
        $notificacoes->dispensar($request->user(), $dados['id'], $dados['motivo'] ?? 'excluida');

        return $this->index($request, $notificacoes);
    }
}
