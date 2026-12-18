<?php

namespace App\Models\Compras;

use App\Models\Concerns\Auditavel;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Vínculo aprovador do Protheus (CR_APROV) → usuário do portal. Regra: App\Services\Compras\AprovadoresCompras. */
class AprovadorCompra extends Model
{
    use Auditavel;

    protected $table = 'compras_aprovadores';

    protected $fillable = ['aprovador_cod', 'usuario_id'];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
