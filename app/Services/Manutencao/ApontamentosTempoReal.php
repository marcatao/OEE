<?php

namespace App\Services\Manutencao;

use App\Models\CentroCusto;
use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\Mantenedor;
use App\Models\Manutencao\OrdemServico;
use App\Models\Usuario;
use App\Support\AcessoOs;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Apontamentos em tempo real (Ordens de serviço; pedido do usuário em 18/12/2026, prévia aprovada) — regra ÚNICA da
 * tela: os apontamentos de horas das OS que o usuário vê (AcessoOs::filtrar) de UMA unidade.
 * - Sem período informado: só quem está apontando AGORA (apontamento sem fim);
 * - com período (Data inicial / final, no fuso local): os em andamento E os finalizados que começaram no período.
 * Cards: total de apontamentos (do período, ou de hoje), ativos agora (pessoas com apontamento rodando), horas
 * acumuladas (rodando conta até agora) e média por OS (horas ÷ OS distintas).
 */
class ApontamentosTempoReal
{
    public const POR_PAGINA = 20;

    /**
     * @param  array{colaborador: ?int, os: ?string, de: ?string, ate: ?string}  $f
     * @return array<string, mixed>
     */
    public function montar(Usuario $u, string $unidade, array $f, int $pagina = 1): array
    {
        $fuso = config('oee.fuso_exibicao');
        $agora = CarbonImmutable::now();
        $comPeriodo = $f['de'] !== null || $f['ate'] !== null;
        $hoje = $agora->setTimezone($fuso)->format('Y-m-d');
        $de = CarbonImmutable::parse($f['de'] ?? $hoje, $fuso)->startOfDay()->utc();
        $ate = CarbonImmutable::parse($f['ate'] ?? $hoje, $fuso)->addDay()->startOfDay()->utc();

        $base = $this->base($u, $unidade, $f);
        $lista = (clone $base)->when($comPeriodo,
            fn ($q) => $q->where(fn ($w) => $w->whereNull('fim')->orWhere(fn ($p) => $p->where('inicio', '>=', $de)->where('inicio', '<', $ate))),
            fn ($q) => $q->whereNull('fim'));
        $paginas = (clone $lista)->with(['mantenedor' => fn ($q) => $q->withoutGlobalScopes()->with('usuario'),
            'ordemServico' => fn ($q) => $q->withoutGlobalScopes()->with(['areaExecutante' => fn ($a) => $a->withoutGlobalScopes()])])
            ->orderByRaw('CASE WHEN fim IS NULL THEN 0 ELSE 1 END')->orderByDesc('inicio')->orderByDesc('id')
            ->paginate(self::POR_PAGINA, ['*'], 'pagina', $pagina);

        // Cards: período (ou hoje) + os que estão rodando agora.
        $doPeriodo = (clone $base)->where(fn ($w) => $w->whereNull('fim')->orWhere(fn ($p) => $p->where('inicio', '>=', $de)->where('inicio', '<', $ate)))
            ->get(['id', 'ordem_servico_id', 'mantenedor_id', 'inicio', 'fim']);
        $minutos = (int) $doPeriodo->sum(fn ($a) => $this->minutos($a, $agora));
        $os = $doPeriodo->pluck('ordem_servico_id')->unique()->count();
        $rodando = $doPeriodo->whereNull('fim');

        return [
            'apontamentos' => $paginas,
            'linhas' => $this->linhas($paginas->getCollection(), $agora, $fuso),
            'com_periodo' => $comPeriodo,
            'ao_vivo' => $rodando->pluck('mantenedor_id')->unique()->count(),
            'cards' => [
                'total' => $doPeriodo->count(),
                'ativos' => $rodando->pluck('mantenedor_id')->unique()->count(),
                'minutos' => $minutos,
                'media_os' => $os > 0 ? intdiv($minutos, $os) : 0,
            ],
            'hoje' => $hoje,
        ];
    }

