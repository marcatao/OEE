<?php

namespace App\Services\Ferramentaria;

use App\Models\Ferramentaria\ComponenteFerramentaria;
use App\Models\Ferramentaria\EtapaFerramentaria;
use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\OrdemServico;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Painel TV - Ferramentaria (pedido do usuário em 17/12/2026): "SISTEMA DE APONTAMENTOS KANBAN" — uma coluna por etapa
 * ATIVA (na ordem do cadastro); em cada uma, os componentes das OS da Ferramentaria em aberto cuja etapa atual é ela,
 * pela prioridade (1 primeiro). Componente concluído (todas as etapas) sai do painel. "Rodando" = alguém com apontamento
 * de horas aberto no componente (faixa verde).
 */
class PainelFerramentaria
{
    /** @return array{etapas: Collection, colunas: array<int, Collection>, rodando: array<int, true>, agora: CarbonImmutable, total: int} */
    public function dados(): array
    {
        $etapas = EtapaFerramentaria::withoutGlobalScopes()->ativas()->naOrdem()->get();
        $itens = ComponenteFerramentaria::validos()->whereNull('concluido_em')->whereNotNull('ordem_servico_id')
            ->whereHas('ordemServico', fn ($q) => $q->withoutGlobalScopes()->where('unidade', 'ferramentaria')->whereIn('status', OrdemServico::STATUS_ABERTOS))
            ->whereIn('etapa_atual_id', $etapas->pluck('id')->all())
            ->with(['componente', 'etapas.etapa', 'ordemServico.ferramentaMolde', 'ordemServico.ferramenta'])
            ->orderBy('prioridade')->orderBy('id')->get();
        $rodando = ApontamentoHoras::whereNull('fim')->whereIn('ordem_componente_id', $itens->pluck('ordem_componente_id')->filter()->all())
            ->pluck('ordem_componente_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();
        $colunas = [];
        foreach ($etapas as $e) {
            $colunas[(int) $e->id] = $itens->filter(fn ($c) => (int) $c->etapa_atual_id === (int) $e->id)->values();
        }

        return ['etapas' => $etapas, 'colunas' => $colunas, 'rodando' => $rodando, 'total' => $itens->count(),
            'agora' => CarbonImmutable::now(config('oee.fuso_exibicao'))];
    }
}
