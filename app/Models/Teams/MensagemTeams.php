<?php

namespace App\Models\Teams;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Histórico de cada mensagem que o portal enviou (ou tentou enviar) pelo Teams. */
class MensagemTeams extends Model
{
    protected $table = 'teams_mensagens';

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = null;

    public const TIPOS = ['usuario' => 'Usuário', 'canal' => 'Canal de equipe', 'chat' => 'Chat em grupo'];

    protected $fillable = ['destino_tipo', 'usuario_id', 'destino_ref', 'destino_nome', 'texto', 'status', 'erro',
        'chat_id', 'mensagem_id', 'remetente_email', 'enviado_por_id', 'gatilho_id'];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function gatilho(): BelongsTo
    {
        return $this->belongsTo(GatilhoTeams::class, 'gatilho_id');
    }

    public function enviadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'enviado_por_id');
    }
}
