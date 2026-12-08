<?php

namespace App\Services;

use App\Models\ConsumoMaterial;
use App\Models\ConsumoMaterialItem;
use App\Models\Maquina;
use App\Models\OrdemProducao;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Apontamento de consumo de materiais (pedido do usuário em 07/12/2026; substitui o papel "Requisição de Material")
 * — regra única do aplicativo (e de uma tela futura do portal).
 *
 * - Produtos = os do EMPENHO da OP atual da máquina (empenhos_op, SD4 pelo D4_OP; EngenhariaOrdemProducao::empenhos),
 *   um por código (D4_COD), sem mão de obra (B1_TIPO = MO). Só esses podem ser apontados.
 * - Cada produto (kg): consumo do turno = material + master + aditivo + moído (as colunas do papel) e as saídas
 *   descarte, moído gerado e sobra final. Pelo menos um valor > 0 no apontamento.
 * - Responsável = usuário logado (criado_por_id); data = agora (apontado_em, UTC; dia = local); turno = turno da
 *   máquina no horário do apontamento (TurnoDaMaquina::turnoEm, o mesmo das perdas; fora de turno = null).
 * - Unidade = a da máquina (TemUnidade).
 * - Resumo por produto (máquina + OP, só os não excluídos): (turno 1 + turno 2 + outros) − descarte − moído gerado −
 *   sobra final. "Outros" = turno 3 e fora de turno (o papel só tinha dois turnos; nada fica de fora da conta).
 * - Excluir não apaga: grava quem e quando; a lista mostra "Excluído por Fulano" e o resumo deixa de contar.
 * - Editar (portal e app) e excluir: só PENDENTE. O portal APROVA o envio ao Protheus (status_protheus aprovado;
 *   aprovado não se edita nem exclui; desfazer a aprovação volta para pendente). O envio em si vem depois: nada aqui
 *   grava no Protheus.
 */
class ConsumoMateriais
{
    /** Maior quantidade aceita num campo (kg). */
    public const MAXIMO = 999_999;

    /** Colunas do resumo por produto (kg). */
    public const COLUNAS_RESUMO = ['turno_1', 'turno_2', 'outros', 'consumo', 'descarte', 'moido_gerado', 'sobra_final', 'liquido'];

    public function __construct(private EngenhariaOrdemProducao $engenharia, private CustoOrdemProducao $custo) {}

    /** OP atual da máquina (null sem OP ou com a OP excluída no Protheus). */
    public function opDaMaquina(Maquina $maquina): ?OrdemProducao
    {
        $op = $maquina->ordem_producao_id ? OrdemProducao::find((int) $maquina->ordem_producao_id) : null;

        return $op && $op->d_e_l_e_t_ !== '*' ? $op : null;
    }

    /**
     * Produtos do empenho da OP, um por código: produto, descrição, UM, tipo, empenhado e saldo (somas da SD4).
     *
     * @return Collection<string, array>
     */
    public function produtosDaOp(OrdemProducao $op): Collection
    {
        $empenhos = $this->engenharia->empenhos($op);
        $cadastro = $this->custo->produtos($empenhos->pluck('d4_cod'));
        $texto = fn ($v) => ($t = trim((string) $v)) !== '' ? $t : null;

        return $empenhos->groupBy(fn ($e) => rtrim((string) $e->d4_cod))
            ->reject(fn ($linhas, $codigo) => $codigo === '' || strtoupper((string) $texto($cadastro->get($codigo)?->b1_tipo)) === 'MO')
            ->map(fn ($linhas, $codigo) => [
                'produto' => (string) $codigo,
                'descricao' => $cadastro->get($codigo)?->descricao(),
                'um' => $texto($cadastro->get($codigo)?->b1_um),
                'tipo' => $texto($cadastro->get($codigo)?->b1_tipo),
                'empenhado' => round((float) $linhas->sum('d4_qtdeori'), 4),
                'saldo' => round((float) $linhas->sum('d4_quant'), 4),
            ]);
    }

