<?php

namespace App\Services;

use App\Models\Maquina;
use App\Models\OrdemProducao;
use App\Services\Calendario\DiasUteis;
use App\Support\Formato;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Previsão de término da OP (pedido do usuário em 03/12/2026) — regra ÚNICA da tela da OP, lista de OPs, Timeline,
 * Produção por hora, Dashboard por máquina e aplicativo:
 * - falta produzir = quantidade da OP (C2_QUANT) − o que já saiu (o MAIOR entre o apontado no Protheus, C2_QUJE, e a
 *   Contagem IoT do portal, `quantidade_real`);
 * - ritmo = meta da OP em pç/min (MetaProducao, item MO da estrutura) em CADA máquina que está com a OP agora
 *   (`maquinas.ordem_producao_id`, ativas); duas máquinas na mesma OP somam o ritmo;
 * - o tempo de produção é encaixado na DISPONIBILIDADE da máquina: só dentro dos turnos e dos dias de trabalho do
 *   calendário dela (TurnoDaMaquina / DiasUteis), a partir de agora; intervalos entre turnos, noites e feriados ficam
 *   fora. O resultado é a data/hora prevista e quanto falta no relógio ("~2 dias e 5 h").
 * Sem máquina com a OP = prazo INDETERMINADO; sem meta (estrutura sem MO) ou máquina sem turnos também.
 * Memória por requisição (registrado como scoped): a mesma OP em várias partes da tela é calculada uma vez.
 */
final class PrevisaoTerminoOp
{
    /** Até quantos dias à frente procura turnos (OP enorme ou máquina sem calendário param aqui). */
    public const DIAS_MAXIMOS = 366;

    /** @var array<int, array<string, mixed>> */
    private array $memoria = [];

    /** @var array<int, Collection<int, Maquina>> máquinas (ativas) de cada OP, lidas de uma vez por precarregar() */
    private array $maquinasPorOp = [];

    /** Listas com muitas OPs (ex.: Ordens de produção): lê as máquinas de todas numa consulta só. */
    public function precarregar(iterable $ops): void
    {
        $ids = collect($ops)->pluck('id')->map(fn ($i) => (int) $i)->unique()->values()->all();
        if (! $ids) {
            return;
        }
        $porOp = Maquina::withoutGlobalScopes()->whereIntegerInRaw('ordem_producao_id', $ids)->where('ativo', true)->orderBy('codigo')->get()
            ->groupBy(fn ($m) => (int) $m->ordem_producao_id);
        foreach ($ids as $id) {
            $this->maquinasPorOp[$id] = $porOp[$id] ?? collect();
        }
    }

    private TurnoDaMaquina $turnos;

    public function __construct(private MetaProducao $metas, DiasUteis $diasUteis)
    {
        // Turnos com o calendário lido uma vez por máquina (a previsão anda até um ano, dia a dia).
        $this->turnos = new TurnoDaMaquina($diasUteis->comMemoria());
    }

    /**
     * @return array{situacao: string, texto: string, detalhe: string, quantidade: float, produzido: float, saldo: float,
     *     maquinas: list<string>, por_minuto: ?float, minutos_producao: ?float, termina_em: ?CarbonImmutable,
     *     minutos_ate_terminar: ?float}
     *     situacao: prevista | indeterminada | concluida | fechada
     */
    public function daOp(?OrdemProducao $op, ?CarbonImmutable $agora = null): array
    {
        if ($op === null) {
            return $this->resultado('indeterminada', 'Indeterminado', 'Sem OP.');
        }
        if ($agora === null && isset($this->memoria[(int) $op->id])) {
            return $this->memoria[(int) $op->id];
        }
        $resultado = $this->calcular($op, $agora ?? CarbonImmutable::now());

        return $agora === null ? $this->memoria[(int) $op->id] = $resultado : $resultado;
    }

    private function calcular(OrdemProducao $op, CarbonImmutable $agora): array
    {
        $quantidade = (float) $op->c2_quant;
        $produzido = max((float) $op->c2_quje, (float) $op->quantidade_real);
        $saldo = max(0.0, $quantidade - $produzido);
        $base = ['quantidade' => $quantidade, 'produzido' => $produzido, 'saldo' => $saldo];

        if ($op->status === 'fechada') {
            return $this->resultado('fechada', 'OP encerrada', 'A OP já foi encerrada no Protheus.', $base);
        }
        if ($quantidade > 0 && $saldo <= 0) {
            return $this->resultado('concluida', 'Quantidade atingida', 'Já saíram '.Formato::quantidade($produzido).' de '
                .Formato::quantidade($quantidade).' peças.', $base);
        }
        $maquinas = $this->maquinasPorOp[(int) $op->id]
            ?? Maquina::withoutGlobalScopes()->where('ordem_producao_id', $op->id)->where('ativo', true)->orderBy('codigo')->get();
        $codigos = $maquinas->map(fn ($m) => trim((string) $m->codigo))->values()->all();
        $base['maquinas'] = $codigos;
        if ($maquinas->isEmpty()) {
            return $this->resultado('indeterminada', 'Indeterminado', 'A OP não está vinculada a nenhuma máquina.', $base);
        }
        if ($quantidade <= 0) {
            return $this->resultado('indeterminada', 'Indeterminado', 'A OP não tem quantidade.', $base);
        }
        $porMinuto = $this->metas->porMinuto($op);
        if (! $porMinuto || $porMinuto <= 0) {
            return $this->resultado('indeterminada', 'Indeterminado', 'A OP não tem meta de peças por minuto (estrutura sem item MO).', $base);
        }

        $minutosProducao = $saldo / ($porMinuto * $maquinas->count());
        $fim = $this->encaixar($maquinas, $saldo, $porMinuto, $agora);
        $base += ['por_minuto' => $porMinuto, 'minutos_producao' => $minutosProducao];
        if ($fim === null) {
            return $this->resultado('indeterminada', 'Indeterminado', 'Sem turnos no calendário da máquina nos próximos '
                .self::DIAS_MAXIMOS.' dias.', $base);
        }
        $minutosAte = ($fim->getTimestamp() - $agora->getTimestamp()) / 60;
        $local = $fim->setTimezone(HorarioApontamento::fuso());

        return $this->resultado('prevista', '~'.self::duracao($minutosAte),
            'Termina por volta de '.self::diaSemana($local).' '.$local->format('d/m').' às '.$local->format('H:i')
            .'. Faltam '.Formato::quantidade($saldo).' de '.Formato::quantidade($quantidade).' pç; '
            .Formato::minutos($minutosProducao).' de produção a '.Formato::quantidade($porMinuto).' pç/min (meta)'
            .($maquinas->count() > 1 ? ' em '.$maquinas->count().' máquinas' : ' na '.$codigos[0])
            .', só nos turnos e dias de trabalho da máquina.',
            $base + ['termina_em' => $fim, 'minutos_ate_terminar' => $minutosAte]);
    }

