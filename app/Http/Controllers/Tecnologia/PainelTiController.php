<?php

namespace App\Http\Controllers\Tecnologia;

use App\Http\Controllers\Controller;
use App\Services\Tecnologia\PainelTi;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Tecnologia › Painel de TI (pedido do usuário em 11/12/2026): tela cheia para a TV de 55" da TI, sem o menu do portal.
 * A página se atualiza sozinha (`?parcial=1` a cada 30 s troca só o conteúdo) e o relógio anda no navegador.
 */
class PainelTiController extends Controller
{
    public function __invoke(Request $request, PainelTi $painel): View
    {
        $u = $request->user();
        // Os dados são da Tecnologia: quem não enxerga a unidade (ex.: administrador só de outra área) não abre.
        abort_unless(PainelTi::podeVer($u), 403, 'O Painel de TI mostra os chamados da Tecnologia, e você não tem perfil nessa unidade.');

        $dados = $painel->dados($u);

        return view($request->boolean('parcial') ? 'tecnologia.painel._conteudo' : 'tecnologia.painel.index', $dados);
    }
}
