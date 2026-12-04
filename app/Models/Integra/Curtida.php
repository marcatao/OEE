<?php

namespace App\Models\Integra;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Curtida: mesma tabela da Intranet 4 (REP003). ID_FUNC = usuarios.id. Uma por pessoa e postagem; descurtir apaga a
 * linha, como na Intranet (é a ação da própria pessoa, não um cadastro).
 */
class Curtida extends Model
{
    public $timestamps = false;

    protected $table = 'REP003';

    protected $primaryKey = 'ID_CURTIDA';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['ID_POST' => 'integer', 'ID_FUNC' => 'integer', 'DT_CURTIU' => 'datetime'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'ID_FUNC');
    }
}
