<?php

namespace App\Http\Controllers\Portaria;

use App\Http\Controllers\Controller;
use App\Models\Portaria\EmpresaVisitante;
use App\Models\Portaria\Visita;
use App\Models\Portaria\Visitante;
use App\Services\Portaria\OperacaoPortaria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Portaria › Visitas: busca do visitante AO DIGITAR (lista compacta que rola, clique na linha escolhe), cadastro,
 * entrada e saída; lista "Na empresa agora" pela ordem de chegada (padrão: quem entrou por último primeiro).
 */
class VisitasController extends Controller
{
    /** Visitantes mostrados na busca (a lista rola; digitar mais filtra). */
    public const LIMITE_BUSCA = 50;

    /** Ordem da lista "Na empresa agora" (chave do endereço `?ordem=`); a primeira é o padrão. */
    public const ORDENS = ['recentes' => 'Últimos que entraram primeiro', 'antigos' => 'Primeiros que entraram primeiro'];

    public function index(Request $request, OperacaoPortaria $operacao): View
    {
        $ordem = array_key_exists((string) $request->query('ordem'), self::ORDENS) ? (string) $request->query('ordem') : array_key_first(self::ORDENS);
        $naEmpresa = Visita::with(['visitante', 'empresa', 'responsavelVisita'])->where('STATUS', 0)
            ->orderBy('DT_IN', $ordem === 'antigos' ? 'asc' : 'desc')->orderBy('ID', $ordem === 'antigos' ? 'asc' : 'desc')->get();
        if ($request->boolean('parcial')) {
            return view('portaria._visitas-na-empresa', compact('naEmpresa'));
        }
        $selecionado = $request->filled('visitante') ? Visitante::with('empresa')->find((int) $request->query('visitante')) : null;

        return view('portaria.visitas', $this->busca($request, $operacao) + [
            'naEmpresa' => $naEmpresa,
            'ordem' => $ordem,
            'ordens' => self::ORDENS,
            'selecionado' => $selecionado,
            'ultimaVisita' => $selecionado ? Visita::with('responsavelVisita')->where('ID_VISITANTE', $selecionado->ID)->orderByDesc('ID')->first() : null,
            'emAberto' => $selecionado ? $operacao->visitaAberta((int) $selecionado->ID) : null,
            'empresas' => EmpresaVisitante::orderBy('NOME')->get(['ID', 'NOME']),
            'pessoas' => OperacaoPortaria::pessoas()->get(['id', 'nome', 'setor']),
            'motivos' => OperacaoPortaria::MOTIVOS,
            'cadastrar' => $request->boolean('cadastrar'),
            'empresaEscolhida' => (int) $request->query('empresa', 0),
        ]);
    }

    /** Lista de visitantes ao digitar (HTML parcial, trocado na tela sem recarregar). */
    public function buscar(Request $request, OperacaoPortaria $operacao): View
    {
        return view('portaria._visitas-visitantes', $this->busca($request, $operacao));
    }

    private function busca(Request $request, OperacaoPortaria $operacao): array
    {
        $busca = mb_substr(trim((string) $request->query('busca', '')), 0, 50);
        $resultados = mb_strlen($busca) >= 2 ? $operacao->buscarVisitantes($busca, self::LIMITE_BUSCA) : collect();
        $ids = $resultados->pluck('ID')->map(fn ($id) => (int) $id)->all();
        // Quem ainda está na empresa aparece marcado (o clique leva à saída).
        $naEmpresa = $ids === [] ? [] : Visita::whereIntegerInRaw('ID_VISITANTE', $ids)->where('STATUS', 0)->get(['ID_VISITANTE', 'DT_IN'])
            ->mapWithKeys(fn ($v) => [(int) $v->ID_VISITANTE => $v->DT_IN])->all();

        return ['busca' => $busca, 'resultados' => $resultados, 'limiteBusca' => self::LIMITE_BUSCA, 'visitantesNaEmpresa' => $naEmpresa];
    }

    public function cadastrarEmpresa(Request $request, OperacaoPortaria $operacao): RedirectResponse
    {
        $empresa = $operacao->cadastrarEmpresa((string) $request->input('empresa_nome'), $request->user());

        return redirect()->route('portaria.visitas', ['cadastrar' => 1, 'empresa' => $empresa->ID])
            ->with('ok', "Empresa {$empresa->NOME} cadastrada. Continue o cadastro do visitante.");
    }

    public function cadastrarVisitante(Request $request, OperacaoPortaria $operacao): RedirectResponse
    {
        $visitante = $operacao->cadastrarVisitante($request->only(['nome', 'rg', 'empresa_id', 'telefone', 'email', 'foto']), $request->user());

        return redirect()->route('portaria.visitas', ['visitante' => $visitante->ID])
            ->with('ok', "Visitante {$visitante->NOME} cadastrado. Agora registre a entrada.");
    }

    public function entrada(Request $request, OperacaoPortaria $operacao): RedirectResponse
    {
        $visitante = Visitante::findOrFail((int) $request->input('visitante_id'));
        $operacao->entradaVisita($visitante, $request->only(['responsavel_id', 'motivo']), $request->user());

        return redirect()->route('portaria.visitas')->with('ok', "Entrada de {$visitante->NOME} registrada.");
    }

    /** Foto do visitante (guardada em base64 na PORT001, como no sistema antigo). */
    public function foto(Visitante $visitante)
    {
        $foto = Visitante::whereKey($visitante->ID)->value('FOTO');
        abort_unless($foto, 404);

        return response(base64_decode(str_replace(' ', '+', preg_replace('#^data:image/\w+;base64,#', '', $foto))), 200,
            ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=86400']);
    }

    public function saida(Request $request, Visita $visita, OperacaoPortaria $operacao): RedirectResponse
    {
        $operacao->saidaVisita($visita, $request->user());

        return redirect()->route('portaria.visitas', array_filter(['ordem' => $request->input('ordem')]))->with('ok', 'Saída de '.($visita->visitante?->NOME ?? 'visitante').' registrada.');
    }
}
