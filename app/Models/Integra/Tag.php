<?php

namespace App\Models\Integra;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Tag das postagens: mesma tabela da Intranet 4 (REP002). DN_USUARIO = usuarios.id de quem criou. Desativar não apaga. */
class Tag extends Model
{
    public $timestamps = false;

    protected $table = 'REP002';

    protected $primaryKey = 'ID_TAG';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['DN_USUARIO' => 'integer'];
    }

    public function criador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'DN_USUARIO');
    }

    public function desativacao(): HasOne
    {
        return $this->hasOne(TagDesativada::class, 'id_tag', 'ID_TAG');
    }

    /** Só as tags que podem ser escolhidas numa postagem. */
    public function scopeAtivas(Builder $q): Builder
    {
        return $q->whereNotIn('ID_TAG', TagDesativada::query()->select('id_tag'));
    }

    public function ativa(): bool
    {
        return ! TagDesativada::query()->where('id_tag', $this->ID_TAG)->exists();
    }
}
