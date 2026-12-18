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

    /** Horário padrão para pedir (local): opção normal = no próprio dia; premium = no dia anterior (quinta). */
    public const HORA_PADRAO = '08:30';

    public const HORA_PREMIUM = '11:00';

    /** Prato premium: só na sexta-feira (ISO 5), pedido no dia anterior. */
    public const DIA_PREMIUM = 5;

    /** De que dia é o horário limite (18/12/2026: texto mais claro para o gestor e para quem pede). */
    public const TEXTO_DIA_NORMAL = 'do próprio dia da refeição';

    public const TEXTO_DIA_PREMIUM = 'da quinta-feira que antecede o prato (sexta)';

    protected $fillable = ['nome', 'ativo', 'ordem', 'dias_semana', 'excluido_em', 'excluido_por_id', 'premium', 'hora_limite'];

    protected $attributes = ['ativo' => true, 'ordem' => 0, 'premium' => false];

    protected function casts(): array
    {
        return ['ativo' => 'boolean', 'ordem' => 'integer', 'excluido_em' => 'datetime', 'excluido_por_id' => 'integer', 'premium' => 'boolean'];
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

    /** Horário até quando a opção pode ser pedida (HH:MM local): o do gestor ou o padrão (08:30 normal, 11:00 premium). */
    public function horaLimite(): string
    {
        $hora = (string) $this->hora_limite;

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora) ? $hora : ($this->premium ? self::HORA_PREMIUM : self::HORA_PADRAO);
    }

    /** Quantos dias antes da refeição o pedido fecha: premium = 1 (quinta para a sexta), normal = 0 (o próprio dia). */
    public function diasAntes(): int
    {
        return $this->premium ? 1 : 0;
    }

    /** "até as 08:30 do próprio dia da refeição" | "até as 11:00 da quinta-feira que antecede o prato (sexta)". */
    public function textoPrazo(): string
    {
        return 'até as '.$this->horaLimite().' '.($this->premium ? self::TEXTO_DIA_PREMIUM : self::TEXTO_DIA_NORMAL);
    }

    /** @return list<int> dias ISO marcados (vazio no banco = todos; premium = só a sexta) */
    public function dias(): array
    {
        return $this->premium ? [self::DIA_PREMIUM] : $this->diasMarcados();
    }

    /** Dias marcados pelo gestor (guardados também na premium, para quando ela deixar de ser). @return list<int> */
    public function diasMarcados(): array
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
