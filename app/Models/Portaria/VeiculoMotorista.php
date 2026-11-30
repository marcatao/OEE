<?php

namespace App\Models\Portaria;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Veículo de um motorista da Portaria (descrição + placa). Desativado, nunca excluído. */
class VeiculoMotorista extends Model
{
    use Auditavel;

    protected $table = 'portaria_motorista_veiculos';

    protected $fillable = ['motorista_id', 'veiculo', 'placa', 'placa_normalizada', 'ativo'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean', 'motorista_id' => 'integer'];
    }

    public function motorista(): BelongsTo
    {
        return $this->belongsTo(Motorista::class, 'motorista_id');
    }
}
