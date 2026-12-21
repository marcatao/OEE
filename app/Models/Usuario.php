<?php

namespace App\Models;

use App\Support\RegraPermissao;
use App\Support\Unidades;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Usuário do portal. Cadastrado no primeiro login pelo Entra ID (nome e e-mail vêm do login) e nasce SEM ACESSO.
 * O Administrador de Tecnologia define os PERFIS (vários por usuário, tabela usuario_perfis; config oee.perfis_acesso)
 * e os grupos. O perfil dá as telas e o ambiente (unidades: manutenção, tecnologia, ferramentaria); os grupos somam telas.
 * Usuário ainda sem perfis gravados segue a coluna antiga "perfil": admin = todos os perfis, operador = operador.
 */
class Usuario extends Authenticatable
{
    public const PERFIS = [
        'sem_acesso' => 'Sem acesso',
        'operador' => 'Operador',
        'admin' => 'Administrador',
    ];

    const CREATED_AT = 'criado_em';

    const UPDATED_AT = 'atualizado_em';

    protected $table = 'usuarios';

    protected $fillable = [
        'entra_oid', 'entra_tenant_id', 'nome', 'email', 'perfil', 'ativo', 'permite_app', 'logoff_automatico', 'ultimo_login_em',
        'setor', 'cargo', 'email_contato', 'celular', 'matricula',
        'departamento', 'local_escritorio', 'gerente_nome', 'gerente_email',
        'usuario_protheus', 'id_protheus',
    ];

    // Sem senha nem "lembrar de mim": a autenticação é sempre pelo Entra ID.
    protected $rememberTokenName = '';

    protected $attributes = ['perfil' => 'sem_acesso', 'ativo' => true, 'permite_app' => false];

    private ?array $permissoesCache = null;

    private ?array $perfisCache = null;

    protected function casts(): array
    {
        return [
            'ativo' => 'boolean',
            'permite_app' => 'boolean',
            'ultimo_login_em' => 'datetime',
            'ultimo_acesso_em' => 'datetime',
            'boas_vindas_em' => 'datetime',
            'foto_atualizada_em' => 'datetime',
            'perfil_entra_em' => 'datetime',
            'entra_conta_habilitada' => 'boolean',
            'entra_situacao_em' => 'datetime',
            'centro_custo_manual_em' => 'datetime',
            'bloqueado_no_portal_em' => 'datetime',
        ];
    }

    /**
     * Usuários SEM PERFIL nenhum (pedido do usuário em 18/12/2026, aviso da tela Usuários): nem próprio (coluna "perfil",
     * que `definirPerfis` mantém = "sem_acesso" sem perfis) nem por um grupo ATIVO que dá perfil. Só veem as páginas
     * públicas (`oee.permissoes_todos_ativos`).
     */
    public function scopeSemPerfil($query)
    {
        return $query->where('usuarios.perfil', 'sem_acesso')
            ->whereNotExists(fn ($e) => $e->from('usuario_perfis')->whereColumn('usuario_perfis.usuario_id', 'usuarios.id'))
            ->whereNotExists(fn ($e) => $e->from('grupo_usuario')->join('grupos', 'grupos.id', '=', 'grupo_usuario.grupo_id')
                ->whereColumn('grupo_usuario.usuario_id', 'usuarios.id')->where('grupos.ativo', true)
                ->whereNotNull('grupos.perfis')->whereNotIn('grupos.perfis', ['', '[]']));
    }

    /**
     * Quem um grupo com perfil pode desbloquear: não foi desativado à mão no portal e a conta não está desabilitada
     * no Entra ID (Segurança › Sincronização Entra ID, 18/12/2026).
     */
    public function scopePodeDesbloquearPorGrupo($query)
    {
        return $query->whereNull('bloqueado_no_portal_em')
            ->where(fn ($q) => $q->whereNull('entra_conta_habilitada')->orWhere('entra_conta_habilitada', true));
    }

    public function grupos(): BelongsToMany
    {
        return $this->belongsToMany(Grupo::class, 'grupo_usuario');
    }

    public function registrosLogin(): HasMany
    {
        return $this->hasMany(RegistroLogin::class);
    }

    /** @return array<string, array{rotulo: string, descricao: string, unidades: list<string>, permissoes: list<string>}> */
    public static function perfisDisponiveis(): array
    {
        return config('oee.perfis_acesso', []);
    }

    /**
     * Perfis de acesso do usuário. Sem perfis gravados em usuario_perfis, segue a coluna antiga "perfil"
     * (admin = todos os perfis, operador = operador, sem_acesso = nenhum): os cadastros antigos não perdem nada.
     *
     * @return list<string>
     */
    public function perfisAcesso(): array
    {
        // Os do próprio usuário + os que os grupos ATIVOS dele dão (ex.: gp_portaria → Portaria).
        return $this->perfisCache ??= self::juntarPerfis($this->perfisProprios(), $this->perfisDosGrupos());
    }

