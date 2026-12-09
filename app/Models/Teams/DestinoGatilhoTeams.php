<?php

namespace App\Models\Teams;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Quem recebe as mensagens de um gatilho: um usuário do portal ou um grupo do Teams (canal ou chat em grupo). */
class DestinoGatilhoTeams extends Model
{
    protected $table = 'teams_gatilho_destinos';

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = null;

    protected $fillable = ['gatilho_id', 'tipo', 'usuario_id', 'grupo_ref', 'grupo_nome'];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function nome(): string
    {
        return $this->tipo === 'usuario' ? (string) ($this->usuario?->nome ?? 'usuário removido') : (string) $this->grupo_nome;
    }
}
