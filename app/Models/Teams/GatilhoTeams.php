<?php

namespace App\Models\Teams;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Gatilho de mensagem pelo Teams (o catálogo e as regras estão em App\Services\Teams\GatilhosTeams). */
class GatilhoTeams extends Model
{
    protected $table = 'teams_gatilhos';

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = 'atualizado_em';

    protected $fillable = ['chave', 'ativo', 'ativado_em', 'ultimo_id', 'verificado_em', 'atualizado_por_id'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean', 'ativado_em' => 'datetime', 'verificado_em' => 'datetime', 'ultimo_id' => 'integer'];
    }

    public function destinos(): HasMany
    {
        return $this->hasMany(DestinoGatilhoTeams::class, 'gatilho_id');
    }

    public function avisos(): HasMany
    {
        return $this->hasMany(AvisoGatilhoTeams::class, 'gatilho_id');
    }
}
