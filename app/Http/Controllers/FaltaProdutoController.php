<?php

namespace App\Http\Controllers;

use App\Models\FaltaProduto;
use App\Models\FiltroUsuario;
use App\Models\Sincronizacao;
use App\Services\FaltaProdutos\FaltaProdutos;
use App\Services\FaltaProdutos\FiltroFaltaProdutos;
use App\Services\FaltaProdutos\RelatorioFaltasMes;
use App\Support\PlanilhaXlsx;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Produção › Falta de produtos: as faltas da ZB5 (cópia em faltas_produto) com a situação da produção de cada produto
 * (OP, máquina direcionada, apontamento real produzindo) e painéis. Filtros como nos outros relatórios: ao mudar, a
 * tela busca só o resultado (?parcial=1); o usuário salva filtros com nome (filtros_usuarios) e marca um como padrão.
 */
class FaltaProdutoController extends Controller
{
    public function index(Request $request, FaltaProdutos $faltas): View
    {
        $usuario = $request->user();
        $salvos = FiltroUsuario::daTela($usuario, FiltroFaltaProdutos::TELA)->orderBy('nome')->get();

        // Filtro escolhido na lista > filtro na URL > filtro padrão do usuário > em aberto, sem limite de data.
        $escolhido = $request->filled('filtro') ? $salvos->firstWhere('id', (int) $request->query('filtro')) : null;
        if (! $escolhido && ! $request->hasAny(FiltroFaltaProdutos::PARAMETROS)) {
            $escolhido = $salvos->firstWhere('padrao', true);
        }
        $filtro = $escolhido ? FiltroFaltaProdutos::doSalvo($escolhido->filtros) : FiltroFaltaProdutos::daRequisicao($request);

        $dados = $faltas->montar($filtro, max(1, (int) $request->query('page', 1)), route('falta-produtos.index')) + [
            'filtro' => $filtro,
            'ultimaSincronizacao' => Sincronizacao::where('chave', 'faltas_produto')->where('situacao', 'sucesso')
                ->latest('iniciado_em')->value('iniciado_em'),
        ];
        if ($request->boolean('parcial')) {
            return view('producao.falta-produtos._resultado', $dados);
        }

        return view('producao.falta-produtos.index', $dados + [
            'salvos' => $salvos,
            'escolhido' => $escolhido,
            'statusOpcoes' => FaltaProduto::STATUS,
            'producaoOpcoes' => FaltaProdutos::PRODUCAO,
        ]);
    }

    /**
     * Relatório gerencial de um mês (pelo clique no gráfico mês a mês): só os meses com faltas; ?formato=xlsx baixa a
     * planilha com os mesmos filtros por coluna (?c[coluna]=…) que a tela aplica no navegador.
     */
    public function relatorio(Request $request, RelatorioFaltasMes $relatorio): Response|View
    {
        $meses = $relatorio->meses();
        $mes = (string) $request->query('mes', '');
        if (! isset($meses[$mes])) {
            $mes = (string) (array_key_first($meses) ?? CarbonImmutable::now(FiltroFaltaProdutos::fuso())->format('Y-m'));
        }
        $filtros = array_map('strval', array_filter((array) $request->query('c', []), 'is_scalar'));
        $dados = $relatorio->montar($mes, $request->query('formato') === 'xlsx' ? $filtros : []);

        if ($request->query('formato') === 'xlsx') {
            return $this->planilha($dados, $filtros);
        }

        return view('producao.falta-produtos.relatorio', $dados + [
            'meses' => $meses,
            'nomeMes' => RelatorioFaltasMes::nomeMes($mes),
            'colunas' => RelatorioFaltasMes::COLUNAS,
            'origens' => RelatorioFaltasMes::ORIGENS,
            'filtros' => $filtros,
        ]);
    }

