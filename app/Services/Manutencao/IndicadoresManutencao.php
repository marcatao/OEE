<?php

namespace App\Services\Manutencao;

use App\Models\CentroCusto;
use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\Mantenedor;
use App\Models\Manutencao\OrdemServico;
use App\Models\Usuario;
use App\Services\Calendario\DiasUteis;
use App\Services\Calendario\Feriados;
use App\Support\AcessoOs;
use App\Support\UnidadePadraoTela;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ordens de serviço › Indicadores (pedido do usuário em 04/12/2026, a partir da apresentação da reunião setorial da
 * manutenção): só com o que o usuário pode ver (AcessoOs::filtrar) e na unidade escolhida ("todas" = as dele).
 * - resumo do período (OS emitidas/concluídas, backlog, horas homem × máquina, máquinas paradas, tempos médios);
 * - HORAS APONTADAS POR SETOR (centro de custo — o padrão —, linha, edificação ou planta da máquina da OS): período, período anterior, média
 *   mensal dos 12 meses antes, as máquinas que mais consumiram horas (rosca) e as OS de cada uma;
 * - TEMPO DE ATENDIMENTO e TEMPO DE REPARO por área executante, mês a mês no ano do "Até", com a meta da área e a
 *   média — a MESMA regra do Painel (PainelManutencao::linhasDeTempo: abertura → 1º apontamento; 1º apontamento →
 *   conclusão; OS concluídas no mês) — e a OS de maior tempo do período;
 * - DISTRIBUIÇÃO por área: dias úteis (pelos calendários dos colaboradores da área), colaboradores (mantenedores ativos de hora homem que atendem a área), OS
 *   emitidas, OS por colaborador, por dia e por dia por colaborador, e as horas apontadas.
 */
final class IndicadoresManutencao
{
    /** Como agrupar as máquinas em setores (a tela escolhe). */
    public const SETOR_POR = ['centro_custo' => 'Centro de custo', 'linha' => 'Linha', 'edificacao' => 'Edificação', 'planta' => 'Planta'];

    /** Padrão da tela (pedido do usuário em 09/12/2026: a maioria das máquinas não tem linha). */
    public const SETOR_PADRAO = 'centro_custo';

    /**
     * Área dos APRENDIZES (pedido do usuário em 17/12/2026, "Retirar aprendizes"): aprendiz = mantenedor que atende uma
     * área executante com este texto no nome. "Retirar aprendizes" ignora os apontamentos deles.
     */
    public const AREA_APRENDIZES = 'SENAI';

    /** Opções das seções (17/12/2026): checks "Só máquina parada" e "Retirar aprendizes" de cada uma. */
    public const OPCOES_PADRAO = ['setor_parada' => false, 'setor_aprendizes' => false, 'tempo_aprendizes' => false, 'dist_aprendizes' => false];

