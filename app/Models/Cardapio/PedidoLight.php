<?php

namespace App\Models\Cardapio;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pedido de prato light: um por pessoa e dia LOCAL (`dia` = texto AAAA-MM-DD), feito, trocado ou cancelado só até o
 * horário limite (App\Services\Cardapio\CardapioSemanal). Cancelado = `cancelado_em` (a linha fica).
 */
class PedidoLight extends Model
{
    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = 'atualizado_em';

    protected $table = 'cardapio_pedidos_light';

    protected $fillable = ['dia', 'usuario_id', 'opcao_id', 'observacao', 'cancelado_em'];

    protected function casts(): array
    {
        return ['usuario_id' => 'integer', 'opcao_id' => 'integer', 'cancelado_em' => 'datetime'];
    }

    public function scopeValidos(Builder $q): Builder
    {
        return $q->whereNull('cancelado_em');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    public function opcao(): BelongsTo
    {
        return $this->belongsTo(OpcaoLight::class, 'opcao_id');
    }
}
