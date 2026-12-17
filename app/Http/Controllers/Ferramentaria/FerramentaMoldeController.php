<?php

namespace App\Http\Controllers\Ferramentaria;

use App\Http\Controllers\Controller;
use App\Models\Ferramentaria\FerramentaMolde;
use App\Models\Manutencao\OrdemServico;
use App\Support\AcessoFerramentaria;
use App\Support\AcessoOs;
use App\Support\Unidades;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Ferramentaria › Ferramentas / moldes (pedido do usuário em 17/12/2026): cadastro do portal (unidade, código,
 * descrição, observação, situação), usado no "Ferramenta / molde" da SS da Ferramentaria. Consulta para os perfis da
 * Ferramentaria; incluir/editar só o Administrador de Ferramentaria. Desativado, nunca excluído.
 */
class FerramentaMoldeController extends Controller
{
    public const SITUACOES = ['ativos' => 'Ativos', 'inativos' => 'Inativos', 'todos' => 'Todos'];

    public function index(Request $request): View
    {
        AcessoFerramentaria::exigir($request->user());
        $situacao = array_key_exists((string) $request->query('situacao'), self::SITUACOES) ? (string) $request->query('situacao') : 'ativos';
        $busca = trim((string) $request->input('busca', ''));
        // O Solicitante de Ferramentaria não tem a unidade nos cadastros (só abre SS): a lista é sempre a da Ferramentaria.
        $base = fn () => FerramentaMolde::withoutGlobalScopes()->whereIn('unidade', ['ferramentaria', 'ambos']);
        $consulta = $base()
            ->when($situacao === 'ativos', fn ($q) => $q->where('ativo', true))
            ->when($situacao === 'inativos', fn ($q) => $q->where('ativo', false))
            ->when($busca !== '', fn ($q) => $q->where(fn ($w) => $w->where('codigo', 'like', "%{$busca}%")
                ->orWhere('descricao', 'like', "%{$busca}%")->orWhere('observacao', 'like', "%{$busca}%")));

        return view('ferramentaria.ferramentas', [
            'ferramentas' => $consulta->orderBy('codigo')->paginate(50)->withQueryString(),
            'situacao' => $situacao, 'busca' => $busca,
            'totais' => ['ativos' => $base()->where('ativo', true)->count(), 'inativos' => $base()->where('ativo', false)->count()],
            'podeCadastrar' => AcessoFerramentaria::podeCadastrar($request->user()),
        ]);
    }

    public function form(Request $request, ?int $ferramenta = null): View
    {
        AcessoFerramentaria::exigir($request->user());
        $f = $ferramenta ? FerramentaMolde::findOrFail($ferramenta) : new FerramentaMolde(['ativo' => true, 'unidade' => 'ferramentaria']);

        return view('ferramentaria.ferramenta', [
            'f' => $f,
            // Chamados da ferramenta/molde que o usuário pode ver (os mais recentes primeiro).
            'chamados' => $f->exists ? AcessoOs::filtrar(OrdemServico::query(), $request->user())->where('ferramenta_molde_id', $f->id)
                ->orderByDesc('id')->limit(30)->get() : collect(),
        ]);
    }

    public function salvar(Request $request, ?int $ferramenta = null): RedirectResponse
    {
        AcessoFerramentaria::exigir($request->user());
        $f = $ferramenta ? FerramentaMolde::findOrFail($ferramenta) : new FerramentaMolde;
        $request->merge(['codigo' => mb_strtoupper(trim((string) $request->input('codigo')))]);
        if (! $f->exists && ! $request->filled('unidade')) {
            $request->merge(['unidade' => 'ferramentaria']);
        }
        $dados = $request->validate([
            'unidade' => Unidades::regras($request->user(), $f->exists ? $f->unidade : 'ferramentaria'),
            'codigo' => ['required', 'string', 'max:30', Rule::unique('ferr_ferramentas', 'codigo')->ignore($f->id)],
            'descricao' => ['required', 'string', 'max:150'],
            'observacao' => ['nullable', 'string', 'max:500'],
            'ativo' => ['required', 'boolean'],
        ], [
            'codigo.required' => 'Informe o código.', 'codigo.unique' => 'Já existe uma ferramenta/molde com esse código.',
            'descricao.required' => 'Informe a descrição.',
        ]);
        $f->fill($dados)->save();

        return redirect()->route('ferramentaria.ferramentas')->with('ok', "Ferramenta/molde {$f->codigo} salva.");
    }
}
