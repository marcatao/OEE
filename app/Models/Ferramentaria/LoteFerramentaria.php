<?php

namespace App\Models\Ferramentaria;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lote de peças de um componente da OS da Ferramentaria (pedido do usuário em 17/12/2026, prévia aprovada): quantidade
 * de peças, etapa atual (vazia = o lote fez todas as etapas do roteiro), estado (Andamento/Parado) e as etapas que essas
 * peças já concluíram. Regra única: App\Services\Ferramentaria\LotesFerramentaria. Lote juntado em outro fica
 * `encerrado_em` (não some: o histórico aponta para ele).
 */
class LoteFerramentaria extends Model
{
    use Auditavel;

    protected $table = 'ferr_lotes';

    protected $fillable = ['ferr_componente_id', 'quantidade', 'etapa_atual_id', 'estado', 'concluidas', 'concluido_em'];

    protected $attributes = ['estado' => 'andamento', 'concluidas' => ''];

    protected function casts(): array
    {
        return ['quantidade' => 'integer', 'concluido_em' => 'datetime', 'encerrado_em' => 'datetime'];
    }

    /** Lotes que existem (os juntados em outro ficam de fora). */
    public function scopeAtivos(Builder $q): Builder
    {
        return $q->whereNull('ferr_lotes.encerrado_em');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ComponenteFerramentaria::class, 'ferr_componente_id');
    }

    public function etapaAtual(): BelongsTo
    {
        return $this->belongsTo(EtapaFerramentaria::class, 'etapa_atual_id')->withoutGlobalScopes();
    }

    /** @return list<int> ids das etapas concluídas por estas peças (ordenados). */
    public function concluidasIds(): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $this->concluidas)))));
        sort($ids);

        return $ids;
    }

    /** @param  list<int>  $ids */
    public function definirConcluidas(array $ids): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        sort($ids);
        $this->concluidas = implode(',', $ids);
    }

    public function concluiu(int $etapaId): bool
    {
        return in_array($etapaId, $this->concluidasIds(), true);
    }

    /** Chave da junção automática: mesma etapa e mesmas etapas concluídas. */
    public function chave(): string
    {
        return (int) $this->etapa_atual_id.'|'.implode(',', $this->concluidasIds());
    }

    public function parado(): bool
    {
        return $this->estado === 'parado';
    }

    public function rotuloEstado(): string
    {
        return ComponenteFerramentaria::ESTADOS[$this->estado] ?? (string) $this->estado;
    }

    /** "2 pç". */
    public function rotuloPecas(): string
    {
        return $this->quantidade.' pç';
    }
}
