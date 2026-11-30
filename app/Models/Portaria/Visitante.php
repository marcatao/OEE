<?php

namespace App\Models\Portaria;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Visitante da Portaria (sempre ligado a uma empresa). Mesma tabela e campos do sistema antigo da Intranet (PORT001). */
class Visitante extends Model
{
    public $timestamps = false;

    protected $table = 'PORT001';

    protected $primaryKey = 'ID';

    protected $guarded = [];

    protected $hidden = ['FOTO'];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(EmpresaVisitante::class, 'ID_EMPRESA', 'ID');
    }
}
