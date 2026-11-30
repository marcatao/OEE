<?php

namespace App\Models\Portaria;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Visita: STATUS 0 = na empresa, 1 = saída registrada, 2 = alterada à mão (histórico). Mesma tabela e campos do sistema antigo da Intranet (PORT003). */
class Visita extends Model
{
    public $timestamps = false;

    protected $table = 'PORT003';

    protected $primaryKey = 'ID';

    protected $guarded = [];

    public function visitante(): BelongsTo
    {
        return $this->belongsTo(Visitante::class, 'ID_VISITANTE', 'ID');
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(EmpresaVisitante::class, 'ID_EMPRESA', 'ID');
    }

    public function responsavelVisita(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'ID_RESPONSAVEL');
    }

    public function porteiro(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'RESPONSAVEL');
    }
}
