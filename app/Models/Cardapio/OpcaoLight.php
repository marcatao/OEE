<?php

namespace App\Models\Cardapio;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Opção do prato light (Omelete, Omelete de frios, Filé de frango…). Desativada, nunca excluída. */
class OpcaoLight extends Model
{
    use Auditavel;

    protected $table = 'cardapio_opcoes_light';

    protected $fillable = ['nome', 'ativo', 'ordem'];

    protected $attributes = ['ativo' => true, 'ordem' => 0];

    protected function casts(): array
    {
        return ['ativo' => 'boolean', 'ordem' => 'integer'];
    }

    public function scopeAtivas(Builder $q): Builder
    {
        return $q->where('ativo', true);
    }

    public function scopeOrdenadas(Builder $q): Builder
    {
        return $q->orderBy('ordem')->orderBy('nome');
    }
}
