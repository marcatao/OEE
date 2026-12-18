<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Controller;
use App\Models\Sincronizacao;
use App\Services\Compras\FiltroPedidosCompra;
use App\Services\Compras\PainelPedidosCompra;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Compras › Pedidos de compra (18/12/2026; por enquanto só o Administrador de Tecnologia): painel com os cartões
 * (pendentes, faltam aprovação, aprovados, atrasados, encerrados, rejeitados), "quem pode aprovar" e a lista; página do
 * pedido com itens e a alçada. Lê só as cópias da procedure dbo.sp_sincronizar_pedidos_compra (?parcial=1 troca só o
 * resultado).
 */
class PedidoCompraController extends Controller
{
    public function index(Request $request, PainelPedidosCompra $painel): View
    {
        $filtro = FiltroPedidosCompra::daRequisicao($request);
        $pedidos = $painel->pedidos($filtro);

        $dados = [
            'filtro' => $filtro,
            'cartoes' => $painel->cartoes($pedidos, $filtro),
            'lista' => $painel->lista($pedidos, $filtro, (int) $request->query('page', 1), route('compras.pedidos.index')),
            'aprovadores' => $painel->quemPodeAprovar($pedidos),
            'ultimaSincronizacao' => Sincronizacao::where('chave', 'pedidos_compra_protheus')->where('situacao', 'sucesso')
                ->latest('iniciado_em')->value('iniciado_em'),
        ];

        return view($request->boolean('parcial') ? 'compras.pedidos._resultado' : 'compras.pedidos.index', $dados);
    }

    /** Página do pedido (filial opcional na URL; sem ela, o primeiro pedido com esse número). */
    public function show(Request $request, PainelPedidosCompra $painel, string $numero): View
    {
        $dados = $painel->pedido(trim((string) $request->query('filial', '')), trim($numero));
        abort_if($dados === null, 404);

        return view('compras.pedidos.show', $dados);
    }
}