    private const MESES = [1 => 'jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

    private DiasUteis $calendarios;

    public function __construct(private PainelManutencao $painel, private Feriados $feriados, DiasUteis $calendarios)
    {
        $this->calendarios = $calendarios->comMemoria(); // lê cada calendário uma vez nesta tela
    }

    /** @return array<string, mixed> */
    /** @param bool $soParada tempos de atendimento e reparo só das OS com máquina parada (15/12/2026) */
    public function dados(Usuario $u, string $unidade, CarbonImmutable $deLocal, CarbonImmutable $ateLocal, string $setorPor = self::SETOR_PADRAO, bool $soParada = false, array $opcoes = []): array
    {
        $opcoes += self::OPCOES_PADRAO;
        $aprendizes = self::aprendizes();
        $ehAprendiz = fn ($a) => in_array((int) $a->mantenedor_id, $aprendizes['mantenedores'], true);
        $deLocal = $deLocal->startOfDay();
        $ateLocal = $ateLocal->startOfDay();
        $os = fn (): Builder => AcessoOs::filtrar(OrdemServico::query(), $u)
            ->when($unidade !== UnidadePadraoTela::TODAS, fn ($q) => $q->where('ordens_servico.unidade', $unidade));
        [$antDe, $antAte] = self::periodoAnterior($deLocal, $ateLocal);

        // Apontamentos fechados de 12 meses antes do período até o fim dele (setores, médias e horas): uma consulta só.
        // Desde 17/12/2026 também o ano anterior inteiro (média do setor em %).
        $janelaDe = $deLocal->startOfMonth()->subMonths(12)->min(CarbonImmutable::create($ateLocal->year - 1, 1, 1, 0, 0, 0, $deLocal->getTimezone()));
        $aps = ApontamentoHoras::whereNotNull('fim')
            ->where('inicio', '>=', $janelaDe->utc())->where('inicio', '<', $ateLocal->addDay()->utc())
            ->whereIn('ordem_servico_id', $os()->select('ordens_servico.id'))
            ->get(['id', 'ordem_servico_id', 'mantenedor_id', 'inicio', 'minutos_normais', 'minutos_extras']);
        $fuso = HorasManutencao::fuso();
        $aps->each(function ($a) use ($fuso) {
            $a->setAttribute('dia_local', $a->inicio->copy()->setTimezone($fuso)->format('Y-m-d'));
            $a->setAttribute('min', (int) $a->minutos_normais + (int) $a->minutos_extras);
        });
        $maquinasHora = Mantenedor::withoutGlobalScopes()->where('tipo_hora', 'maquina')->pluck('id')->map(fn ($i) => (int) $i)->all();
        $noPeriodo = fn (Collection $c, CarbonImmutable $a, CarbonImmutable $b) => $c->filter(fn ($x) => $x->dia_local >= $a->format('Y-m-d') && $x->dia_local <= $b->format('Y-m-d'));
        $doPeriodo = $noPeriodo($aps, $deLocal, $ateLocal);
        $ehMaquina = fn ($a) => in_array((int) $a->mantenedor_id, $maquinasHora, true);

        $ordensIds = $aps->pluck('ordem_servico_id')->map(fn ($i) => (int) $i)->unique()->values()->all();
        $ordens = OrdemServico::withoutGlobalScopes()->whereIntegerInRaw('id', $ordensIds)
            ->with(['maquina' => fn ($q) => $q->withoutGlobalScopes()->with(['linha' => fn ($l) => $l->withoutGlobalScopes()->with(['planta' => fn ($p) => $p->withoutGlobalScopes(), 'edificacao' => fn ($e) => $e->withoutGlobalScopes()])])])
            // Local (sala, banheiro…, 09/12/2026): a OS sem máquina entra no CC/edificação do local.
            ->with(['local' => fn ($q) => $q->with(['edificacao' => fn ($e) => $e->with(['planta' => fn ($p) => $p->withoutGlobalScopes()])])])
            // "Onde" (15/12/2026): item de TI, ativo e ferramenta/molde da OS sem máquina.
            ->with(['itemTi' => fn ($q) => $q->with(['tipo', 'responsavel']), 'ativoManutencao', 'ferramenta'])
            ->get(['id', 'titulo', 'descricao', 'solucao', 'maquina_id', 'local_id', 'item_ti_id', 'ativo_manutencao_id', 'ferramenta_id', 'centro_custo', 'area_executante_id', 'unidade', 'maquina_parada'])->keyBy('id');

        // Tempos (regra do Painel): OS concluídas no ano do "Até"; com "Só máquina parada", só as OS com máquina parada.
        $ano = $ateLocal->year;
        $anoDe = CarbonImmutable::create($ano, 1, 1, 0, 0, 0, $fuso);
        [$linhasTempo] = $this->painel->linhasDeTempo($os()->whereIn('status', ['concluida', 'encerrada'])
            ->where('concluida_em', '>=', $anoDe->utc())->where('concluida_em', '<', $anoDe->addYear()->utc())
            ->when($soParada, fn ($q) => $q->where('maquina_parada', true)), $opcoes['tempo_aprendizes'] ? $aprendizes['mantenedores'] : []);

        // Horas por setor (17/12/2026): "Só máquina parada" e "Retirar aprendizes" só nesta seção.
        $apsSetor = $aps->filter(fn ($a) => (! $opcoes['setor_parada'] || ($ordens[(int) $a->ordem_servico_id] ?? null)?->maquina_parada)
            && (! $opcoes['setor_aprendizes'] || ! $ehAprendiz($a)));
        $mesAnt = $ateLocal->startOfMonth()->subMonth();
        $anoAnt = $ateLocal->year - 1;
        $linhasPeriodo = $linhasTempo->filter(fn ($l) => $l['mes'] >= $deLocal->format('Y-m') && $l['mes'] <= $ateLocal->format('Y-m'));

        return [
            'resumo' => $this->resumo($os, $deLocal, $ateLocal, $doPeriodo, $ehMaquina, $linhasPeriodo),
            'setores' => $this->setores($apsSetor, $noPeriodo($apsSetor, $deLocal, $ateLocal), $noPeriodo($apsSetor, $antDe, $antAte), $ordens, $setorPor, $deLocal,
                $noPeriodo($apsSetor, $mesAnt, $mesAnt->endOfMonth()->startOfDay()),
                $noPeriodo($apsSetor, CarbonImmutable::create($anoAnt, 1, 1, 0, 0, 0, $fuso), CarbonImmutable::create($anoAnt, 12, 31, 0, 0, 0, $fuso))),
            'mes_anterior' => self::MESES[$mesAnt->month].'/'.$mesAnt->year,
            'ano_anterior' => $anoAnt,
            'tempos' => $this->temposPorArea($linhasTempo, $deLocal, $ateLocal),
            'distribuicao' => $this->distribuicao($os, $unidade, $u, $deLocal, $ateLocal, $doPeriodo, $ordens, $ehMaquina, $opcoes['dist_aprendizes'] ? $aprendizes : null),
            'area_aprendizes' => $aprendizes['areas'] !== [],
            'ano' => $ano,
            'anterior' => [$antDe, $antAte],
        ];
    }

    /**
     * Período anterior para comparar: período em meses inteiros (ex.: o mês atual, mesmo pela metade) = os mesmos meses
     * antes, inteiros (o "mês anterior" da reunião); senão, o mesmo número de dias logo antes.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function periodoAnterior(CarbonImmutable $de, CarbonImmutable $ate): array
    {
        if ($de->day === 1) {
            $meses = ($ate->year - $de->year) * 12 + $ate->month - $de->month + 1;
            $antDe = $de->subMonths($meses);

            return [$antDe, $de->subDay()];
        }
        $dias = (int) $de->diffInDays($ate) + 1;

        return [$de->subDays($dias), $de->subDay()];
    }

    private function resumo(callable $os, CarbonImmutable $de, CarbonImmutable $ate, Collection $aps, callable $ehMaquina, Collection $linhas): array
    {
        $desde = $de->utc();
        $ateEx = $ate->addDay()->utc();
        $emitidas = $os()->where('ordens_servico.criado_em', '>=', $desde)->where('ordens_servico.criado_em', '<', $ateEx);
        $ind = PainelManutencao::indicadores($linhas);

        return [
            'emitidas' => (clone $emitidas)->count(),
            'corretivas' => (clone $emitidas)->where('tipo', 'corretiva')->count(),
            'preventivas' => (clone $emitidas)->where('tipo', 'preventiva')->count(),
            'concluidas' => $os()->whereIn('status', ['concluida', 'encerrada'])->where('concluida_em', '>=', $desde)->where('concluida_em', '<', $ateEx)->count(),
            'backlog' => $os()->whereIn('status', OrdemServico::STATUS_ABERTOS)->count(),
            'maquinas_paradas' => (clone $emitidas)->where('maquina_parada', true)->whereNotNull('maquina_id')->distinct()->count('maquina_id'),
            'paradas_agora' => $os()->whereIn('status', OrdemServico::STATUS_ABERTOS)->where('maquina_parada', true)->whereNotNull('maquina_id')->distinct()->count('maquina_id'),
            'horas_homem' => (int) $aps->reject($ehMaquina)->sum('min'),
            'horas_maquina' => (int) $aps->filter($ehMaquina)->sum('min'),
            'atendimento' => $ind['atendimento'],
            'reparo' => $ind['reparo'],
            'dentro_atendimento' => $ind['com_meta_atendimento'] ? $ind['dentro_atendimento'] / $ind['com_meta_atendimento'] : null,
            'dentro_reparo' => $ind['com_meta_reparo'] ? $ind['dentro_reparo'] / $ind['com_meta_reparo'] : null,
            'os_tempo' => $ind['os'],
        ];
    }

    /**
     * Nome do setor da OS (pela máquina; sem máquina, pelo LOCAL da OS — CC do local, edificação/planta dele —; sem os
     * dois = "Sem máquina").
     */
    private function setorDa(?OrdemServico $o, string $por, array $ccs): string
    {
        $m = $o?->maquina;
        $local = $m ? null : $o?->local;
        if ($por === 'centro_custo') {
            $cc = trim((string) ($m?->centro_custo ?: ($local?->centro_custo ?: $o?->centro_custo)));

            return $cc === '' ? 'Sem centro de custo' : trim($cc.' '.($ccs[$cc] ?? ''));
        }
        if (! $m && $local?->edificacao && in_array($por, ['edificacao', 'planta'], true)) {
            return $por === 'planta' ? ($local->edificacao->planta?->nome ?? 'Sem planta') : $local->edificacao->nome;
        }
        if (! $m) {
            return 'Sem máquina (ativos, moldes, TI…)';
        }

        return match ($por) {
            'planta' => $m->linha?->planta?->nome ?? 'Sem planta',
            'edificacao' => $m->linha?->edificacao?->nome ?? 'Sem edificação',
            default => $m->linha?->nome ?? 'Sem linha',
        };
    }

    /**
     * @param  Collection  $mesAnterior  apontamentos do mês anterior ao do "Até" (17/12/2026: "Horas (%) <mês>")
     * @param  Collection  $anoAnterior  apontamentos do ano anterior inteiro (17/12/2026: média em %)
     */
    private function setores(Collection $aps, Collection $atual, Collection $anterior, Collection $ordens, string $por, CarbonImmutable $de, ?Collection $mesAnterior = null, ?Collection $anoAnterior = null): Collection
    {
        $mesAnterior ??= collect();
        $anoAnterior ??= collect();
        $totalAtual = (int) $atual->sum('min');
        $totalMes = (int) $mesAnterior->sum('min');
        $totalAno = (int) $anoAnterior->sum('min');
        $parte = fn (int $min, int $total) => $total > 0 ? $min / $total : null;
        $ccs = $por === 'centro_custo' ? CentroCusto::withoutGlobalScopes()->get(['ctt_custo', 'ctt_desc01'])
            ->mapWithKeys(fn ($c) => [trim((string) $c->ctt_custo) => trim((string) $c->ctt_desc01)])->all() : [];
        $setor = fn ($a) => $this->setorDa($ordens[(int) $a->ordem_servico_id] ?? null, $por, $ccs);
        // Média mensal: os 12 meses antes do período, contando só os meses em que já houve apontamento (sistema novo
        // não puxa a média para baixo).
        $antes = $aps->filter(fn ($a) => $a->dia_local < $de->startOfMonth()->format('Y-m-d') && $a->dia_local >= $de->startOfMonth()->subMonths(12)->format('Y-m-d'));
        $mesesComDados = max(1, $antes->map(fn ($a) => substr($a->dia_local, 0, 7))->unique()->count());

        // Título de cada setor: por centro de custo, só a descrição ("TORNEARIA"); o código fica só na chave do grupo.
        $titulos = [];
        if ($por === 'centro_custo') {
            foreach ($ccs as $codigo => $descricao) {
                if ($descricao !== '') {
                    $titulos[trim($codigo.' '.$descricao)] = $descricao;
                }
            }
        }

        return $atual->groupBy($setor)->map(function (Collection $g, string $nome) use ($anterior, $antes, $setor, $mesesComDados, $ordens, $titulos, $mesAnterior, $anoAnterior, $totalAtual, $totalMes, $totalAno, $parte) {
            $total = (int) $g->sum('min');
            $doMes = (int) $mesAnterior->filter(fn ($a) => $setor($a) === $nome)->sum('min');
            // "Onde" (15/12/2026): máquinas, itens de TI, ativos, ferramentas/moldes e serviço geral (pelo local; sem
            // local = "Serviço geral") juntos, para mostrar o que mais consome horas no setor.
            $porMaquina = $g->groupBy(fn ($a) => self::onde($ordens[(int) $a->ordem_servico_id] ?? null)['chave'])
                ->map(function (Collection $gm, string $chave) use ($ordens) {
                    $o = $ordens[(int) $gm->first()->ordem_servico_id] ?? null;
                    $onde = self::onde($o);

                    return [
                        'chave' => $chave,
                        'tipo' => $onde['tipo'],
                        'maquina' => $o?->maquina,
                        'nome' => $onde['codigo'],
                        'descricao' => $onde['descricao'],
                        'rotulo' => $onde['rotulo'],
                        'minutos' => (int) $gm->sum('min'),
                        'ordens' => $gm->groupBy(fn ($a) => (int) $a->ordem_servico_id)
                            ->map(fn ($go, $oid) => ['os' => $ordens[$oid] ?? null, 'minutos' => (int) $go->sum('min')])
                            ->sortByDesc('minutos')->take(3)->values(),
                    ];
                })->sortByDesc('minutos')->values();

            return [
                'nome' => $nome,
                // Título do card (15/12/2026): só o nome do setor ("TORNEARIA", sem o código do centro de custo).
                'titulo' => $titulos[$nome] ?? $nome,
                'minutos' => $total,
                'anterior' => (int) $anterior->filter(fn ($a) => $setor($a) === $nome)->sum('min'),
                'media' => (int) round($antes->filter(fn ($a) => $setor($a) === $nome)->sum('min') / $mesesComDados),
                // 17/12/2026: % das horas do setor sobre o total de todos os setores (período, mês anterior e ano anterior).
                'pct' => $parte($total, $totalAtual),
                'mes_anterior' => $doMes,
                'mes_anterior_pct' => $parte($doMes, $totalMes),
                'ano_anterior_pct' => $parte((int) $anoAnterior->filter(fn ($a) => $setor($a) === $nome)->sum('min'), $totalAno),
                'maquinas' => $porMaquina,
                // Lista simples de TODAS as OS do setor no período, da que tem mais horas para a que tem menos (a tela
                // filtra por máquina no navegador; pedido do usuário em 09/12/2026).
                'ordens' => $g->groupBy(fn ($a) => (int) $a->ordem_servico_id)
                    ->map(function (Collection $go, int $oid) use ($ordens) {
                        $o = $ordens[$oid] ?? null;
                        $onde = self::onde($o);

                        return [
                            'os' => $o,
                            'minutos' => (int) $go->sum('min'),
                            'onde' => $onde['chave'],
                            'onde_rotulo' => $onde['rotulo'],
                        ];
                    })->sortByDesc('minutos')->values(),
                'os' => $g->pluck('ordem_servico_id')->unique()->count(),
            ];
        })->sortByDesc('minutos')->values();
    }

    /**
     * "Onde" da OS (15/12/2026): o que recebeu o serviço — máquina, item do inventário de TI, ativo (não produtivo),
     * ferramenta/molde ou serviço geral (pelo local; sem local = "Serviço geral").
     *
     * @return array{chave: string, tipo: string, codigo: string, descricao: ?string, rotulo: string}
     */
    public static function onde(?OrdemServico $o): array
    {
        $item = fn (string $chave, string $tipo, string $codigo, ?string $descricao) => ['chave' => $chave, 'tipo' => $tipo,
            'codigo' => $codigo !== '' ? $codigo : (string) $descricao, 'descricao' => $descricao ?: null,
            'rotulo' => trim($codigo.($descricao && $descricao !== $codigo ? ' — '.$descricao : ''), ' —')];
        if ($m = $o?->maquina) {
            return $item('maquina:'.$m->id, 'Máquina', trim((string) $m->codigo), trim((string) $m->nome));
        }
        if ($i = $o?->itemTi) {
            $nomeTi = trim(trim((string) $i->tipo?->nome).' '.trim((string) $i->modelo)) ?: trim((string) $i->descricao);

            return $item('item_ti:'.$i->id, 'Item de TI', $i->codigo(), trim($nomeTi.($i->responsavel?->nome ? ' de '.$i->responsavel->nome : '')));
        }
        if ($a = $o?->ativoManutencao) {
            return $item('ativo:'.$a->id, 'Ativo', trim((string) $a->codigo), trim((string) $a->descricao));
        }
        if ($f = $o?->ferramenta) {
            return $item('ferramenta:'.$f->id, 'Ferramenta', $f->codigo(), trim((string) $f->h4_descri));
        }
        if ($l = $o?->local) {
            return ['chave' => 'local:'.$l->id, 'tipo' => 'Serviço geral', 'codigo' => trim((string) $l->codigo),
                'descricao' => trim((string) $l->nome), 'rotulo' => 'Serviço geral — '.$l->rotuloCurto()];
        }

        return ['chave' => 'geral', 'tipo' => 'Serviço geral', 'codigo' => 'Serviço geral', 'descricao' => null, 'rotulo' => 'Serviço geral'];
    }

    /**
     * Aprendizes (17/12/2026): as áreas executantes com AREA_APRENDIZES no nome e os mantenedores que atendem alguma delas.
     *
     * @return array{areas: list<int>, mantenedores: list<int>}
     */
    public static function aprendizes(): array
    {
        $areas = AreaExecutante::withoutGlobalScopes()->where('nome', 'like', '%'.self::AREA_APRENDIZES.'%')->pluck('id')->map(fn ($i) => (int) $i)->all();
        $mantenedores = $areas === [] ? [] : DB::table('os_mantenedor_areas')->whereIn('area_executante_id', $areas)
            ->distinct()->pluck('mantenedor_id')->map(fn ($i) => (int) $i)->all();

        return ['areas' => $areas, 'mantenedores' => array_values(array_unique($mantenedores))];
    }

    private function temposPorArea(Collection $linhas, CarbonImmutable $de, CarbonImmutable $ate): Collection
    {
        if ($linhas->isEmpty()) {
            return collect();
        }
        $areas = AreaExecutante::withoutGlobalScopes()->whereIn('id', $linhas->pluck('area_id')->unique()->all())->get()->keyBy('id');
        $ano = $ate->year;
        $doPeriodo = fn (Collection $g) => $g->filter(fn ($l) => $l['mes'] >= $de->format('Y-m') && $l['mes'] <= $ate->format('Y-m'));
        $maiores = function (Collection $g, string $campo) {
            $l = $g->filter(fn ($x) => $x[$campo] !== null)->sortByDesc($campo)->first();

            return $l ? ['os_id' => $l['os_id'], 'minutos' => $l[$campo]] : null;
        };
        $resultado = $linhas->groupBy('area_id')->map(function (Collection $g, $id) use ($areas, $ano, $doPeriodo, $maiores) {
            $meses = [];
            for ($m = 1; $m <= 12; $m++) {
                $chave = sprintf('%04d-%02d', $ano, $m);
                $doMes = $g->where('mes', $chave);
                $meses[$m] = [
                    'atendimento' => $doMes->isNotEmpty() ? $doMes->avg('atendimento') : null,
                    'reparo' => ($r = $doMes->pluck('reparo')->filter(fn ($v) => $v !== null))->isNotEmpty() ? $r->avg() : null,
                    // Soma do mês (15/12/2026, seletor "Média | Soma" da tela).
                    'soma_atendimento' => $doMes->isNotEmpty() ? $doMes->sum('atendimento') : null,
                    'soma_reparo' => $r->isNotEmpty() ? $r->sum() : null,
                    'os' => $doMes->count(),
                ];
            }
            $area = $areas[(int) $id] ?? null;
            $periodo = $doPeriodo($g);

            return [
                'area' => $area,
                'nome' => $area?->nome ?? '—',
                'meses' => $meses,
                'meta_atendimento' => $area?->meta_atendimento_min,
                'meta_reparo' => $area?->meta_reparo_min,
                'media_atendimento' => $g->avg('atendimento'),
                'media_reparo' => ($r = $g->pluck('reparo')->filter(fn ($v) => $v !== null))->isNotEmpty() ? $r->avg() : null,
                'soma_atendimento' => $g->sum('atendimento'),
                'soma_reparo' => $r->isNotEmpty() ? $r->sum() : null,
                'maior_atendimento' => $maiores($periodo, 'atendimento'),
                'maior_reparo' => $maiores($periodo, 'reparo'),
            ];
        })->sortBy('nome', SORT_NATURAL | SORT_FLAG_CASE)->values();
        // OS de maior tempo (número, título, máquina) numa consulta só.
        $ids = $resultado->flatMap(fn ($a) => [$a['maior_atendimento']['os_id'] ?? null, $a['maior_reparo']['os_id'] ?? null])->filter()->unique()->values()->all();
        $ordens = OrdemServico::withoutGlobalScopes()->whereIntegerInRaw('id', $ids)->with(['maquina' => fn ($q) => $q->withoutGlobalScopes()])->get()->keyBy('id');

        return $resultado->map(function ($a) use ($ordens) {
            foreach (['maior_atendimento', 'maior_reparo'] as $k) {
                if ($a[$k]) {
                    $a[$k]['os'] = $ordens[$a[$k]['os_id']] ?? null;
                }
            }

            return $a;
        });
    }

    /**
     * Dias úteis do período SEM calendário: segunda a sexta, sem os feriados padrão (nacionais, SP e São Bernardo), até
     * hoje se o período chega nele. Vale para a área sem colaborador (ver diasUteisDosColaboradores).
     */
    public function diasUteis(CarbonImmutable $de, CarbonImmutable $ate): int
    {
        $feriados = [];
        for ($a = $de->year; $a <= $ate->year; $a++) {
            $feriados += $this->feriados->doAno($a);
        }
        $n = 0;
        for ($d = $de; $d->lte($ate); $d = $d->addDay()) {
            if ($d->dayOfWeekIso <= 5 && ! isset($feriados[$d->format('Y-m-d')])) {
                $n++;
            }
        }

        return $n;
    }

    /**
     * Dias úteis da área pelos CALENDÁRIOS (09/12/2026): dias do período em que pelo menos um colaborador da área
     * trabalha, pelo calendário e pelos dias de trabalho do cadastro dele (DiasUteis::trabalha — feriados, ajustes e a
     * escala da semana do calendário). Sem colaborador: a regra sem calendário (diasUteis).
     */
    public function diasUteisDosColaboradores(Collection $colaboradores, CarbonImmutable $de, CarbonImmutable $ate): int
    {
        if ($colaboradores->isEmpty()) {
            return $this->diasUteis($de, $ate);
        }
        $n = 0;
        for ($d = $de; $d->lte($ate); $d = $d->addDay()) {
            if ($colaboradores->contains(fn ($m) => $this->calendarios->trabalha($m, $d))) {
                $n++;
            }
        }

        return $n;
    }

    /**
     * @param  ?array{areas: list<int>, mantenedores: list<int>}  $semAprendizes  "Retirar aprendizes" (17/12/2026): nos cards
     *                                                                            das OUTRAS áreas saem os aprendizes (colaboradores), as horas deles e as OS emitidas que só eles
     *                                                                            apontaram; a área dos aprendizes fica com os próprios dados
     */
    private function distribuicao(callable $os, string $unidade, Usuario $u, CarbonImmutable $de, CarbonImmutable $ate, Collection $aps, Collection $ordens, callable $ehMaquina, ?array $semAprendizes = null): Collection
    {
        $aprendizes = $semAprendizes['mantenedores'] ?? [];
        $areasAprendizes = $semAprendizes['areas'] ?? [];
        $ehAprendiz = fn ($a) => in_array((int) $a->mantenedor_id, $aprendizes, true);
        // OS feitas SÓ por aprendizes (todos os apontamentos da OS são deles).
        $soAprendizes = $aprendizes === [] ? collect() : ApontamentoHoras::query()
            ->whereIn('ordem_servico_id', $os()->where('ordens_servico.criado_em', '>=', $de->utc())->where('ordens_servico.criado_em', '<', $ate->addDay()->utc())->select('ordens_servico.id'))
            ->get(['ordem_servico_id', 'mantenedor_id'])->groupBy(fn ($a) => (int) $a->ordem_servico_id)
            ->filter(fn (Collection $g) => $g->every($ehAprendiz))->keys()->map(fn ($i) => (int) $i)->all();
        $hoje = CarbonImmutable::now(HorasManutencao::fuso())->startOfDay();
        $fimDias = $ate->min($hoje)->max($de);
        $unidades = $unidade === UnidadePadraoTela::TODAS ? AcessoOs::unidadesHabilitadas($u) : [$unidade];
        $areas = AreaExecutante::withoutGlobalScopes()->where('ativo', true)->whereIn('unidade', [...$unidades, 'ambos'])->orderBy('nome')->get();
        $emitidas = $os()->where('ordens_servico.criado_em', '>=', $de->utc())->where('ordens_servico.criado_em', '<', $ate->addDay()->utc())
            ->selectRaw('area_executante_id, count(*) as total')->groupBy('area_executante_id')->pluck('total', 'area_executante_id')
            ->mapWithKeys(fn ($t, $k) => [(int) $k => (int) $t]);
        $emitidasSoAprendizes = $soAprendizes === [] ? collect() : $os()->whereIntegerInRaw('ordens_servico.id', $soAprendizes)
            ->selectRaw('area_executante_id, count(*) as total')->groupBy('area_executante_id')->pluck('total', 'area_executante_id')
            ->mapWithKeys(fn ($t, $k) => [(int) $k => (int) $t]);
        // Colaboradores = mantenedores ATIVOS de hora homem que atendem a área (com o calendário e a jornada de cada um).
        $pares = DB::table('os_mantenedor_areas')->join('os_mantenedores', 'os_mantenedores.id', '=', 'os_mantenedor_areas.mantenedor_id')
            ->where('os_mantenedores.ativo', true)->where(fn ($q) => $q->where('os_mantenedores.tipo_hora', 'homem')->orWhereNull('os_mantenedores.tipo_hora'))
            ->distinct()->get(['os_mantenedor_areas.area_executante_id as area', 'os_mantenedores.id as mantenedor']);
        $mantenedores = Mantenedor::withoutGlobalScopes()->whereIntegerInRaw('id', $pares->pluck('mantenedor')->map(fn ($i) => (int) $i)->unique()->values()->all())
            ->get()->keyBy(fn ($m) => (int) $m->id);
        $colab = $pares->groupBy(fn ($p) => (int) $p->area)->map(fn ($g) => $g->map(fn ($p) => $mantenedores[(int) $p->mantenedor] ?? null)->filter()->values());
        $porArea = $aps->groupBy(fn ($a) => (int) ($ordens[(int) $a->ordem_servico_id]?->area_executante_id ?? 0));

        return $areas->map(function ($area) use ($de, $fimDias, $emitidas, $colab, $porArea, $ehMaquina, $aprendizes, $areasAprendizes, $ehAprendiz, $emitidasSoAprendizes) {
            $osN = $emitidas[(int) $area->id] ?? 0;
            $colaboradores = $colab[(int) $area->id] ?? collect();
            $horas = $porArea[(int) $area->id] ?? collect();
            if ($aprendizes !== [] && ! in_array((int) $area->id, $areasAprendizes, true)) {
                $osN -= $emitidasSoAprendizes[(int) $area->id] ?? 0;
                $colaboradores = $colaboradores->reject(fn ($m) => in_array((int) $m->id, $aprendizes, true))->values();
                $horas = $horas->reject($ehAprendiz);
            }
            $c = $colaboradores->count();
            $dias = $this->diasUteisDosColaboradores($colaboradores, $de, $fimDias);

            return [
                'area' => $area,
                'dias' => $dias,
                'colaboradores' => $c,
                'os' => $osN,
                'os_colaborador' => $c ? $osN / $c : null,
                'os_dia' => $dias ? $osN / $dias : null,
                'os_dia_colaborador' => $dias && $c ? $osN / $dias / $c : null,
                'horas_homem' => (int) $horas->reject($ehMaquina)->sum('min'),
                'horas_maquina' => (int) $horas->filter($ehMaquina)->sum('min'),
            ];
        })->filter(fn ($l) => $l['os'] > 0 || $l['colaboradores'] > 0 || $l['horas_homem'] > 0 || $l['horas_maquina'] > 0)->values();
    }
}