    /**
     * Regra única dos perfis de acesso: os próprios + os dos grupos ativos, só os válidos, na ordem do config (também
     * usada pela Auditoria de acessos, que monta todos os usuários de uma vez).
     *
     * @return list<string>
     */
    public static function juntarPerfis(array $proprios, array $dosGrupos): array
    {
        return array_values(array_intersect(array_keys(self::perfisDisponiveis()), array_unique(array_merge($proprios, $dosGrupos))));
    }

    /** @return list<string> perfis que vêm dos grupos ativos do usuário (marcados no grupo pelo administrador) */
    public function perfisDosGrupos(): array
    {
        if (! $this->exists) {
            return [];
        }
        $perfis = [];
        foreach (DB::table('grupos')->join('grupo_usuario', 'grupo_usuario.grupo_id', '=', 'grupos.id')
            ->where('grupo_usuario.usuario_id', $this->id)->where('grupos.ativo', true)->whereNotNull('grupos.perfis')
            ->pluck('grupos.perfis') as $json) {
            array_push($perfis, ...(array) (json_decode((string) $json, true) ?: []));
        }

        return array_values(array_unique($perfis));
    }

    /**
     * Perfis marcados no PRÓPRIO usuário (sem os dos grupos). Sem perfis gravados, segue a coluna antiga "perfil".
     *
     * @return list<string>
     */
    public function perfisProprios(): array
    {
        return self::perfisGravados($this->exists ? DB::table('usuario_perfis')->where('usuario_id', $this->id)->pluck('perfil')->all() : [],
            $this->perfil);
    }

    /**
     * Perfis próprios a partir das linhas de `usuario_perfis`; sem nenhuma, a coluna antiga "perfil" (admin = todos,
     * operador = operador). Regra única (também usada pela Auditoria de acessos).
     *
     * @return list<string>
     */
    public static function perfisGravados(array $gravados, ?string $perfilColuna): array
    {
        $validos = array_keys(self::perfisDisponiveis());
        if (! $gravados) {
            $gravados = match ($perfilColuna) {
                'admin' => $validos,
                'operador' => ['operador'],
                default => [],
            };
        }

        return array_values(array_intersect($validos, $gravados));
    }

    /** Grava os perfis (troca os que tinha) e ajusta a coluna antiga "perfil" (sem_acesso, operador ou admin). */
    public function definirPerfis(array $perfis, ?Usuario $por = null): void
    {
        $perfis = array_values(array_intersect(array_keys(self::perfisDisponiveis()), $perfis));
        DB::transaction(function () use ($perfis, $por) {
            DB::table('usuario_perfis')->where('usuario_id', $this->id)->whereNotIn('perfil', $perfis ?: [''])->delete();
            $atuais = DB::table('usuario_perfis')->where('usuario_id', $this->id)->pluck('perfil')->all();
            foreach (array_diff($perfis, $atuais) as $perfil) {
                DB::table('usuario_perfis')->insert(['usuario_id' => $this->id, 'perfil' => $perfil,
                    'criado_em' => now(), 'criado_por_id' => $por?->id]);
            }
            $this->forceFill(['perfil' => match (true) {
                $perfis === [] => 'sem_acesso',
                (bool) array_intersect($perfis, array_values(config('oee.admins_area'))) => 'admin',
                default => 'operador',
            }])->save();
        });
        $this->perfisCache = null;
        $this->permissoesCache = null;
    }

    public function temPerfil(string ...$perfis): bool
    {
        return (bool) array_intersect($perfis, $this->perfisAcesso());
    }

    public function ehAdminTecnologia(): bool
    {
        return $this->temPerfil('admin_tecnologia');
    }

    public function ehAdminProducao(): bool
    {
        return $this->temPerfil('admin_producao');
    }

    public function ehAdminFerramentaria(): bool
    {
        return $this->temPerfil('admin_ferramentaria');
    }

    /** Pode abrir os cadastros (máquinas, legendas, IoT...): Administrador de Produção, de Tecnologia ou de Ferramentaria. */
    public function ehAdmin(): bool
    {
        return $this->temPerfil(...array_values(config('oee.admins_area')));
    }

    /** Áreas em que o usuário tem o perfil de administrador (sem o "pode tudo" do Adm. de Tecnologia). @return list<string> */
    public function areasAdministradas(): array
    {
        return array_keys(array_filter(config('oee.admins_area'), fn ($perfil) => $this->temPerfil($perfil)));
    }

