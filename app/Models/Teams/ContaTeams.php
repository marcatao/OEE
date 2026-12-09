<?php

namespace App\Models\Teams;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Conta Microsoft 365 que envia as mensagens do portal no Teams (uma linha; tokens criptografados com a APP_KEY). */
class ContaTeams extends Model
{
    protected $table = 'teams_conta';

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = 'atualizado_em';

    protected $fillable = ['conta_oid', 'conta_email', 'conta_nome', 'refresh_token', 'access_token', 'token_expira_em',
        'escopos', 'conectado_em', 'conectado_por_id', 'ultimo_uso_em', 'ultimo_erro'];

    protected $hidden = ['refresh_token', 'access_token'];

    protected function casts(): array
    {
        return ['refresh_token' => 'encrypted', 'access_token' => 'encrypted', 'token_expira_em' => 'datetime',
            'conectado_em' => 'datetime', 'ultimo_uso_em' => 'datetime'];
    }

    public function conectadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'conectado_por_id');
    }

    public function conectada(): bool
    {
        return $this->refresh_token !== null && $this->refresh_token !== '';
    }
}
