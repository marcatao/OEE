<?php

namespace App\Services;

use App\Models\Manutencao\Mantenedor;
use App\Models\Operador;
use App\Services\Calendario\DiasUteis;
use App\Services\Filtros\FiltroTimeline;
use App\Support\JornadaSemanal;
use Carbon\CarbonImmutable;

/**
 * Turnos de uma PESSOA (operador ou mantenedor; 12/12/2026): até 3 turnos por dia do cadastro (JornadaSemanal::turnos;
 * fim antes do início = termina no dia seguinte), só nos dias em que ela trabalha pelo calendário (DiasUteis). A mesma
 * conta dos turnos da máquina (TurnoDaMaquina), para o fim da responsabilidade do operador e o horário do aplicativo.
 */
class TurnosPessoa
{
    public function __construct(private DiasUteis $diasUteis) {}

    /**
     * Turnos que COMEÇAM no dia local (vazio se não trabalha no dia), em ordem.
     *
     * @return list<array{numero: int, de: CarbonImmutable, ate: CarbonImmutable}>
     */
    public function turnosQueComecamEm(Operador|Mantenedor $quem, CarbonImmutable $dia): array
    {
        $dia = $dia->setTimezone(HorarioApontamento::fuso())->startOfDay();
        $doDia = JornadaSemanal::turnos($quem)[$dia->dayOfWeekIso] ?? [];
        if (! $doDia || ! $this->diasUteis->trabalha($quem, $dia->format('Y-m-d'))) {
            return [];
        }
        $saida = [];
        $base = null;
        foreach ($doDia as $n => [$ini, $fim]) {
            [$de, $ate] = FiltroTimeline::periodoDoDia($dia, $ini, $fim);
            if ($base !== null && $de->lessThan($base)) {
                [$de, $ate] = [$de->addDay(), $ate->addDay()];
            }
            $base ??= $de;
            $saida[] = ['numero' => (int) $n, 'de' => $de, 'ate' => $ate];
        }
        usort($saida, fn ($a, $b) => $a['de'] <=> $b['de']);

        return $saida;
    }

    /**
     * Turnos que podem conter ou estar perto do instante: os que começam ontem, hoje e amanhã (fuso local), em ordem.
     *
     * @return list<array{numero: int, de: CarbonImmutable, ate: CarbonImmutable}>
     */
    public function turnosEmVolta(Operador|Mantenedor $quem, CarbonImmutable $momento): array
    {
        $local = $momento->setTimezone(HorarioApontamento::fuso())->startOfDay();
        $todos = [];
        foreach ([$local->subDay(), $local, $local->addDay()] as $dia) {
            array_push($todos, ...$this->turnosQueComecamEm($quem, $dia));
        }
        usort($todos, fn ($a, $b) => $a['de'] <=> $b['de']);

        return $todos;
    }

    /** Turno em que o instante cai (início incluído, fim excluído), ou null. */
    public function turnoEm(Operador|Mantenedor $quem, CarbonImmutable $momento): ?array
    {
        foreach ($this->turnosEmVolta($quem, $momento) as $t) {
            if ($momento->greaterThanOrEqualTo($t['de']) && $momento->lessThan($t['ate'])) {
                return $t;
            }
        }

        return null;
    }

    /** Próximo turno que começa depois do instante (até amanhã), ou null. */
    public function proximoTurno(Operador|Mantenedor $quem, CarbonImmutable $momento): ?array
    {
        foreach ($this->turnosEmVolta($quem, $momento) as $t) {
            if ($t['de']->greaterThan($momento)) {
                return $t;
            }
        }

        return null;
    }
}
