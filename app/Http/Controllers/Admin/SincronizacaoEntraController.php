<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Entra\AgendaSincronizacaoEntra;
use App\Models\Entra\ExecucaoSincronizacaoEntra;
use App\Models\Entra\HistoricoAgendaEntra;
use App\Models\Entra\MudancaSituacaoEntra;
use App\Services\Entra\SincronizacaoEntra;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Segurança › Sincronização Entra ID (18/12/2026, só o Administrador de Tecnologia): agenda da sincronização
 * automática de contas e grupos, espelho da situação nos dois sentidos, execuções, mudanças e histórico da configuração.
 * Regra única: App\Services\Entra\SincronizacaoEntra.
 */
class SincronizacaoEntraController extends Controller
{
    public function index(Request $request, SincronizacaoEntra $sincronizacao): View
    {
        $mudancas = MudancaSituacaoEntra::with('usuario', 'grupo', 'feitoPor')
            ->when(array_key_exists((string) $request->query('acao'), MudancaSituacaoEntra::ACOES), fn ($q) => $q->where('acao', $request->query('acao')))
            ->latest('data_hora')->latest('id')
            ->paginate(20, ['*'], 'mudancas')->withQueryString()->fragment('mudancas');

        return view('admin.entra-sincronizacao', [
            'agenda' => $sincronizacao->agenda(),
            'proxima' => $sincronizacao->proxima(),
            'ultima' => $sincronizacao->ultima(),
            'andamento' => $sincronizacao->emAndamento(),
            'execucoes' => ExecucaoSincronizacaoEntra::with('solicitadoPor')->latest('iniciado_em')->latest('id')->limit(15)->get(),
            'mudancas' => $mudancas,
            'historico' => HistoricoAgendaEntra::with('alteradoPor')->latest('alterado_em')->latest('id')->limit(20)->get(),
            'sincronizacao' => $sincronizacao,
        ]);
    }

    public function salvar(Request $request, SincronizacaoEntra $sincronizacao): RedirectResponse
    {
        $dados = $request->validate([
            'ativo' => ['required', 'boolean'],
            'dias' => ['array', Rule::requiredIf($request->boolean('ativo'))],
            'dias.*' => ['integer', Rule::in(array_keys(AgendaSincronizacaoEntra::DIAS))],
            'horarios' => ['array', 'max:'.AgendaSincronizacaoEntra::MAX_HORARIOS],
            'horarios.*' => ['nullable', 'date_format:H:i'],
            'usuarios' => ['required', 'boolean'],
            'grupos' => ['required', 'boolean'],
            'espelhar_situacao' => ['required', 'boolean'],
            'refletir_no_entra' => ['required', 'boolean'],
        ], [
            'dias.required' => 'Escolha pelo menos um dia da semana.',
            'horarios.*.date_format' => 'Informe o horário no formato HH:MM.',
        ]);
        if ($request->boolean('ativo') && array_filter($dados['horarios'] ?? []) === []) {
            return back()->withInput()->withErrors(['horarios' => 'Informe pelo menos um horário.']);
        }
        $resumo = $sincronizacao->salvar($dados, $request->user());

        return redirect()->route('admin.entra')->with('ok', $resumo === null ? 'Nada mudou na configuração.' : 'Configuração gravada. '.$resumo);
    }

    public function executar(Request $request, SincronizacaoEntra $sincronizacao): RedirectResponse
    {
        if ($sincronizacao->emAndamento()) {
            return back()->with('erro', 'Já há uma sincronização em andamento: aguarde terminar.');
        }
        $sincronizacao->pedirAgora($request->user());

        return back()->with('ok', 'Sincronização pedida: o agendador começa em até 1 minuto. Atualize a página para ver o resultado.');
    }
}
