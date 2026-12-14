<?php

namespace App\Models\Biblioteca;

use App\Models\Concerns\Auditavel;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Reserva / fila de espera de um livro ("Quero ler"). Nunca excluída: atendida ou cancelada. */
class Reserva extends Model
{
    use Auditavel;

    public const AGUARDANDO = 'aguardando';

    public const ATENDIDA = 'atendida';

    public const CANCELADA = 'cancelada';

    public const SITUACOES = [self::AGUARDANDO => 'Aguardando', self::ATENDIDA => 'Atendida', self::CANCELADA => 'Cancelada'];

    protected $table = 'biblioteca_reservas';

    protected $fillable = ['livro_id', 'usuario_id', 'situacao', 'observacao', 'atendida_em', 'emprestimo_id', 'cancelada_em', 'cancelada_por_id'];

    protected $attributes = ['situacao' => self::AGUARDANDO];

    protected function casts(): array
    {
        return ['atendida_em' => 'datetime', 'cancelada_em' => 'datetime', 'usuario_id' => 'integer', 'livro_id' => 'integer'];
    }

    public function livro(): BelongsTo
    {
        return $this->belongsTo(Livro::class, 'livro_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function scopeAguardando(Builder $q): Builder
    {
        return $q->where('situacao', self::AGUARDANDO);
    }
}
