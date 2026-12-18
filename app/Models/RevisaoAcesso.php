<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Revisão periódica dos acessos de um usuário (Segurança › Auditoria de acessos). Cada revisão é uma linha nova; nada é
 * alterado nem apagado. `impressao` = SHA-256 das concessões revisadas (`AuditoriaAcessos::impressao`), para saber se o
 * acesso mudou depois da revisão.
 */
class RevisaoAcesso extends Model
{
    public const RESULTADOS = ['adequado' => 'Acesso adequado', 'ajustar' => 'Precisa de ajuste'];

    public $timestamps = false;

    protected $table = 'acessos_revisoes';

    protected $fillable = ['usuario_id', 'revisado_em', 'revisado_por_id', 'resultado', 'observacao', 'impressao', 'concessoes'];

    protected function casts(): array
    {
        return ['revisado_em' => 'datetime', 'concessoes' => 'array'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    public function revisadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'revisado_por_id');
    }
}
