<?php

namespace App\Services\Manutencao;

use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\Mantenedor;
use App\Models\Usuario;
use App\Support\AcessoOs;
use App\Support\JornadaSemanal;
use App\Support\Unidades;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * "Apontar horas" (portal /ordens-de-servico/minhas e "Minhas OS" do app) — regra ÚNICA de:
 * - "Apontar como": quem pode ser escolhido (o próprio mantenedor e, para quem APROVA OS — a mesma permissão do
 *   select "Apontar como" da tela da OS —, os mantenedores ativos das mesmas áreas executantes do usuário logado);
 * - filtros da lista "OS para atender" (emitida de/até, situações e responsável), sempre do mantenedor escolhido.
 * Iniciar o apontamento para outro continua conferido por OS em ApontamentoHorasController::mantenedor (podeAprovar).
 */
final class FilaApontamento
{
    /** Situações que aparecem na fila (as da OS em aberto). */
    public const SITUACOES = [
        'aberta' => 'Aberta',
        'em_execucao' => 'Em execução',
        'aguardando_material' => 'Aguardando material',
        'aguard_solicitante' => 'Aguardando solicitante',
    ];

    public const RESPONSAVEL = [
        'todas' => 'Todas',
        'minhas' => 'Só as minhas',
        'sem' => 'Sem responsável',
        'compartilhadas' => 'Compartilhadas',
    ];

    /** Pode apontar por outro mantenedor? A mesma regra do select da tela da OS (quem aprova OS). */
    public static function podeEscolherOutro(Usuario $u): bool
    {
        return AcessoOs::podeAprovar($u);
    }

    /**
     * Opções do "Apontar como": o próprio mantenedor (primeiro) e, para quem pode escolher outro, os mantenedores ATIVOS
     * que atendem alguma das mesmas áreas executantes do usuário (sem cadastro de áreas: as áreas que ele administra).
     *
     * @return Collection<int, Mantenedor>
     */
    public static function opcoes(Usuario $u): Collection
    {
        $eu = AcessoOs::mantenedorDo($u);
        $lista = collect($eu ? [$eu] : []);
        if (! self::podeEscolherOutro($u)) {
            return $lista;
        }
        $areas = AcessoOs::areasDo($u);
        if ($areas === []) {
            $areas = AcessoOs::areas()->filter(fn ($a) => AcessoOs::ehAdminDa($u, $a->unidade))->pluck('id')->map(fn ($i) => (int) $i)->all();
        }
        $outros = Mantenedor::withoutGlobalScopes()->with(['areas', 'usuario'])->where('ativo', true)
            ->whereHas('areas', fn ($q) => $q->whereIn('os_areas_executantes.id', $areas ?: [0]))
            ->orderBy('nome')->get()
            ->reject(fn ($m) => $eu && (int) $m->id === (int) $eu->id);

        return $lista->concat($outros)->values();
    }

    /** O mantenedor escolhido (vazio ou fora das opções = o próprio usuário). */
    public static function escolhido(Usuario $u, mixed $id): ?Mantenedor
    {
        $opcoes = self::opcoes($u);
        $id = (int) $id;

        return ($id ? $opcoes->first(fn ($m) => (int) $m->id === $id) : null) ?? AcessoOs::mantenedorDo($u);
    }

    /**
     * Filtros normalizados (vazios = comportamento antigo: todas as situações em aberto, as do mantenedor + as sem ninguém).
     *
     * @return array{de: ?string, ate: ?string, situacoes: list<string>, responsavel: string}
     */
    public static function filtros(array $entrada): array
    {
        $data = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : null;
        $situacoes = array_values(array_intersect(array_keys(self::SITUACOES), array_map('strval', (array) ($entrada['situacoes'] ?? []))));
        $responsavel = (string) ($entrada['responsavel'] ?? 'todas');

        return [
            'de' => $data($entrada['de'] ?? null),
            'ate' => $data($entrada['ate'] ?? null),
            'situacoes' => $situacoes,
            'responsavel' => array_key_exists($responsavel, self::RESPONSAVEL) ? $responsavel : 'todas',
            // Unidade (18/12/2026): o menu de cada unidade (Manutenção, Ferramentaria, Tecnologia) abre a tela já filtrada.
            'unidade' => in_array($entrada['unidade'] ?? null, Unidades::areas(), true) ? (string) $entrada['unidade'] : null,
        ];
    }

    /** Aplica a fila do mantenedor e os filtros numa consulta de OS já restrita ao que o usuário logado vê. */
    public static function aplicar(Builder $consulta, ?Mantenedor $m, array $f): Builder
    {
        $id = $m ? (int) $m->id : 0;
        $temEle = fn ($q) => $q->where('ordens_servico.responsavel_id', $id)
            ->orWhereHas('mantenedores', fn ($w) => $w->where('os_mantenedores.id', $id));
        $semNinguem = fn ($q) => $q->whereNull('ordens_servico.responsavel_id')->whereDoesntHave('mantenedores');
        $temOutro = fn ($q) => $q->where(fn ($r) => $r->whereNotNull('ordens_servico.responsavel_id')->where('ordens_servico.responsavel_id', '<>', $id))
            ->orWhereHas('mantenedores', fn ($w) => $w->where('os_mantenedores.id', '<>', $id));

        $consulta->whereIn('ordens_servico.status', $f['situacoes'] ?: array_keys(self::SITUACOES));
        match ($m ? $f['responsavel'] : 'todas') {
            'minhas' => $consulta->where($temEle)->whereNot($temOutro),
            'sem' => $consulta->where($semNinguem),
            'compartilhadas' => $consulta->where($temEle)->where($temOutro),
            default => $m ? $consulta->where(fn ($q) => $q->where($temEle)->orWhere($semNinguem)) : $consulta,
        };
        if ($f['unidade'] ?? null) {
            $consulta->where('ordens_servico.unidade', $f['unidade']);
        }
        $fuso = config('oee.fuso_exibicao');
        if ($f['de']) {
            $consulta->where('ordens_servico.criado_em', '>=', CarbonImmutable::parse($f['de'], $fuso)->startOfDay()->utc());
        }
        if ($f['ate']) {
            $consulta->where('ordens_servico.criado_em', '<', CarbonImmutable::parse($f['ate'], $fuso)->addDay()->startOfDay()->utc());
        }

        return $consulta;
    }

    /** Cabeçalho do mantenedor: jornada e minutos apontados hoje. @return array{jornada: string, hoje_minutos: int} */
    public static function cabecalho(Mantenedor $m): array
    {
        $minutos = ApontamentoHoras::where('mantenedor_id', $m->id)
            ->where('inicio', '>=', now(config('oee.fuso_exibicao'))->startOfDay()->utc())->get()
            ->sum(fn ($a) => $a->minutosTotais());

        return ['jornada' => JornadaSemanal::textoTurnos(JornadaSemanal::turnos($m)), 'hoje_minutos' => (int) $minutos];
    }

    /** Ordem da fila: prioridade e número (como antes). */
    public static function ordenar(Builder $consulta): Builder
    {
        return $consulta->orderByRaw("CASE ordens_servico.prioridade WHEN 'urgente' THEN 0 WHEN 'alta' THEN 1 WHEN 'media' THEN 2 ELSE 3 END")
            ->orderBy('ordens_servico.id');
    }

    /** Rótulo no "Apontar como": "Eu (nome)" para o próprio usuário. */
    public static function rotulo(Mantenedor $m, ?Usuario $u): string
    {
        return $u && (int) $m->usuario_id === (int) $u->id ? "Eu ({$m->nomeExibicao()})" : $m->nomeExibicao();
    }
}
