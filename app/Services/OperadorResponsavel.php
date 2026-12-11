<?php

namespace App\Services;

use App\Models\ApontamentoEstado;
use App\Models\Maquina;
use App\Models\OrdemProducao;
use App\Models\PeriodoOperador;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Operador responsável pela produção (pedido do usuário em 10/12/2026) — regra ÚNICA do portal e do app:
 * - Cada máquina com a sua OP começa SEM operador responsável. Quem tem o perfil operador e faz o primeiro apontamento
 *   real (ou altera um apontamento) do turno atual assume (origem "automatico").
 * - No portal (aba "Operadores" da OP) e no app dá para INDICAR o operador responsável (origem "manual") ou deixar sem.
 *   Depois de assumido ou indicado, editar apontamentos (de quem quer que seja) não muda o responsável.
 * - Vale até o FIM DO TURNO da máquina (fora de turno: até o próximo turno do dia ou a meia-noite); depois a máquina
 *   volta a ficar sem responsável. Trocar a OP da máquina também deixa sem responsável (a OP nova começa sem operador).
 * - Cada apontamento real grava o operador responsável (`operador_responsavel_id`): o de quando começou; o em aberto
 *   acompanha a indicação manual. Os períodos (`operadores_responsaveis`) formam a linha do tempo de cada OP.
 */
class OperadorResponsavel
{
    public function __construct(private TurnoDaMaquina $turnos) {}

    /** Período vigente da máquina agora, para a OP atual dela. null = sem operador responsável. Só leitura. */
    public function atual(Maquina $maquina): ?PeriodoOperador
    {
        return $this->vigenteAgora($maquina, $maquina->ordem_producao_id === null ? null : (int) $maquina->ordem_producao_id, encerrar: false);
    }

    /**
     * Período vigente agora para a OP informada; período em curso de OUTRA OP = sem responsável. Na gravação
     * ($encerrar), esse período da OP antiga é encerrado agora: a OP nova começa sem operador, e voltar para a OP antiga
     * não traz o operador de volta. Telas e API só leem (a OP da máquina muda logo DEPOIS de gravar o apontamento).
     */
    public function vigenteAgora(Maquina $maquina, ?int $opId, bool $encerrar = true): ?PeriodoOperador
    {
        $agora = CarbonImmutable::now();
        $periodo = $this->emCurso((int) $maquina->id, $agora);
        if ($periodo && (int) ($periodo->ordem_producao_id ?? 0) !== (int) ($opId ?? 0)) {
            if ($encerrar) {
                $periodo->update(['encerrado_em' => $agora]);
            }

            return null;
        }

        return $periodo;
    }

    /**
     * Apontamento real gravado (evento "saved"): com usuário logado do perfil operador e apontamento do turno atual,
     * ele assume se a máquina está sem responsável; depois grava o responsável no apontamento, se ainda não tem.
     */
    public function aoGravar(ApontamentoEstado $apontamento): void
    {
        $usuario = Auth::user();
        if ($usuario instanceof Usuario) {
            $this->assumirAoApontar($apontamento, $usuario);
        }
        $this->carimbar($apontamento);
    }

    /** Assume a máquina do apontamento, se ela estiver sem responsável (só operador, só apontamento do turno atual). */
    public function assumirAoApontar(ApontamentoEstado $apontamento, Usuario $usuario): ?PeriodoOperador
    {
        if (! $usuario->ativo || ! $usuario->temPerfil('operador')) {
            return null;
        }
        $maquina = Maquina::withoutGlobalScopes()->find($apontamento->maquina_id);
        if (! $maquina) {
            return null;
        }
        $agora = CarbonImmutable::now();
        if (! $this->doTurnoAtual($maquina, $apontamento, $agora)) {
            return null; // corrigir um apontamento de outro turno não faz assumir o turno de agora
        }
        $op = $this->opVigente($maquina, $apontamento);
        if ($this->vigenteAgora($maquina, $op) !== null) {
            return null; // já tem responsável: editar apontamentos não troca
        }
        $periodo = PeriodoOperador::create([
            'maquina_id' => $maquina->id, 'ordem_producao_id' => $op, 'usuario_id' => $usuario->id,
            'origem' => PeriodoOperador::AUTOMATICO, 'inicio' => $agora, 'fim' => $this->fimDoTurno($maquina, $agora),
            'definido_por_id' => $usuario->id, 'apontamento_id' => $apontamento->id,
        ]);
        $this->gravarNoApontamento($apontamento, (int) $usuario->id, sobrepor: false);
        $this->gravarNoAberto((int) $maquina->id, (int) $usuario->id, sobrepor: false);

        return $periodo;
    }

