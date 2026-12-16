<?php

namespace App\Services\Tecnologia;

use App\Models\DispositivoIot;
use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\Mantenedor;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Maquina;
use App\Models\Usuario;
use App\Services\Manutencao\HorasManutencao;
use App\Services\Manutencao\PainelManutencao;
use App\Support\AcessoOs;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Painel de TI para a TV (pedido do usuário em 11/12/2026: "overview da TI" numa TV de 55"): SS abertas em destaque,
 * OS em andamento, os mantenedores com os chamados de cada um (16/12/2026), indicadores do dia e do mês e o resumo dos
 * dispositivos IoT (compacto: "2/2 online" e só os que estão com problema).
 *
 * SS e OS: só as da Tecnologia que o usuário vê (AcessoOs::filtrar). Tempos de atendimento e de reparo pela MESMA conta
 * do Painel de OS (PainelManutencao::linhasDeTempo). Dispositivos IoT: TODOS os ativos, de qualquer unidade — a
 * infraestrutura IoT é da TI (cadastro só na Segurança) e o painel só mostra dados técnicos (nome, IP, sinal, máquina).
 */
final class PainelTi
{
    public const UNIDADE = 'tecnologia';

    /** SS aberta há menos que isto aparece como "nova" (brilha na TV). */
    public const MINUTOS_NOVA = 15;

    /** Dias do gráfico "abertas × concluídas". */
    public const DIAS_GRAFICO = 14;

    /**
     * Quem abre o painel: a permissão painel_ti (Administrador de Tecnologia pelo perfil; os demais por grupo ou direto) E
     * enxergar a Tecnologia — o `*` dos administradores de outras áreas não basta, eles não têm dados de TI para ver.
     */
    public static function podeVer(Usuario $u): bool
    {
        return $u->pode('painel_ti') && in_array(self::UNIDADE, AcessoOs::unidadesPainel($u), true);
    }

    /** @return array<string, mixed> */
    public function dados(Usuario $u): array
    {
        $fuso = HorasManutencao::fuso();
        $agora = CarbonImmutable::now($fuso);
        $hoje = $agora->startOfDay();
        $inicioMes = $hoje->startOfMonth();
        $ss = fn () => AcessoOs::filtrar(SolicitacaoServico::query(), $u)->where('solicitacoes_servico.unidade', self::UNIDADE);
        $os = fn () => AcessoOs::filtrar(OrdemServico::query(), $u)->where('ordens_servico.unidade', self::UNIDADE);

        // SS aguardando atendimento: prioridade alta primeiro, depois as mais antigas.
        $pendentes = $ss()->where('status', 'pendente')
            ->with(['solicitante', 'areaExecutante', 'itemTi', 'maquina', 'local'])
            ->orderBy('id')->get()
            ->sortBy(fn ($s) => [in_array($s->prioridade, SolicitacaoServico::PRIORIDADES_ALTAS, true) ? 0 : 1, (int) $s->id])
            ->values();

        // OS em andamento (abertas), com quem está apontando horas agora.
        $andamento = $os()->whereIn('status', OrdemServico::STATUS_ABERTOS)
            ->with(['solicitante', 'areaExecutante' => fn ($q) => $q->withoutGlobalScopes(), 'itemTi', 'maquina', 'local',
                'mantenedores.usuario', 'responsavel.usuario', 'solicitacao:id,criado_em'])
            ->get();
        $agoraAtendendo = ApontamentoHoras::whereNull('fim')
            ->whereIn('ordem_servico_id', $os()->whereIn('status', OrdemServico::STATUS_ABERTOS)->select('ordens_servico.id'))
            ->with(['mantenedor.usuario', 'ordemServico:id'])->orderBy('inicio')->get()
            ->groupBy(fn ($a) => (int) $a->ordem_servico_id);
        $ordemStatus = array_flip(['em_execucao', 'aberta', 'aguardando_material', 'aguard_solicitante']);
        $andamento = $andamento->sortBy(fn ($o) => [
            isset($agoraAtendendo[(int) $o->id]) ? 0 : 1,
            $ordemStatus[$o->status] ?? 9,
            in_array($o->prioridade, SolicitacaoServico::PRIORIDADES_ALTAS, true) ? 0 : 1,
            (int) $o->id,
        ])->values();

        // Indicadores.
        $abertasHoje = $ss()->where('criado_em', '>=', $hoje->utc())->count();
        $abertasOntem = $ss()->where('criado_em', '>=', $hoje->subDay()->utc())->where('criado_em', '<', $hoje->utc())->count();
        $concluidasHoje = $os()->whereIn('status', ['concluida', 'encerrada'])->where('concluida_em', '>=', $hoje->utc())->count();
        $concluidasMes = $os()->whereIn('status', ['concluida', 'encerrada'])->where('concluida_em', '>=', $inicioMes->utc())->count();
        [$linhas] = app(PainelManutencao::class)->linhasDeTempo($os()->whereIn('status', ['concluida', 'encerrada'])
            ->where('concluida_em', '>=', $inicioMes->utc()));
        $tempos = PainelManutencao::indicadores($linhas);
        $avaliadas = $os()->where('status', 'encerrada')->whereNotNull('avaliacao')->where('aceite_em', '>=', $inicioMes->utc())->pluck('avaliacao');
        $satisfacao = $avaliadas->isNotEmpty()
            ? (int) round(100 * $avaliadas->filter(fn ($a) => in_array($a, ['excelente', 'boa'], true))->count() / $avaliadas->count())
            : null;

        return [
            'agora' => $agora,
            'pendentes' => $pendentes,
            'andamento' => $andamento,
            'atendendo' => $agoraAtendendo,
            'kpis' => [
                'fila' => $pendentes->count(),
                'fila_alta' => $pendentes->filter(fn ($s) => in_array($s->prioridade, SolicitacaoServico::PRIORIDADES_ALTAS, true))->count(),
                'mais_antiga' => $pendentes->sortBy(fn ($s) => (int) $s->id)->first()?->criado_em,
                'andamento' => $andamento->count(),
                'atendendo' => $agoraAtendendo->count(),
                'por_status' => collect(OrdemServico::STATUS_ABERTOS)->mapWithKeys(fn ($s) => [$s => $andamento->where('status', $s)->count()]),
                'abertas_hoje' => $abertasHoje,
                'abertas_ontem' => $abertasOntem,
                'concluidas_hoje' => $concluidasHoje,
                'concluidas_mes' => $concluidasMes,
                'atendimento_min' => $tempos['atendimento'],
                'reparo_min' => $tempos['reparo'],
                'meta_atendimento_min' => $tempos['meta_atendimento'],
                'dentro_atendimento' => $tempos['com_meta_atendimento'] ? (int) round(100 * $tempos['dentro_atendimento'] / $tempos['com_meta_atendimento']) : null,
                'satisfacao' => $satisfacao,
                'avaliacoes' => $avaliadas->count(),
            ],
            'mantenedores' => $this->mantenedores($andamento, $agoraAtendendo),
            'grafico' => $this->grafico($ss(), $os(), $hoje),
            'iot' => $this->dispositivos(),
        ];
    }

    /**
     * Mantenedores ativos da Tecnologia (e os de "Todas") com os chamados em aberto que estão com cada um (OS atribuída
     * a ele, como principal ou na equipe) e o atendimento em andamento agora. Quem está atendendo vem primeiro, depois
     * quem tem mais chamados; quem está livre aparece no fim ("Sem chamados").
     *
     * @return Collection<int, array{mantenedor: Mantenedor, chamados: Collection, atendendo: ?ApontamentoHoras}>
     */
    private function mantenedores(Collection $andamento, Collection $agoraAtendendo): Collection
    {
        $atendendoPorMantenedor = $agoraAtendendo->flatten(1)->keyBy(fn ($a) => (int) $a->mantenedor_id);

        return Mantenedor::withoutGlobalScopes()->with('usuario')->where('ativo', true)
            ->whereIn('unidade', [self::UNIDADE, 'ambos'])->get()
            ->map(fn (Mantenedor $m) => [
                'mantenedor' => $m,
                'chamados' => $andamento->filter(fn ($o) => $o->mantenedoresAtribuidos()->contains(fn ($x) => (int) $x->id === (int) $m->id))->values(),
                'atendendo' => $atendendoPorMantenedor[(int) $m->id] ?? null,
            ])
            ->sortBy(fn ($l) => [$l['atendendo'] ? 0 : 1, -$l['chamados']->count(), mb_strtolower($l['mantenedor']->nomeExibicao())])
            ->values();
    }

    /** SS abertas × OS concluídas por dia (local), nos últimos DIAS_GRAFICO dias. @return list<array<string, mixed>> */
    private function grafico($ss, $os, CarbonImmutable $hoje): array
    {
        $inicio = $hoje->subDays(self::DIAS_GRAFICO - 1);
        $fuso = HorasManutencao::fuso();
        $porDia = fn (Collection $datas) => $datas->filter()->countBy(fn ($d) => CarbonImmutable::parse($d)->setTimezone($fuso)->format('Y-m-d'));
        $abertas = $porDia($ss->where('criado_em', '>=', $inicio->utc())->pluck('criado_em'));
        $concluidas = $porDia($os->whereIn('status', ['concluida', 'encerrada'])->where('concluida_em', '>=', $inicio->utc())->pluck('concluida_em'));
        $dias = [];
        for ($d = $inicio; $d->lte($hoje); $d = $d->addDay()) {
            $k = $d->format('Y-m-d');
            $dias[] = ['dia' => $d, 'abertas' => (int) ($abertas[$k] ?? 0), 'concluidas' => (int) ($concluidas[$k] ?? 0)];
        }

        return $dias;
    }

    /**
     * Dispositivos IoT ativos com a situação do sinal e as máquinas/canais ligados a cada um (problemas primeiro).
     *
     * @return array{lista: Collection, online: int, sem_sinal: int, nunca: int, inativos: int}
     */
    private function dispositivos(): array
    {
        $todos = DispositivoIot::withoutGlobalScopes()->get();
        $ativos = $todos->where('ativo', true)->values();
        $ids = $ativos->pluck('id')->map(fn ($id) => (int) $id)->all();
        $ligacoes = collect();
        if ($ids) {
            $maquinas = Maquina::withoutGlobalScopes()
                ->where(fn ($q) => $q->whereIntegerInRaw('iot1_dispositivo_id', $ids)->orWhereIntegerInRaw('iot2_dispositivo_id', $ids)
                    ->orWhereIntegerInRaw('iot3_dispositivo_id', $ids))
                ->get(['id', 'codigo', 'nome', 'ativo', 'situacao', 'iot1_dispositivo_id', 'iot1_canal', 'iot2_dispositivo_id', 'iot2_canal', 'iot3_dispositivo_id', 'iot3_canal']);
            foreach ($maquinas as $m) {
                foreach ([1, 2, 3] as $n) {
                    if ($m->{"iot{$n}_dispositivo_id"}) {
                        $ligacoes->push(['dispositivo_id' => (int) $m->{"iot{$n}_dispositivo_id"}, 'maquina' => $m, 'canal' => self::canal($m->{"iot{$n}_canal"})]);
                    }
                }
            }
        }
        $ligacoes = $ligacoes->groupBy('dispositivo_id');
        $ordem = ['sem_sinal' => 0, 'nunca' => 1, 'online' => 2];
        $lista = $ativos->map(fn (DispositivoIot $d) => [
            'dispositivo' => $d,
            'situacao' => $d->situacao(),
            'ligacoes' => ($ligacoes[(int) $d->id] ?? collect())->sortBy(fn ($l) => $l['canal'])->values(),
        ])->sortBy(fn ($l) => [$ordem[$l['situacao']] ?? 9, mb_strtolower((string) $l['dispositivo']->nome)])->values();

        return [
            'lista' => $lista,
            'online' => $lista->where('situacao', 'online')->count(),
            'sem_sinal' => $lista->where('situacao', 'sem_sinal')->count(),
            'nunca' => $lista->where('situacao', 'nunca')->count(),
            'inativos' => $todos->count() - $ativos->count(),
        ];
    }

    /** "chd1_value" → "Canal 1". */
    public static function canal(?string $canal): string
    {
        return preg_match('/chd(\d)/', (string) $canal, $m) ? 'Canal '.$m[1] : (string) $canal;
    }

    /**
     * Recurso do chamado em duas partes (nome e detalhe): item de TI, máquina ou local.
     *
     * @return array{0: string, 1: ?string}
     */
    public static function recurso(Model $chamado): array
    {
        if ($chamado->itemTi) {
            return [(string) $chamado->itemTi->descricao, trim($chamado->itemTi->codigo().' '.($chamado->local?->nome ?? ''))];
        }
        if ($chamado->maquina) {
            return [(string) $chamado->maquina->nome, $chamado->local?->nome];
        }
        if ($chamado->local) {
            return [(string) $chamado->local->nome, null];
        }

        return ['', null];
    }

    /**
     * Situação da espera de uma SS diante da meta de atendimento da área: ok, perto (75% da meta) ou estourada. Sem meta:
     * até 4 h ok, até 24 h perto, depois estourada. @return array{nivel: string, pct: int}
     */
    public static function espera(?CarbonInterface $desde, ?int $metaMin): array
    {
        if (! $desde) {
            return ['nivel' => 'ok', 'pct' => 0];
        }
        $min = max(0, (now()->getTimestamp() - $desde->getTimestamp()) / 60);
        [$perto, $limite] = $metaMin ? [$metaMin * .75, $metaMin] : [240, 1440];
        $pct = (int) min(100, round(100 * $min / $limite));

        return ['nivel' => $min >= $limite ? 'estourada' : ($min >= $perto ? 'perto' : 'ok'), 'pct' => $pct];
    }

    /** Minutos em texto curto ("2 h 15 min", "3 d 4 h"). */
    public static function tempo(?float $min): string
    {
        if ($min === null) {
            return '—';
        }
        $min = (int) round($min);

        return match (true) {
            $min >= 1440 => intdiv($min, 1440).' d '.intdiv($min % 1440, 60).' h',
            $min >= 60 => intdiv($min, 60).' h '.str_pad((string) ($min % 60), 2, '0', STR_PAD_LEFT),
            default => $min.' min',
        };
    }
}
