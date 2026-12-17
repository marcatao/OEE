<?php

namespace App\Http\Controllers\Ferramentaria;

use App\Http\Controllers\Controller;
use App\Services\Ferramentaria\PainelFerramentaria;
use App\Support\AcessoFerramentaria;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Ferramentaria › Painel TV (pedido do usuário em 17/12/2026): tela cheia, fundo escuro, sem o menu do portal; troca só
 * o conteúdo a cada 30 s (`?parcial=1`), como o Painel de TI. START e OK abrem o Apontar horas com a OS e o componente.
 */
class PainelFerramentariaController extends Controller
{
    public function __invoke(Request $request, PainelFerramentaria $painel): View
    {
        AcessoFerramentaria::exigir($request->user());

        return view($request->boolean('parcial') ? 'ferramentaria.painel._conteudo' : 'ferramentaria.painel.index', $painel->dados());
    }
}