    /**
     * Indica o operador responsável da máquina (portal ou app), ou deixa sem ($operador null). Vale até o fim do turno.
     *
     * @throws ValidationException operador inativo, sem o perfil operador ou que não enxerga a máquina
     */
    public function indicar(Maquina $maquina, ?Usuario $operador, Usuario $por): ?PeriodoOperador
    {
        if ($operador !== null && ! $this->podeSerOperador($operador, $maquina)) {
            throw ValidationException::withMessages(['usuario_id' => "{$operador->nome} não pode ser o operador responsável: precisa estar ativo, ter o perfil Operador e enxergar a máquina."]);
        }
        $agora = CarbonImmutable::now();

        return DB::transaction(function () use ($maquina, $operador, $por, $agora) {
            // encerra o que estiver em curso na máquina (de qualquer OP)
            PeriodoOperador::where('maquina_id', $maquina->id)->where('inicio', '<=', $agora)->where('fim', '>', $agora)
                ->whereNull('encerrado_em')->update(['encerrado_em' => $agora, 'encerrado_por_id' => $por->id]);
            if ($operador === null) {
                return null;
            }
            $periodo = PeriodoOperador::create([
                'maquina_id' => $maquina->id,
                'ordem_producao_id' => $maquina->ordem_producao_id === null ? null : (int) $maquina->ordem_producao_id,
                'usuario_id' => $operador->id, 'origem' => PeriodoOperador::MANUAL, 'inicio' => $agora,
                'fim' => $this->fimDoTurno($maquina, $agora), 'definido_por_id' => $por->id,
            ]);
            $this->gravarNoAberto((int) $maquina->id, (int) $operador->id, sobrepor: true);

            return $periodo;
        });
    }

    /**
     * Operador informado JUNTO com o apontamento (campo OPCIONAL do formulário do apontamento real e das ações do app;
     * pedido do usuário em 10/12/2026). Vazio = segue a regra automática. Informado: o apontamento fica com esse operador
     * e, se ele está EM ABERTO, o operador passa a ser o responsável da máquina (como a indicação manual). Chamar
     * DEPOIS de gravar o apontamento e de atualizar a OP da máquina (SituacaoMaquina::aplicar).
     *
     * @throws ValidationException operador que não pode ser responsável pela máquina
     */
    public function informarNoApontamento(ApontamentoEstado $apontamento, ?int $operadorId, Usuario $por, string $campo = 'operador_responsavel_id'): void
    {
        if (! $operadorId) {
            return;
        }
        $maquina = Maquina::withoutGlobalScopes()->findOrFail((int) $apontamento->maquina_id);
        $operador = $this->conferirOperador($operadorId, $maquina, $campo);
        if ($apontamento->fim === null && (int) ($this->atual($maquina)?->usuario_id ?? 0) !== (int) $operador->id) {
            $this->indicar($maquina, $operador, $por);
        }
        $this->gravarNoApontamento($apontamento, (int) $operador->id, sobrepor: true);
    }

