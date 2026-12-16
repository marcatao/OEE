<?php

namespace App\Http\Controllers;

use App\Services\Menu\FavoritosMenu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Estrela do menu lateral (16/12/2026): liga/desliga a tela em "Meus favoritos" (regra em FavoritosMenu). */
class FavoritoController extends Controller
{
    public function alternar(Request $request, FavoritosMenu $favoritos): JsonResponse
    {
        $dados = $request->validate(['rota' => ['required', 'string', 'max:150']]);
        $favorito = $favoritos->alternar($request->user(), $dados['rota']);

        return response()->json(['favorito' => $favorito, 'rotas' => $favoritos->rotas($request->user())]);
    }

    /** Seta do grupo "Meus favoritos": abre ou recolhe, guardado por usuário. */
    public function recolher(Request $request, FavoritosMenu $favoritos): JsonResponse
    {
        $dados = $request->validate(['recolhido' => ['required', 'boolean']]);
        $favoritos->recolher($request->user(), (bool) $dados['recolhido']);

        return response()->json(['recolhido' => $favoritos->recolhido($request->user())]);
    }
}
