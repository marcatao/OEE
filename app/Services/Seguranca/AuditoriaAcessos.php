<?php

namespace App\Services\Seguranca;

use App\Models\Aplicativo\TokenAplicativo;
use App\Models\RevisaoAcesso;
use App\Models\Usuario;
use App\Support\MenusPermissoes;
use App\Support\RegraPermissao;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Segurança › Auditoria de acessos (pedido do usuário em 17/12/2026, prévia aprovada): o que cada usuário abre no portal
 * e DE ONDE vem cada acesso (perfil próprio, perfil pelo grupo, grupo, liberação direta, todos os ativos), com os pontos
 * de atenção. Só leitura. Monta TODOS os usuários com poucas consultas (perfis, grupos, permissões dos grupos,
 * liberações diretas e uso do app em lote) e decide cada página pela regra única `RegraPermissao` — a mesma do
 * `Usuario::pode()`, então a auditoria nunca diverge do acesso real.
 */
class AuditoriaAcessos
{
    /** Com perfil e sem usar o portal (login, página ou app) há esta quantidade de dias = ponto de atenção. */
    public const DIAS_SEM_USO = 90;

    /**
     * Revisão periódica (recertificação) dos acessos: prazo RECOMENDADO em dias desde a última revisão. Privilegiado =
     * administrador de área ou quem abre página restrita (dados pessoais), revisado com mais frequência. É SÓ um aviso
     * para a auditoria (pedido do usuário em 17/12/2026): nenhum acesso expira, vence ou é retirado sozinho — perfis,
     * grupos e liberações só mudam quando o Administrador de Tecnologia altera o cadastro.
     */
    public const DIAS_REVISAO = 180;

    public const DIAS_REVISAO_PRIVILEGIADO = 90;

    /** Situações da revisão: chave => [rótulo, classe de cor]. */
    public const SITUACOES_REVISAO = [
        'nunca' => ['Nunca revisado', 'alerta'],
        'atrasada' => ['Revisão atrasada', 'erro'],
        'mudou' => ['Mudou desde a revisão', 'alerta'],
        'ajustar' => ['Ajuste pedido', 'erro'],
        'em_dia' => ['Revisado', 'ok'],
        'nao_se_aplica' => ['Não se aplica', 'neutro'],
    ];

    /** Situações que pedem revisão agora. */
    public const REVISAO_PENDENTE = ['nunca', 'atrasada', 'mudou', 'ajustar'];

    /** Situação do usuário. */
    public const SITUACOES = ['ativo' => 'Ativo', 'sem_perfil' => 'Ativo sem perfil', 'bloqueado' => 'Bloqueado'];

    /**
     * Pontos de atenção: chave => [rótulo curto, classe de cor, nível]. Nível `atencao` = pede conferência; `info` = só
     * informa (aparece em "Informações" no detalhe, não como problema).
     */
    public const ATENCAO = [
        'direto' => ['Liberação direta', 'alerta', 'atencao'],
        'redundante' => ['Direta repetida', 'alerta', 'atencao'],
        'restrita' => ['Página restrita', 'roxo', 'atencao'],
        'sem_efeito' => ['Permissão sem efeito', 'erro', 'atencao'],
        'sem_uso' => ['Sem uso', 'erro', 'atencao'],
        'app' => ['Mobile', 'info', 'info'],
        'bloqueado_com_perfil' => ['Bloqueado com perfil', 'info', 'info'],
    ];

    /** O ponto é só informação (não pede conferência)? */
    public static function ehInformacao(string $tipo): bool
    {
        return (self::ATENCAO[$tipo][2] ?? 'atencao') === 'info';
    }

    /**
     * Origens que foram CONCEDIDAS de propósito (pedido do usuário em 18/12/2026): grupo, liberação direta ou perfil que
     * cita a página. Ficam de fora "todos os ativos" e o "todas as páginas" ("*" dos administradores de área e o
     * Administrador de Tecnologia), que nunca prometeu os módulos que exigem perfil próprio.
     *
     * @param  array{origens: list<array<string, mixed>>}  $r  resultado do RegraPermissao::avaliar
     * @return list<array<string, mixed>>
     */
    public static function origensExplicitas(array $r): array
    {
        return array_values(array_filter($r['origens'], fn ($o) => $o['tipo'] !== RegraPermissao::TODOS && empty($o['amplo'])));
    }

