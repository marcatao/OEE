<?php

namespace App\Services\Manutencao;

use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\EscalonamentoCiente;
use App\Models\Manutencao\EscalonamentoOs;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Escalonamento da Manutenção — regra ÚNICA (pedido do usuário em 18/12/2026, prévia aprovada). Só a unidade
 * Manutenção e só as áreas executantes com meta:
 * - ATENDIMENTO: SS sem 1º apontamento de horas (pendente, ou já OS aberta sem apontamento) há mais que a meta de
 *   atendimento da área, contando da abertura da SS (a mesma conta do Painel: abertura → 1º apontamento);
 * - REPARO: OS aberta com apontamento e não concluída há mais que a meta de reparo, contando do 1º apontamento (a mesma
 *   conta do Painel: 1º apontamento → conclusão).
 * Passou da meta: aviso ao Gestor de Manutenção (perfil `gestor_manutencao`). Passado, DEPOIS desse aviso, o tempo
 * "Escalar diretor" da área (atendimento ou reparo; vazio = não escala) e ainda não atendida/concluída: aviso ao Diretor
 * Industrial (`diretor_industrial`). Antes do prazo nada aparece para os dois. O aviso continua (portal e app, tocando —
 * no celular só o que passa em `tocaNoCelular`, check da área "somente máquina parada", 21/12/2026)
 * para cada pessoa até ela dar "Ciente" ou o chamado ser atendido/concluído (`resolvido_em`). Avisos e "Ciente" vão
 * para o histórico da SS/OS. Conferido a cada minuto pelo comando `os:escalonar`.
 */
class EscalonamentoManutencao
{
    public const UNIDADE = 'manutencao';

    public function __construct(private readonly FluxoOrdemServico $fluxo) {}

    /**
     * Cria os avisos que venceram e encerra os que deixaram de valer.
     *
     * @return array{avisados: int, resolvidos: int}
     */
    public function conferir(?CarbonInterface $agora = null): array
    {
        $agora = CarbonImmutable::instance($agora ?? now());
        $vencidos = $this->vencidos($agora);
        $avisados = 0;
        foreach ($vencidos as $base => $c) {
            $gestor = $this->garantir($base, 'gestor', $c, (int) $c['meta'], $agora, $avisados);
            if ($gestor && $gestor->resolvido_em === null && $c['escalar'] !== null
                && $agora->getTimestamp() >= $gestor->avisado_em->getTimestamp() + $c['escalar'] * 60) {
                $this->garantir($base, 'diretor', $c, (int) $c['meta'] + (int) $c['escalar'], $agora, $avisados);
            }
        }

        // Atendida, concluída, cancelada, área sem meta…: o aviso deixa de valer para todos.
        $resolvidos = 0;
        foreach (EscalonamentoOs::whereNull('resolvido_em')->get() as $e) {
            $base = Str::beforeLast($e->chave, ':');
            if (! isset($vencidos[$base])) {
                $e->update(['resolvido_em' => $agora, 'motivo_resolvido' => $this->motivoResolvido($e)]);
                $resolvidos++;
            }
        }

        return ['avisados' => $avisados, 'resolvidos' => $resolvidos];
    }

    /**
     * Avisos em aberto que a pessoa ainda não marcou "Ciente" (os do nível dos perfis dela), mais antigos primeiro.
     *
     * @return Collection<int, EscalonamentoOs>
     */
    public function pendentesPara(Usuario $u): Collection
    {
        $niveis = $this->niveisDe($u);
        if ($niveis === [] || ! $u->ativo) {
            return collect();
        }

        return EscalonamentoOs::whereNull('resolvido_em')->whereIn('nivel', $niveis)
            ->whereDoesntHave('cientes', fn ($q) => $q->where('usuario_id', $u->id))
            ->with(['solicitacao.maquina' => fn ($q) => $q->withoutGlobalScopes(), 'solicitacao.solicitante',
                'ordemServico.maquina' => fn ($q) => $q->withoutGlobalScopes(), 'areaExecutante'])
            ->orderBy('avisado_em')->orderBy('id')->limit(50)->get();
    }

