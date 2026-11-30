<?php

namespace App\Models\Portaria;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Nota fiscal na portaria (uma linha por NF): STATUS 0 = aguardando saída, 1 = saiu, 9 = excluída. Mesma tabela e campos do sistema antigo da Intranet (PORT007). */
class NotaFiscalPortaria extends Model
{
    public $timestamps = false;

    protected $table = 'PORT007';

    protected $primaryKey = 'ID';

    protected $guarded = [];

    public function porteiroEntrada(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'USER_IN');
    }

    public function porteiroSaida(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'USER_ALT');
    }
}
