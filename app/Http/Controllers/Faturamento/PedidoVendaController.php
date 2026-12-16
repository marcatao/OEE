<?php

namespace App\Http\Controllers\Faturamento;

use App\Http\Controllers\Controller;
use App\Models\FiltroUsuario;
use App\Models\Sincronizacao;
use App\Services\Faturamento\EtapasPedidoVenda;
use App\Services\Faturamento\FiltroPedidosVenda;
use App\Services\Faturamento\PainelPedidosVenda;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Faturamento › Pedidos de venda: abas Etapas (cartões por etapa, clicáveis, e a lista dos pedidos com o cliente),
 * Movimento do dia (liberado, separado, conferido, faturado em R$) e Funcionários (separado e embalado por pessoa e dia),
 * e a página do pedido (itens com as partes em cada etapa, SC9, serviços do WMS, volumes, notas e tempos de cada etapa).
 * Lê só as tabelas compiladas pela procedure dbo.sp_calcular_etapas_pedidos_venda. Filtros como nos outros relatórios
 * (?parcial=1 troca só a lista; filtros salvos em filtros_usuarios). O mês sempre abre no atual.
 */
class PedidoVendaController extends Controller
{
    public function index(Request $request, PainelPedidosVenda $painel): View
    {
        $usuario = $request->user();
        $salvos = FiltroUsuario::daTela($usuario, FiltroPedidosVenda::TELA)->orderBy('nome')->get();

        // Filtro escolhido na lista > filtro na URL > filtro padrão do usuário > padrão (mês atual, todas as etapas).
        $escolhido = $request->filled('filtro') ? $salvos->firstWhere('id', (int) $request->query('filtro')) : null;
        if (! $escolhido && ! $request->hasAny(FiltroPedidosVenda::PARAMETROS)) {
            $escolhido = $salvos->firstWhere('padrao', true);
        }
        $filtro = $escolhido ? FiltroPedidosVenda::doSalvo($escolhido->filtros, $request->query('mes'))
            : FiltroPedidosVenda::daRequisicao($request);

        $dados = [
            'filtro' => $filtro,
            'cartoes' => $painel->cartoes($filtro),
            'pedidos' => $painel->pedidos($filtro, (int) $request->query('page', 1), route('faturamento.pedidos.index')),
            'ultimaSincronizacao' => Sincronizacao::where('chave', 'pedidos_venda')->where('situacao', 'sucesso')
                ->latest('iniciado_em')->value('iniciado_em'),
        ];
        if ($request->boolean('parcial')) {
            return view('faturamento.pedidos._resultado', $dados);
        }

        return view('faturamento.pedidos.index', $dados + [
            'salvos' => $salvos,
            'escolhido' => $escolhido,
            'etapas' => EtapasPedidoVenda::rotulos(),
            'movimento' => $painel->movimento($filtro),
            'produtividade' => $painel->produtividade($filtro),
        ]);
    }

    /** Página do pedido (filial opcional na URL; sem ela, o pedido com esse número). */
    public function show(Request $request, PainelPedidosVenda $painel, string $numero): View
    {
        $dados = $painel->pedido(trim((string) $request->query('filial', '')), trim($numero));
        abort_if($dados === null, 404);

        return view('faturamento.pedidos.show', $dados + ['numero' => trim($numero)]);
    }

    /** Salva (ou atualiza, se já existir com o mesmo nome) o filtro atual do usuário. O mês não vai junto. */
    public function salvarFiltro(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:80'],
            'padrao' => ['nullable', 'boolean'],
        ], [
            'nome.required' => 'Dê um nome ao filtro.',
            'nome.max' => 'O nome do filtro pode ter até 80 caracteres.',
        ]);

        $usuario = $request->user();
        $filtro = FiltroPedidosVenda::daRequisicao($request);
        $salvo = DB::transaction(function () use ($usuario, $dados, $filtro) {
            if (! empty($dados['padrao'])) {
                FiltroUsuario::daTela($usuario, FiltroPedidosVenda::TELA)->update(['padrao' => false]);
            }

            return FiltroUsuario::updateOrCreate(
                ['usuario_id' => $usuario->id, 'tela' => FiltroPedidosVenda::TELA, 'nome' => trim($dados['nome'])],
                ['filtros' => $filtro->paraSalvar(), 'padrao' => ! empty($dados['padrao'])],
            );
        });

        return redirect()->route('faturamento.pedidos.index', ['filtro' => $salvo->id])->with('ok', "Filtro \"{$salvo->nome}\" salvo.");
    }

    /** Exclui um filtro salvo do próprio usuário. */
    public function excluirFiltro(Request $request, FiltroUsuario $filtro): RedirectResponse
    {
        abort_unless((int) $filtro->usuario_id === (int) $request->user()->id && $filtro->tela === FiltroPedidosVenda::TELA, 404);
        $nome = $filtro->nome;
        $filtro->delete();

        return redirect()->route('faturamento.pedidos.index')->with('ok', "Filtro \"{$nome}\" excluído.");
    }
}
