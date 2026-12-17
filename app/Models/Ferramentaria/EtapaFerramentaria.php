<?php

namespace App\Models\Ferramentaria;

use App\Models\Concerns\Auditavel;
use App\Models\Concerns\TemUnidade;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Etapa do Kanban da Ferramentaria (Ferramentaria › Etapas): FRESA/TORNO, T. TÉRMICO, RETÍFICA… Só as ATIVAS aparecem na
 * 2ª aprovação e viram colunas no painel; a etapa desativada continua nos componentes que já a têm. Desativada, nunca
 * excluída.
 */
class EtapaFerramentaria extends Model
{
    use Auditavel;
    use TemUnidade;

    protected $table = 'ferr_etapas';

    protected $fillable = ['unidade', 'ordem', 'nome', 'ativo'];

    protected $attributes = ['ativo' => true, 'unidade' => 'ferramentaria'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean', 'ordem' => 'integer'];
    }

    public function scopeAtivas(Builder $q): Builder
    {
        return $q->where('ferr_etapas.ativo', true);
    }

    /** Componentes que têm esta etapa marcada. */
    public function componentes(): HasMany
    {
        return $this->hasMany(ComponenteEtapa::class, 'etapa_id');
    }

    public function scopeNaOrdem(Builder $q): Builder
    {
        return $q->orderBy('ferr_etapas.ordem')->orderBy('ferr_etapas.id');
    }
}
