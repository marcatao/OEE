<?php

namespace App\Models\Teams;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Conversa pessoal do bot do Teams com um usuário (`BotTeams`): id da conversa e serviceUrl do Bot Framework. */
class ConversaBotTeams extends Model
{
    protected $table = 'teams_bot_conversas';

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = 'atualizado_em';

    protected $fillable = ['usuario_id', 'conversa_id', 'service_url'];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
