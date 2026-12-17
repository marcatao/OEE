<?php

namespace App\Models\Cardapio;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Opção de prato (Omelete, Omelete de frios, Filé de frango…). Aparece para pedir só nos dias da semana marcados
 * (`dias_semana`, ISO 1 = segunda … 7 = domingo; vazio = todos, como as opções de antes de 17/12/2026). Desativada
 * (pausa, os dias ficam) ou excluída (`excluido_em`: some das telas; a linha fica para os pedidos antigos).
 */
class OpcaoLight extends Model
{
    use Auditavel;

    public const TODOS_OS_DIAS = [1, 2, 3, 4, 5, 6, 7];

    protected $table = 'cardapio_opcoes_light';

    protected $fillable = ['nome', 'ativo', 'ordem', 'dias_semana', 'excluido_em', 'excluido_por_id'];

    protected $attributes = ['ativo' => true, 'ordem' => 0];

    protected function casts(): array
    {
        return ['ativo' => 'boolean', 'ordem' => 'integer', 'excluido_em' => 'datetime', 'excluido_por_id' => 'integer'];
    }

    /** Ativas e não excluídas: as que podem ser pedidas (falta só conferir o dia). */
    public function scopeAtivas(Builder $q): Builder
    {
        return $q->where('ativo', true)->whereNull('excluido_em');
    }

    public function scopeNaoExcluidas(Builder $q): Builder
    {
        return $q->whereNull('excluido_em');
    }

    public function scopeOrdenadas(Builder $q): Builder
    {
        return $q->orderBy('ordem')->orderBy('nome');
    }

    /** @return list<int> dias ISO marcados (vazio no banco = todos) */
    public function dias(): array
    {
        $dias = array_values(array_unique(array_filter(
            array_map('intval', explode(',', (string) $this->dias_semana)),
            fn (int $d) => $d >= 1 && $d <= 7,
        )));
        sort($dias);

        return $dias === [] ? self::TODOS_OS_DIAS : $dias;
    }

    public function valeNoDia(int $diaIso): bool
    {
        return in_array($diaIso, $this->dias(), true);
    }

    public function todosOsDias(): bool
    {
        return $this->dias() === self::TODOS_OS_DIAS;
    }

    /** @param  list<int>  $dias */
    public static function textoDosDias(array $dias): ?string
    {
        $dias = array_values(array_unique(array_filter(array_map('intval', $dias), fn (int $d) => $d >= 1 && $d <= 7)));
        sort($dias);

        return $dias === [] || $dias === self::TODOS_OS_DIAS ? null : implode(',', $dias);
    }
}
