<?php

namespace App\Models\Integra;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Quem fez cada operação no Integra (criar, editar, publicar, fixar, excluir postagem ou comentário, tags). */
class EventoIntegra extends Model
{
    public $timestamps = false;

    protected $table = 'integra_eventos';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['id_post' => 'integer', 'id_comentario' => 'integer', 'id_tag' => 'integer', 'detalhes' => 'array', 'em' => 'datetime'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }
}
