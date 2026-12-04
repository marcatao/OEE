<?php

namespace App\Models\Integra;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Visualização: mesma tabela da Intranet 4 (REP005). Uma por pessoa e postagem (a primeira vez que viu). */
class Visualizacao extends Model
{
    public $timestamps = false;

    protected $table = 'REP005';

    protected $primaryKey = 'ID_VISUALIZACAO';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['ID_POST' => 'integer', 'ID_FUNC' => 'integer', 'DT_VISUALIZACAO' => 'datetime'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'ID_FUNC');
    }
}
