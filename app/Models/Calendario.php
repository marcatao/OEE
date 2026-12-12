<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use App\Models\Concerns\TemUnidade;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Calendário anual de dias úteis de uma unidade. Padrão: a escala da semana (dias_semana; nasce segunda a sexta); as exceções (feriados, pontes,
 * folgas, compensações, dias úteis extras) ficam em calendario_dias. Máquinas e mantenedores usam um calendário.
 */
class Calendario extends Model
{
    use Auditavel;
    use TemUnidade;

    /** Tipos de dia (exceções). "util" diz se o dia é trabalhado. */
    public const TIPOS = [
        'feriado' => ['rotulo' => 'Feriado', 'util' => false],
        'ponte' => ['rotulo' => 'Ponte (emenda)', 'util' => false],
        'folga' => ['rotulo' => 'Folga / não útil', 'util' => false],
        'compensacao' => ['rotulo' => 'Compensação (trabalhado)', 'util' => true],
        'util' => ['rotulo' => 'Dia útil extra', 'util' => true],
        // 12/12/2026: dia trabalhado e, no aplicativo, operadores e mantenedores entram a qualquer hora (sem o limite do turno).
        'hora_extra' => ['rotulo' => 'Hora extra (dia todo)', 'util' => true, 'acesso_livre' => true],
    ];

    protected $table = 'calendarios';

    protected $fillable = ['unidade', 'nome', 'ano', 'descricao', 'ativo', 'dias_semana'];

    /** Dias úteis da semana quando o calendário não diz outra coisa: segunda a sexta (1 = segunda … 7 = domingo). */
    public const DIAS_PADRAO = '12345';

    public const NOMES_DIAS = [1 => 'Seg', 2 => 'Ter', 3 => 'Qua', 4 => 'Qui', 5 => 'Sex', 6 => 'Sáb', 7 => 'Dom'];

    /**
     * Escala da semana do calendário (09/12/2026): os dias da semana úteis quando o dia não tem exceção (ex.: "23456" =
     * terça a sábado). Feriados e ajustes (calendario_dias) continuam mandando no dia.
     */
    public function diasSemana(): string
    {
        $dias = preg_replace('/[^1-7]/', '', (string) $this->dias_semana);

        return $dias !== '' ? $dias : self::DIAS_PADRAO;
    }

    /** "segunda a sexta", "terça a sábado" ou "seg, qua, sex". */
    public function rotuloDiasSemana(): string
    {
        $dias = array_map('intval', str_split($this->diasSemana()));
        $longos = [1 => 'segunda', 2 => 'terça', 3 => 'quarta', 4 => 'quinta', 5 => 'sexta', 6 => 'sábado', 7 => 'domingo'];
        if (count($dias) === 7) {
            return 'todos os dias';
        }
        if (count($dias) > 2 && $dias === range($dias[0], end($dias))) {
            return $longos[$dias[0]].' a '.$longos[end($dias)];
        }

        return implode(', ', array_map(fn ($d) => mb_strtolower(self::NOMES_DIAS[$d]), $dias));
    }

    /** Lista de dias marcados no formulário (1..7) → "23456" (ordenado, sem repetir). */
    public static function diasDoFormulario(array $dias): string
    {
        $dias = array_values(array_unique(array_filter(array_map('intval', $dias), fn ($d) => $d >= 1 && $d <= 7)));
        sort($dias);

        return implode('', $dias);
    }

    protected function casts(): array
    {
        return ['ano' => 'integer', 'ativo' => 'boolean'];
    }

    public function dias(): HasMany
    {
        return $this->hasMany(CalendarioDia::class);
    }

    public function maquinas(): HasMany
    {
        return $this->hasMany(Maquina::class);
    }

    /** "Padrão Manutenção 2027". */
    public function titulo(): string
    {
        return $this->nome.' '.$this->ano;
    }
}
