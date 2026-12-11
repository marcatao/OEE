<?php

namespace App\Http\Controllers\Aplicativo;

use App\Http\Controllers\Controller;
use App\Models\ApontamentoEstado;
use App\Models\Ferramenta;
use App\Models\Maquina;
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
        $dados = $request->validate(['legenda_id' => ['required', 'integer'], 'operador_id' => ['nullable', 'integer']],
            ['legenda_id.required' => 'Escolha o motivo da parada.']);
        if ($request->filled('operador_id')) {
            $this->maquinas->conferirMaquina((int) $apontamento->maquina_id); // só máquina que o usuário enxerga
            $this->conferirOperador($request, (int) $apontamento->maquina_id);
        }
        $this->maquinas->informarMotivo($apontamento, (int) $dados['legenda_id']);
        $this->operadorInformado($request, $apontamento->refresh());

        return response()->json($this->maquinas->detalhe($this->maquinas->conferirMaquina($apontamento->maquina_id)));
    }

    public function op(Request $request, int $maquina): JsonResponse
    {
        $dados = $request->validate(['numero' => ['required', 'string', 'max:20'], 'modo' => ['nullable', 'string', 'in:atual,novo,automatico'],
            'operador_id' => ['nullable', 'integer']], ['numero.required' => 'Informe a ordem de produção.']);
        $registro = $this->maquinas->conferirMaquina($maquina);
        $this->conferirOperador($request, (int) $registro->id);
        $this->maquinas->trocarOp($registro, $dados['numero'], $dados['modo'] ?? 'automatico');
        $aberto = ApontamentoEstado::where('maquina_id', $registro->id)->whereNull('fim')->orderByDesc('inicio')->orderByDesc('id')->first();
        if ($aberto) {
            $this->operadorInformado($request, $aberto);
        }
        $registro->refresh();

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
        $dados = $request->validate(['numero' => ['required', 'string', 'max:20'], 'operador_id' => ['nullable', 'integer']],
            ['numero.required' => 'Escolha a ordem de produção.']);
        $registro = ApontamentoEstado::findOrFail($apontamento);
        $this->maquinas->conferirMaquina((int) $registro->maquina_id); // só máquina que o usuário enxerga
        $this->conferirOperador($request, (int) $registro->maquina_id);
        $this->maquinas->alterarOpDoApontamento($apontamento, $dados['numero']);
        $this->operadorInformado($request, $registro->refresh());

        return response()->json($this->maquinas->detalheApontamento($apontamento));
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

    /**
     * Campo OPCIONAL `operador_id` das ações que informam um apontamento (motivo, OP, troca de OP): conferido ANTES de
     * gravar (ativo, perfil operador, enxerga a máquina). Vazio = regra automática do operador responsável.
     */
    private function conferirOperador(Request $request, int $maquinaId): void
    {
        if ($request->filled('operador_id')) {
            app(OperadorResponsavel::class)->conferirOperador($request->integer('operador_id'),
                Maquina::withoutGlobalScopes()->findOrFail($maquinaId), 'operador_id');
        }
    }

    /** Grava o operador informado no apontamento (em aberto = vira o responsável da máquina até o fim do turno). */
    private function operadorInformado(Request $request, ApontamentoEstado $apontamento): void
    {
        $id = $request->integer('operador_id') ?: null;
        if ($id && $id !== (int) $apontamento->operador_responsavel_id) {
            app(OperadorResponsavel::class)->informarNoApontamento($apontamento, $id, $request->user(), 'operador_id');
        }
    }
}