    /**
     * Grava um apontamento na OP atual da máquina. $dados: itens[] = [produto, consumo_material, consumo_master,
     * consumo_aditivo, consumo_moido, descarte, moido_gerado, sobra_final] e observacao opcional.
     *
     * @throws ValidationException
     */
    public function registrar(Maquina $maquina, Usuario $usuario, array $dados, string $origem = 'aplicativo'): ConsumoMaterial
    {
        $op = $this->opDaMaquina($maquina);
        if (! $op) {
            throw ValidationException::withMessages(['itens' => 'A máquina está sem ordem de produção: informe a OP antes de apontar o consumo.']);
        }
        $produtos = $this->produtosDaOp($op);
        $linhas = $this->linhas($op, $produtos, (array) ($dados['itens'] ?? []));
        $agora = CarbonImmutable::now();
        $turno = app(TurnoDaMaquina::class)->turnoEm($maquina, $agora);

        return DB::transaction(function () use ($maquina, $op, $usuario, $dados, $origem, $linhas, $produtos, $agora, $turno) {
            $consumo = new ConsumoMaterial([
                'unidade' => $maquina->unidade ?: 'manutencao',
                'maquina_id' => $maquina->id,
                'ordem_producao_id' => $op->id,
                'turno' => $turno,
                'apontado_em' => $agora,
                'dia' => $agora->setTimezone(HorarioApontamento::fuso())->format('Y-m-d'),
                'origem' => $origem === 'portal' ? 'portal' : 'aplicativo',
                'observacao' => self::observacao($dados),
            ]);
            $consumo->criado_por_id = $usuario->id;
            $consumo->save();
            foreach ($linhas as $codigo => $valores) {
                $consumo->itens()->create(self::cadastroDoItem((string) $codigo, $produtos[$codigo]) + $valores);
            }

            return $consumo;
        });
    }

    /**
     * Edita as quantidades e a observação (portal e aplicativo; pedido do usuário em 08/12/2026). Os itens informados
     * SUBSTITUEM os do apontamento: produto que não veio (ou veio zerado) fica zerado — a linha não é apagada.
     * Produtos aceitos: os do empenho da OP do apontamento e os que ele já tinha. Máquina, OP, turno, data e
     * responsável não mudam (atualizado_por/em = quem editou). Só pendente (não aprovado) e não excluído.
     *
     * @throws ValidationException
     */
    public function editar(ConsumoMaterial $consumo, Usuario $usuario, array $dados): ConsumoMaterial
    {
        $this->exigirEditavel($consumo);
        $op = OrdemProducao::findOrFail((int) $consumo->ordem_producao_id);
        $produtos = $this->produtosDaOp($op);
        foreach ($consumo->itens as $i) {
            $produtos->put((string) $i->produto, $produtos->get((string) $i->produto)
                ?? ['produto' => (string) $i->produto, 'descricao' => $i->descricao, 'um' => $i->um]);
        }
        $linhas = $this->linhas($op, $produtos, (array) ($dados['itens'] ?? []));

        return DB::transaction(function () use ($consumo, $usuario, $dados, $linhas, $produtos) {
            $zero = array_fill_keys([...ConsumoMaterialItem::CONSUMO, ...ConsumoMaterialItem::SAIDAS], 0.0);
            $existentes = $consumo->itens->keyBy(fn ($i) => (string) $i->produto);
            foreach ($existentes as $codigo => $item) {
                $item->forceFill($linhas[$codigo] ?? $zero)->save();
            }
            foreach (array_diff_key($linhas, $existentes->all()) as $codigo => $valores) {
                $consumo->itens()->create(self::cadastroDoItem((string) $codigo, $produtos[$codigo]) + $valores);
            }
            $consumo->observacao = self::observacao($dados);
            $consumo->atualizado_em = now(); // conta como editado mesmo se só as quantidades mudaram
            $consumo->atualizado_por_id = $usuario->id;
            $consumo->save();

            return $consumo->fresh(['itens']);
        });
    }

