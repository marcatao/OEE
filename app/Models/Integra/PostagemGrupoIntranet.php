<?php

namespace App\Models\Integra;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Grupo da Intranet (PRT016) de cada postagem, como veio no histórico (REP001_). No portal vale `integra_publicos`. */
class PostagemGrupoIntranet extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'REP001_';

    protected $primaryKey = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['ID_POST' => 'integer', 'ID_GRUPO' => 'integer'];
    }

    public function dePara(): BelongsTo
    {
        return $this->belongsTo(DeParaGrupoIntegra::class, 'ID_GRUPO', 'id_grupo_intranet');
    }
}
