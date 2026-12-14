<?php

namespace App\Http\Controllers\Tecnologia;

use App\Http\Controllers\Controller;
use App\Models\Estoque\MovimentoEstoque;
use App\Models\Estoque\ProdutoEstoque;
use App\Services\Estoque\MovimentacaoEstoque;
use App\Services\Estoque\RelatorioConsumoEstoque;
use App\Support\AcessoOs;
use App\Support\Unidades;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Tecnologia › Estoque (pedido do usuário em 10/12/2026): estoque simples de consumíveis (toner, cabos, capinhas…),
 * separado de Materiais (almoxarifado/Protheus) e do Inventário de TI. Lista com filtros e abas Ativos/Inativos,
 * cadastro e histórico de movimentações. Quantidade só pela regra única MovimentacaoEstoque.
 */
class EstoqueController extends Controller
{
    public function __construct(private MovimentacaoEstoque $movimentacao) {}

    public function index(Request $request): View
    {
        // Situação (14/12/2026): Todos (padrão), Ativos ou Inativos; os inativos ficam sempre abaixo dos ativos.
        $situacao = in_array($request->input('situacao'), ['ativos', 'inativos'], true) ? (string) $request->input('situacao') : '';
        $busca = trim((string) $request->input('busca', ''));
        $zerados = $request->boolean('zerados');
        [$unidades, $unidade] = AcessoOs::filtroUnidade($request->user(), $request->query('unidade'));
        $daUnidade = fn ($q) => $q->when($unidade !== '', fn ($w) => $w->whereIn('unidade', [$unidade, 'ambos']));
        $consulta = ProdutoEstoque::tap($daUnidade)
            ->when($situacao === 'inativos', fn ($q) => $q->where('ativo', false))
            ->when($situacao === 'ativos', fn ($q) => $q->where('ativo', true))
            ->when($zerados, fn ($q) => $q->where('quantidade', 0))
            ->when($busca !== '', fn ($q) => $q->where(fn ($w) => $w->where('descricao', 'like', "%{$busca}%")
                ->orWhere('marca', 'like', "%{$busca}%")->orWhere('centro_custo', 'like', "%{$busca}%")));

        return view('estoque.index', [
            'produtos' => $consulta->orderByDesc('ativo')->orderBy('descricao')->orderBy('id')->paginate(50)->withQueryString(),
            'situacao' => $situacao, 'busca' => $busca, 'zerados' => $zerados,
            'totais' => [
                'ativos' => ProdutoEstoque::tap($daUnidade)->where('ativo', true)->count(),
                'inativos' => ProdutoEstoque::tap($daUnidade)->where('ativo', false)->count(),
                'zerados' => ProdutoEstoque::tap($daUnidade)->where('ativo', true)->where('quantidade', 0)->count(),
            ],
            'centros' => $this->centros(),
            'unidades' => $unidades, 'unidade' => $unidade,
            'podeCadastrar' => $request->user()->areasAdministradas() !== [],
        ]);
    }

    /**
     * Relatório de consumo por centro de custo (14/12/2026): página pronta para imprimir ou salvar em PDF pelo navegador
     * (A4, sem menu). Período padrão = mês atual; unidade = as do login.
     */
    public function relatorio(Request $request, RelatorioConsumoEstoque $relatorio): View
    {
        $fuso = config('oee.fuso_exibicao');
        $hoje = CarbonImmutable::now($fuso);
        $data = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? CarbonImmutable::parse($v, $fuso) : null;
        $de = ($data($request->query('de')) ?? $hoje->startOfMonth())->startOfDay();
        $ate = ($data($request->query('ate')) ?? $hoje)->startOfDay();
        if ($ate < $de) {
            [$de, $ate] = [$ate, $de];
        }
        [$unidades, $unidade] = AcessoOs::filtroUnidade($request->user(), $request->query('unidade'));

        return view('estoque.relatorio', [
            'de' => $de, 'ate' => $ate, 'unidades' => $unidades, 'unidade' => $unidade,
            'dados' => $relatorio->porCentroCusto($de->utc(), $ate->addDay()->utc(), $unidade ?: null, $unidades),
        ]);
    }

    public function form(Request $request, ?int $produto = null): View
    {
        $p = $produto ? ProdutoEstoque::findOrFail($produto) : new ProdutoEstoque(['ativo' => true, 'unidade' => $this->unidadePadrao($request)]);

        return view('estoque.form', [
            'p' => $p,
            'centros' => $this->centros(),
            'podeEditar' => $p->exists ? $p->podeEditar($request->user()) : $request->user()->areasAdministradas() !== [],
            'movimentos' => $p->exists ? MovimentoEstoque::where('produto_id', $p->id)->with(['usuario', 'ordemServico'])
                ->orderByDesc('id')->paginate(30)->withQueryString() : null,
        ]);
    }

