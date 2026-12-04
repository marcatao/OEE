<?php

namespace App\Models\Integra;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Dados do portal de cada postagem (1 para 1 com a REP001): título, agendamento, fixar no topo, edição e exclusão. */
class PostagemPortal extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'integra_postagens';

    protected $primaryKey = 'id_post';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['id_post' => 'integer', 'publicar_em' => 'datetime', 'publicado_em' => 'datetime', 'fixado_ate' => 'datetime',
            'avisar_email' => 'boolean', 'editado_em' => 'datetime', 'excluido_em' => 'datetime'];
    }

    public function postagem(): BelongsTo
    {
        return $this->belongsTo(Postagem::class, 'id_post', 'ID_POST');
    }

    public function editadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'editado_por_id');
    }

    public function excluidoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'excluido_por_id');
    }
}