    /** Foi concedida de propósito e não abre (o que vale conferir: alguém achou que liberou). */
    public static function semEfeito(array $r): bool
    {
        return ! $r['pode'] && self::origensExplicitas($r) !== [];
    }

    /**
     * Não abre e é o esperado: só o "todas as páginas" a alcançaria, mas o módulo exige um perfil próprio que a pessoa
     * não tem (ex.: administrador de área × Faturamento, Portaria, Gestão de RH). Não é ponto de atenção.
     */
    public static function foraDoAlcance(array $r): bool
    {
        return ! $r['pode'] && $r['bloqueio'] === RegraPermissao::BLOQUEIO_EXIGE_PERFIL && self::origensExplicitas($r) === []
            && collect($r['origens'])->contains(fn ($o) => ! empty($o['amplo']));
    }

    /**
     * Módulos fora do alcance do perfil, agrupados pelo perfil que exigem: rótulo do perfil => páginas (rótulo curto).
     *
     * @param  array<string, array<string, mixed>>  $paginas
     * @return array<string, list<string>>
     */
    public static function foraDoAlcanceDoPerfil(array $paginas): array
    {
        $perfis = config('oee.perfis_acesso', []);
        $grupos = [];
        foreach ($paginas as $chave => $r) {
            if (self::foraDoAlcance($r)) {
                $grupos[$perfis[$r['perfil_exigido']]['rotulo'] ?? (string) $r['perfil_exigido']][] = self::rotuloCurto($chave);
            }
        }

        return $grupos;
    }

    /** @var Collection<int, array<string, mixed>>|null */
    private ?Collection $cache = null;

    /** Catálogo de páginas (chave => rótulo) agrupado pelos menus, na ordem do menu lateral. */
    public function catalogo(): array
    {
        return MenusPermissoes::agrupar(config('oee.permissoes', []));
    }

    /** Rótulo curto de uma página (até o primeiro parêntese). */
    public static function rotuloCurto(string $chave): string
    {
        $rotulo = (string) (config('oee.permissoes')[$chave] ?? $chave);

        return trim(Str::before($rotulo, ' ('));
    }

    /**
     * Todos os usuários com o acesso calculado (uma vez por requisição).
     *
     * @return Collection<int, array<string, mixed>> por id
     */
    public function usuarios(): Collection
    {
        return $this->cache ??= $this->montar(null);
    }

    /**
     * UM usuário com o acesso calculado (o detalhe não monta a lista inteira).
     *
     * @return array<string, mixed>|null
     */
    public function usuario(int $id): ?array
    {
        return $this->cache !== null ? ($this->cache[$id] ?? null) : ($this->montar($id)[$id] ?? null);
    }

