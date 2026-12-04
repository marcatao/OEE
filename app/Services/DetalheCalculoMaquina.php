<?php

namespace App\Services;

use App\Models\ApontamentoEstado;
use App\Models\Legenda;
use App\Models\Maquina;
use App\Models\OrdemProducao;
use App\Models\PerdaOp;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as ColecaoModelos;
use Illuminate\Support\Collection;

/**
 * "Como chegamos neste número" do Dashboard por máquina (pedido do usuário em 03/12/2026): calculado SÓ quando a pessoa
 * clica (a tela continua leve). Usa exatamente as mesmas regras e os mesmos blocos do PanoramaMaquinas (Timeline,
 * legendas exibidas nos dashboards, meta da época, peças repartidas pelo tempo) e da Produção por hora (MetaPorHora),
 * e devolve os registros um a um para conferir, com o total e a fórmula.
 *
 * Itens: produzindo | parada | planejada | desligada (tempos), disponibilidade, performance, pecas_meta, pecas (IoT),
 * perdas, qualidade, pecas_boas, oee e hora (uma hora do gráfico da Produção por hora).
 */
final class DetalheCalculoMaquina
{
    public const ITENS = ['produzindo', 'parada', 'planejada', 'desligada', 'disponibilidade', 'performance', 'pecas_meta',
        'pecas', 'perdas', 'qualidade', 'pecas_boas', 'oee', 'hora'];

    public function __construct(
        private Timeline $timeline,
        private MetaProducao $metas,
        private ProducaoPorHora $producaoHora,
        private CustoOrdemProducao $custo,
    ) {}

    /**
     * OPs que a máquina produziu (apontou) no período, pelos blocos da Timeline: a mais recente primeiro, com o tempo e
     * as peças do IoT de cada uma no período. Para os cartões quando o filtro não é "Hoje".
     *
     * @param  list<array>  $blocos  PanoramaMaquinas::montar()['linhas'][máquina]
     * @return list<array{op: OrdemProducao, produto: mixed, inicio: int, fim: int, segundos: int, pecas: int}>
     */
    public function opsDoPeriodo(array $blocos): array
    {
        $porOp = [];
        foreach ($blocos as $b) {
            $op = $b['apontamento']->ordemProducao;
            if (! $op) {
                continue;
            }
            $id = (int) $op->id;
            $porOp[$id] ??= ['op' => $op, 'inicio' => $b['inicio'], 'fim' => $b['fim'], 'segundos' => 0, 'pecas' => 0.0];
            $porOp[$id]['inicio'] = min($porOp[$id]['inicio'], $b['inicio']);
            $porOp[$id]['fim'] = max($porOp[$id]['fim'], $b['fim']);
            $porOp[$id]['segundos'] += $b['fim'] - $b['inicio'];
            $porOp[$id]['pecas'] += PanoramaMaquinas::pecasNoBloco($b);
        }
        $produtos = $this->custo->produtos(array_map(fn ($o) => $o['op']->c2_produto, $porOp));
        $lista = array_map(fn ($o) => ['produto' => $produtos->get(rtrim((string) $o['op']->c2_produto)), 'pecas' => (int) round($o['pecas'])] + $o, array_values($porOp));
        usort($lista, fn ($a, $b) => $b['fim'] <=> $a['fim']);

        return $lista;
    }

    /**
     * Linhas do período usadas pelo cartão: cada bloco (apontamento cortado no período) com tempo, OP, meta da época,
     * peças na meta e peças do IoT no bloco — os mesmos valores somados pelo PanoramaMaquinas.
     *
     * @return array{linhas: list<array>, totais: array<string, float|int|null>}
     */
    public function linhas(Maquina $maquina, Periodo $periodo): array
    {
        $dados = $this->timeline->montar(new ColecaoModelos([$maquina]), $periodo->inicio, $periodo->fim);
        $fuso = HorarioApontamento::fuso();
        $linhas = [];
        $t = ['produzindo' => 0, 'parada' => 0, 'planejada' => 0, 'desligada' => 0, 'pecas' => 0.0, 'pecasNaMeta' => 0.0, 'pecasTodas' => 0.0];
        foreach ($dados['linhas'][$maquina->id] ?? [] as $b) {
            if (! PanoramaMaquinas::exibe($b['legenda'])) {
                continue;
            }
            $a = $b['apontamento'];
            $tipo = $b['legenda']->tipo;
            $seg = $b['fim'] - $b['inicio'];
            $meta = $this->metas->porMinuto($a->ordemProducao, $a->inicio);
            $pecasBloco = PanoramaMaquinas::pecasNoBloco($b);
            $segMeta = PanoramaMaquinas::fimDoBloco($b) - $b['inicio'];
            $naMeta = $meta !== null && $tipo === 'produzindo' ? CalculadoraOee::pecasNaMeta($meta, $segMeta) : null;
            $t[$tipo] = ($t[$tipo] ?? 0) + $seg;
            $t['pecasTodas'] += $pecasBloco;
            // Performance só nos trechos PRODUZINDO com meta (a mesma regra do PanoramaMaquinas, 04/12/2026).
            $contaNaPerformance = $naMeta !== null;
            if ($contaNaPerformance) {
                $t['pecas'] += $pecasBloco;
                $t['pecasNaMeta'] += $naMeta;
            }
            $linhas[] = [
                'apontamento' => $a,
                'legenda' => $b['legenda'],
                'tipo' => $tipo,
                'inicio' => CarbonImmutable::createFromTimestamp($b['inicio'])->setTimezone($fuso),
                'fim' => CarbonImmutable::createFromTimestamp($b['fim'])->setTimezone($fuso),
                'aberto' => $b['aberto'],
                'cortado' => $b['inicio'] > $a->inicio->getTimestamp() || ($a->fim && $b['fim'] < $a->fim->getTimestamp()),
                'segundos' => $seg,
                'segundosMeta' => $segMeta,
                'op' => $a->ordemProducao,
                'meta' => $meta,
                'naMeta' => $naMeta,
                'contaNaPerformance' => $contaNaPerformance,
                'pecasApontamento' => (int) ($a->pecas ?? 0),
                'pecasBloco' => $pecasBloco,
                'ciclos' => $a->ciclos,
                'cavidades' => $a->cavidades,
            ];
        }

        return ['linhas' => $linhas, 'totais' => $t];
    }

