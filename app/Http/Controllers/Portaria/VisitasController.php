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

/** Portaria › Visitas: busca/cadastro do visitante, entrada e saída; lista "Na empresa agora". */
class VisitasController extends Controller
{
    public function index(Request $request, OperacaoPortaria $operacao): View
    {
        $naEmpresa = Visita::with(['visitante', 'empresa', 'responsavelVisita'])->where('STATUS', 0)->orderBy('DT_IN')->get();
        if ($request->boolean('parcial')) {
            return view('portaria._visitas-na-empresa', compact('naEmpresa'));
        }
        $busca = trim((string) $request->query('busca', ''));
        $selecionado = $request->filled('visitante') ? Visitante::with('empresa')->find((int) $request->query('visitante')) : null;

        return view('portaria.visitas', [
            'naEmpresa' => $naEmpresa,
            'busca' => $busca,
            'resultados' => $busca !== '' ? $operacao->buscarVisitantes($busca) : collect(),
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

        return redirect()->route('portaria.visitas')->with('ok', 'Saída de '.($visita->visitante?->NOME ?? 'visitante').' registrada.');
    }
}
