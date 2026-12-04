<?php

namespace App\Models\Integra;

use App\Models\Concerns\Auditavel;
use App\Models\Grupo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * De-Para dos grupos da Intranet (PRT016) para os grupos do portal, usado na importação do histórico. todos = o grupo
 * valia para todo mundo (o 33 da Intranet).
 */
class DeParaGrupoIntegra extends Model
{
    use Auditavel;

    protected $table = 'integra_de_para_grupos';

    protected $fillable = ['id_grupo_intranet', 'nome_intranet', 'grupo_id', 'todos'];

    protected function casts(): array
    {
        return ['id_grupo_intranet' => 'integer', 'grupo_id' => 'integer', 'todos' => 'boolean'];
    }

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class);
    }
}
