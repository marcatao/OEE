<?php

namespace App\Http\Controllers\Portaria;

use App\Http\Controllers\Controller;
use App\Models\Portaria\Motorista;
use App\Models\Portaria\NotaFiscalPortaria;
use App\Services\Portaria\CadastroMotoristas;
use App\Services\Portaria\OperacaoPortaria;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Portaria › Notas fiscais: motorista (cadastro da Portaria, com os veículos dele), notas da entrada e saída. */
class NotasFiscaisController extends Controller
{
    /** Entradas do fluxo de hoje mostradas por vez ("Carregar mais" traz outras tantas). */
    public const POR_VEZ = 20;

    /** Motoristas mostrados na busca (a lista rola; digitar mais filtra). */
    public const LIMITE_BUSCA = 30;

    /**
     * Tela da entrada de NF (pedido do usuário em 11/12/2026): busca e escolha do motorista, leitura das chaves e, embaixo,
     * só o resumo do FLUXO DE HOJE (entradas do dia local, uma linha por entrada com as notas recolhidas).
     */
    public function index(Request $request, OperacaoPortaria $operacao, CadastroMotoristas $motoristas): View
    {
        $dados = $this->fluxoDeHoje($request);
        if ($request->boolean('parcial')) {
            return view('portaria._notas-pendentes', $dados);
        }
        $motorista = $request->filled('motorista') ? Motorista::with('veiculosAtivos')->where('ativo', true)->find((int) $request->query('motorista')) : null;

        return view('portaria.notas', $dados + $this->busca($request, $operacao, $motoristas) + [
            'motorista' => $motorista,
            // Motorista ainda na empresa: a tela avisa e não mostra o formulário (o servidor também recusa).
            'motoristaNaEmpresa' => $motorista ? ($operacao->motoristasNaEmpresa([$motorista->rg])[$motorista->rg] ?? null) : null,
            'pessoas' => OperacaoPortaria::pessoas()->get(['id', 'nome', 'setor']),
            'cadastrar' => $request->boolean('cadastrar'),
        ]);
    }

    /** Lista de motoristas ao digitar (HTML parcial, trocado na tela sem recarregar). */
    public function buscarMotoristas(Request $request, OperacaoPortaria $operacao, CadastroMotoristas $motoristas): View
    {
        return view('portaria._notas-motoristas', $this->busca($request, $operacao, $motoristas));
    }

    private function busca(Request $request, OperacaoPortaria $operacao, CadastroMotoristas $motoristas): array
    {
        $busca = mb_substr(trim((string) $request->query('busca', '')), 0, 50);
        $resultados = mb_strlen($busca) >= 2 ? $motoristas->buscar($busca, self::LIMITE_BUSCA) : collect();

        return ['busca' => $busca, 'resultados' => $resultados, 'limiteBusca' => self::LIMITE_BUSCA,
            'naEmpresa' => $operacao->motoristasNaEmpresa($resultados->pluck('rg')->all())];
    }

    /** Leitura da chave na tela (JSON): número, CNPJ, fornecedor (null = cadastrar) e se a nota já foi registrada. */
    public function chave(Request $request, OperacaoPortaria $operacao): JsonResponse
    {
        return response()->json($operacao->consultarChave((string) $request->query('chave', ''), $request->user()));
    }

