<?php

namespace App\Http\Controllers\Compras;

use App\Http\Controllers\Controller;
use App\Models\Sincronizacao;
use App\Services\Compras\ApelidosCompras;
use App\Services\Compras\FiltroPedidosCompra;
use App\Services\Compras\PainelPedidosCompra;
use App\Services\Compras\TagsPedidosCompra;
use App\Services\Compras\VisaoCentroCusto;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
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

    /**
     * Visão por centro de custo: abre no mês atual e no CC da Tecnologia; mês, CC e lado (origem/destino) pela URL.
     */
    public function centroCusto(Request $request, VisaoCentroCusto $visao): View
    {
        $centros = $visao->centros();
        $centro = (string) $request->query('cc', '');
        if (! array_key_exists($centro, $centros)) {
            $centro = VisaoCentroCusto::centroPadrao($centros);
        }
        $fuso = PainelPedidosCompra::fuso();
        $mesTexto = (string) $request->query('mes', '');
        $mes = preg_match('/^\d{4}-\d{2}$/', $mesTexto) ? CarbonImmutable::createFromFormat('!Y-m', $mesTexto, $fuso) : CarbonImmutable::now($fuso)->startOfMonth();
        $lado = array_key_exists((string) $request->query('lado'), VisaoCentroCusto::LADOS) ? (string) $request->query('lado') : 'origem';

        return view('compras.centro-custo.index', [
            'centros' => $centros, 'centro' => $centro, 'mes' => $mes, 'lado' => $lado,
            'dados' => $centro !== null ? $visao->dados($centro, $mes, $lado) : null,
            'ultimaSincronizacao' => Sincronizacao::where('chave', 'pedidos_compra_protheus')->where('situacao', 'sucesso')
                ->latest('iniciado_em')->value('iniciado_em'),
        ]);
    }

    /** Grava os apelidos (fornecedor + produto) do quadro e volta para a tela de onde veio. */
    public function salvarApelidos(Request $request, ApelidosCompras $apelidos): RedirectResponse
    {
        $dados = $request->validate([
            'itens' => ['required', 'array', 'max:200'],
            'itens.*.fornecedor' => ['required', 'string', 'max:10'],
            'itens.*.loja' => ['required', 'string', 'max:4'],
            'itens.*.produto' => ['required', 'string', 'max:30'],
            'itens.*.apelido' => ['nullable', 'string', 'max:'.ApelidosCompras::MAX],
        ], ['itens.*.apelido.max' => 'O apelido pode ter até '.ApelidosCompras::MAX.' caracteres.']);
        $mudaram = $apelidos->salvar(array_values($dados['itens']));

        return redirect()->back(fallback: route('compras.pedidos.index'))
            ->with('ok', $mudaram ? 'Apelido salvo.' : 'Nenhuma alteração no apelido.');
    }

    /** Inclui UMA tag no pedido (JSON para a tela; sem JavaScript, volta para a tela de onde veio). */
    public function incluirTag(Request $request, TagsPedidosCompra $tags): JsonResponse|RedirectResponse
    {
        $dados = $request->validate([
            'filial' => ['required', 'string', 'max:8'],
            'numero' => ['required', 'string', 'max:10'],
            'tag' => ['required', 'string', 'max:'.TagsPedidosCompra::MAX],
        ], ['tag.required' => 'Informe a tag.', 'tag.max' => 'A tag pode ter até '.TagsPedidosCompra::MAX.' caracteres.']);
        try {
            $nova = $tags->incluir($dados['filial'], $dados['numero'], $dados['tag']);
        } catch (\InvalidArgumentException $e) {
            return $request->expectsJson() ? response()->json(['erro' => $e->getMessage()], 422) : back()->with('erro', $e->getMessage());
        }
        $mensagem = $nova ? 'Tag incluída.' : 'O pedido já tem essa tag.';
        if ($request->expectsJson()) {
            return response()->json(['ok' => $mensagem, 'tags' => $this->tagsJson($tags, $dados['filial'], $dados['numero'])]);
        }

        return redirect()->back(fallback: route('compras.pedidos.index'))->with('ok', $mensagem);
    }

    /** Remove uma tag do pedido (fica guardada como removida). */
    public function removerTag(Request $request, int $tag, TagsPedidosCompra $tags): JsonResponse|RedirectResponse
    {
        $removida = $tags->remover($tag);
        if ($request->expectsJson()) {
            return response()->json(['ok' => 'Tag removida.',
                'tags' => $removida ? $this->tagsJson($tags, $removida->c7_filial, $removida->c7_num) : []]);
        }

        return redirect()->back(fallback: route('compras.pedidos.index'))->with('ok', 'Tag removida.');
    }

    private function tagsJson(TagsPedidosCompra $tags, string $filial, string $numero): array
    {
        $lista = $tags->dosPedidos([(object) ['c7_filial' => $filial, 'c7_num' => $numero]])[TagsPedidosCompra::chave($filial, $numero)] ?? [];

        return array_map(fn ($t) => $t + ['remover' => route('compras.tags.remover', $t['id'])], $lista);
    }

    /** Página do pedido (filial opcional na URL; sem ela, o primeiro pedido com esse número). */
    public function show(Request $request, PainelPedidosCompra $painel, string $numero): View
    {
        $dados = $painel->pedido(trim((string) $request->query('filial', '')), trim($numero));
        abort_if($dados === null, 404);

        return view('compras.pedidos.show', $dados);
    }
}
