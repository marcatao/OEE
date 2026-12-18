<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Edificacao;
use App\Models\Linha;
use App\Models\Planta;
use App\Support\AcessoOs;
use App\Support\Unidades;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Administração > Plantas e linhas: a estrutura onde as máquinas ficam — Planta (unidade de negócio, ex.: MATRIZ) →
 * Edificação (Galpão 01, Prédio administrativo…; nível novo de 09/12/2026) → Linha → Máquina. A linha sem edificação
 * continua só na planta (as que já existiam). Cadastros são desativados, nunca excluídos.
 */
class EstruturaController extends Controller
{
    private const MENSAGENS = [
        'codigo.required' => 'Informe o código.',
        'nome.required' => 'Informe o nome.',
        'codigo.unique' => 'Esse código já está em uso.',
        'planta_id.required' => 'Escolha a planta.',
        '*.max' => 'Texto muito longo.',
    ];

    public function index(Request $request): View
    {
        // Unidade (18/12/2026): o bloco Manutenção do menu abre só as plantas dela (e as de "Todas").
        [, $unidadeMenu] = AcessoOs::filtroUnidade($request->user(), $request->query('unidade'));

        return view('admin.estrutura', [
            'unidadeMenu' => $unidadeMenu,
            'plantas' => Planta::when($unidadeMenu !== '', fn ($q) => $q->whereIn('unidade', [$unidadeMenu, 'ambos']))->with([
                'edificacoes' => fn ($q) => $q->orderBy('nome'),
                'linhas' => fn ($q) => $q->withCount('maquinas')->orderBy('nome'),
            ])->orderBy('nome')->get(),
        ]);
    }

    public function salvarPlanta(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'unidade' => Unidades::regras($request->user()),
            'codigo' => ['required', 'string', 'max:20', Rule::unique('plantas', 'codigo')],
            'nome' => ['required', 'string', 'max:120'],
        ], self::MENSAGENS);
        $planta = Planta::create($dados + ['ativo' => true]);

        return redirect()->route('admin.estrutura')->with('ok', "Planta {$planta->nome} cadastrada.");
    }

    public function atualizarPlanta(Request $request, Planta $planta): RedirectResponse
    {
        $dados = $request->validate([
            'unidade' => Unidades::regras($request->user(), $planta->unidade),
            'nome' => ['required', 'string', 'max:120'],
            'ativo' => ['required', 'boolean'],
        ], self::MENSAGENS);
        $planta->update($dados);

        return redirect()->route('admin.estrutura')->with('ok', "Planta {$planta->nome} atualizada.");
    }

    public function salvarEdificacao(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'unidade' => Unidades::regras($request->user()),
            'planta_id' => ['required', 'integer', Rule::exists('plantas', 'id')],
            'codigo' => ['required', 'string', 'max:20',
                Rule::unique('edificacoes', 'codigo')->where(fn ($q) => $q->where('planta_id', $request->integer('planta_id')))],
            'nome' => ['required', 'string', 'max:120'],
        ], self::MENSAGENS);
        $edificacao = Edificacao::create($dados + ['ativo' => true]);

        return redirect()->route('admin.estrutura')->with('ok', "Edificação {$edificacao->nome} cadastrada.");
    }

    public function atualizarEdificacao(Request $request, Edificacao $edificacao): RedirectResponse
    {
        $dados = $request->validate([
            'unidade' => Unidades::regras($request->user(), $edificacao->unidade),
            'nome' => ['required', 'string', 'max:120'],
            'ativo' => ['required', 'boolean'],
        ], self::MENSAGENS);
        $edificacao->update($dados);

        return redirect()->route('admin.estrutura')->with('ok', "Edificação {$edificacao->nome} atualizada.");
    }

    public function salvarLinha(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'unidade' => Unidades::regras($request->user()),
            'planta_id' => ['required', 'integer', Rule::exists('plantas', 'id')],
            'edificacao_id' => ['nullable', 'integer', Rule::exists('edificacoes', 'id')],
            'codigo' => ['required', 'string', 'max:20',
                Rule::unique('linhas', 'codigo')->where(fn ($q) => $q->where('planta_id', $request->integer('planta_id')))],
            'nome' => ['required', 'string', 'max:120'],
        ], self::MENSAGENS);
        $this->conferirEdificacao($dados['edificacao_id'] ?? null, (int) $dados['planta_id']);
        $linha = Linha::create($dados + ['ativo' => true]);

        return redirect()->route('admin.estrutura')->with('ok', "Linha {$linha->nome} cadastrada.");
    }

    public function atualizarLinha(Request $request, Linha $linha): RedirectResponse
    {
        $dados = $request->validate([
            'unidade' => Unidades::regras($request->user(), $linha->unidade),
            'nome' => ['required', 'string', 'max:120'],
            'ativo' => ['required', 'boolean'],
            'edificacao_id' => ['nullable', 'integer', Rule::exists('edificacoes', 'id')],
        ], self::MENSAGENS);
        // Edificação: só uma da MESMA planta da linha (ou nenhuma). Mudar a linha de planta não é feito aqui.
        if ($request->exists('edificacao_id')) {
            $this->conferirEdificacao($dados['edificacao_id'] ?? null, (int) $linha->planta_id);
        } else {
            unset($dados['edificacao_id']);
        }
        $linha->update($dados);

        return redirect()->route('admin.estrutura')->with('ok', "Linha {$linha->nome} atualizada.");
    }

    private function conferirEdificacao(?int $edificacaoId, int $plantaId): void
    {
        if ($edificacaoId && (int) Edificacao::withoutGlobalScopes()->whereKey($edificacaoId)->value('planta_id') !== $plantaId) {
            throw ValidationException::withMessages(['edificacao_id' => 'Escolha uma edificação da mesma planta da linha.']);
        }
    }
}