    /** Perdas (não excluídas) da máquina com o dia no período: as mesmas do PanoramaMaquinas. */
    public function perdas(Maquina $maquina, Periodo $periodo): Collection
    {
        $fuso = HorarioApontamento::fuso();
        $de = $periodo->inicio->setTimezone($fuso)->format('Y-m-d');
        $depois = $periodo->fim->subSecond()->setTimezone($fuso)->addDay()->format('Y-m-d');

        return PerdaOp::with('ordemProducao')->whereNull('excluido_em')->where('maquina_id', $maquina->id)
            ->where('dia', '>=', $de)->where('dia', '<', $depois)->orderBy('dia')->orderBy('id')->get();
    }

    /**
     * Uma hora do gráfico da Produção por hora: os apontamentos que tocam a hora, com as peças de cada um repartidas
     * pelo tempo (PecasProduzidas::porHora) e a meta da hora por OP (MetaPorHora).
     *
     * @return array{hora: ?array, apontamentos: list<array>, total: float, de: CarbonImmutable, ate: CarbonImmutable, turno: ?string}
     */
    public function hora(Maquina $maquina, CarbonImmutable $dia, string $horaIso): array
    {
        $fuso = HorarioApontamento::fuso();
        $item = $this->producaoHora->montar(new ColecaoModelos([$maquina->loadMissing('ordemProducao')]), $dia)['maquinas'][0] ?? null;
        $hora = $item ? collect($item['horas'])->first(fn ($h) => CarbonImmutable::parse($h['inicio'])->equalTo(CarbonImmutable::parse($horaIso))) : null;
        $de = CarbonImmutable::parse($horaIso)->utc();
        $ate = $de->addHour();
        $inicioTurno = $item ? $item['inicio']->getTimestamp() : $de->getTimestamp();
        $agora = CarbonImmutable::now();
        $lista = [];
        $total = 0.0;
        foreach (ApontamentoEstado::with(['legenda' => fn ($q) => $q->withoutGlobalScopes(), 'ordemProducao'])->where('maquina_id', $maquina->id)
            ->tocando($de, $ate)->orderBy('inicio')->get() as $a) {
            // A mesma conta de PecasProduzidas::porHora (em aberto = até a última conta do integrador).
            $ini = $a->inicio->getTimestamp();
            $ultimaConta = $a->atualizado_em && $a->atualizado_em->greaterThan($a->inicio) ? $a->atualizado_em : $agora;
            $fim = ($a->fim ?? ($ultimaConta->lessThan($agora) ? $ultimaConta : $agora))->getTimestamp() + ($a->fim ? 1 : 0);
            $duracao = max(1, $fim - $ini);
            // Tempo do apontamento dentro da hora (a 1ª hora começa no início do turno); fora disso, aparece sem peças.
            $sobreposto = max(0, min($fim, $ate->getTimestamp()) - max($ini, $de->getTimestamp(), $inicioTurno));
            $pecas = $a->pecas > 0 ? $a->pecas * $sobreposto / $duracao : 0.0;
            $total += $pecas;
            $lista[] = ['apontamento' => $a, 'duracao' => $duracao, 'sobreposto' => $sobreposto, 'pecas' => $pecas,
                'inicio' => $a->inicio->copy()->setTimezone($fuso), 'fim' => $a->fim?->copy()->setTimezone($fuso)];
        }

        return ['hora' => $hora, 'apontamentos' => $lista, 'total' => $total, 'de' => $de->setTimezone($fuso), 'ate' => $ate->setTimezone($fuso),
            'turno' => $item['rotulo'] ?? null, 'inicioTurno' => $item ? $item['inicio']->setTimezone($fuso) : null];
    }

    /** Rótulo de cada item (título do quadro). */
    public static function titulo(string $item): string
    {
        return [
            'produzindo' => 'Tempo produzindo', 'parada' => 'Paradas não planejadas', 'planejada' => 'Paradas planejadas',
            'desligada' => 'Fora de turno', 'disponibilidade' => 'Disponibilidade', 'performance' => 'Performance',
            'pecas_meta' => 'Peças na meta', 'pecas' => 'Peças (IoT)', 'perdas' => 'Perdas', 'qualidade' => 'Qualidade',
            'pecas_boas' => 'Peças boas', 'oee' => 'OEE (IoT)', 'hora' => 'Produção da hora',
        ][$item] ?? 'Detalhe';
    }

    /** Tipos de legenda de cada item de tempo. */
    public static function tipoDoItem(string $item): ?string
    {
        return array_key_exists($item, Legenda::TIPOS) ? $item : null;
    }
}
