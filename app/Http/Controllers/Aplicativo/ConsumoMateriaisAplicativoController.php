<?php

namespace App\Http\Controllers\Aplicativo;

use App\Http\Controllers\Controller;
use App\Models\ConsumoMaterial;
use App\Models\ConsumoMaterialItem;
use App\Models\Maquina;
use App\Services\Aplicativo\MaquinasAplicativo;
use App\Services\ConsumoMateriais;
use App\Services\TurnoDaMaquina;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Apontar consumo" no aplicativo (botão na tela da máquina; antes o papel "Requisição de Material"): produtos do
 * empenho da OP atual da máquina, apontamentos da máquina na OP e o resumo por produto. Mesmas permissões e escopo de
 * unidade da função Máquinas (perfil operador). Regra única em App\Services\ConsumoMateriais.
 */
class ConsumoMateriaisAplicativoController extends Controller
{
    public function __construct(private ConsumoMateriais $consumos, private MaquinasAplicativo $maquinas) {}

    public function index(Request $request, int $maquina): JsonResponse
    {
        return response()->json($this->painel($request, $this->maquinas->conferirMaquina($maquina)));
    }

    /** Grava um apontamento: itens[] com as quantidades (kg) de cada produto do empenho e observação opcional. */
    public function store(Request $request, int $maquina): JsonResponse
    {
        $registro = $this->maquinas->conferirMaquina($maquina);
        $this->consumos->registrar($registro, $request->user(), $this->validar($request), 'aplicativo');

        return response()->json($this->painel($request, $registro), 201);
    }

    /** Edita as quantidades e a observação (só pendente, não aprovado para o Protheus): a mesma regra do portal. */
    public function update(Request $request, int $consumo): JsonResponse
    {
        $consumo = ConsumoMaterial::findOrFail($consumo); // escopo de unidade do usuário
        $maquina = $this->maquinas->conferirMaquina((int) $consumo->maquina_id);
        $this->consumos->editar($consumo, $request->user(), $this->validar($request));

        return response()->json($this->painel($request, $maquina));
    }

    public function destroy(Request $request, int $consumo): JsonResponse
    {
        $consumo = ConsumoMaterial::findOrFail($consumo); // escopo de unidade do usuário
        $maquina = $this->maquinas->conferirMaquina((int) $consumo->maquina_id);
        $this->consumos->excluir($consumo, $request->user());

        return response()->json($this->painel($request, $maquina));
    }

    private function validar(Request $request): array
    {
        $regras = ['itens' => ['required', 'array', 'max:200'], 'itens.*.produto' => ['required', 'string', 'max:30'],
            'observacao' => ['nullable', 'string', 'max:500']];
        foreach ([...ConsumoMaterialItem::CONSUMO, ...ConsumoMaterialItem::SAIDAS] as $c) {
            $regras["itens.*.{$c}"] = ['nullable', 'numeric', 'min:0'];
        }

        return $request->validate($regras, ['itens.required' => 'Informe a quantidade de pelo menos um produto.']);
    }

    private function painel(Request $request, Maquina $maquina): array
    {
        $op = $this->consumos->opDaMaquina($maquina);
        $produtos = $op ? $this->consumos->produtosDaOp($op) : collect();
        $lista = $op ? $this->consumos->daMaquina($maquina, $op) : collect();

        return [
            'maquina' => ['id' => (int) $maquina->id, 'nome' => trim($maquina->codigo.' '.$maquina->nome)],
            'op' => $op ? ['id' => (int) $op->id, 'numero' => $op->numero, 'produto' => rtrim((string) $op->c2_produto),
                'quantidade' => (float) $op->c2_quant] : null,
            // Quem aponta e o turno de agora (o portal grava o turno pelo horário em que o apontamento chegar).
            'responsavel' => $request->user()->nome,
            'turno_agora' => app(TurnoDaMaquina::class)->turnoEm($maquina, CarbonImmutable::now()),
            'produtos' => $produtos->values()->all(),
            'resumo' => $op ? $this->consumos->resumo($lista, $produtos) : [],
            'apontamentos' => $lista->map(fn (ConsumoMaterial $c) => [
                'id' => (int) $c->id,
                'apontado_em' => $c->apontado_em?->toIso8601String(),
                'turno' => $c->turno,
                'observacao' => $c->observacao,
                'origem' => $c->origem,
                'criado_por' => $c->criadoPor?->nome,
                'excluido' => $c->excluido(),
                'excluido_por' => $c->excluidoPor?->nome,
                'excluido_em' => $c->excluido_em?->toIso8601String(),
                // Envio ao Protheus: aprovado no portal (pendente | aprovado | enviado). Só pendente se edita/exclui.
                'status_protheus' => $c->status_protheus ?? 'pendente',
                'status_texto' => $c->rotuloStatus(),
                'aprovado_por' => $c->aprovadoPor?->nome,
                'editavel' => $c->editavel(),
                'editado_por' => $c->atualizado_por_id ? $c->atualizadoPor?->nome : null,
                'editado_em' => $c->atualizado_por_id ? $c->atualizado_em?->toIso8601String() : null,
                'itens' => $c->itens->reject(fn (ConsumoMaterialItem $i) => $i->zerado())
                    ->map(fn (ConsumoMaterialItem $i) => ['produto' => $i->produto, 'descricao' => $i->descricao,
                        'um' => $i->um, 'consumo_turno' => round($i->consumoTurno(), 4)]
                        + array_map(fn ($v) => (float) $v, $i->only([...ConsumoMaterialItem::CONSUMO, ...ConsumoMaterialItem::SAIDAS])))->values()->all(),
            ])->values()->all(),
        ];
    }
}
