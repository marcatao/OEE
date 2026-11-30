<?php

namespace App\Models\Portaria;

use App\Models\Concerns\Auditavel;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Veículo de um gestor (cadastro da Portaria, escolhido na entrada/saída). Desativado, nunca excluído. */
class VeiculoGestor extends Model
{
    use Auditavel;

    protected $table = 'portaria_gestor_veiculos';

    protected $fillable = ['usuario_id', 'veiculo', 'placa', 'placa_normalizada', 'ativo', 'origem'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean', 'usuario_id' => 'integer'];
    }

    public function gestor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