    /** Planilha .xlsx do relatório: aba "Produtos" (com os filtros aplicados) e aba "Resumo". */
    private function planilha(array $dados, array $filtros): Response
    {
        $nomeMes = RelatorioFaltasMes::nomeMes($dados['mes']);
        $cab = fn (string $t) => ['valor' => $t, 'estilo' => 'cabecalho'];
        $total = fn ($v) => ['valor' => $v, 'estilo' => 'total'];
        $horas = fn (?float $m) => $m === null ? '' : round($m / 60, 1);

        $linhas = [[['valor' => 'Falta de produtos — '.$nomeMes, 'estilo' => 'titulo']]];
        $aplicados = collect($filtros)->filter(fn ($v) => trim($v) !== '')
            ->map(fn ($v, $c) => (RelatorioFaltasMes::COLUNAS[$c][0] ?? $c).': '.$v)->implode(' · ');
        $linhas[] = ['Gerado em '.now(FiltroFaltaProdutos::fuso())->format('d/m/Y H:i').($aplicados !== '' ? ' · Filtros: '.$aplicados : '')];
        $linhas[] = [];
        $linhas[] = array_map($cab, ['Produto', 'Descrição', 'Tipo', 'Grupo', 'Origem', 'Faltas', 'Em aberto', 'Qtd. solicitada',
            'Qtd. atendida', 'Saldo', '% atendido', 'Pedidos', 'Valor dos pedidos (R$)', 'Valor do item (R$)',
            'Entrega média (h)', 'Maior entrega (h)', 'Clientes']);
        foreach ($dados['linhas'] as $l) {
            $linhas[] = [$l['codigo'], $l['descricao'], $l['tipo'], $l['grupo'], RelatorioFaltasMes::ORIGENS[$l['importado']],
                $l['faltas'], $l['abertas'], $l['solicitada'], $l['atendida'], $l['saldo'],
                $l['atendimento_pct'] === null ? '' : ['valor' => $l['atendimento_pct'], 'estilo' => 'pct'],
                $l['pedidos'], round($l['valor_pedidos'], 2), round($l['valor_itens'], 2),
                $horas($l['tempo_medio']), $horas($l['tempo_maximo']), $l['clientes']];
        }
        $r = $dados['resumo'];
        $linhas[] = [$total('Total ('.$r['produtos'].' produtos)'), '', '', '', '', $total($r['faltas']), $total($r['abertas']),
            $total($r['solicitada']), $total($r['atendida']), $total($r['saldo']),
            $r['atendimento_pct'] === null ? '' : ['valor' => $r['atendimento_pct'], 'estilo' => 'pct_total'],
            $total($r['pedidos']), $total(round($r['valor_pedidos'], 2)), $total(round($r['valor_itens'], 2)),
            $total($horas($r['tempo_medio'])), $total($horas($r['tempo_maximo'])), ''];
        $linhas[] = [];
        $linhas[] = ['Valor dos pedidos = ZB5_VLPED, valor TOTAL de cada pedido, somado uma vez por pedido (o total não é a soma das linhas).'];

        $resumo = [[['valor' => 'Resumo — '.$nomeMes, 'estilo' => 'titulo']], []];
        foreach (['por_tipo' => 'Por tipo de produto', 'por_grupo' => 'Por grupo (10 maiores)', 'por_origem' => 'Importado × nacional'] as $chave => $titulo) {
            $resumo[] = [$total($titulo)];
            $resumo[] = array_map($cab, ['Nome', 'Produtos', 'Faltas', 'Pedidos', 'Valor dos pedidos (R$)', 'Entrega média (h)']);
            foreach ($dados[$chave] as $g) {
                $resumo[] = [$g['rotulo'] ?? $g['nome'], $g['produtos'], $g['faltas'], $g['pedidos'], round($g['valor'], 2), $horas($g['tempo_medio'])];
            }
            $resumo[] = [];
        }
        if ($dados['clientes']) {
            $resumo[] = [$total('Clientes mais afetados')];
            $resumo[] = array_map($cab, ['Cliente', 'Produtos', 'Faltas', 'Pedidos', 'Valor dos pedidos (R$)']);
            foreach ($dados['clientes'] as $c) {
                $resumo[] = [$c['nome'], $c['produtos'], $c['faltas'], $c['pedidos'], round($c['valor'], 2)];
            }
        }

        return (new PlanilhaXlsx)
            ->aba('Produtos', $linhas, [14, 40, 7, 9, 14, 8, 9, 13, 13, 10, 10, 9, 18, 16, 14, 14, 40])
            ->aba('Resumo', $resumo, [36, 10, 10, 10, 20, 16])
            ->download('falta-de-produtos-'.$dados['mes'].'.xlsx');
    }

    /** Salva (ou atualiza, se já existir com o mesmo nome) o filtro atual do usuário. */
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
        $filtro = FiltroFaltaProdutos::daRequisicao($request);
        $salvo = DB::transaction(function () use ($usuario, $dados, $filtro) {
            if (! empty($dados['padrao'])) {
                FiltroUsuario::daTela($usuario, FiltroFaltaProdutos::TELA)->update(['padrao' => false]);
            }

            return FiltroUsuario::updateOrCreate(
                ['usuario_id' => $usuario->id, 'tela' => FiltroFaltaProdutos::TELA, 'nome' => trim($dados['nome'])],
                ['filtros' => $filtro->paraSalvar(), 'padrao' => ! empty($dados['padrao'])],
            );
        });

        return redirect()->route('falta-produtos.index', ['filtro' => $salvo->id])->with('ok', "Filtro \"{$salvo->nome}\" salvo.");
    }

    /** Exclui um filtro salvo do próprio usuário. */
    public function excluirFiltro(Request $request, FiltroUsuario $filtro): RedirectResponse
    {
        abort_unless((int) $filtro->usuario_id === (int) $request->user()->id && $filtro->tela === FiltroFaltaProdutos::TELA, 404);
        $nome = $filtro->nome;
        $filtro->delete();

        return redirect()->route('falta-produtos.index')->with('ok', "Filtro \"{$nome}\" excluído.");
    }
}