    /**
     * Usuário informado como operador da máquina, conferido (ativo, perfil operador, enxerga a máquina).
     *
     * @throws ValidationException
     */
    public function conferirOperador(int $operadorId, Maquina $maquina, string $campo = 'operador_responsavel_id'): Usuario
    {
        $operador = Usuario::find($operadorId);
        if (! $operador || ! $this->podeSerOperador($operador, $maquina)) {
            throw ValidationException::withMessages([$campo => ($operador ? $operador->nome : 'Esse usuário')
                .' não pode ser o operador responsável: precisa estar ativo, ter o perfil Operador e enxergar a máquina.']);
        }

        return $operador;
    }

    /**
     * Grava o operador responsável no apontamento sem operador: o do período que valia no início dele (mesma OP) ou,
     * se ele está em aberto, o de agora. Sem período = continua sem (nada é inventado). Não mexe na auditoria.
     */
    public function carimbar(ApontamentoEstado $apontamento): void
    {
        if ($apontamento->operador_responsavel_id !== null || ! $apontamento->exists) {
            return;
        }
        $op = $apontamento->ordem_producao_id === null ? null : (int) $apontamento->ordem_producao_id;
        $periodo = $this->emCurso((int) $apontamento->maquina_id, CarbonImmutable::instance($apontamento->inicio));
        if (! $periodo || (int) ($periodo->ordem_producao_id ?? 0) !== (int) ($op ?? 0)) {
            $periodo = null;
            if ($apontamento->fim === null) {
                $agora = $this->emCurso((int) $apontamento->maquina_id, CarbonImmutable::now());
                $periodo = $agora && (int) ($agora->ordem_producao_id ?? 0) === (int) ($op ?? 0) ? $agora : null;
            }
        }
        if ($periodo) {
            $this->gravarNoApontamento($apontamento, (int) $periodo->usuario_id, sobrepor: false);
        }
    }

    /**
     * Usuário pode ser o operador responsável da máquina: ativo, com o perfil operador, enxergando a unidade dela.
     * Sem máquina (lista do formulário antes de escolher a máquina): só ativo e operador.
     */
    public function podeSerOperador(Usuario $usuario, ?Maquina $maquina): bool
    {
        if (! $usuario->ativo || ! $usuario->temPerfil('operador')) {
            return false;
        }
        if ($maquina === null) {
            return true;
        }
        $unidades = $usuario->unidadesVisiveis();

        return $unidades === null || in_array((string) ($maquina->unidade ?? 'manutencao'), $unidades, true)
            || (string) $maquina->unidade === 'ambos';
    }

    /**
     * Usuários que podem ser indicados na máquina (ativos, perfil operador, enxergam a máquina), por nome. Filtro pelo
     * nome em $busca. O usuário $primeiro (o logado) vem na frente, se puder.
     *
     * @return Collection<int, Usuario>
     */
    public function operadoresPara(?Maquina $maquina, string $busca = '', int $limite = 50, ?Usuario $primeiro = null): Collection
    {
        $comPerfilNosGrupos = DB::table('grupo_usuario')->join('grupos', 'grupos.id', '=', 'grupo_usuario.grupo_id')
            ->where('grupos.ativo', true)->where('grupos.perfis', 'like', '%"operador"%')->select('grupo_usuario.usuario_id');
        $consulta = Usuario::query()->where('ativo', true)
            ->where(fn ($q) => $q->whereIn('id', DB::table('usuario_perfis')->where('perfil', 'operador')->select('usuario_id'))
                ->orWhereIn('id', $comPerfilNosGrupos)
                ->orWhere(fn ($l) => $l->whereIn('perfil', ['admin', 'operador'])
                    ->whereNotIn('id', DB::table('usuario_perfis')->select('usuario_id'))));
        foreach (preg_split('/\s+/', trim($busca), -1, PREG_SPLIT_NO_EMPTY) as $palavra) {
            $consulta->where('nome', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $palavra).'%');
        }
        $lista = $consulta->orderBy('nome')->limit($limite * 2)->get()
            ->filter(fn (Usuario $u) => $this->podeSerOperador($u, $maquina))->values();
        if ($primeiro && $lista->contains(fn ($u) => (int) $u->id === (int) $primeiro->id)) {
            $lista = $lista->sortBy(fn ($u) => (int) $u->id === (int) $primeiro->id ? 0 : 1, SORT_REGULAR, false)->values();
        }