    /** Exclui (marca quem e quando); o resumo deixa de contar. Aprovado para o Protheus não se exclui. */
    public function excluir(ConsumoMaterial $consumo, Usuario $usuario): void
    {
        if ($consumo->excluido()) {
            throw ValidationException::withMessages(['consumo' => 'Este apontamento já foi excluído.']);
        }
        $this->exigirEditavel($consumo);
        $consumo->forceFill(['excluido_em' => now(), 'excluido_por_id' => $usuario->id])->save();
    }

    /**
     * Aprova no portal o envio ao Protheus dos apontamentos PENDENTES (não excluídos) da OP — todos ou os ids
     * informados. O envio em si vem depois: aqui só marca (status aprovado, quem e quando). Devolve quantos aprovou.
     *
     * @param  list<int>|null  $ids
     */
    public function aprovar(OrdemProducao $op, Usuario $usuario, ?array $ids = null): int
    {
        $pendentes = ConsumoMaterial::where('ordem_producao_id', $op->id)->whereNull('excluido_em')->where('status_protheus', 'pendente')
            ->when($ids !== null, fn ($q) => $q->whereIntegerInRaw('id', array_map('intval', $ids)))->get();
        if ($pendentes->isEmpty()) {
            throw ValidationException::withMessages(['consumo' => 'Nenhum apontamento pendente para aprovar.']);
        }
        DB::transaction(function () use ($pendentes, $usuario) {
            foreach ($pendentes as $c) {
                $c->forceFill(['status_protheus' => 'aprovado', 'aprovado_em' => now(), 'aprovado_por_id' => $usuario->id])->save();
            }
        });

        return $pendentes->count();
    }

    /** Desfaz a aprovação (volta para pendente: dá para editar de novo). Só o que ainda não foi enviado. */
    public function desfazerAprovacao(ConsumoMaterial $consumo): void
    {
        if ($consumo->status_protheus !== 'aprovado') {
            throw ValidationException::withMessages(['consumo' => $consumo->status_protheus === 'enviado'
                ? 'Este apontamento já foi enviado ao Protheus.' : 'Este apontamento não está aprovado.']);
        }
        $consumo->forceFill(['status_protheus' => 'pendente', 'aprovado_em' => null, 'aprovado_por_id' => null])->save();
    }

    /** Apontamentos da máquina na OP (os excluídos também, para a lista), dos mais recentes para os mais antigos. */
    public function daMaquina(Maquina $maquina, OrdemProducao $op): Collection
    {
        return $this->consulta()->where('maquina_id', $maquina->id)->where('ordem_producao_id', $op->id)->limit(300)->get();
    }

    /** Apontamentos da OP em todas as máquinas (aba "Consumo manual" da tela da OP no portal). */
    public function daOp(OrdemProducao $op): Collection
    {
        return $this->consulta()->with('maquina:id,codigo,nome')->where('ordem_producao_id', $op->id)->limit(500)->get();
    }

    private function consulta(): Builder
    {
        return ConsumoMaterial::with(['itens', 'criadoPor:id,nome', 'excluidoPor:id,nome', 'aprovadoPor:id,nome', 'atualizadoPor:id,nome'])
            ->orderByDesc('apontado_em')->orderByDesc('id');
    }

    private function exigirEditavel(ConsumoMaterial $consumo): void
    {
        if ($consumo->excluido()) {
            throw ValidationException::withMessages(['consumo' => 'Este apontamento foi excluído.']);
        }
        if (! $consumo->editavel()) {
            throw ValidationException::withMessages(['consumo' => 'Este apontamento já foi aprovado para o Protheus: desfaça a aprovação no portal para alterar.']);
        }
    }

