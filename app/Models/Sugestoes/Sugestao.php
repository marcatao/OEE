<?php

namespace App\Models\Sugestoes;

use App\Models\Concerns\Auditavel;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sugestão, melhoria ou problema enviado por um usuário (pedido do usuário em 12/12/2026). Nunca é excluída: quem
 * gerencia muda a situação e responde. Regras em App\Services\Sugestoes\SugestoesMelhorias.
 */
class Sugestao extends Model
{
    use Auditavel;

    protected $table = 'sugestoes';

    protected $fillable = ['usuario_id', 'tipo', 'modulo', 'titulo', 'descricao', 'arquivo', 'arquivo_tipo', 'pagina', 'situacao',
        'resposta', 'respondido_por_id', 'respondido_em', 'autor_leu_em'];

    protected function casts(): array
    {
        return ['respondido_em' => 'datetime', 'autor_leu_em' => 'datetime'];
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function respondidoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'respondido_por_id');
    }

    public function numero(): string
    {
        return '#'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }
}
