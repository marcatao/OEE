<?php

namespace App\Http\Controllers\Portaria;

use App\Http\Controllers\Controller;
use App\Models\Portaria\MovimentoGestor;
use App\Models\Usuario;
use App\Services\Portaria\CadastroMotoristas;
use App\Services\Portaria\OperacaoPortaria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Portaria › Gestores: escolhe o gestor; a tela sabe se ele está dentro ou fora e o porteiro só ESCOLHE como ele entra
 * ou sai (veículo cadastrado dele, sem veículo, carona com um funcionário, táxi/aplicativo) — nada digitado solto.
 */
class GestoresController extends Controller
{
    public function index(Request $request, OperacaoPortaria $operacao): View
    {
        $inicioDia = now(config('oee.fuso_exibicao'))->startOfDay()->utc();
        $gestor = $request->filled('gestor') ? OperacaoPortaria::pessoas()->whereKey((int) $request->query('gestor'))->first() : null;
        $aberto = $gestor ? $operacao->gestorNaEmpresa($gestor->id) : null;
        $ultimo = $gestor ? $operacao->ultimoGestor($gestor->id) : null;
        $veiculos = $gestor ? $operacao->veiculosDoGestor($gestor->id) : [];

        return view('portaria.gestores', [
            'pessoas' => OperacaoPortaria::pessoas()->get(['id', 'nome', 'setor']),
            'gestor' => $gestor,
            'aberto' => $aberto,
            'ultimo' => $ultimo,
            'veiculos' => $veiculos,
            'modos' => OperacaoPortaria::MODOS_GESTOR,
            'podeRemover' => $request->user()->pode('portaria_remover'),
            'sugestao' => $this->sugestao($aberto ?? $ultimo, $veiculos),
            // Fluxo do dia (fuso local) + quem entrou desde a data de corte e ainda não saiu. Registros sem saída de antes
            // do corte (histórico) ficam só no relatório.
            'fluxo' => MovimentoGestor::with('gestor:id,nome')
                ->where(fn ($q) => $q->where('DT_IN', '>=', $inicioDia)
                    ->orWhere(fn ($a) => $a->where('STATUS', 0)->where('DT_IN', '>=', OperacaoPortaria::corteGestores())))
                ->orderByDesc('DT_IN')->limit(300)->get(),
        ]);
    }

    public function registrar(Request $request, OperacaoPortaria $operacao): RedirectResponse
    {
        $movimento = $operacao->movimentoGestor($request->input('gestor_id'), $request->only(['acao', 'modo', 'veiculo_gestor_id', 'carona_id']), $request->user());
        $nome = Usuario::whereKey($movimento->ID_FUNC)->value('nome');
        $entrada = (int) $movimento->STATUS === 0;
        $como = OperacaoPortaria::transporteGestor($entrada ? $movimento->VEICULO_IN : $movimento->VEICULO_OUT, $entrada ? $movimento->PLACA_IN : $movimento->PLACA_OUT);

        return redirect()->route('portaria.gestores')->with('ok', ($entrada ? 'Entrada' : 'Saída')." de {$nome} registrada ({$como}).");
    }

    /** Veículo novo para o gestor (o porteiro cadastra uma vez; depois só escolhe). */
    public function cadastrarVeiculo(Request $request, OperacaoPortaria $operacao): RedirectResponse
    {
        $item = $operacao->cadastrarVeiculoGestor($request->input('gestor_id'), [
            'veiculo' => $request->input('novo_veiculo'), 'placa' => $request->input('nova_placa'),
        ], $request->user());

        return redirect()->route('portaria.gestores', ['gestor' => $item->usuario_id, 'veiculo' => $item->id])
            ->with('ok', "Veículo {$item->veiculo} {$item->placa} cadastrado para o gestor.");
    }

    /** Tira o veículo da lista do gestor (desativa; o "usado antes" não volta pelo histórico). */
    public function desativarVeiculo(Request $request, OperacaoPortaria $operacao): RedirectResponse
    {
        $item = $operacao->desativarVeiculoGestor($request->input('gestor_id'), (string) $request->input('chave'), $request->user());

        return redirect()->route('portaria.gestores', ['gestor' => $item->usuario_id])
            ->with('ok', "Veículo {$item->veiculo} {$item->placa} tirado da lista do gestor.");
    }

    /** Modo e veículo já marcados: os do registro aberto (na saída) ou do último (na entrada). */
    private function sugestao(?MovimentoGestor $base, array $veiculos): array
    {
        if (! $base) {
            return ['modo' => null, 'veiculo' => null];
        }
        $veiculo = mb_strtoupper(trim((string) ($base->STATUS == 0 ? $base->VEICULO_IN : ($base->VEICULO_OUT ?: $base->VEICULO_IN))));
        $placa = (string) ($base->STATUS == 0 ? $base->PLACA_IN : ($base->PLACA_OUT ?: $base->PLACA_IN));
        $modo = match (true) {
            $veiculo === 'ACESSO S/' => 'sem_veiculo',
            $veiculo === 'CARONA C/' => 'carona',
            $veiculo === 'TÁXI/APLICATIVO' => 'aplicativo',
            $veiculo !== '' => 'veiculo',
            default => null,
        };
        $chave = collect($veiculos)->first(fn ($v) => CadastroMotoristas::normalizar($v['placa']) === CadastroMotoristas::normalizar($placa))['chave'] ?? null;

        return ['modo' => $modo, 'veiculo' => $chave];
    }
}
