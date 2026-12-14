<?php

namespace App\Http\Controllers\Portaria;

use App\Http\Controllers\Controller;
use App\Models\Portaria\SaidaFrota;
use App\Models\Portaria\VeiculoFrota;
use App\Services\Portaria\OperacaoPortaria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Portaria › Frotas: veículos da frota na empresa e em serviço (saída e retorno); cadastro de veículo pelos administradores. */
class FrotaController extends Controller
{
    public function index(Request $request): View
    {
        // Desativados saem dos quadros (ficam só na lista dos administradores, para reativar).
        $desativados = OperacaoPortaria::idsFrotaDesativados();
        $veiculos = VeiculoFrota::when($desativados !== [], fn ($q) => $q->whereIntegerNotInRaw('ID', $desativados))
            ->orderBy('NOME')->get(['ID', 'NOME', 'PLACA', 'STATUS'])->keyBy(fn ($v) => (int) $v->ID);
        $abertas = SaidaFrota::with('motorista')->where('STATUS', 0)->orderByDesc('ID')->get()->unique('ID_VEICULO')->keyBy(fn ($s) => (int) $s->ID_VEICULO);
        $emServico = $veiculos->filter(fn ($v) => (int) $v->STATUS !== 0 || $abertas->has((int) $v->ID));
        $dados = [
            'naEmpresa' => $veiculos->diffKeys($emServico),
            'emServico' => $emServico,
            'abertas' => $abertas,
        ];
        if ($request->boolean('parcial')) {
            return view('portaria._frota-quadros', $dados);
        }

        return view('portaria.frotas', $dados + [
            'pessoas' => OperacaoPortaria::pessoas()->get(['id', 'nome', 'setor']),
            'podeCadastrar' => $request->user()->ehAdmin(),
            'desativados' => $request->user()->pode('portaria_remover') && $desativados !== []
                ? VeiculoFrota::whereIntegerInRaw('ID', $desativados)->orderBy('NOME')->get(['ID', 'NOME', 'PLACA']) : collect(),
        ]);
    }

    public function saida(Request $request, VeiculoFrota $veiculo, OperacaoPortaria $operacao): RedirectResponse
    {
        $saida = $operacao->saidaFrota($veiculo, $request->input('motorista_id'), $request->user());

        return redirect()->route('portaria.frotas')->with('ok', "Saída de {$veiculo->NOME} ({$veiculo->PLACA}) com {$saida->motorista?->nome} registrada.");
    }

    public function retorno(Request $request, VeiculoFrota $veiculo, OperacaoPortaria $operacao): RedirectResponse
    {
        $operacao->retornoFrota($veiculo, $request->user());

        return redirect()->route('portaria.frotas')->with('ok', "Retorno de {$veiculo->NOME} ({$veiculo->PLACA}) registrado.");
    }

    public function cadastrar(Request $request, OperacaoPortaria $operacao): RedirectResponse
    {
        $veiculo = $operacao->cadastrarVeiculo($request->only(['nome', 'placa', 'foto']), $request->user());

        return redirect()->route('portaria.frotas')->with('ok', "Veículo {$veiculo->NOME} ({$veiculo->PLACA}) cadastrado na frota.");
    }

    /** Corrige nome e placa (administradores): o mesmo registro, com o histórico. */
    public function editar(Request $request, VeiculoFrota $veiculo, OperacaoPortaria $operacao): RedirectResponse
    {
        $antes = "{$veiculo->NOME} ({$veiculo->PLACA})";
        $veiculo = $operacao->editarVeiculo($veiculo, $request->only(['nome', 'placa']), $request->user());

        return redirect()->route('portaria.frotas')->with('ok', "Veículo {$antes} corrigido para {$veiculo->NOME} ({$veiculo->PLACA}).");
    }

    /** Desativa ou reativa (administradores). */
    public function alternar(Request $request, VeiculoFrota $veiculo, OperacaoPortaria $operacao): RedirectResponse
    {
        $ativar = $request->boolean('ativar');
        $operacao->alternarVeiculoFrota($veiculo, $ativar, $request->user());

        return redirect()->route('portaria.frotas')->with('ok', "Veículo {$veiculo->NOME} ({$veiculo->PLACA}) ".($ativar ? 'reativado' : 'desativado').' na frota.');
    }

    /** Foto do veículo (guardada em base64 na PORT004). */
    public function foto(VeiculoFrota $veiculo)
    {
        $foto = VeiculoFrota::whereKey($veiculo->ID)->value('FOTO');
        abort_unless($foto, 404);

        return response(base64_decode(preg_replace('#^data:image/\w+;base64,#', '', $foto)), 200,
            ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=86400']);
    }
}
