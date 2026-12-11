<?php

namespace App\Http\Controllers\Portaria;

use App\Http\Controllers\Controller;
use App\Models\Portaria\Motorista;
use App\Models\Portaria\NotaFiscalPortaria;
use App\Services\Portaria\CadastroMotoristas;
use App\Services\Portaria\OperacaoPortaria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Portaria › Notas fiscais: motorista (cadastro da Portaria, com os veículos dele), notas da entrada e saída. */
class NotasFiscaisController extends Controller
{
    /** Motoristas na empresa mostrados por vez ("Carregar mais" traz outros tantos). */
    public const POR_VEZ = 20;

    public function index(Request $request, OperacaoPortaria $operacao, CadastroMotoristas $motoristas): View
    {
        $limite = min(500, max(self::POR_VEZ, (int) $request->query('limite', self::POR_VEZ)));
        // Só as chaves das notas em aberto (leve); as notas inteiras só dos grupos que aparecem na tela.
        $grupos = NotaFiscalPortaria::where('STATUS', 0)->orderBy('DATA_IN')->orderBy('ID')->get(['ID', 'RG_MOTO', 'DATA_IN'])
            ->groupBy(fn ($n) => $n->RG_MOTO.'|'.$n->DATA_IN);
        $totalGrupos = $grupos->count();
        $ids = $grupos->take($limite)->flatten()->map(fn ($n) => (int) $n->ID)->all();
        $pendentes = $ids === [] ? collect() : NotaFiscalPortaria::whereIntegerInRaw('ID', $ids)->orderBy('DATA_IN')->orderBy('ID')->get()
            ->groupBy(fn ($n) => $n->RG_MOTO.'|'.$n->DATA_IN);
        $dados = compact('pendentes', 'totalGrupos', 'limite') + ['porVez' => self::POR_VEZ];
        if ($request->boolean('parcial')) {
            return view('portaria._notas-pendentes', $dados);
        }
        $busca = trim((string) $request->query('busca', ''));

        return view('portaria.notas', $dados + [
            'busca' => $busca,
            'resultados' => $busca !== '' ? $motoristas->buscar($busca) : collect(),
            'motorista' => $request->filled('motorista') ? Motorista::with('veiculosAtivos')->where('ativo', true)->find((int) $request->query('motorista')) : null,
            'fornecedores' => $operacao->fornecedores(),
            'cadastrar' => $request->boolean('cadastrar'),
        ]);
    }

    public function cadastrarMotorista(Request $request, CadastroMotoristas $motoristas): RedirectResponse
    {
        $motorista = $motoristas->salvar(null, $request->only(['rg', 'nome', 'telefone']),
            [['veiculo' => $request->input('veiculo'), 'placa' => $request->input('placa')]], $request->user());

        return redirect()->route('portaria.notas', ['motorista' => $motorista->id])
            ->with('ok', "Motorista {$motorista->nome} cadastrado. Agora informe as notas.");
    }

    /** Veículo novo para um motorista já cadastrado (os que ele já tem continuam). */
    public function adicionarVeiculo(Request $request, Motorista $motorista, CadastroMotoristas $motoristas): RedirectResponse
    {
        $atuais = $motorista->veiculosAtivos->map(fn ($v) => ['id' => $v->id, 'veiculo' => $v->veiculo, 'placa' => $v->placa])->all();
        $atuais[] = ['veiculo' => $request->input('veiculo'), 'placa' => $request->input('placa')];
        $motoristas->salvar($motorista, ['rg' => $motorista->rg, 'nome' => $motorista->nome, 'telefone' => $motorista->telefone], $atuais, $request->user());

        return redirect()->route('portaria.notas', ['motorista' => $motorista->id])->with('ok', 'Veículo incluído para o motorista.');
    }

    public function entrada(Request $request, OperacaoPortaria $operacao): RedirectResponse
    {
        $notas = $operacao->entradaNotas($request->only(['motorista_id', 'veiculo_id', 'responsavel', 'notas']), $request->user());

        return redirect()->route('portaria.notas')->with('ok', 'Entrada registrada com '.count($notas).' '.(count($notas) === 1 ? 'nota' : 'notas').'.');
    }

    public function saida(Request $request, NotaFiscalPortaria $nota, OperacaoPortaria $operacao): RedirectResponse
    {
        $total = $operacao->saidaNotas($nota, $request->user());

        return redirect()->route('portaria.notas')->with('ok', "Saída do motorista {$nota->NOME_MOTORISTA} liberada ({$total} ".($total === 1 ? 'nota de entrada' : 'notas de entrada').').');
    }

    /** Só o Administrador de Tecnologia (rota com perfil:admin_tecnologia): STATUS 9, nada é apagado. */
    public function excluir(Request $request, NotaFiscalPortaria $nota, OperacaoPortaria $operacao): RedirectResponse
    {
        $operacao->excluirNota($nota, (string) $request->input('motivo'), $request->user());

        return back()->with('ok', "Nota {$nota->NR_NF} excluída.");
    }
}
