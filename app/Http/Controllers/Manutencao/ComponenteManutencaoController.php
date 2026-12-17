<?php

namespace App\Http\Controllers\Manutencao;

use App\Http\Controllers\Controller;
use App\Models\Manutencao\ComponenteManutencao;
use App\Models\Manutencao\ComponenteOs;
use App\Models\Manutencao\OrdemServico;
use App\Models\Maquina;
use App\Support\AcessoFerramentaria;
use App\Support\AcessoOs;
use App\Support\Unidades;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Ordens de serviço › Componentes (pedido do usuário em 04/12/2026): "submáquinas" que entram nas OS (box
 * "Componentes" da OS). Cadastro dos administradores, por unidade (escopo TemUnidade: cada um vê as suas + "Todas");
 * opcionalmente ligado à máquina de que faz parte (da mesma unidade). Desativado, nunca excluído.
 */
class ComponenteManutencaoController extends Controller
{
    public function index(Request $request): View
    {
        $situacao = (string) $request->input('situacao', '');
        $busca = trim((string) $request->input('busca', ''));
        $maquina = $request->integer('maquina') ?: null;
        [$unidades, $unidade] = AcessoOs::filtroUnidade($request->user(), $request->query('unidade'));
        // Ferramentaria › Componentes (17/12/2026): o mesmo cadastro, já na unidade Ferramentaria.
        $ferr = self::daFerramentaria($request);
        if ($ferr) {
            [$unidades, $unidade] = [['ferramentaria'], 'ferramentaria'];
        }
        $daUnidade = fn ($q) => $q->when($unidade !== '', fn ($w) => $w->whereIn('unidade', [$unidade, 'ambos']));
        // Na Ferramentaria, também para o Solicitante (que não tem a unidade nos cadastros).
        $base = fn () => ($ferr ? ComponenteManutencao::withoutGlobalScopes() : ComponenteManutencao::query())->tap($daUnidade);
        $consulta = $base()->with('maquina')
            ->when($situacao === 'inativos', fn ($q) => $q->where('ativo', false), fn ($q) => $q->where('ativo', true))
            ->when($maquina, fn ($q) => $q->where('maquina_id', $maquina))
            ->when($busca !== '', fn ($q) => $q->where(fn ($w) => $w->where('codigo', 'like', "%{$busca}%")->orWhere('descricao', 'like', "%{$busca}%")))
            // OS abertas em que o componente está em andamento.
            ->withCount(['nasOrdens as em_os' => fn ($q) => $q->whereNull('excluido_em')->where('situacao', 'andamento')
                ->whereHas('ordemServico', fn ($o) => $o->withoutGlobalScopes()->whereIn('status', OrdemServico::STATUS_ABERTOS))]);

        return view('manutencao.cadastros.componentes', [
            'componentes' => $consulta->orderBy('codigo')->paginate(50)->withQueryString(),
            'situacao' => $situacao, 'busca' => $busca, 'maquina' => $maquina,
            'maquinas' => AcessoOs::maquinas(),
            'totais' => ['ativos' => $base()->where('ativo', true)->count(),
                'inativos' => $base()->where('ativo', false)->count()],
            'unidades' => $unidades, 'unidade' => $unidade,
            'ferr' => $ferr, 'podeCadastrar' => ! $ferr || AcessoFerramentaria::podeCadastrar($request->user()),
        ]);
    }

    /** Aberto pelo menu Ferramentaria (rotas ferramentaria.componentes*): exige a unidade Ferramentaria nos perfis. */
    private static function daFerramentaria(Request $request): bool
    {
        if (! $request->routeIs('ferramentaria.*')) {
            return false;
        }
        AcessoFerramentaria::exigir($request->user());

        return true;
    }

    public function form(Request $request, ?int $componente = null): View
    {
        $ferr = self::daFerramentaria($request);
        $c = $componente ? ComponenteManutencao::findOrFail($componente) : new ComponenteManutencao(['ativo' => true] + ($ferr ? ['unidade' => 'ferramentaria'] : []));

        // Máquinas (pedido do usuário em 17/12/2026): as mesmas da abertura de SS, ativas e inativas liberadas, com a situação
        // no nome; a máquina que o componente já tem fica na lista mesmo fora dessa regra.
        $maquinas = AcessoOs::maquinasParaChamado();
        if ($c->maquina_id && ! $maquinas->contains(fn ($m) => (int) $m->id === (int) $c->maquina_id)
            && ($atual = Maquina::withoutGlobalScopes()->find((int) $c->maquina_id, ['id', 'codigo', 'nome', 'centro_custo', 'unidade', 'ativo']))) {
            $maquinas->push($atual);
        }

        return view('manutencao.cadastros.componente', [
            'c' => $c,
            'ferr' => $ferr,
            'maquinas' => $maquinas,
            // OS (que o usuário pode ver) em que o componente entrou, as mais recentes primeiro.
            'usos' => $c->exists ? ComponenteOs::validos()->where('componente_id', $c->id)
                ->whereIn('ordem_servico_id', AcessoOs::filtrar(OrdemServico::query(), $request->user())->select('ordens_servico.id'))
                ->with('ordemServico')->orderByDesc('id')->limit(30)->get() : collect(),
        ]);
    }

    public function salvar(Request $request, ?int $componente = null): RedirectResponse
    {
        $ferr = self::daFerramentaria($request);
        $c = $componente ? ComponenteManutencao::findOrFail($componente) : new ComponenteManutencao;
        if ($ferr && ! $c->exists && ! $request->filled('unidade')) {
            $request->merge(['unidade' => 'ferramentaria']);
        }
        $request->merge(['codigo' => mb_strtoupper(trim((string) $request->input('codigo')))]);
        $dados = $request->validate([
            'unidade' => Unidades::regras($request->user(), $c->exists ? $c->unidade : null),
            'codigo' => ['required', 'string', 'max:30', Rule::unique('os_componentes', 'codigo')->ignore($c->id)],
            'descricao' => ['required', 'string', 'max:150'],
            'maquina_id' => ['nullable', 'integer'],
            'observacao' => ['nullable', 'string', 'max:500'],
            'ativo' => ['required', 'boolean'],
        ], [
            'codigo.required' => 'Informe o código do componente.', 'codigo.unique' => 'Já existe um componente com esse código.',
            'descricao.required' => 'Informe a descrição.',
        ]);
        // Máquina: só uma que o usuário enxerga e da mesma unidade do componente (ou componente/máquina "Todas").
        if (! empty($dados['maquina_id'])) {
            $m = Maquina::find((int) $dados['maquina_id']);
            if (! $m || ($dados['unidade'] !== 'ambos' && ! in_array($m->unidade, [$dados['unidade'], 'ambos'], true))) {
                throw ValidationException::withMessages(['maquina_id' => 'Escolha uma máquina da mesma unidade do componente.']);
            }
        }
        $dados['maquina_id'] = ! empty($dados['maquina_id']) ? (int) $dados['maquina_id'] : null;
        $c->fill($dados)->save();

        return redirect()->route($ferr ? 'ferramentaria.componentes' : 'os.cadastros.componentes')->with('ok', "Componente {$c->codigo} salvo.");
    }
}
