<?php

namespace App\Models\Integra;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Comentário: mesma tabela da Intranet 4 (REP004). ID_FUNC = usuarios.id. Excluir só esconde (`integra_comentarios`). */
class Comentario extends Model
{
    public $timestamps = false;

    protected $table = 'REP004';

    protected $primaryKey = 'ID_COMENTARIO';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['ID_POST' => 'integer', 'ID_FUNC' => 'integer', 'DT_COMENTARIO' => 'datetime'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'ID_FUNC');
    }

    public function postagem(): BelongsTo
    {
        return $this->belongsTo(Postagem::class, 'ID_POST', 'ID_POST');
    }

    public function portal(): HasOne
    {
        return $this->hasOne(ComentarioPortal::class, 'id_comentario', 'ID_COMENTARIO');
    }

    /** Sem os excluídos. */
    public function scopeVisiveis(Builder $q): Builder
    {
        return $q->whereNotIn('ID_COMENTARIO', ComentarioPortal::query()->whereNotNull('excluido_em')->select('id_comentario'));
    }

    public function excluido(): bool
    {
        return $this->portal?->excluido_em !== null;
    }
}