    /**
     * Monta os usuários (todos, ou só `$id`) com poucas consultas em lote.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function montar(?int $id): Collection
    {
        $doUsuario = fn ($q) => $id === null ? $q : $q->where('usuario_id', $id);

        $perfisGravados = $doUsuario(DB::table('usuario_perfis'))->get(['usuario_id', 'perfil', 'criado_em', 'criado_por_id'])
            ->groupBy(fn ($l) => (int) $l->usuario_id);
        $membros = $doUsuario(DB::table('grupo_usuario'))->get(['usuario_id', 'grupo_id'])
            ->groupBy(fn ($l) => (int) $l->usuario_id)->map(fn ($ls) => $ls->map(fn ($l) => (int) $l->grupo_id)->all());
        $grupos = DB::table('grupos')->get(['id', 'nome', 'ativo', 'entra_id', 'perfis'])->keyBy(fn ($g) => (int) $g->id);
        $permissoesGrupo = DB::table('grupo_permissoes')->get(['grupo_id', 'permissao'])
            ->groupBy(fn ($l) => (int) $l->grupo_id)->map(fn ($ls) => $ls->pluck('permissao')->all());
        $diretas = $doUsuario(DB::table('usuario_permissoes'))->get(['usuario_id', 'permissao', 'criado_em', 'criado_por_id'])
            ->groupBy(fn ($l) => (int) $l->usuario_id);
        $usoApp = $doUsuario(TokenAplicativo::query())->select('usuario_id', DB::raw('MAX(ultimo_uso_em) as ultimo'))
            ->groupBy('usuario_id')->pluck('ultimo', 'usuario_id')
            ->mapWithKeys(fn ($v, $uid) => [(int) $uid => $v ? Carbon::parse($v) : null]);
        // Última revisão de cada usuário (a de maior id).
        $revisoes = RevisaoAcesso::with('revisadoPor:id,nome')
            ->whereIn('id', $doUsuario(RevisaoAcesso::query())->selectRaw('MAX(id)')->groupBy('usuario_id'))
            ->get()->keyBy(fn ($r) => (int) $r->usuario_id);
        // Quem concedeu (perfis e liberações diretas): nomes numa consulta só.
        $concedentes = Usuario::whereIntegerInRaw('id', $perfisGravados->flatten(1)->merge($diretas->flatten(1))
            ->pluck('criado_por_id')->filter()->map(fn ($v) => (int) $v)->unique()->values()->all())->pluck('nome', 'id')
            ->mapWithKeys(fn ($n, $uid) => [(int) $uid => $n]);

        $cfg = RegraPermissao::configuracao();
        $chaves = array_keys(config('oee.permissoes', []));
        $rotulosPerfis = array_map(fn ($p) => $p['rotulo'] ?? '', Usuario::perfisDisponiveis());
        $admins = array_values(config('oee.admins_area', []));
        $concessao = fn ($l) => ['em' => $l->criado_em ? Carbon::parse($l->criado_em, 'UTC') : null,
            'por' => $l->criado_por_id ? ($concedentes[(int) $l->criado_por_id] ?? null) : null];

        $consulta = Usuario::orderBy('nome');
        if ($id !== null) {
            $consulta->whereKey($id);
        }

        return $consulta->get()->mapWithKeys(function (Usuario $u) use (
            $perfisGravados, $grupos, $permissoesGrupo, $membros, $diretas, $usoApp, $revisoes, $cfg, $chaves, $rotulosPerfis, $admins, $concessao
        ) {
            $uid = (int) $u->id;
            $linhasPerfis = $perfisGravados[$uid] ?? collect();
            $proprios = Usuario::perfisGravados($linhasPerfis->pluck('perfil')->all(), $u->perfil);
            $desdePerfil = $linhasPerfis->keyBy('perfil')->map($concessao);

            // Grupos do usuário e os perfis/páginas que os ATIVOS dão.
            $gruposDele = [];
            $gruposDosPerfis = [];
            $paginasDosGrupos = [];
            foreach ($membros[$uid] ?? [] as $gid) {
                $g = $grupos[$gid] ?? null;
                if (! $g) {
                    continue;
                }
                $ativo = (bool) $g->ativo;
                $gruposDele[] = ['id' => $gid, 'nome' => $g->nome, 'entra' => (string) $g->entra_id !== '', 'ativo' => $ativo];
                if (! $ativo) {
                    continue;
                }
                foreach ((array) (json_decode((string) $g->perfis, true) ?: []) as $perfil) {
                    $gruposDosPerfis[$perfil][] = $g->nome;
                }
                foreach ($permissoesGrupo[$gid] ?? [] as $p) {
                    $paginasDosGrupos[$p][] = $g->nome;
                }
            }
            $perfis = Usuario::juntarPerfis($proprios, array_keys($gruposDosPerfis));
            // Perfil que a pessoa tem marcado nela mesma não aparece como "pelo grupo".
            $origemPerfis = [];
            foreach ($perfis as $perfil) {
                $origemPerfis[$perfil] = in_array($perfil, $proprios, true) ? [] : ($gruposDosPerfis[$perfil] ?? []);
            }
            $linhasDiretas = $diretas[$uid] ?? collect();
            $diretasDele = $linhasDiretas->pluck('permissao')->all();

            // Cada página do catálogo pela regra única.
            $paginas = [];
            foreach ($chaves as $chave) {
                $outras = [];
                foreach ($paginasDosGrupos[$chave] ?? [] as $nome) {
                    $outras[] = ['tipo' => RegraPermissao::GRUPO, 'texto' => 'Grupo '.$nome];
                }
                if (in_array($chave, $diretasDele, true)) {
                    $outras[] = ['tipo' => RegraPermissao::DIRETO, 'texto' => 'Liberação direta'];
                }
                $paginas[$chave] = RegraPermissao::avaliar($chave, (bool) $u->ativo, $perfis, $outras, $origemPerfis, $cfg);
            }

            $situacao = ! $u->ativo ? 'bloqueado' : ($perfis === [] ? 'sem_perfil' : 'ativo');
            $app = $usoApp[$uid] ?? null;
            $ultimoUso = collect([$u->ultimo_login_em, $u->ultimo_acesso_em, $app])->filter()->max();
            $diasSemUso = $ultimoUso ? (int) floor($ultimoUso->diffInDays(now())) : null;
            $abertas = array_keys(array_filter($paginas, fn ($r) => $r['pode']));
            $admin = (bool) array_intersect($perfis, $admins);
            $restritasAbertas = array_values(array_filter(array_keys($cfg['restritas']), fn ($p) => $paginas[$p]['pode'] ?? false));
            $concessoes = self::concessoes($perfis, $gruposDele, $diretasDele, array_keys($paginasDosGrupos));

            return [$uid => [
                'usuario' => $u,
                'situacao' => $situacao,
                'perfis' => array_map(fn ($p) => ['chave' => $p, 'rotulo' => $rotulosPerfis[$p] ?? $p,
                    'admin' => in_array($p, $admins, true), 'grupos' => $origemPerfis[$p],
                    'desde' => $origemPerfis[$p] ? null : ($desdePerfil[$p] ?? null)], $perfis),
                'grupos' => $gruposDele,
                'areas' => Usuario::unidadesDosPerfis($perfis),
                'paginas' => $paginas,
                'abertas' => $abertas,
                'diretas' => $diretasDele,
                'diretas_desde' => $linhasDiretas->keyBy('permissao')->map($concessao)->all(),
                'admin' => $admin,
                'privilegiado' => $admin || $restritasAbertas !== [],
                'ultimo_uso' => $ultimoUso,
                'ultimo_app' => $app,
                'dias_sem_uso' => $diasSemUso,
                'atencao' => $this->atencao($u, $situacao, $perfis, $paginas, $diretasDele, $diasSemUso, $restritasAbertas, $cfg),
                'fora_do_alcance' => $situacao === 'ativo' ? self::foraDoAlcanceDoPerfil($paginas) : [],
                'concessoes' => $concessoes,
                'revisao' => $this->situacaoRevisao($situacao, $admin || $restritasAbertas !== [], $revisoes[$uid] ?? null,
                    self::impressao($concessoes)),
            ]];
        });
    }

    /**
     * O que foi CONCEDIDO ao usuário (perfis efetivos, grupos ativos, páginas dos grupos e liberações diretas), em ordem
     * fixa. É o que a revisão confere: mudar o catálogo de páginas de um perfil no config não conta como mudança de acesso.
     *
     * @return array{perfis: list<string>, grupos: list<string>, paginas_grupos: list<string>, diretas: list<string>}
     */
    public static function concessoes(array $perfis, array $grupos, array $diretas, array $paginasDosGrupos): array
    {
        $ordenado = function (array $lista): array {
            $lista = array_values(array_unique(array_map('strval', $lista)));
            sort($lista);

            return $lista;
        };

        return [
            'perfis' => $ordenado($perfis),
            'grupos' => $ordenado(array_column(array_filter($grupos, fn ($g) => $g['ativo']), 'nome')),
            'paginas_grupos' => $ordenado($paginasDosGrupos),
            'diretas' => $ordenado($diretas),
        ];
    }