    /** Aba Segurança (usuários, grupos, histórico de acessos, banco de dados): só o Administrador de Tecnologia. */
    public function podeSeguranca(): bool
    {
        return $this->temAcesso() && $this->ehAdminTecnologia();
    }

    /** Ativo e com pelo menos um perfil. */
    public function temAcesso(): bool
    {
        return $this->ativo && $this->perfisAcesso() !== [];
    }

    /**
     * Mostra o menu lateral? Todo usuário ATIVO (pedido do usuário em 16/12/2026): quem ainda não tem perfil vê só os
     * módulos públicos (`oee.permissoes_todos_ativos`: Integra, Recursos humanos…), porque cada item do menu confere
     * `pode()`. Dados e telas continuam presos ao `temAcesso()`.
     */
    public function temMenu(): bool
    {
        return (bool) $this->ativo;
    }

    /** Áreas que o usuário enxerga (manutencao, tecnologia, ferramentaria). @return list<string> */
    public function unidades(): array
    {
        return self::unidadesDosPerfis($this->perfisAcesso());
    }

    /**
     * Áreas que os perfis dão (regra única, também da Auditoria de acessos).
     *
     * @return list<string>
     */
    public static function unidadesDosPerfis(array $perfis): array
    {
        $unidades = [];
        foreach ($perfis as $perfil) {
            array_push($unidades, ...(self::perfisDisponiveis()[$perfil]['unidades'] ?? []));
        }

        return array_values(array_unique($unidades));
    }

    /**
     * Filtro dos cadastros por unidade: null = vê tudo (todas as áreas); senão as unidades visíveis (as dele e "ambos",
     * que é o cadastro de todas as áreas).
     *
     * @return list<string>|null
     */
    public function unidadesVisiveis(): ?array
    {
        // Sem perfil (ou inativo): não vê nada, nem os cadastros de "Todas".
        if (! $this->temAcesso()) {
            return [];
        }
        $unidades = $this->unidades();

        return array_diff(Unidades::areas(), $unidades) === [] ? null : [...$unidades, 'ambos'];
    }

    /**
     * Unidades que o usuário pode escolher num cadastro: cada área só com o administrador dela (Produção = Manutenção,
     * Tecnologia, Ferramentaria); "Todas" (valor ambos) só para quem administra mais de uma área.
     *
     * @return list<string>
     */
    public function unidadesParaCadastro(): array
    {
        $areas = $this->areasAdministradas();

        return count($areas) > 1 ? [...$areas, 'ambos'] : $areas;
    }

    /**
     * Pode abrir a tela? Regra única em `App\Support\RegraPermissao` (todos os ativos; perfil exigido; Administrador de
     * Tecnologia pode tudo; perfis, com o "*" fora das restritas; grupos ativos e liberação direta).
     */
    public function pode(string $permissao): bool
    {
        return $this->explicarPermissao($permissao)['pode'];
    }

    /**
     * Pode abrir e POR QUÊ. Grupos e liberação direta só são consultados se o perfil não bastou; para todas as origens
     * (com o nome de cada grupo) use `App\Services\Seguranca\AuditoriaAcessos`.
     *
     * @return array{pode: bool, origens: list<array{tipo: string, texto: string}>, bloqueio: ?string, perfil_exigido: ?string}
     */
    public function explicarPermissao(string $permissao): array
    {
        return RegraPermissao::avaliar($permissao, (bool) $this->ativo, $this->perfisAcesso(),
            fn () => in_array($permissao, $this->permissoes(), true)
                ? [['tipo' => RegraPermissao::GRUPO, 'texto' => 'Grupo ou liberação direta']] : []);
    }

    /** @return list<string> permissões vindas dos grupos ativos + as liberadas direto para o usuário */
    public function permissoes(): array
    {
        return $this->permissoesCache ??= array_values(array_unique(array_merge(
            DB::table('grupo_permissoes')
                ->join('grupo_usuario', 'grupo_usuario.grupo_id', '=', 'grupo_permissoes.grupo_id')
                ->join('grupos', 'grupos.id', '=', 'grupo_permissoes.grupo_id')
                ->where('grupo_usuario.usuario_id', $this->id)
                ->where('grupos.ativo', true)
                ->distinct()
                ->pluck('grupo_permissoes.permissao')
                ->all(),
            $this->permissoesDiretas(),
        )));
    }

    /** @return list<string> páginas liberadas direto para o usuário (Segurança › Usuários), sem grupo */
    public function permissoesDiretas(): array
    {
        return $this->exists ? DB::table('usuario_permissoes')->where('usuario_id', $this->id)->pluck('permissao')->all() : [];
    }