    /** Os mesmos avisos prontos para a tela, o sino e o aplicativo. @return list<array<string, mixed>> */
    public function alertasPara(Usuario $u): array
    {
        return $this->pendentesPara($u)->map(fn ($e) => $this->paraExibir($e))->values()->all();
    }

    /**
     * Avisos que TOCAM no celular (aplicativo: GET /api/app/escalonamentos): os de `alertasPara` que passam no check da
     * área "Tocar no celular dos gestores somente máquina parada" (`tocaNoCelular`). O portal (quadro fixo e sino)
     * continua com todos. @return list<array<string, mixed>>
     */
    public function alertasParaCelular(Usuario $u): array
    {
        return $this->pendentesPara($u)->filter(fn ($e) => $this->tocaNoCelular($e))->map(fn ($e) => $this->paraExibir($e))->values()->all();
    }

    /**
     * Regra ÚNICA do toque no celular (pedido do usuário em 21/12/2026): área com o check marcado (padrão) = só o
     * chamado com "Máquina parada" (o da OS, se já virou OS; senão o da SS); desmarcado = todos.
     */
    public function tocaNoCelular(EscalonamentoOs $e): bool
    {
        $area = $e->areaExecutante;
        if ($area === null || ! $area->tocar_so_maquina_parada) {
            return true;
        }

        return (bool) ($e->ordemServico ?? $e->solicitacao)?->maquina_parada;
    }

    /** "Ciente" da pessoa (portal ou app): o aviso para de aparecer e de tocar para ela; vai para o histórico. */
    public function ciente(Usuario $u, int $id, string $origem): void
    {
        $e = EscalonamentoOs::whereIn('nivel', $this->niveisDe($u))->findOrFail($id);
        try {
            DB::transaction(function () use ($e, $u, $origem) {
                EscalonamentoCiente::create(['escalonamento_id' => $e->id, 'usuario_id' => $u->id,
                    'origem' => $origem === 'app' ? 'app' : 'portal', 'ciente_em' => now()]);
                $this->fluxo->registrar($e->ordemServico, $e->solicitacao, 'escalonamento_ciente', null, null,
                    'Ciente — '.$u->nome.' ('.EscalonamentoOs::NIVEIS[$e->nivel].', '.($origem === 'app' ? 'aplicativo' : 'portal').') do aviso de '
                    .mb_strtolower(EscalonamentoOs::TIPOS[$e->tipo]).'.', $u);
            });
        } catch (UniqueConstraintViolationException) {
            // toque duplo: já estava ciente
        }
    }

    /** Níveis que a pessoa recebe pelos perfis dela. @return list<string> */
    public function niveisDe(Usuario $u): array
    {
        return array_keys(array_filter(EscalonamentoOs::PERFIL_DO_NIVEL, fn ($perfil) => $u->temPerfil($perfil)));
    }