    private function fluxoDeHoje(Request $request): array
    {
        $fuso = config('oee.fuso_exibicao');
        $inicio = now($fuso)->startOfDay()->utc();
        $fim = now($fuso)->endOfDay()->utc();
        $limite = min(500, max(self::POR_VEZ, (int) $request->query('limite', self::POR_VEZ)));
        // Só as chaves das notas do dia (leve); as notas inteiras só das entradas que aparecem na tela.
        $leves = NotaFiscalPortaria::where('STATUS', '<>', 9)->whereBetween('DATA_IN', [$inicio, $fim])
            ->orderByDesc('DATA_IN')->orderBy('ID')->get(['ID', 'RG_MOTO', 'DATA_IN', 'STATUS']);
        $grupos = $leves->groupBy(fn ($n) => $n->RG_MOTO.'|'.$n->DATA_IN);
        $ids = $grupos->take($limite)->flatten()->map(fn ($n) => (int) $n->ID)->all();
        $entradas = $ids === [] ? collect() : NotaFiscalPortaria::whereIntegerInRaw('ID', $ids)->orderByDesc('DATA_IN')->orderBy('ID')->get()
            ->groupBy(fn ($n) => $n->RG_MOTO.'|'.$n->DATA_IN);

        return [
            'entradas' => $entradas,
            'resumo' => [
                'entradas' => $grupos->count(),
                'notas' => $leves->count(),
                'na_empresa' => $grupos->filter(fn ($g) => $g->contains(fn ($n) => (int) $n->STATUS === 0))->count(),
            ],
            'hoje' => now($fuso),
            'limite' => $limite,
            'porVez' => self::POR_VEZ,
        ];
    }

    public function cadastrarMotorista(Request $request, CadastroMotoristas $motoristas): RedirectResponse
    {
        $semVeiculo = $request->boolean('sem_veiculo');
        $motorista = $motoristas->salvar(null, $request->only(['rg', 'nome', 'telefone']) + ['sem_veiculo' => $semVeiculo],
            $semVeiculo ? [] : [['veiculo' => $request->input('veiculo'), 'placa' => $request->input('placa')]], $request->user());

        return redirect()->route('portaria.notas', ['motorista' => $motorista->id])
            ->with('ok', "Motorista {$motorista->nome} cadastrado. Agora informe as notas.");
    }

    /** Veículo novo para um motorista já cadastrado (os que ele já tem continuam). */
    public function adicionarVeiculo(Request $request, Motorista $motorista, CadastroMotoristas $motoristas): RedirectResponse
    {
        $atuais = $motorista->veiculosAtivos->map(fn ($v) => ['id' => $v->id, 'veiculo' => $v->veiculo, 'placa' => $v->placa])->all();
        $atuais[] = ['veiculo' => $request->input('veiculo'), 'placa' => $request->input('placa')];
        $motoristas->salvar($motorista, ['rg' => $motorista->rg, 'nome' => $motorista->nome, 'telefone' => $motorista->telefone], $atuais, $request->user());

        // Volta para a entrada com o veículo novo já escolhido.
        $novo = $motorista->veiculosAtivos()->where('placa_normalizada', CadastroMotoristas::normalizar($request->input('placa')))->value('id');

        return redirect()->route('portaria.notas', ['motorista' => $motorista->id])->withInput(['veiculo_id' => (int) $novo])
            ->with('ok', 'Veículo incluído e escolhido para esta entrada.');
    }

    public function entrada(Request $request, OperacaoPortaria $operacao): RedirectResponse
    {
        $notas = $operacao->entradaNotas($request->only(['motorista_id', 'veiculo_id', 'em_maos', 'responsavel_id', 'notas']), $request->user());

        return redirect()->route('portaria.notas')->with('ok', 'Entrada registrada com '.count($notas).' '.(count($notas) === 1 ? 'nota' : 'notas').'. O motorista também está em Visitas › Na empresa agora: a saída é registrada lá ou no Fluxo do dia.');
    }

    public function saida(Request $request, NotaFiscalPortaria $nota, OperacaoPortaria $operacao): RedirectResponse
    {
        $total = $operacao->saidaNotas($nota, $request->user());

        return redirect()->route('portaria.notas')->with('ok', "Saída do motorista {$nota->NOME_MOTORISTA} liberada ({$total} ".($total === 1 ? 'nota de entrada' : 'notas de entrada').').');
    }

    /** Só com 'portaria_remover' (Administrador de Tecnologia): STATUS 9, nada é apagado. */
    public function excluir(Request $request, NotaFiscalPortaria $nota, OperacaoPortaria $operacao): RedirectResponse
    {
        $operacao->excluirNota($nota, (string) $request->input('motivo'), $request->user());

        return back()->with('ok', "Nota {$nota->NR_NF} excluída.");
    }
}
