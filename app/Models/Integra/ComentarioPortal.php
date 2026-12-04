<?php

namespace App\Models\Integra;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Comentário editado ou excluído (escondido; a linha da REP004 nunca é apagada). */
class ComentarioPortal extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'integra_comentarios';

    protected $primaryKey = 'id_comentario';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['id_comentario' => 'integer', 'editado_em' => 'datetime', 'excluido_em' => 'datetime'];
    }

    public function excluidoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'excluido_por_id');
    }
}
