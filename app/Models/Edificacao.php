<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use App\Models\Concerns\TemUnidade;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Edificação (pedido do usuário em 09/12/2026): o nível entre a planta e a linha — Planta (unidade de negócio, ex.:
 * MATRIZ) → Edificação (Galpão 01, Prédio administrativo…) → Linha → Máquina. Desativada, nunca excluída.
 */
class Edificacao extends Model
{
    use Auditavel;
    use TemUnidade;

    protected $table = 'edificacoes';

    protected $fillable = ['unidade', 'planta_id', 'codigo', 'nome', 'ativo'];

    protected $attributes = ['ativo' => true, 'unidade' => 'manutencao'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    public function planta(): BelongsTo
    {
        return $this->belongsTo(Planta::class);
    }

    public function linhas(): HasMany
    {
        return $this->hasMany(Linha::class);
    }
}