    /**
     * Valida os itens digitados: quantidades >= 0 (vírgula ou ponto), produto aceito, sem repetir; pelo menos um > 0.
     *
     * @return array<string, array<string, float>> produto => valores
     */
    private function linhas(OrdemProducao $op, Collection $produtos, array $itens): array
    {
        $linhas = [];
        foreach ($itens as $item) {
            $codigo = rtrim((string) ($item['produto'] ?? ''));
            $valores = [];
            foreach ([...ConsumoMaterialItem::CONSUMO, ...ConsumoMaterialItem::SAIDAS] as $campo) {
                $valores[$campo] = round(PerdasOrdemProducao::numero($item[$campo] ?? null), 4);
                if ($valores[$campo] > self::MAXIMO) {
                    throw ValidationException::withMessages(['itens' => "Quantidade grande demais em {$codigo}: confira o valor digitado."]);
                }
            }
            if (array_sum($valores) <= 0) {
                continue; // produto sem nada informado
            }
            if (! $produtos->has($codigo)) {
                throw ValidationException::withMessages(['itens' => "O produto {$codigo} não está no empenho da OP {$op->numero}."]);
            }
            if (isset($linhas[$codigo])) {
                throw ValidationException::withMessages(['itens' => "O produto {$codigo} foi informado duas vezes."]);
            }
            $linhas[$codigo] = $valores;
        }
        if ($linhas === []) {
            throw ValidationException::withMessages(['itens' => 'Informe a quantidade de pelo menos um produto.']);
        }

        return $linhas;
    }

    private static function cadastroDoItem(string $codigo, array $p): array
    {
        return ['produto' => $codigo,
            'descricao' => ($p['descricao'] ?? null) !== null ? mb_substr($p['descricao'], 0, 120) : null,
            'um' => ($p['um'] ?? null) !== null ? mb_substr($p['um'], 0, 2) : null];
    }

    private static function observacao(array $dados): ?string
    {
        return isset($dados['observacao']) ? (mb_substr(trim((string) $dados['observacao']), 0, 500) ?: null) : null;
    }

    /**
     * Resumo por produto (só os não excluídos): turno_1, turno_2, outros (turno 3 / fora de turno), consumo (soma),
     * descarte, moido_gerado, sobra_final e liquido = consumo − descarte − moído gerado − sobra final. Os produtos
     * do empenho entram mesmo sem apontamento (zerados), na ordem do empenho; os apontados que saíram do empenho, no fim.
     *
     * @param  Collection<string, array>  $produtos  produtosDaOp()
     * @return list<array>
     */
    public function resumo(Collection $consumos, Collection $produtos): array
    {
        $zero = fn (string $codigo, ?string $descricao, ?string $um) => ['produto' => $codigo, 'descricao' => $descricao, 'um' => $um,
            'apontamentos' => 0] + array_fill_keys(self::COLUNAS_RESUMO, 0.0);
        $linhas = [];
        foreach ($produtos as $codigo => $p) {
            $linhas[(string) $codigo] = $zero((string) $codigo, $p['descricao'], $p['um']);
        }
        foreach ($consumos->reject(fn (ConsumoMaterial $c) => $c->excluido()) as $c) {
            $chaveTurno = match ($c->turno) {
                1 => 'turno_1',
                2 => 'turno_2',
                default => 'outros',
            };
            foreach ($c->itens->reject(fn (ConsumoMaterialItem $i) => $i->zerado()) as $i) {
                $codigo = (string) $i->produto;
                $linhas[$codigo] ??= $zero($codigo, $i->descricao, $i->um);
                $linhas[$codigo][$chaveTurno] += $i->consumoTurno();
                $linhas[$codigo]['descarte'] += (float) $i->descarte;
                $linhas[$codigo]['moido_gerado'] += (float) $i->moido_gerado;
                $linhas[$codigo]['sobra_final'] += (float) $i->sobra_final;
                $linhas[$codigo]['apontamentos']++;
            }
        }

        return array_values(array_map(function (array $l) {
            $l['consumo'] = $l['turno_1'] + $l['turno_2'] + $l['outros'];
            $l['liquido'] = $l['consumo'] - $l['descarte'] - $l['moido_gerado'] - $l['sobra_final'];
            foreach (self::COLUNAS_RESUMO as $c) {
                $l[$c] = round($l[$c], 4);
            }

            return $l;
        }, $linhas));
    }
}
