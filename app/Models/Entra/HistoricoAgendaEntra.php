<?php

namespace App\Models\Entra;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cada alteração da configuração da sincronização com o Entra ID (quem, quando, antes e depois). Nunca apagada. */
class HistoricoAgendaEntra extends Model
{
    protected $table = 'entra_sincronizacao_historico';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['alterado_em' => 'datetime', 'antes' => 'array', 'depois' => 'array'];
    }

    public function alteradoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'alterado_por_id');
    }
}
