<?php

namespace App\Models\Teams;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Um acontecimento que um gatilho avisou (ou vai avisar): chave única por gatilho, texto e situação do envio. */
class AvisoGatilhoTeams extends Model
{
    protected $table = 'teams_gatilho_avisos';

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = null;

    protected $fillable = ['gatilho_id', 'chave', 'registro_id', 'texto', 'situacao', 'tentativas', 'enviados', 'erro', 'enviado_em'];

    protected function casts(): array
    {
        return ['enviados' => 'array', 'enviado_em' => 'datetime', 'tentativas' => 'integer'];
    }

    public function gatilho(): BelongsTo
    {
        return $this->belongsTo(GatilhoTeams::class, 'gatilho_id');
    }
}