        return $lista->take($limite)->values();
    }

    /**
     * Fim da responsabilidade iniciada em $momento: o fim do turno em que ele cai; fora de turno, o início do próximo
     * turno do mesmo dia; sem turno pela frente, a meia-noite (fuso local). Em UTC.
     */
    public function fimDoTurno(Maquina $maquina, CarbonImmutable $momento): CarbonImmutable
    {
        $local = $momento->setTimezone(HorarioApontamento::fuso());
        $turnos = [...$this->turnos->turnosQueComecamEm($maquina, $local->subDay()), ...$this->turnos->turnosQueComecamEm($maquina, $local)];
        foreach ($turnos as $t) {
            if ($momento->greaterThanOrEqualTo($t['de']) && $momento->lessThan($t['ate'])) {
                return $t['ate']->utc();
            }
        }
        $meiaNoite = $local->startOfDay()->addDay();
        foreach ($turnos as $t) {
            if ($t['de']->greaterThan($momento) && $t['de']->lessThanOrEqualTo($meiaNoite)) {
                return $t['de']->utc();
            }
        }

        return $meiaNoite->utc();
    }

    /**
     * Linha do tempo dos operadores responsáveis pela OP: os trechos apontados da OP (cada máquina) repartidos pelos
     * períodos de responsabilidade; trecho sem período = "sem responsável". Peças repartidas pelo tempo de cada
     * apontamento. Trechos seguidos do mesmo operador na mesma máquina viram um só.
     *
     * @return array{trechos: list<array>, resumo: list<array>}
     */
    public function linhaDoTempo(OrdemProducao $op): array
    {
        $agora = CarbonImmutable::now();
        $apontamentos = DB::table('apontamentos_estado')->where('ordem_producao_id', $op->id)
            ->orderBy('maquina_id')->orderBy('inicio')->get(['maquina_id', 'inicio', 'fim', 'pecas']);
        $periodos = PeriodoOperador::with(['usuario', 'definidoPor'])->where('ordem_producao_id', $op->id)
            ->orderBy('inicio')->get()->groupBy(fn ($p) => (int) $p->maquina_id);
        $maquinas = Maquina::withoutGlobalScopes()->whereIn('id', $apontamentos->pluck('maquina_id')->map(fn ($id) => (int) $id)->unique()->values())
            ->get()->keyBy(fn ($m) => (int) $m->id);

        $trechos = [];
        foreach ($apontamentos as $a) {
            $maquinaId = (int) $a->maquina_id;
            $ini = CarbonImmutable::parse($a->inicio, 'UTC');
            $fim = $a->fim ? CarbonImmutable::parse($a->fim, 'UTC') : $agora;
            $duracao = max(1, $fim->getTimestamp() - $ini->getTimestamp());
            // cortes: os períodos que tocam o apontamento
            $cortes = [];
            foreach ($periodos[$maquinaId] ?? [] as $p) {
                $de = $p->inicio->max($ini);
                $ate = $p->terminaEm()->min($fim);
                if ($ate->greaterThan($de)) {
                    $cortes[] = [$de, $ate, $p];
                }
            }
            usort($cortes, fn ($x, $y) => $x[0] <=> $y[0]);
            $cursor = $ini;
            $pedacos = [];
            foreach ($cortes as [$de, $ate, $p]) {
                if ($de->greaterThan($cursor)) {
                    $pedacos[] = [$cursor, $de, null];
                }
                $de = $de->max($cursor);
                if ($ate->greaterThan($de)) {
                    $pedacos[] = [$de, $ate, $p];
                    $cursor = $ate;
                }
            }
            if ($fim->greaterThan($cursor)) {
                $pedacos[] = [$cursor, $fim, null];
            }
            foreach ($pedacos as [$de, $ate, $p]) {
                $segundos = $ate->getTimestamp() - $de->getTimestamp();
                $pecas = $a->pecas === null ? 0.0 : (float) $a->pecas * $segundos / $duracao;
                $usuarioId = $p ? (int) $p->usuario_id : null;
                $ultimo = $trechos ? count($trechos) - 1 : null;
                if ($ultimo !== null && $trechos[$ultimo]['maquina_id'] === $maquinaId && $trechos[$ultimo]['usuario_id'] === $usuarioId
                    && $de->getTimestamp() - $trechos[$ultimo]['fim']->getTimestamp() <= 60) {
                    $trechos[$ultimo]['fim'] = $ate;
                    $trechos[$ultimo]['segundos'] += $segundos;
                    $trechos[$ultimo]['pecas'] += $pecas;

                    continue;
                }
                $trechos[] = ['maquina_id' => $maquinaId, 'maquina' => $maquinas[$maquinaId] ?? null, 'usuario_id' => $usuarioId,
                    'usuario' => $p?->usuario, 'origem' => $p?->rotuloOrigem(), 'inicio' => $de, 'fim' => $ate,
                    'segundos' => $segundos, 'pecas' => $pecas, 'em_aberto' => $a->fim === null && $ate->equalTo($fim)];
            }
        }
        usort($trechos, fn ($x, $y) => [$x['inicio'], $x['maquina_id']] <=> [$y['inicio'], $y['maquina_id']]);

        $resumo = collect($trechos)->groupBy(fn ($t) => $t['usuario_id'] ?? 0)->map(fn ($g) => [
            'usuario_id' => $g->first()['usuario_id'],
            'usuario' => $g->first()['usuario'],
            'segundos' => $g->sum('segundos'),
            'pecas' => $g->sum('pecas'),
            'trechos' => $g->count(),
        ])->sortByDesc('segundos')->values()->all();

        return ['trechos' => $trechos, 'resumo' => $resumo];
    }

    /** Dados do responsável atual para telas e API (null = sem responsável). */
    public function paraTela(Maquina $maquina, ?Usuario $eu = null): ?array
    {
        $p = $this->atual($maquina);
        if (! $p) {
            return null;
        }
        $fuso = HorarioApontamento::fuso();
        $hoje = CarbonImmutable::now($fuso)->format('Y-m-d');
        $hora = fn (CarbonImmutable $d) => $d->setTimezone($fuso)->format('Y-m-d') === $hoje
            ? $d->setTimezone($fuso)->format('H:i') : $d->setTimezone($fuso)->format('d/m H:i');

        return [
            'usuario_id' => (int) $p->usuario_id,
            'nome' => (string) $p->usuario?->nome,
            'eu' => $eu !== null && (int) $eu->id === (int) $p->usuario_id,
            'origem' => $p->origem,
            'origem_rotulo' => $p->rotuloOrigem(),
            'desde' => $hora($p->inicio),
            'ate' => $hora($p->terminaEm()),
        ];
    }

    /**
     * Responsável atual de várias máquinas numa consulta só (Timeline, lista do app): só o período em curso da OP atual
     * de cada máquina. Só leitura (não encerra nada).
     *
     * @param  iterable<Maquina>  $maquinas
     * @return array<int, PeriodoOperador> máquina => período
     */
    public function atuaisDasMaquinas(iterable $maquinas): array
    {
        $porId = collect($maquinas)->keyBy(fn ($m) => (int) $m->id);
        if ($porId->isEmpty()) {
            return [];
        }
        $agora = CarbonImmutable::now();
        $saida = [];
        PeriodoOperador::with(['usuario', 'definidoPor'])->whereIntegerInRaw('maquina_id', $porId->keys()->all())
            ->where('inicio', '<=', $agora)->where('fim', '>', $agora)
            ->where(fn ($q) => $q->whereNull('encerrado_em')->orWhere('encerrado_em', '>', $agora))
            ->orderBy('inicio')->orderBy('id')->get()
            ->each(function (PeriodoOperador $p) use (&$saida) {
                $saida[(int) $p->maquina_id] = $p; // o mais recente fica
            });

        return array_filter($saida, fn (PeriodoOperador $p, int $id) => (int) ($p->ordem_producao_id ?? 0) === (int) ($porId[$id]->ordem_producao_id ?? 0),
            ARRAY_FILTER_USE_BOTH);
    }

    /** Período em curso na máquina no instante (de qualquer OP), o mais recente. */
    private function emCurso(int $maquinaId, CarbonImmutable $em): ?PeriodoOperador
    {
        return PeriodoOperador::with(['usuario', 'definidoPor'])->where('maquina_id', $maquinaId)
            ->where('inicio', '<=', $em)->where('fim', '>', $em)
            ->where(fn ($q) => $q->whereNull('encerrado_em')->orWhere('encerrado_em', '>', $em))
            ->orderByDesc('inicio')->orderByDesc('id')->first();
    }

    /** OP que vale para o apontamento: a dele se é o mais recente da máquina (vai virar a OP da máquina); senão a da máquina. */
    private function opVigente(Maquina $maquina, ApontamentoEstado $apontamento): ?int
    {
        $maisRecente = (int) ApontamentoEstado::where('maquina_id', $maquina->id)->orderByDesc('inicio')->orderByDesc('id')->value('id');
        $op = $maisRecente === (int) $apontamento->id ? $apontamento->ordem_producao_id : $maquina->ordem_producao_id;

        return $op === null ? null : (int) $op;
    }

    /** O apontamento é do turno atual: em aberto ou terminando depois do início do turno de agora (fora de turno: do dia). */
    private function doTurnoAtual(Maquina $maquina, ApontamentoEstado $apontamento, CarbonImmutable $agora): bool
    {
        if ($apontamento->fim === null) {
            return true;
        }
        $local = $agora->setTimezone(HorarioApontamento::fuso());
        $desde = $local->startOfDay();
        foreach ([...$this->turnos->turnosQueComecamEm($maquina, $local->subDay()), ...$this->turnos->turnosQueComecamEm($maquina, $local)] as $t) {
            if ($agora->greaterThanOrEqualTo($t['de']) && $agora->lessThan($t['ate'])) {
                $desde = $t['de'];
            }
        }

        return CarbonImmutable::instance($apontamento->fim)->greaterThanOrEqualTo($desde);
    }

    /** Grava direto na tabela (sem eventos nem auditoria: não é uma alteração do apontamento por uma pessoa). */
    private function gravarNoApontamento(ApontamentoEstado $apontamento, int $usuarioId, bool $sobrepor): void
    {
        if (! $sobrepor && $apontamento->operador_responsavel_id !== null) {
            return;
        }
        DB::table('apontamentos_estado')->where('id', $apontamento->id)
            ->when(! $sobrepor, fn ($q) => $q->whereNull('operador_responsavel_id'))
            ->update(['operador_responsavel_id' => $usuarioId]);
        $apontamento->operador_responsavel_id = $usuarioId;
        $apontamento->syncOriginalAttribute('operador_responsavel_id');
    }

    /** O apontamento em aberto da máquina acompanha o responsável (indicação manual sobrepõe; o automático só preenche). */
    private function gravarNoAberto(int $maquinaId, int $usuarioId, bool $sobrepor): void
    {
        DB::table('apontamentos_estado')->where('maquina_id', $maquinaId)->whereNull('fim')
            ->when(! $sobrepor, fn ($q) => $q->whereNull('operador_responsavel_id'))
            ->update(['operador_responsavel_id' => $usuarioId]);
    }
}
