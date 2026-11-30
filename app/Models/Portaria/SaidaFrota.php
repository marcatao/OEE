<?php

namespace App\Models\Portaria;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Saída de veículo da frota: STATUS 0 = em serviço, 1 = retornou, 2 = alterada à mão (histórico). Mesma tabela e campos do sistema antigo da Intranet (PORT005). */
class SaidaFrota extends Model
{
    public $timestamps = false;

    protected $table = 'PORT005';

    protected $primaryKey = 'ID';

    protected $guarded = [];

    public function veiculo(): BelongsTo
    {
        return $this->belongsTo(VeiculoFrota::class, 'ID_VEICULO', 'ID');
    }

    public function motorista(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'ID_FUNCIONARIO');
    }

    public function porteiro(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'RESPONSAVEL');
    }
}
