<?php

namespace App\Services\Ferramentaria;

use App\Models\Ferramentaria\ComponenteFerramentaria;
use App\Models\Ferramentaria\EtapaFerramentaria;
use App\Models\Ferramentaria\LoteFerramentaria;
use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\OrdemServico;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Painel TV - Ferramentaria — "SISTEMA DE APONTAMENTOS KANBAN" (pedidos do usuário em 17/12/2026): uma coluna por etapa
 * ATIVA (na ordem do cadastro) e um CARD POR LOTE de peças, na coluna da etapa do lote, pela prioridade do componente
 * (1 primeiro; os lotes do mesmo componente juntos). Componente dividido em mais de um lote = a MESMA cor de borda em todos
 * os cards dele (8 cores, pelo id) + selo "2/4 pç". Lote concluído sai do painel. "Rodando" = alguém com apontamento de
 * horas aberto no lote (ou, nos apontamentos de antes dos lotes, no componente).
 */
class PainelFerramentaria
{
    public const CORES = 8;

    public function __construct(private readonly LotesFerramentaria $lotes) {}

    /**
     * @return array{etapas: Collection, colunas: array<int, Collection>, rodando: array<int, true>, agora: CarbonImmutable,
     *               total: int, cores: array<int, int>, pecasTotais: array<int, int>, prioridades: array<int, ?string>}
     */
    public function dados(?Usuario $usuario = null): array
    {
        $etapas = EtapaFerramentaria::withoutGlobalScopes()->ativas()->naOrdem()->get();
        $itens = ComponenteFerramentaria::validos()->whereNull('concluido_em')->whereNotNull('ordem_servico_id')
            ->whereHas('ordemServico', fn ($q) => $q->withoutGlobalScopes()->where('unidade', 'ferramentaria')->whereIn('status', OrdemServico::STATUS_ABERTOS))
            ->with(['componente', 'etapas', 'lotes', 'ordemServico'])
            ->orderBy('prioridade')->orderBy('id')->get();
        $this->lotes->garantirTodos($itens);
        $itens->each(fn ($i) => $i->loadMissing('lotes'));
        $porItem = $itens->keyBy('id');
        $cards = LoteFerramentaria::ativos()->whereNull('concluido_em')->whereIn('ferr_componente_id', $itens->pluck('id')->all())
            ->whereIn('etapa_atual_id', $etapas->pluck('id')->all())->get()
            ->each(fn ($l) => $l->setRelation('item', $porItem[(int) $l->ferr_componente_id]))
            ->sortBy(fn ($l) => sprintf('%03d-%09d-%09d', (int) $l->item->prioridade, (int) $l->ferr_componente_id, (int) $l->id))->values();
        $rodando = [];
        ApontamentoHoras::whereNull('fim')->where(fn ($q) => $q->whereIn('ferr_lote_id', $cards->pluck('id')->all())
            ->orWhere(fn ($s) => $s->whereNull('ferr_lote_id')->whereIn('ordem_componente_id', $itens->pluck('ordem_componente_id')->filter()->all())))
            ->get(['ferr_lote_id', 'ordem_componente_id'])
            ->each(function ($a) use (&$rodando, $cards) {
                foreach ($cards as $l) {
                    if ($a->ferr_lote_id ? (int) $a->ferr_lote_id === (int) $l->id : (int) $a->ordem_componente_id === (int) $l->item->ordem_componente_id) {
                        $rodando[(int) $l->id] = true;
                    }
                }
            });
        // Cor e selo só para o componente que está em mais de um lote (os concluídos contam: as peças estão divididas).
        $cores = [];
        $pecasTotais = [];
        foreach ($itens as $item) {
            if ($item->lotes->count() > 1) {
                $cores[(int) $item->id] = ((int) $item->id % self::CORES) + 1;
                $pecasTotais[(int) $item->id] = (int) $item->quantidade;
            }
        }
        $colunas = [];
        foreach ($etapas as $e) {
            $colunas[(int) $e->id] = $cards->filter(fn ($l) => (int) $l->etapa_atual_id === (int) $e->id)->values();
        }
        $prioridades = $usuario && ComponentesFerramentaria::gerePrioridades($usuario) ? app(ComponentesFerramentaria::class)->listaPrioridades() : [];

        return ['etapas' => $etapas, 'colunas' => $colunas, 'rodando' => $rodando, 'total' => $cards->count(), 'cores' => $cores,
            'pecasTotais' => $pecasTotais, 'prioridades' => $prioridades, 'agora' => CarbonImmutable::now(config('oee.fuso_exibicao'))];
    }
}
