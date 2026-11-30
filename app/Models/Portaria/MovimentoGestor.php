<?php

namespace App\Models\Portaria;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Entrada e saída de gestor: STATUS 0 = na empresa, 1 = saiu, 2 = alterado à mão (histórico). Mesma tabela e campos do sistema antigo da Intranet (PORT006). */
class MovimentoGestor extends Model
{
    public $timestamps = false;

    protected $table = 'PORT006';

    protected $primaryKey = 'ID';

    protected $guarded = [];

    public function gestor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'ID_FUNC');
    }

    public function porteiro(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'RESPONSAVEL');
    }
}