    public function salvar(Request $request, ?int $produto = null): RedirectResponse
    {
        $p = $produto ? ProdutoEstoque::findOrFail($produto) : new ProdutoEstoque;
        abort_unless($p->exists ? $p->podeEditar($request->user()) : $request->user()->areasAdministradas() !== [], 403,
            'Só o administrador da unidade do produto pode editar.');
        $dados = $request->validate([
            'unidade' => Unidades::regras($request->user(), $p->exists ? $p->unidade : null),
            'descricao' => ['required', 'string', 'max:200'],
            'quantidade' => ['required', 'integer', 'min:0', 'max:1000000'],
            'quantidade_lida' => ['nullable', 'integer'],
            'marca' => ['nullable', 'string', 'max:100'],
            'valor_unitario' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'centro_custo' => ['required', 'string', 'max:20', Rule::in($this->centros()->map(fn ($c) => $c->codigo())->push((string) $p->centro_custo)->filter()->all())],
            'observacao' => ['nullable', 'string', 'max:500'],
            'ativo' => ['required', 'boolean'],
        ], [
            'descricao.required' => 'Informe o produto / descrição.', 'quantidade.required' => 'Informe a quantidade.',
            'quantidade.min' => 'A quantidade não pode ser negativa.', 'quantidade.integer' => 'A quantidade é um número inteiro.',
            'centro_custo.required' => 'Escolha o centro de custo.', 'centro_custo.in' => 'Centro de custo não encontrado.',
        ]);
        $campos = ['unidade' => $dados['unidade'], 'descricao' => mb_strtoupper(trim($dados['descricao'])),
            'marca' => trim((string) ($dados['marca'] ?? '')) ?: null, 'valor_unitario' => $dados['valor_unitario'] ?? null,
            'centro_custo' => trim($dados['centro_custo']), 'observacao' => $dados['observacao'] ?? null, 'ativo' => (bool) $dados['ativo']];
        $nova = (int) $dados['quantidade'];

        if (! $p->exists) {
            $this->movimentacao->cadastrar($p->fill($campos), $nova, $request->user());

            return redirect()->route('estoque.edit', $p)->with('ok', "Produto {$p->descricao} cadastrado com {$nova} em estoque.");
        }

        // Quantidade mudada no formulário = ajuste manual; se outra pessoa (ou uma OS) mexeu enquanto editava, avisa.
        $lida = isset($dados['quantidade_lida']) ? (int) $dados['quantidade_lida'] : (int) $p->quantidade;
        if ($nova !== $lida && (int) $p->quantidade !== $lida) {
            throw ValidationException::withMessages(['quantidade' => "A quantidade mudou enquanto você editava (agora {$p->quantidade}). Confira e salve de novo."]);
        }
        $p->fill($campos)->save();
        if ($nova !== $lida) {
            $this->movimentacao->ajustar($p, $nova, $request->user(), 'Ajuste no cadastro do produto');
        }

        return redirect()->route('estoque.edit', $p)->with('ok', 'Produto salvo.');
    }

    /** Entrada (+N) ou ajuste (a quantidade passa a ser N) pela tela do produto. */
    public function movimentar(Request $request, int $produto): RedirectResponse
    {
        $p = ProdutoEstoque::findOrFail($produto);
        abort_unless($p->podeEditar($request->user()), 403, 'Só o administrador da unidade do produto pode movimentar.');
        $dados = $request->validate([
            'tipo' => ['required', Rule::in(['entrada', 'ajuste'])],
            'quantidade' => ['required', 'integer', 'min:0', 'max:1000000'],
            'observacao' => ['nullable', 'string', 'max:500'],
        ], ['quantidade.required' => 'Informe a quantidade.', 'quantidade.min' => 'A quantidade não pode ser negativa.']);
        if ($dados['tipo'] === 'entrada') {
            $this->movimentacao->entrada($p, (int) $dados['quantidade'], $request->user(), $dados['observacao'] ?? null);
        } else {
            $this->movimentacao->ajustar($p, (int) $dados['quantidade'], $request->user(), $dados['observacao'] ?? null);
        }

        return redirect()->route('estoque.edit', $p)->with('ok', "Estoque atualizado: {$p->quantidade} em mãos.");
    }

    private function centros()
    {
        return AcessoOs::centrosCusto();
    }

    /** Unidade padrão de um produto novo: Tecnologia, se o usuário pode cadastrar nela. */
    private function unidadePadrao(Request $request): string
    {
        $pode = array_keys(Unidades::opcoes($request->user()));

        return in_array('tecnologia', $pode, true) ? 'tecnologia' : ($pode[0] ?? 'tecnologia');
    }
}
