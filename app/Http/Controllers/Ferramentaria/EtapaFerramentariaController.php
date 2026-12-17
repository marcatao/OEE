<?php

namespace App\Http\Controllers\Ferramentaria;

use App\Http\Controllers\Controller;
use App\Models\Ferramentaria\EtapaFerramentaria;
use App\Support\AcessoFerramentaria;
use App\Support\Unidades;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Ferramentaria › Etapas (pedido do usuário em 17/12/2026): ordem, nome e situação; incluir novas. Só as ativas aparecem
 * na 2ª aprovação e no painel, na ordem do cadastro. Desativada, nunca excluída.
 */
class EtapaFerramentariaController extends Controller
{
    public function index(Request $request): View
    {
        AcessoFerramentaria::exigir($request->user());
        $etapas = EtapaFerramentaria::withoutGlobalScopes()->whereIn('unidade', ['ferramentaria', 'ambos'])->naOrdem()->withCount(['componentes as em_uso' => fn ($q) => $q->whereNull('concluida_em')])->get();

        return view('ferramentaria.etapas', [
            'etapas' => $etapas,
            'proximaOrdem' => (int) ($etapas->max('ordem') ?? 0) + 1,
            'podeCadastrar' => AcessoFerramentaria::podeCadastrar($request->user()),
        ]);
    }

    public function salvar(Request $request, ?int $etapa = null): RedirectResponse
    {
        AcessoFerramentaria::exigir($request->user());
        $e = $etapa ? EtapaFerramentaria::findOrFail($etapa) : new EtapaFerramentaria;
        $request->merge(['nome' => mb_strtoupper(trim((string) $request->input('nome')))]);
        if (! $e->exists && ! $request->filled('unidade')) {
            $request->merge(['unidade' => 'ferramentaria']);
        }
        $dados = $request->validate([
            'unidade' => Unidades::regras($request->user(), $e->exists ? $e->unidade : 'ferramentaria'),
            'ordem' => ['required', 'integer', 'min:1', 'max:999'],
            'nome' => ['required', 'string', 'max:60'],
            'ativo' => ['required', 'boolean'],
        ], ['ordem.required' => 'Informe a ordem.', 'nome.required' => 'Informe o nome da etapa.']);
        $e->fill($dados)->save();

        return redirect()->route('ferramentaria.etapas')->with('ok', "Etapa {$e->nome} salva.");
    }
}