    /** SHA-256 das concessões (igual = nada mudou desde a revisão). */
    public static function impressao(array $concessoes): string
    {
        return hash('sha256', json_encode($concessoes, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Situação da revisão periódica: `nao_se_aplica` (bloqueado ou sem perfil), `nunca`, `em_dia`, `atrasada` (passou do
     * prazo: `DIAS_REVISAO_PRIVILEGIADO` para administradores e quem abre página restrita, `DIAS_REVISAO` para os
     * demais), `mudou` (acesso concedido diferente do revisado) ou `ajustar` (a última revisão pediu ajuste).
     *
     * @return array{situacao: string, ultima: ?RevisaoAcesso, prazo_dias: int, proxima_em: ?Carbon}
     */
    private function situacaoRevisao(string $situacao, bool $privilegiado, ?RevisaoAcesso $ultima, string $impressao): array
    {
        $prazo = $privilegiado ? self::DIAS_REVISAO_PRIVILEGIADO : self::DIAS_REVISAO;
        $venceEm = $ultima?->revisado_em?->copy()->addDays($prazo);

        return [
            'situacao' => match (true) {
                $situacao !== 'ativo' => 'nao_se_aplica',
                $ultima === null => 'nunca',
                $ultima->impressao !== $impressao => 'mudou',
                $ultima->resultado === 'ajustar' => 'ajustar',
                $venceEm->isPast() => 'atrasada',
                default => 'em_dia',
            },
            'ultima' => $ultima,
            'prazo_dias' => $prazo,
            'proxima_em' => $venceEm,
        ];
    }

    /**
     * Registra a revisão dos acessos de um usuário (quem revisa não revisa a si mesmo; bloqueado ou sem perfil não tem
     * o que revisar). Grava as concessões revisadas e a impressão delas.
     */
    public function revisar(Usuario $alvo, Usuario $revisor, string $resultado, ?string $observacao): RevisaoAcesso
    {
        if ((int) $alvo->id === (int) $revisor->id) {
            throw ValidationException::withMessages(['resultado' => 'Ninguém revisa os próprios acessos: peça a outra pessoa da auditoria.']);
        }
        if (! array_key_exists($resultado, RevisaoAcesso::RESULTADOS)) {
            throw ValidationException::withMessages(['resultado' => 'Escolha o resultado da revisão.']);
        }
        $observacao = trim((string) $observacao);
        if ($resultado === 'ajustar' && $observacao === '') {
            throw ValidationException::withMessages(['observacao' => 'Diga o que precisa ser ajustado.']);
        }
        $linha = $this->montar((int) $alvo->id)[(int) $alvo->id] ?? null;
        if (! $linha || $linha['situacao'] !== 'ativo') {
            throw ValidationException::withMessages(['resultado' => 'Só se revisa o acesso de usuário ativo com perfil.']);
        }

        $revisao = RevisaoAcesso::create([
            'usuario_id' => $alvo->id,
            'revisado_em' => now(),
            'revisado_por_id' => $revisor->id,
            'resultado' => $resultado,
            'observacao' => $observacao !== '' ? mb_substr($observacao, 0, 500) : null,
            'impressao' => self::impressao($linha['concessoes']),
            'concessoes' => $linha['concessoes'],
        ]);
        $this->cache = null;

        return $revisao;
    }

    /**
     * Histórico de revisões de um usuário (mais recente primeiro).
     *
     * @return Collection<int, RevisaoAcesso>
     */
    public function historicoRevisoes(int $usuarioId, int $limite = 10): Collection
    {
        return RevisaoAcesso::with('revisadoPor:id,nome')->where('usuario_id', $usuarioId)
            ->orderByDesc('revisado_em')->orderByDesc('id')->limit($limite)->get();
    }

    /** Registra uma ação da auditoria que não é página aberta (ex.: exportação do CSV). */
    public static function registrarEvento(Usuario $usuario, string $acao, ?string $detalhe, ?string $ip): void
    {
        DB::table('acessos_auditoria_eventos')->insert([
            'usuario_id' => $usuario->id, 'data_hora' => now(), 'acao' => $acao,
            'detalhe' => $detalhe !== null ? mb_substr($detalhe, 0, 500) : null, 'ip' => $ip,
        ]);
    }

    /**
     * Últimas ações registradas na auditoria (exportações), com quem fez.
     *
     * @return Collection<int, object>
     */
    public function ultimosEventos(int $limite = 10): Collection
    {
        return DB::table('acessos_auditoria_eventos')->leftJoin('usuarios', 'usuarios.id', '=', 'acessos_auditoria_eventos.usuario_id')
            ->orderByDesc('acessos_auditoria_eventos.data_hora')->orderByDesc('acessos_auditoria_eventos.id')->limit($limite)
            ->get(['acessos_auditoria_eventos.*', 'usuarios.nome as usuario_nome'])
            ->map(function ($e) {
                $e->data_hora = Carbon::parse($e->data_hora, 'UTC');

                return $e;
            });
    }

    /**
     * Pontos de atenção de um usuário.
     *
     * @return list<array{tipo: string, texto: string}>
     */
    private function atencao(Usuario $u, string $situacao, array $perfis, array $paginas, array $diretas, ?int $diasSemUso,
        array $restritasAbertas, array $cfg): array
    {
        $itens = [];
        if ($situacao === 'bloqueado') {
            if ($perfis !== []) {
                $itens[] = ['tipo' => 'bloqueado_com_perfil', 'texto' => 'Bloqueado, mas os perfis continuam gravados: voltam a valer se for desbloqueado.'];
            }

            return $itens;
        }

        if ($diretas !== []) {
            $itens[] = ['tipo' => 'direto', 'texto' => count($diretas).' '.(count($diretas) === 1 ? 'página liberada' : 'páginas liberadas')
                .' direto no usuário, fora dos grupos: '.implode(', ', array_map(self::rotuloCurto(...), $diretas)).'.'];
            // Liberação direta que já vem de outro lugar (perfil, grupo ou todos os ativos) pode sair.
            $repetidas = array_values(array_filter($diretas, fn ($p) => ($paginas[$p]['pode'] ?? false)
                && count(array_filter($paginas[$p]['origens'], fn ($o) => $o['tipo'] !== RegraPermissao::DIRETO)) > 0));
            if ($repetidas) {
                $itens[] = ['tipo' => 'redundante', 'texto' => 'Liberação direta que já vem de perfil ou grupo (pode sair): '
                    .implode(', ', array_map(self::rotuloCurto(...), $repetidas)).'.'];
            }
        }

        if ($restritasAbertas) {
            $itens[] = ['tipo' => 'restrita', 'texto' => 'Abre páginas restritas (dados pessoais ou moderação): '
                .implode(', ', array_map(self::rotuloCurto(...), $restritasAbertas)).'.'];
        }

        // Grupo, liberação direta ou perfil que cita a página a deram de propósito, mas ela não abre (exige perfil ou falta
        // perfil). O "todas as páginas" sozinho não conta (18/12/2026): é o esperado, vai para "fora do alcance".
        $semEfeito = [];
        foreach ($paginas as $chave => $r) {
            if (! isset($cfg['todos'][$chave]) && self::semEfeito($r)) {
                $de = implode(', ', array_map(fn ($o) => $o['tipo'] === RegraPermissao::GRUPO ? 'pelo grupo '.Str::after($o['texto'], 'Grupo ')
                    : ($o['tipo'] === RegraPermissao::DIRETO ? 'por liberação direta' : 'pelo perfil '.$o['texto']), self::origensExplicitas($r)));
                $semEfeito[] = self::rotuloCurto($chave).' ('.$de.'; '.RegraPermissao::textoBloqueio($r['bloqueio'], $r['perfil_exigido']).')';
            }
        }
        if ($semEfeito) {
            $itens[] = ['tipo' => 'sem_efeito', 'texto' => 'Recebe e não abre: '.implode('; ', $semEfeito).'.'];
        }

        if ($situacao === 'ativo' && ($diasSemUso === null || $diasSemUso >= self::DIAS_SEM_USO)) {
            $itens[] = ['tipo' => 'sem_uso', 'texto' => $diasSemUso === null
                ? 'Tem perfil e nunca usou o portal nem o aplicativo.'
                : "Tem perfil e não usa o portal nem o aplicativo há {$diasSemUso} dias."];
        }
        if ($u->permite_app) {
            $itens[] = ['tipo' => 'app', 'texto' => 'Aplicativo (mobile) liberado.'];
        }

        return $itens;
    }

    /**
     * Indicadores do topo (sobre todos os usuários).
     *
     * @return array<string, int>
     */
    public function indicadores(): array
    {
        $todos = $this->usuarios();
        $com = fn (string $tipo) => $todos->filter(fn ($l) => collect($l['atencao'])->contains('tipo', $tipo))->count();

        return [
            'ativo' => $todos->where('situacao', 'ativo')->count(),
            'sem_perfil' => $todos->where('situacao', 'sem_perfil')->count(),
            'bloqueado' => $todos->where('situacao', 'bloqueado')->count(),
            'admin' => $todos->where('situacao', 'ativo')->where('admin', true)->count(),
            'restrita' => $com('restrita'),
            'direto' => $com('direto'),
            'sem_efeito' => $com('sem_efeito'),
            'sem_uso' => $com('sem_uso'),
            'revisao_pendente' => $todos->filter(fn ($l) => in_array($l['revisao']['situacao'], self::REVISAO_PENDENTE, true))->count(),
        ];
    }

    /**
     * Filtra a lista (busca sem acento em nome, e-mail, cargo, departamento, centro de custo e matrícula).
     *
     * @param  array{busca?: string, situacao?: string, perfil?: string, grupo?: int|string, area?: string, atencao?: string, revisao?: string}  $f
     * @return Collection<int, array<string, mixed>>
     */
    public function filtrar(array $f): Collection
    {
        $termo = mb_strtolower(Str::ascii(trim((string) ($f['busca'] ?? ''))));
        $grupo = (int) ($f['grupo'] ?? 0);

        return $this->usuarios()->filter(function ($l) use ($f, $termo, $grupo) {
            $u = $l['usuario'];
            if ($termo !== '' && ! str_contains(mb_strtolower(Str::ascii(implode(' ', [$u->nome, $u->email, $u->cargo, $u->departamento,
                $u->local_escritorio, $u->centro_custo_manual, $u->matricula]))), $termo)) {
                return false;
            }

            return (empty($f['situacao']) || $l['situacao'] === $f['situacao'])
                && (empty($f['perfil']) || collect($l['perfis'])->contains('chave', $f['perfil']))
                && (! $grupo || collect($l['grupos'])->contains('id', $grupo))
                && (empty($f['area']) || in_array($f['area'], $l['areas'], true))
                && (empty($f['atencao']) || ($f['atencao'] === 'admin' ? $l['admin'] && $l['situacao'] === 'ativo'
                    : collect($l['atencao'])->contains('tipo', $f['atencao'])))
                && (empty($f['revisao']) || ($f['revisao'] === 'pendente'
                    ? in_array($l['revisao']['situacao'], self::REVISAO_PENDENTE, true) : $l['revisao']['situacao'] === $f['revisao']));
        })->values();
    }

    /**
     * Quem recebe uma página e por quê (abre ou "sem efeito"). Bloqueados ficam de fora.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function quemRecebe(string $chave, ?Collection $lista = null): Collection
    {
        // "Recebe e não abre" só conta o que foi concedido de propósito (o "todas as páginas" sozinho fica de fora).
        return ($lista ?? $this->usuarios())->filter(fn ($l) => $l['situacao'] !== 'bloqueado' && isset($l['paginas'][$chave])
            && ($l['paginas'][$chave]['pode'] || self::semEfeito($l['paginas'][$chave])))->values();
    }

    /** Quantos usuários (não bloqueados) abrem cada página. @return array<string, int> */
    public function totaisPorPagina(): array
    {
        $totais = array_fill_keys(array_keys(config('oee.permissoes', [])), 0);
        foreach ($this->usuarios() as $l) {
            foreach ($l['abertas'] as $chave) {
                $totais[$chave]++;
            }
        }

        return $totais;
    }
}
