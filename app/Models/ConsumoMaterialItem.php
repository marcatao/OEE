<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Um produto do empenho da OP num apontamento de consumo, em kg: consumo do turno (material, master, aditivo, moído)
 * e as saídas (descarte, moído gerado, sobra final).
 */
class ConsumoMaterialItem extends Model
{
    public $timestamps = false;

    protected $table = 'consumos_materiais_itens';

    /** Campos de quantidade (kg) de cada produto, na ordem do formulário. */
    public const CONSUMO = ['consumo_material', 'consumo_master', 'consumo_aditivo', 'consumo_moido'];

    public const SAIDAS = ['descarte', 'moido_gerado', 'sobra_final'];

    protected $fillable = ['consumo_material_id', 'produto', 'descricao', 'um', 'consumo_material', 'consumo_master',
        'consumo_aditivo', 'consumo_moido', 'descarte', 'moido_gerado', 'sobra_final'];

    protected function casts(): array
    {
        return array_fill_keys([...self::CONSUMO, ...self::SAIDAS], 'float');
    }

    /** Consumo do turno = material + master + aditivo + moído. */
    public function consumoTurno(): float
    {
        return array_sum(array_map(fn ($c) => (float) $this->{$c}, self::CONSUMO));
    }

    /** Item zerado (o produto foi tirado numa edição): não conta nem aparece nas listas. */
    public function zerado(): bool
    {
        return array_sum(array_map(fn ($c) => (float) $this->{$c}, [...self::CONSUMO, ...self::SAIDAS])) <= 0;
    }

    public function consumo(): BelongsTo
    {
        return $this->belongsTo(ConsumoMaterial::class, 'consumo_material_id');
    }
}