    /** @return array<string, mixed> */
    public function paraExibir(EscalonamentoOs $e): array
    {
        $os = $e->ordemServico;
        $ss = $e->solicitacao;
        $registro = $os ?? $ss;
        $numero = $e->tipo === 'atendimento' && $ss ? $ss->numeroFormatado() : ($os?->numeroFormatado() ?? $ss?->numeroFormatado() ?? '—');
        $decorrido = $e->contagem_desde ? max(0, intdiv(now()->getTimestamp() - $e->contagem_desde->getTimestamp(), 60)) : 0;
        $area = $e->areaExecutante;
        $meta = $e->tipo === 'atendimento' ? $area?->meta_atendimento_min : $area?->meta_reparo_min;
        $escalar = $e->tipo === 'atendimento' ? $area?->escalar_diretor_atendimento_min : $area?->escalar_diretor_reparo_min;
        $maquina = $registro?->maquina ? trim(rtrim((string) $registro->maquina->codigo).' · '.$registro->maquina->nome) : null;
        $situacao = $e->tipo === 'atendimento'
            ? "{$numero} sem atendimento há ".self::duracao($decorrido)
            : "{$numero} em reparo há ".self::duracao($decorrido);
        $limite = 'meta '.AreaExecutante::hhmm($meta).($e->nivel === 'diretor' && $escalar !== null ? ' + '.AreaExecutante::hhmm($escalar) : '');

        return [
            'id' => (int) $e->id,
            'tipo' => $e->tipo,
            'nivel' => $e->nivel,
            'numero' => $numero,
            'titulo' => ($e->nivel === 'diretor' ? 'Escalado ao Diretor Industrial — ' : '').$situacao,
            'limite' => $limite,
            'texto' => collect([$area?->nome, $maquina ? $maquina.(($registro?->maquina_parada) ? ' (parada)' : '') : null,
                Str::limit((string) ($registro?->titulo ?: $registro?->descricao), 70),
                $ss?->solicitante ? 'aberta por '.$ss->solicitante->nome : null])->filter()->join(' · '),
            'minutos' => $decorrido,
            'avisado_em' => $e->avisado_em?->toIso8601String(),
            'url' => $os ? route('os.ordens.show', $os->id) : ($ss ? route('os.solicitacoes.show', $ss->id) : null),
            'ss_id' => $ss?->id,
            'os_id' => $os?->id,
        ];
    }

    /** "42 min", "8 h 05 min". */
    public static function duracao(int $minutos): string
    {
        return $minutos < 60 ? $minutos.' min' : intdiv($minutos, 60).' h '.str_pad((string) ($minutos % 60), 2, '0', STR_PAD_LEFT).' min';
    }

    /**
     * Chamados da Manutenção que passaram da meta agora, pela chave base ("atendimento:ss:12", "reparo:os:40").
     *
     * @return array<string, array{tipo: string, ss: ?int, os: ?int, area: int, desde: CarbonImmutable, meta: int, escalar: ?int}>
     */
    private function vencidos(CarbonImmutable $agora): array
    {
        $areas = AreaExecutante::withoutGlobalScopes()->where(fn ($q) => $q->whereNotNull('meta_atendimento_min')->orWhereNotNull('meta_reparo_min'))
            ->get()->keyBy(fn ($a) => (int) $a->id);
        if ($areas->isEmpty()) {
            return [];
        }
        $saida = [];
        $passou = fn (CarbonInterface $desde, ?int $meta) => $meta !== null && $agora->getTimestamp() >= $desde->getTimestamp() + $meta * 60;

        // Atendimento 1: SS ainda pendente (sem OS).
        $pendentes = SolicitacaoServico::withoutGlobalScopes()->where('unidade', self::UNIDADE)->where('status', 'pendente')
            ->whereNotNull('area_executante_id')->get(['id', 'area_executante_id', 'criado_em']);
        foreach ($pendentes as $ss) {
            $a = $areas[(int) $ss->area_executante_id] ?? null;
            if ($a && $ss->criado_em && $passou($ss->criado_em, $a->meta_atendimento_min)) {
                $saida['atendimento:ss:'.$ss->id] = ['tipo' => 'atendimento', 'ss' => (int) $ss->id, 'os' => null, 'area' => (int) $a->id,
                    'desde' => CarbonImmutable::instance($ss->criado_em), 'meta' => (int) $a->meta_atendimento_min, 'escalar' => $a->escalar_diretor_atendimento_min];
            }
        }

        $abertas = OrdemServico::withoutGlobalScopes()->where('unidade', self::UNIDADE)->whereIn('status', OrdemServico::STATUS_ABERTOS)
            ->whereNotNull('area_executante_id');
        $primeiros = ApontamentoHoras::whereIn('ordem_servico_id', (clone $abertas)->select('id'))
            ->groupBy('ordem_servico_id')->selectRaw('ordem_servico_id, MIN(inicio) as primeiro')
            ->pluck('primeiro', 'ordem_servico_id')->mapWithKeys(fn ($p, $id) => [(int) $id => $p]);
        foreach ($abertas->with('solicitacao:id,criado_em')->get(['id', 'solicitacao_id', 'area_executante_id']) as $os) {
            $a = $areas[(int) $os->area_executante_id] ?? null;
            if (! $a) {
                continue;
            }
            $primeiro = $primeiros[(int) $os->id] ?? null;
            if ($primeiro === null) {
                // Atendimento 2: a SS virou OS, mas ninguém apontou ainda (preventiva sem SS fica de fora).
                $desde = $os->solicitacao?->criado_em;
                if ($desde && $passou($desde, $a->meta_atendimento_min)) {
                    $saida['atendimento:ss:'.$os->solicitacao_id] = ['tipo' => 'atendimento', 'ss' => (int) $os->solicitacao_id, 'os' => (int) $os->id,
                        'area' => (int) $a->id, 'desde' => CarbonImmutable::instance($desde), 'meta' => (int) $a->meta_atendimento_min,
                        'escalar' => $a->escalar_diretor_atendimento_min];
                }

                continue;
            }
            $desde = CarbonImmutable::parse($primeiro, 'UTC');
            if ($passou($desde, $a->meta_reparo_min)) {
                $saida['reparo:os:'.$os->id] = ['tipo' => 'reparo', 'ss' => $os->solicitacao_id ? (int) $os->solicitacao_id : null, 'os' => (int) $os->id,
                    'area' => (int) $a->id, 'desde' => $desde, 'meta' => (int) $a->meta_reparo_min, 'escalar' => $a->escalar_diretor_reparo_min];
            }
        }

        return $saida;
    }