    /** Mantenedores do filtro "Colaborador": os ativos da unidade (e de "Todas"). @return Collection<int, Mantenedor> */
    public function colaboradores(string $unidade): Collection
    {
        return Mantenedor::withoutGlobalScopes()->where('ativo', true)->whereIn('unidade', [$unidade, 'ambos'])->with('usuario')->get()
            ->sortBy(fn ($m) => mb_strtolower($m->nomeExibicao()))->values();
    }

    /** "02:12" */
    public static function hhmm(int $minutos): string
    {
        return sprintf('%02d:%02d', intdiv($minutos, 60), $minutos % 60);
    }

    private function base(Usuario $u, string $unidade, array $f): Builder
    {
        $ordens = AcessoOs::filtrar(OrdemServico::query(), $u)->where('ordens_servico.unidade', $unidade);
        if ($f['os'] !== null && $f['os'] !== '') {
            $numero = (int) preg_replace('/\D/', '', $f['os']);
            $ordens->where('ordens_servico.id', $numero > 0 ? $numero : 0);
        }

        return ApontamentoHoras::query()->whereIn('ordem_servico_id', $ordens->select('ordens_servico.id'))
            ->when($f['colaborador'], fn ($q, $id) => $q->where('mantenedor_id', $id));
    }

    private function minutos(ApontamentoHoras $a, CarbonImmutable $agora): int
    {
        $fim = $a->fim ?? $agora;

        return max(0, intdiv($fim->getTimestamp() - $a->inicio->getTimestamp(), 60));
    }

    /** @return list<array<string, mixed>> */
    private function linhas(Collection $apontamentos, CarbonImmutable $agora, string $fuso): array
    {
        $ccs = $apontamentos->map(fn ($a) => trim((string) $a->ordemServico?->centro_custo))->filter()->unique()->values();
        $descricoes = $ccs->isEmpty() ? collect() : CentroCusto::withoutGlobalScopes()->whereIn('ctt_custo', $ccs->all())->get(['ctt_custo', 'ctt_desc01'])
            ->mapWithKeys(fn ($c) => [trim((string) $c->ctt_custo) => trim((string) $c->ctt_desc01)]);
        $hoje = $agora->setTimezone($fuso)->format('Y-m-d');

        return $apontamentos->map(function (ApontamentoHoras $a) use ($descricoes, $agora, $fuso, $hoje) {
            $m = $a->mantenedor;
            $os = $a->ordemServico;
            $inicio = CarbonImmutable::instance($a->inicio)->setTimezone($fuso);
            $cc = trim((string) $os?->centro_custo);
            $segundos = max(0, ($a->fim ?? $agora)->getTimestamp() - $a->inicio->getTimestamp());

            return [
                'id' => (int) $a->id,
                'mantenedor' => $m,
                'usuario' => $m?->usuario,
                'nome' => $m?->nomeExibicao() ?? '—',
                'matricula' => $m?->matricula ?: $m?->usuario?->matricula,
                'dia' => $inicio->format('d/m/Y'),
                'eh_hoje' => $inicio->format('Y-m-d') === $hoje,
                'hora' => $inicio->format('H:i'),
                'rodando' => $a->fim === null,
                'inicio_ts' => $a->inicio->getTimestamp(),
                'decorrido' => sprintf('%02d:%02d:%02d', intdiv($segundos, 3600), intdiv($segundos % 3600, 60), $segundos % 60),
                'cc' => $cc !== '' ? $cc.(isset($descricoes[$cc]) && $descricoes[$cc] !== '' ? ' - '.$descricoes[$cc] : '') : '—',
                'os' => $os,
                'descricao' => $os ? (string) ($os->titulo ?: $os->descricao) : '',
                'area' => $os?->areaExecutante?->nome,
                'area_unidade' => $os?->areaExecutante?->unidade ?? $os?->unidade,
            ];
        })->values()->all();
    }
}
