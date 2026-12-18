<?php

namespace App\Models\Manutencao;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** "Ciente" de uma pessoa num aviso de escalonamento (portal ou aplicativo): o alerta para de aparecer/tocar para ela. */
class EscalonamentoCiente extends Model
{
    public $timestamps = false;

    protected $table = 'os_escalonamento_cientes';

    protected $fillable = ['escalonamento_id', 'usuario_id', 'origem', 'ciente_em'];

    protected function casts(): array
    {
        return ['ciente_em' => 'datetime'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