    /** Aviso do nível (cria uma vez; registra no histórico). Já resolvido antes não volta. */
    private function garantir(string $base, string $nivel, array $c, int $limite, CarbonImmutable $agora, int &$avisados): ?EscalonamentoOs
    {
        $chave = $base.':'.$nivel;
        $e = EscalonamentoOs::where('chave', $chave)->first();
        if ($e) {
            if ($e->resolvido_em === null && $c['os'] && ! $e->ordem_servico_id) {
                $e->update(['ordem_servico_id' => $c['os']]); // a SS virou OS depois do aviso: o alerta abre a OS
            }

            return $e;
        }
        try {
            $e = EscalonamentoOs::create(['tipo' => $c['tipo'], 'nivel' => $nivel, 'solicitacao_id' => $c['ss'], 'ordem_servico_id' => $c['os'],
                'area_executante_id' => $c['area'], 'chave' => $chave, 'contagem_desde' => $c['desde'], 'limite_min' => $limite, 'avisado_em' => $agora]);
        } catch (UniqueConstraintViolationException) {
            return EscalonamentoOs::where('chave', $chave)->first(); // outra execução criou ao mesmo tempo
        }
        $avisados++;
        $minutos = intdiv($agora->getTimestamp() - $c['desde']->getTimestamp(), 60);
        $os = $c['os'] ? OrdemServico::withoutGlobalScopes()->find($c['os']) : null;
        $ss = $c['ss'] ? SolicitacaoServico::withoutGlobalScopes()->find($c['ss']) : null;
        $this->fluxo->registrar($os, $ss, 'escalonamento', null, null,
            'Escalonado ao '.EscalonamentoOs::NIVEIS[$nivel].' ('.mb_strtolower(EscalonamentoOs::TIPOS[$c['tipo']]).': '
            .($c['tipo'] === 'atendimento' ? 'sem atendimento' : 'sem conclusão').' há '.self::duracao($minutos)
            .', limite '.AreaExecutante::hhmm($limite).').', null);

        return $e;
    }

    private function motivoResolvido(EscalonamentoOs $e): string
    {
        if ($e->tipo === 'atendimento') {
            $ss = $e->solicitacao;
            if ($ss && in_array($ss->status, ['rejeitada', 'cancelada'], true)) {
                return 'SS '.mb_strtolower(SolicitacaoServico::STATUS[$ss->status]);
            }

            return 'Atendida (1º apontamento)';
        }
        $os = $e->ordemServico;

        return $os ? 'OS '.mb_strtolower(OrdemServico::STATUS[$os->status] ?? $os->status) : 'OS fechada';
    }
}