    /**
     * Anda pelos turnos de todas as máquinas da OP, a partir de agora, gastando as peças no ritmo da meta (em cada
     * trecho, o ritmo = meta × máquinas em turno). Devolve quando a última peça sai, ou null se não couber.
     */
    private function encaixar(Collection $maquinas, float $saldo, float $porMinuto, CarbonImmutable $agora): ?CarbonImmutable
    {
        $hoje = $agora->setTimezone(HorarioApontamento::fuso())->startOfDay();
        $restante = $saldo;
        // Dia a dia (de ontem, por causa do turno que vira a noite), juntando os turnos das máquinas desse dia.
        for ($d = -1; $d <= self::DIAS_MAXIMOS; $d++) {
            $dia = $hoje->addDays($d);
            $faixas = [];
            foreach ($maquinas as $m) {
                foreach ($this->turnos->turnosQueComecamEm($m, $dia) as $t) {
                    $de = $t['de']->max($agora);
                    if ($t['ate']->greaterThan($de)) {
                        $faixas[] = [$de->getTimestamp(), $t['ate']->getTimestamp()];
                    }
                }
            }
            if (! $faixas) {
                continue;
            }
            // Pontos de corte: entre dois pontos, o número de máquinas em turno é fixo.
            $pontos = array_values(array_unique(array_merge(...$faixas)));
            sort($pontos);
            for ($i = 0; $i < count($pontos) - 1; $i++) {
                [$a, $b] = [$pontos[$i], $pontos[$i + 1]];
                $emTurno = count(array_filter($faixas, fn ($f) => $f[0] <= $a && $f[1] >= $b));
                if ($emTurno === 0) {
                    continue;
                }
                $pecas = ($b - $a) / 60 * $porMinuto * $emTurno;
                if ($pecas >= $restante) {
                    return CarbonImmutable::createFromTimestamp($a + (int) ceil($restante / ($porMinuto * $emTurno) * 60), 'UTC');
                }
                $restante -= $pecas;
            }
        }

        return null;
    }

    private function resultado(string $situacao, string $texto, string $detalhe, array $extra = []): array
    {
        return array_merge(['situacao' => $situacao, 'texto' => $texto, 'detalhe' => $detalhe, 'quantidade' => 0.0, 'produzido' => 0.0,
            'saldo' => 0.0, 'maquinas' => [], 'por_minuto' => null, 'minutos_producao' => null, 'termina_em' => null,
            'minutos_ate_terminar' => null], $extra);
    }

    /** A previsão como o aplicativo recebe (campo `previsao` da OP nas APIs). */
    public function paraApi(?OrdemProducao $op): array
    {
        $p = $this->daOp($op);
        $local = $p['termina_em']?->setTimezone(HorarioApontamento::fuso());

        return [
            'situacao' => $p['situacao'],
            'texto' => $p['situacao'] === 'prevista' ? 'Termina em '.$p['texto'] : ($p['situacao'] === 'indeterminada' ? 'Prazo para terminar: indeterminado' : $p['texto']),
            'duracao' => $p['situacao'] === 'prevista' ? $p['texto'] : null,
            'quando' => $local ? self::diaSemana($local).' '.$local->format('d/m').' às '.$local->format('H:i') : null,
            'termina_em' => $p['termina_em']?->toIso8601String(),
            'detalhe' => $p['detalhe'],
            'saldo' => $p['saldo'],
        ];
    }

    /** Tempo no relógio até terminar: "35 min", "5 h 20 min", "2 dias e 5 h", "1 dia". */
    public static function duracao(float $minutos): string
    {
        $total = max(1, (int) round($minutos));
        if ($total < 60) {
            return "{$total} min";
        }
        if ($total < 24 * 60) {
            $h = intdiv($total, 60);
            $m = $total % 60;

            return $m ? "{$h} h {$m} min" : "{$h} h";
        }
        $dias = intdiv($total, 24 * 60);
        $horas = (int) round(($total % (24 * 60)) / 60);
        if ($horas === 24) {
            [$dias, $horas] = [$dias + 1, 0];
        }

        return $dias.' '.($dias === 1 ? 'dia' : 'dias').($horas ? " e {$horas} h" : '');
    }

    private static function diaSemana(CarbonImmutable $d): string
    {
        return ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'][$d->dayOfWeek];
    }
}
