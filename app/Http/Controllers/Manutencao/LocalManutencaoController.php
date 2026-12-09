<?php

namespace App\Http\Controllers\Manutencao;

use App\Http\Controllers\Controller;
use App\Models\Edificacao;
use App\Models\Manutencao\LocalManutencao;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Support\AcessoOs;
use App\Support\Unidades;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Ordens de serviço › Locais (pedido do usuário em 09/12/2026): salas, banheiros, escritórios… Cadastro dos
 * administradores, por unidade (escopo TemUnidade: cada um vê as suas + "Todas"). Na SS, o campo "Local" diz onde é o
 * serviço — sozinho ou junto da máquina/ativo/ferramenta/item de TI (SolicitacaoController). Desativado, nunca excluído.
 */
class LocalManutencaoController extends Controller
{
    public function index(Request $request): View
    {
        $situacao = (string) $request->input('situacao', '');
        $busca = trim((string) $request->input('busca', ''));
        $tipo = trim((string) $request->input('tipo', ''));
        [$unidades, $unidade] = AcessoOs::filtroUnidade($request->user(), $request->query('unidade'));
        $daUnidade = fn ($q) => $q->when($unidade !== '', fn ($w) => $w->whereIn('unidade', [$unidade, 'ambos']));
        $consulta = LocalManutencao::tap($daUnidade)->with('edificacao.planta')
            ->when($situacao === 'inativos', fn ($q) => $q->where('ativo', false), fn ($q) => $q->where('ativo', true))
            ->when($tipo !== '', fn ($q) => $q->where('tipo', $tipo))
            ->when($busca !== '', fn ($q) => $q->where(fn ($w) => $w->where('codigo', 'like', "%{$busca}%")->orWhere('nome', 'like', "%{$busca}%")
                ->orWhere('andar', 'like', "%{$busca}%")->orWhere('observacao', 'like', "%{$busca}%")))
            ->withCount(['ordensServico as os_abertas' => fn ($q) => $q->whereIn('status', OrdemServico::STATUS_ABERTOS)]);

        return view('manutencao.cadastros.locais', [
            'locais' => $consulta->orderBy('codigo')->paginate(50)->withQueryString(),
            'situacao' => $situacao, 'busca' => $busca, 'tipo' => $tipo, 'tipos' => $this->tipos(),
            'totais' => ['ativos' => LocalManutencao::tap($daUnidade)->where('ativo', true)->count(),
                'inativos' => LocalManutencao::tap($daUnidade)->where('ativo', false)->count()],
            'unidades' => $unidades, 'unidade' => $unidade,
            'podeAbrirSs' => AcessoOs::podeSolicitar($request->user()),
        ]);
    }

    public function form(Request $request, ?int $local = null): View
    {
        $l = $local ? LocalManutencao::findOrFail($local) : new LocalManutencao(['ativo' => true]);

        return view('manutencao.cadastros.local', [
            'l' => $l,
            'tipos' => $this->tipos(),
            'edificacoes' => $this->edificacoes($l),
            'centros' => AcessoOs::centrosCusto(),
            // Chamados do local que o usuário pode ver (os mais recentes primeiro).
            'chamados' => $l->exists ? AcessoOs::filtrar(OrdemServico::query(), $request->user())->where('local_id', $l->id)
                ->orderByDesc('id')->limit(30)->get() : collect(),
            'pendentes' => $l->exists ? AcessoOs::filtrar(SolicitacaoServico::query(), $request->user())->where('local_id', $l->id)
                ->where('status', 'pendente')->orderByDesc('id')->get() : collect(),
            'podeAbrirSs' => AcessoOs::podeSolicitar($request->user()),
        ]);
    }

    public function salvar(Request $request, ?int $local = null): RedirectResponse
    {
        $l = $local ? LocalManutencao::findOrFail($local) : new LocalManutencao;
        $request->merge(['codigo' => mb_strtoupper(trim((string) $request->input('codigo')))]);
        $dados = $request->validate([
            'unidade' => Unidades::regras($request->user(), $l->exists ? $l->unidade : null),
            'codigo' => ['required', 'string', 'max:30', Rule::unique('os_locais', 'codigo')->ignore($l->id)],
            'nome' => ['required', 'string', 'max:120'],
            'tipo' => ['required', 'string', 'max:60'],
            'edificacao_id' => ['nullable', 'integer', Rule::exists('edificacoes', 'id')],
            'andar' => ['nullable', 'string', 'max:30'],
            'centro_custo' => ['nullable', 'string', 'max:20'],
            'observacao' => ['nullable', 'string', 'max:500'],
            'ativo' => ['required', 'boolean'],
        ], [
            'codigo.required' => 'Informe o código.', 'codigo.unique' => 'Já existe um local com esse código.',
            'nome.required' => 'Informe o nome.', 'tipo.required' => 'Informe o tipo (ex.: Banheiro).',
        ]);
        $cc = trim((string) ($dados['centro_custo'] ?? ''));
        if ($cc !== '' && ! AcessoOs::centroCustoExiste($cc)) {
            throw ValidationException::withMessages(['centro_custo' => 'Escolha um centro de custo da lista.']);
        }
        // Edificação: só uma das que a pessoa enxerga (a que o local já tinha continua aceita).
        $edificacao = $dados['edificacao_id'] ?? null;
        if ($edificacao && ! $this->edificacoes($l)->contains('id', (int) $edificacao)) {
            throw ValidationException::withMessages(['edificacao_id' => 'Escolha uma edificação da lista.']);
        }
        $dados['centro_custo'] = $cc !== '' ? $cc : null;
        $dados['tipo'] = trim($dados['tipo']);
        $dados['andar'] = trim((string) ($dados['andar'] ?? '')) ?: null;
        $l->fill($dados)->save();

        return redirect()->route('os.cadastros.locais')->with('ok', "Local {$l->codigo} salvo.");
    }

    /** Tipos sugeridos + os já usados (para todos escreverem "Banheiro" do mesmo jeito). */
    private function tipos(): Collection
    {
        return collect(LocalManutencao::TIPOS)->merge(LocalManutencao::withoutGlobalScopes()->whereNotNull('tipo')
            ->select('tipo')->distinct()->limit(200)->pluck('tipo'))
            ->map(fn ($t) => trim((string) $t))->filter()->unique(fn ($t) => mb_strtolower($t))->sort()->values();
    }

    /** Edificações ATIVAS que a pessoa enxerga (escopo de unidade) + a que o local já tem. */
    private function edificacoes(LocalManutencao $l): Collection
    {
        return Edificacao::with(['planta' => fn ($q) => $q->withoutGlobalScopes()])
            ->where(fn ($q) => $q->where('ativo', true)->when($l->edificacao_id, fn ($w) => $w->orWhere('id', $l->edificacao_id)))
            ->orderBy('nome')->get();
    }
}