    /** Troca as páginas liberadas direto para o usuário (só chaves do catálogo `oee.permissoes`). */
    public function definirPermissoesDiretas(array $permissoes, ?Usuario $por = null): void
    {
        $permissoes = array_values(array_intersect(array_keys(config('oee.permissoes', [])), $permissoes));
        DB::transaction(function () use ($permissoes, $por) {
            DB::table('usuario_permissoes')->where('usuario_id', $this->id)->whereNotIn('permissao', $permissoes ?: [''])->delete();
            $atuais = DB::table('usuario_permissoes')->where('usuario_id', $this->id)->pluck('permissao')->all();
            foreach (array_diff($permissoes, $atuais) as $permissao) {
                DB::table('usuario_permissoes')->insert(['usuario_id' => $this->id, 'permissao' => $permissao,
                    'criado_em' => now(), 'criado_por_id' => $por?->id]);
            }
        });
        $this->permissoesCache = null;
    }

    /** Vê algum item do controle de acessos (painel, histórico de logins, páginas, sessões)? */
    public function podeControleAcessos(): bool
    {
        foreach (config('oee.permissoes_restritas', []) as $p) {
            if ($this->pode($p)) {
                return true;
            }
        }

        return false;
    }

    /** Rótulo curto para o topo: o perfil principal e quantos mais (ex.: "Administrador de Tecnologia +4"). */
    public function rotuloPerfilCurto(): string
    {
        $perfis = $this->perfisAcesso();
        if (! $perfis) {
            return 'Sem acesso';
        }
        $ordem = ['admin_tecnologia', 'admin_producao', 'mantenedor_tecnologia', 'mantenedor_producao', 'operador'];
        $principal = collect($ordem)->first(fn ($p) => in_array($p, $perfis, true)) ?? $perfis[0];

        return self::perfisDisponiveis()[$principal]['rotulo'].(count($perfis) > 1 ? ' +'.(count($perfis) - 1) : '');
    }

    /** "Operador, Mantenedor de Produção" (ou "Sem acesso"). */
    public function rotuloPerfil(): string
    {
        $rotulos = array_map(fn ($p) => self::perfisDisponiveis()[$p]['rotulo'], $this->perfisAcesso());

        return $rotulos ? implode(', ', $rotulos) : 'Sem acesso';
    }

    /** Iniciais do nome (ex.: "Marcato Silva" → "MS") para quando não há foto. */
    /**
     * Centro de custo que VALE para o usuário (21/12/2026): o manual (Segurança › Usuários › Dados para documentos), se
     * preenchido, senão o do Entra ID (`local_escritorio`). Texto para mostrar e gravar (ex.: "1105 — P&D").
     */
    public function centroCustoTexto(): ?string
    {
        $manual = trim((string) $this->centro_custo_manual);
        if ($manual !== '') {
            // Memória por requisição: listas com muitas pessoas não repetem a consulta.
            static $textos = [];
            if (! array_key_exists($manual, $textos)) {
                $cc = CentroCusto::withoutGlobalScope('unidade')->where('ctt_custo', $manual)->first();
                $textos[$manual] = $cc ? $cc->codigo().' — '.$cc->descricao() : $manual;
            }

            return $textos[$manual];
        }

        return trim((string) $this->local_escritorio) ?: null;
    }

    /** O centro de custo manual está valendo (no lugar do Entra ID)? */
    public function temCentroCustoManual(): bool
    {
        return trim((string) $this->centro_custo_manual) !== '';
    }

    public function iniciais(): string
    {
        $partes = preg_split('/\s+/', trim((string) ($this->nome ?: $this->email))) ?: [];
        $primeira = $partes[0] ?? '';
        $ultima = count($partes) > 1 ? end($partes) : '';

        return mb_strtoupper(mb_substr($primeira, 0, 1).mb_substr((string) $ultima, 0, 1)) ?: '?';
    }

    /**
     * Tem foto e o arquivo existe neste servidor? (Ao trocar de servidor com o mesmo banco, o caminho fica gravado mas o
     * arquivo pode ter ficado na pasta storage do servidor antigo.)
     */
    public function temFoto(): bool
    {
        return (bool) $this->foto && Storage::disk('local')->exists($this->foto);
    }

    /** Endereço da foto de perfil (servida pelo portal, sem link público para a pasta storage). */
    public function urlFoto(): ?string
    {
        if (! $this->temFoto()) {
            return null;
        }

        return route('usuarios.foto', ['usuario' => $this->id, 'v' => $this->foto_atualizada_em?->timestamp]);
    }

    public function primeiroNome(): string
    {
        return strtok(trim((string) ($this->nome ?: $this->email)), ' @') ?: '';
    }
}
