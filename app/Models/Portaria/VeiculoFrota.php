<?php

namespace App\Models\Portaria;

use Illuminate\Database\Eloquent\Model;

/** Veículo da frota da Alumbra: STATUS 0 = na empresa, 1 = em serviço (fora). Mesma tabela e campos do sistema antigo da Intranet (PORT004). */
class VeiculoFrota extends Model
{
    public $timestamps = false;

    protected $table = 'PORT004';

    protected $primaryKey = 'ID';

    protected $guarded = [];

    protected $hidden = ['FOTO'];
}
