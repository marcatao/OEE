<?php

namespace App\Models\Ferramentaria;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Etapa marcada para um componente da Ferramentaria (2ª aprovação), com quem a concluiu e quando. */
class ComponenteEtapa extends Model
{
    public $timestamps = false;

    protected $table = 'ferr_componente_etapas';

    protected $fillable = ['ferr_componente_id', 'etapa_id', 'ordem', 'concluida_em', 'concluida_por_id'];

    protected function casts(): array
    {
        return ['concluida_em' => 'datetime', 'ordem' => 'integer'];
    }

    public function etapa(): BelongsTo
    {
        return $this->belongsTo(EtapaFerramentaria::class, 'etapa_id')->withoutGlobalScopes();
    }

    public function concluidaPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'concluida_por_id');
    }
}
