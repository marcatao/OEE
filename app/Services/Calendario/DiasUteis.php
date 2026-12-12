<?php

namespace App\Services\Calendario;

use App\Models\Calendario;
use App\Models\CalendarioDia;
use App\Models\Manutencao\Mantenedor;
use App\Models\Maquina;
use App\Models\Operador;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Dias úteis de um calendário. Padrão: a escala da semana do calendário (dias_semana; nasce segunda a sexta úteis —
 * 09/12/2026: pode ser outra, ex.: terça a sábado); uma exceção (calendario_dias) manda no dia.
 * Para máquina e mantenedor: trabalha no dia se o calendário marca o dia como útil por exceção (compensação, dia
 * útil extra) ou, sem exceção, se o dia da semana está nos dias de trabalho dele; feriado, ponte e folga = não trabalha.
 */
class DiasUteis
{
    public function __construct(private Feriados $feriados) {}

    /** Cria o calendário do ano já com os feriados (nacionais, SP e São Bernardo do Campo). */
    public function criar(array $dados): Calendario
    {
        return DB::transaction(function () use ($dados) {
            $calendario = Calendario::create($dados);
            foreach ($this->feriados->doAno((int) $calendario->ano) as $data => $descricao) {
                $calendario->dias()->create(['data' => $data, 'tipo' => 'feriado', 'descricao' => $descricao]);
            }

            return $calendario;
        });
    }

    /**
     * Cria o calendário do ano seguinte (mesmo nome e unidade, feriados do novo ano). Com $mover, as máquinas e os
     * mantenedores deste calendário passam a usar o novo.
     */
    public function proximoAno(Calendario $calendario, bool $mover): Calendario
    {
        return DB::transaction(function () use ($calendario, $mover) {
            $novo = Calendario::withoutGlobalScopes()->where(['unidade' => $calendario->unidade, 'nome' => $calendario->nome, 'ano' => $calendario->ano + 1])->first()
                ?? $this->criar(['unidade' => $calendario->unidade, 'nome' => $calendario->nome, 'ano' => $calendario->ano + 1, 'dias_semana' => $calendario->diasSemana(),
                    'descricao' => $calendario->descricao, 'ativo' => true]);
            if ($mover) {
                Maquina::withoutGlobalScopes()->where('calendario_id', $calendario->id)->update(['calendario_id' => $novo->id]);
                Mantenedor::withoutGlobalScopes()->where('calendario_id', $calendario->id)->update(['calendario_id' => $novo->id]);
                Operador::withoutGlobalScopes()->where('calendario_id', $calendario->id)->update(['calendario_id' => $novo->id]);
            }

            return $novo;
        });
    }

    /** Exceções do calendário. @return array<string, CalendarioDia> "AAAA-MM-DD" => exceção */
    public function excecoes(Calendario $calendario): array
    {
        return $calendario->dias()->orderBy('data')->get()->keyBy(fn ($d) => $d->data->format('Y-m-d'))->all();
    }

    /**
     * Situação do dia no calendário (sem jornada específica: a escala da semana do calendário — dias_semana, nasce
     * segunda a sexta). $diasSemana = os dias de trabalho de quem usa o calendário (máquina, mantenedor), quando há.
     *
     * @return array{util: bool, tipo: ?string, descricao: ?string}
     */
    public function dia(Calendario $calendario, CarbonInterface|string $data, ?array $excecoes = null, ?string $diasSemana = null): array
    {
        $diasSemana ??= $calendario->diasSemana();
        $data = CarbonImmutable::parse($data);
        $excecoes ??= $this->excecoes($calendario);
        $excecao = $excecoes[$data->format('Y-m-d')] ?? null;
        if ($excecao) {
            return ['util' => $excecao->util(), 'tipo' => $excecao->tipo, 'descricao' => $excecao->descricao];
        }

        return ['util' => str_contains($diasSemana, (string) $data->dayOfWeekIso), 'tipo' => null, 'descricao' => null];
    }

    /** A máquina ou o mantenedor trabalha no dia? (sem calendário: só pelos dias da semana) */
    public function trabalha(Maquina|Mantenedor|Operador $quem, CarbonInterface|string $data): bool
    {
        // Os dias de trabalho de quem usa o calendário mandam (jornada/turnos do cadastro); sem eles, a escala do calendário.
        $dias = trim((string) $quem->dias_semana) !== '' ? (string) $quem->dias_semana : null;
        if (! $quem->calendario_id) {
            return str_contains($dias ?? Calendario::DIAS_PADRAO, (string) CarbonImmutable::parse($data)->dayOfWeekIso);
        }
        // Sem memória (padrão): lê o calendário a cada chamada (vale a exceção que acabou de ser gravada).
        $id = (int) $quem->calendario_id;
        if (! $this->comMemoria) {
            $cal = Calendario::withoutGlobalScopes()->find($id);

            return $cal ? $this->dia($cal, $data, null, $dias)['util'] : false;
        }
        // Com memória (comMemoria(): quem anda dia a dia, como a previsão de término da OP), lê cada calendário uma vez.
        if (! array_key_exists($id, $this->calendariosLidos)) {
            $cal = Calendario::withoutGlobalScopes()->find($id);
            $this->calendariosLidos[$id] = $cal ? [$cal, $this->excecoes($cal)] : null;
        }
        if ($this->calendariosLidos[$id] === null) {
            return false;
        }
        [$calendario, $excecoes] = $this->calendariosLidos[$id];

        return $this->dia($calendario, $data, $excecoes, $dias)['util'];
    }

    /** @var array<int, array{0: Calendario, 1: array}|null> calendário e exceções já lidos (por id) */
    private array $calendariosLidos = [];

    private bool $comMemoria = false;

    /**
     * Liga a memória dos calendários NESTA instância (cada um é lido uma vez): só para quem consulta muitos dias de uma
     * vez e não grava calendário no meio (ex.: previsão de término da OP). @return $this
     */
    public function comMemoria(): static
    {
        $this->comMemoria = true;

        return $this;
    }

    /**
     * Tipo da exceção do calendário no dia (feriado, hora_extra…) ou null (sem calendário ou sem exceção). Lê sempre
     * do banco (vale a exceção que acabou de ser gravada).
     */
    public function tipoDoDia(?int $calendarioId, CarbonInterface|string $data): ?string
    {
        if (! $calendarioId) {
            return null;
        }
        $tipo = CalendarioDia::where('calendario_id', $calendarioId)
            ->whereDate('data', CarbonImmutable::parse($data)->format('Y-m-d'))->value('tipo');

        return $tipo === null ? null : (string) $tipo;
    }

    /** Dias úteis por mês e no ano (escala da semana do calendário + exceções). @return array{meses: array<int, int>, total: int} */
    public function resumo(Calendario $calendario): array
    {
        $excecoes = $this->excecoes($calendario);
        $meses = array_fill(1, 12, 0);
        for ($d = CarbonImmutable::create($calendario->ano, 1, 1); $d->year === $calendario->ano; $d = $d->addDay()) {
            if ($this->dia($calendario, $d, $excecoes)['util']) {
                $meses[$d->month]++;
            }
        }

        return ['meses' => $meses, 'total' => array_sum($meses)];
    }
}
