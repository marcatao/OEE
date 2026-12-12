<?php

namespace App\Http\Controllers;

use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tour de boas-vindas (pedido do usuário em 12/12/2026; `layouts.partials.boas-vindas` + public/oee/js/boas-vindas.js):
 * aparece uma vez para cada pessoa; concluir ou pular grava `usuarios.boas_vindas_em` e ele não abre mais sozinho
 * ("Ver o tour de novo" em Meu perfil abre pelo endereço `?tour=1`).
 */
class BoasVindasController extends Controller
{
    public function concluir(Request $request): JsonResponse
    {
        $u = $request->user();
        if (! $u->boas_vindas_em) {
            // Direto na tabela: não mexe na auditoria nem dispara eventos do cadastro do usuário.
            Usuario::whereKey($u->id)->update(['boas_vindas_em' => now()]);
        }

        return response()->json(['ok' => true]);
    }
}
