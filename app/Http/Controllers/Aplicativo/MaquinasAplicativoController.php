<?php

namespace App\Http\Controllers\Aplicativo;

use App\Http\Controllers\Controller;
use App\Models\ApontamentoEstado;
use App\Models\Ferramenta;
use App\Models\OrdemProducao;
use App\Models\Usuario;
use App\Services\Aplicativo\DetalhesOpAplicativo;
use App\Services\Aplicativo\MaquinasAplicativo;
use App\Services\OperadorResponsavel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * API da função "Máquinas" do aplicativo. Consultar: permissão apontamentos ou timeline. Alterar (motivo da parada,
 * OP da máquina, cavidades do molde): permissão apontamentos (operador). Ver App\Services\Aplicativo\MaquinasAplicativo.
 */
class MaquinasAplicativoController extends Controller
{
    public function __construct(private MaquinasAplicativo $maquinas) {}

    public function index(): JsonResponse
    {
        return response()->json(['maquinas' => $this->maquinas->lista()]);
    }

    public function show(int $maquina): JsonResponse
    {
        return response()->json($this->maquinas->detalhe($this->maquinas->conferirMaquina($maquina)));
    }

    // Ids buscados aqui (sem "route model binding"): assim o usuário do token já está definido e os escopos de
    // unidade valem.
    public function motivo(Request $request, int $apontamento): JsonResponse
    {
        $apontamento = ApontamentoEstado::with('legenda', 'ordemProducao')->findOrFail($apontamento);
        $dados = $request->validate(['legenda_id' => ['required', 'integer']], ['legenda_id.required' => 'Escolha o motivo da parada.']);
        $this->maquinas->informarMotivo($apontamento, (int) $dados['legenda_id']);

        return response()->json($this->maquinas->detalhe($this->maquinas->conferirMaquina($apontamento->maquina_id)));
    }

    public function op(Request $request, int $maquina): JsonResponse
    {
        $dados = $request->validate(['numero' => ['required', 'string', 'max:20'], 'modo' => ['nullable', 'string', 'in:atual,novo,automatico']],
            ['numero.required' => 'Informe a ordem de produção.']);
        $registro = $this->maquinas->conferirMaquina($maquina);
        $this->maquinas->trocarOp($registro, $dados['numero'], $dados['modo'] ?? 'automatico');

        return response()->json($this->maquinas->detalhe($registro));
    }

    public function cavidades(Request $request, int $ferramenta): JsonResponse
    {
        $ferramenta = Ferramenta::findOrFail($ferramenta);
        $dados = $request->validate(['cavidades' => ['required', 'integer'], 'maquina_id' => ['required', 'integer']]);
        $maquina = $this->maquinas->conferirMaquina((int) $dados['maquina_id']);
        // Só o molde da OP atual desta máquina (o que a tela do app mostra).
        abort_unless(in_array((int) $ferramenta->id, $this->maquinas->moldesDaOpAtual($maquina), true), 403, 'Este molde não é da OP atual desta máquina.');
        $this->maquinas->alterarCavidades($ferramenta, (int) $dados['cavidades']);

        return response()->json($this->maquinas->detalhe($maquina));
    }

    public function ops(Request $request): JsonResponse
    {
        return response()->json(['ops' => $this->maquinas->buscarOps((string) $request->query('busca', ''))]);
    }

    /** Detalhes da OP (abas do portal: OP e custo, kardex, empenhos, estrutura e roteiro), só leitura. */
    public function detalhesOp(int $ordem, DetalhesOpAplicativo $detalhes): JsonResponse
    {
        $op = OrdemProducao::findOrFail($ordem);
        abort_if($op->d_e_l_e_t_ === '*', 404);

        return response()->json($detalhes->detalhes($op));
    }

    /** Detalhe de um apontamento real (toque na lista da tela da máquina). */
    public function apontamento(int $apontamento): JsonResponse
    {
        return response()->json($this->maquinas->detalheApontamento($apontamento));
    }

    /** O operador altera só a OP do apontamento (só OPs abertas). */
    public function opDoApontamento(Request $request, int $apontamento): JsonResponse
    {
        $dados = $request->validate(['numero' => ['required', 'string', 'max:20']], ['numero.required' => 'Escolha a ordem de produção.']);

        return response()->json($this->maquinas->alterarOpDoApontamento($apontamento, $dados['numero']));
    }

    /** Máquina parada: encerra a parada atual e começa um 98 "sem motivo" para o operador escolher o motivo. */
    public function dividirParada(int $maquina): JsonResponse
    {
        return response()->json($this->maquinas->dividirParada($this->maquinas->conferirMaquina($maquina)));
    }

    /** Operadores que podem ser indicados como responsáveis da máquina (busca pelo nome). */
    public function operadores(Request $request, int $maquina, OperadorResponsavel $responsaveis): JsonResponse
    {
        $registro = $this->maquinas->conferirMaquina($maquina);
        $eu = $request->user();

        return response()->json(['operadores' => $responsaveis->operadoresPara($registro, (string) $request->query('q', ''), 50, $eu)
            ->map(fn ($u) => ['id' => (int) $u->id, 'nome' => $u->nome, 'eu' => (int) $u->id === (int) $eu->id])->values()]);
    }

    /** Indica o operador responsável da máquina ({"usuario_id": N}) ou deixa sem ({"usuario_id": null}). */
    public function operador(Request $request, int $maquina, OperadorResponsavel $responsaveis): JsonResponse
    {
        $registro = $this->maquinas->conferirMaquina($maquina);
        $dados = $request->validate(['usuario_id' => ['present', 'nullable', 'integer']]);
        $operador = $dados['usuario_id'] === null ? null : Usuario::find((int) $dados['usuario_id']);
        if ($dados['usuario_id'] !== null && ! $operador) {
            throw ValidationException::withMessages(['usuario_id' => 'Usuário não encontrado.']);
        }
        $responsaveis->indicar($registro, $operador, $request->user());

        return response()->json($this->maquinas->detalhe($registro->refresh()));
    }
}
