<?php

namespace App\Services;

use App\Models\Entra\MudancaSituacaoEntra;
use App\Models\Grupo;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Copia do Entra ID os GRUPOS DE SEGURANÇA e os membros de cada um (pedido do usuário em 30/11/2026: "Entra manda" —
 * toda inclusão e exclusão de membros é feita no Entra; o portal só copia). Grupos do Microsoft 365 (Unified) ficam de
 * fora. No portal o administrador escolhe, por grupo, as páginas e os perfis que ele dá.
 *
 * - Grupo novo no Entra → grupo novo no portal (ativo, sem páginas e sem perfis até o administrador marcar).
 * - Nome/descrição seguem o Entra; membros = membros do Entra (inclusive de grupos dentro do grupo), só os que já estão
 *   cadastrados no portal (a importação de usuários roda antes).
 * - Grupo que sumiu do Entra → inativo no portal e sem membros (nunca é apagado; `desativado_pelo_entra_em`). Se ele
 *   reaparecer no Entra, volta a ficar ativo (18/12/2026). O grupo desativado À MÃO no portal continua como está.
 * - Quem ENTRA num grupo que dá perfil e estava bloqueado no portal é desbloqueado (o porteiro novo entra só por estar
 *   no grupo). Quem sai do grupo perde as páginas e os perfis que vinham dele.
 *
 * Pela tela roda em ETAPAS curtas (iniciar() + continuar(), JSON), como a sincronização do Protheus: o estado fica no
 * cache e cada etapa retoma de onde parou. Fases: contas novas (ImportadorUsuariosEntra) → lista dos grupos (inteira,
 * antes de mexer em qualquer coisa) → membros, 20 grupos por chamada `$batch` do Graph (cada grupo é gravado numa
 * transação, só depois de ler TODOS os membros dele) → no fim, os grupos que sumiram. Parar no meio nunca apaga membros
 * de um grupo nem desativa grupo por engano: o pior caso é parte dos grupos ainda com os membros da importação anterior.
 *
 * Precisa da permissão de APLICATIVO "GroupMember.Read.All" (com consentimento do administrador) no registro do
 * aplicativo, além da "User.Read.All" da importação de usuários.
 */
class ImportadorGruposEntra
{
    private const GRAPH = 'https://graph.microsoft.com/v1.0';

    /** Estado da importação pela tela. */
    private const CHAVE = 'grupos-entra:importacao';

    /** Uma etapa (ou a importação do agendador) por vez. */
    private const TRAVA = 'grupos-entra:trava';

    /** Limite de requisições de um `$batch` do Microsoft Graph. */
    private const POR_LOTE = 20;

    /** Importação parada há mais que isto não é retomada: começa outra (a lista dos grupos estaria velha). */
    private const MINUTOS_RETOMADA = 120;

    public const FASES = [
        'usuarios' => 'Contas novas do Entra ID',
        'lista' => 'Lista dos grupos de segurança',
        'membros' => 'Membros dos grupos',
        'final' => 'Grupos que sumiram do Entra ID',
    ];

    private $http = null;

    /** @var array<string, int>|null oid do Entra (minúsculo) => usuarios.id */
    private ?array $usuariosPorOid = null;

    public function __construct(private ImportadorUsuariosEntra $usuarios) {}

    /**
     * Importação inteira de uma vez (agendador `grupos:importar-entra`, sem tempo limite). Não importa as contas: o
     * agendador já roda a `usuarios:importar-entra` antes.
     *
     * @return array{grupos: int, novos: int, desativados: int, incluidos: int, removidos: int, ativados: int, sem_cadastro: int}
     */
    public function importar(): array
    {
        $trava = Cache::lock(self::TRAVA, 3600);
        if (! $trava->get()) {
            throw new RuntimeException('Já há uma importação de grupos do Entra ID em andamento.');
        }
        try {
            $estado = $this->avancar($this->novoEstado(null, false), null, false);
        } finally {
            $trava->release();
        }
        if ($estado['situacao'] !== 'sucesso') {
            throw $estado['excecao'] ?? new RuntimeException((string) $estado['mensagem']);
        }

        return $estado['resumo'];
    }

    /** Importação pela tela que ainda não terminou (para retomar). */
    public function emAndamento(): ?array
    {
        $estado = Cache::get(self::CHAVE);
        if (! is_array($estado) || $estado['situacao'] !== 'executando') {
            return null;
        }

        return now()->getTimestamp() - (int) $estado['sinal_em'] <= self::MINUTOS_RETOMADA * 60 ? $estado : null;
    }

    /** Primeira chamada da tela: abre a importação (ou retoma a que está em andamento) sem trabalhar ainda. */
    public function iniciar(?Usuario $usuario): array
    {
        $estado = $this->emAndamento();
        if ($estado) {
            return $estado + ['retomada' => true];
        }
        $estado = $this->novoEstado($usuario, true);
        $this->guardar($estado);

        return $estado + ['retomada' => false];
    }

    /**
     * Continua a importação por até $segundos. Se outra etapa ainda está rodando, devolve o estado sem mexer
     * (`ocupado`): a tela espera e chama de novo.
     */
    public function continuar(string $id, int $segundos): array
    {
        $estado = Cache::get(self::CHAVE);
        if (! is_array($estado) || ($estado['id'] ?? null) !== $id) {
            throw new RuntimeException('Esta importação não existe mais. Clique de novo em "Importar grupos do Entra ID".');
        }
        if ($estado['situacao'] !== 'executando') {
            return $estado;
        }
        $trava = Cache::lock(self::TRAVA, $segundos + 120);
        if (! $trava->get()) {
            return $estado + ['ocupado' => true];
        }
        try {
            // Relê depois de pegar a trava: a etapa anterior pode ter avançado.
            $estado = Cache::get(self::CHAVE, $estado);

            return $this->avancar($estado, microtime(true) + $segundos, true);
        } finally {
            $trava->release();
        }
    }

    private function novoEstado(?Usuario $usuario, bool $comContas): array
    {
        return [
            'id' => (string) Str::uuid(),
            'situacao' => 'executando',
            'fase' => $comContas ? 'usuarios' : 'lista',
            'usuario_id' => $usuario?->id,
            'iniciado_em' => now()->toIso8601String(),
            'sinal_em' => now()->getTimestamp(),
            'grupos' => [],
            'posicao' => 0,
            'resumo' => ['grupos' => 0, 'novos' => 0, 'desativados' => 0, 'incluidos' => 0, 'removidos' => 0, 'ativados' => 0, 'sem_cadastro' => 0],
            'contas' => null,
            'mensagem' => null,
        ];
    }

    /**
     * Executa as fases até terminar ou até passar de $limite (microtime). Cada passo é curto e o estado é gravado depois
     * de cada um ($guardar): se o processo cair, a etapa seguinte refaz só o último passo (que é idempotente).
     */
    private function avancar(array $estado, ?float $limite, bool $guardar): array
    {
        try {
            while ($estado['situacao'] === 'executando') {
                if ($limite !== null && microtime(true) >= $limite) {
                    break;
                }
                $estado = $this->passo($estado);
                $estado['sinal_em'] = now()->getTimestamp();
                if ($guardar) {
                    $this->guardar($estado);
                }
            }
        } catch (Throwable $e) {
            Log::warning('Importação de grupos do Entra ID falhou', ['erro' => $e->getMessage(), 'tipo' => $e::class, 'fase' => $estado['fase']]);
            $motivo = $e instanceof RuntimeException && ! $e instanceof QueryException
                ? $e->getMessage() : 'erro ao falar com o Microsoft Graph ou com o banco (detalhes no log do portal).';
            $estado['situacao'] = 'erro';
            $estado['mensagem'] = 'Não foi possível importar do Entra ID: '.$motivo
                .($estado['posicao'] > 0 ? " ({$estado['posicao']} de ".count($estado['grupos']).' grupos já atualizados; os outros ficaram como estavam).' : '');
            $estado['sinal_em'] = now()->getTimestamp();
            if ($guardar) {
                $this->guardar($estado);
            }
            $estado['excecao'] = $e;
        }

        return $estado;
    }

    private function passo(array $estado): array
    {
        switch ($estado['fase']) {
            case 'usuarios':
                // Antes, as contas novas (para os membros já existirem no portal).
                $estado['contas'] = $this->usuarios->importar();
                $estado['fase'] = 'lista';
                break;

            case 'lista':
                $estado['grupos'] = $this->lerGrupos();
                // Leitura vazia com grupos do Entra no portal: não desativa tudo por engano.
                if ($estado['grupos'] === [] && Grupo::whereNotNull('entra_id')->where('ativo', true)->exists()) {
                    throw new RuntimeException('o Entra ID não devolveu nenhum grupo de segurança, mas o portal tem grupos ativos vindos dele. Nada foi alterado; confira a permissão "GroupMember.Read.All" e tente de novo.');
                }
                $estado['resumo']['grupos'] = count($estado['grupos']);
                $estado['fase'] = 'membros';
                break;

            case 'membros':
                $lote = array_slice($estado['grupos'], $estado['posicao'], self::POR_LOTE);
                if ($lote === []) {
                    $estado['fase'] = 'final';
                    break;
                }
                $this->gravarLote($lote, $estado['resumo']);
                $estado['posicao'] += count($lote);
                break;

            case 'final':
                $this->desativarSumidos(array_column($estado['grupos'], 'id'), $estado['resumo']);
                $estado['situacao'] = 'sucesso';
                $estado['mensagem'] = $this->mensagem($estado['resumo'], $estado['contas']);
                break;
        }

        return $estado;
    }

    /** @return list<array{id: string, nome: string, descricao: ?string}> grupos de segurança do Entra (sem os do Microsoft 365) */
    private function lerGrupos(): array
    {
        $grupos = [];
        foreach ($this->paginas(self::GRAPH.'/groups?'.http_build_query([
            '$filter' => 'securityEnabled eq true',
            '$select' => 'id,displayName,description,groupTypes,securityEnabled',
            '$top' => 999,
        ])) as $g) {
            // Grupo do Microsoft 365 (Teams/Outlook) também pode ter segurança ligada: fica de fora.
            if (in_array('Unified', $g['groupTypes'] ?? [], true) || ($g['securityEnabled'] ?? false) !== true || empty($g['id'])) {
                continue;
            }
            $id = Str::lower($g['id']);
            $grupos[$id] = [
                'id' => $id,
                'nome' => mb_substr(trim((string) ($g['displayName'] ?? '')) ?: $id, 0, 80),
                'descricao' => mb_substr(trim((string) ($g['description'] ?? '')), 0, 300) ?: null,
            ];
        }
        uasort($grupos, fn ($a, $b) => strcmp($a['id'], $b['id']));

        return array_values($grupos);
    }

    /** Lê os membros de um lote de grupos (uma chamada `$batch`) e grava cada grupo. */
    private function gravarLote(array $lote, array &$r): void
    {
        $membrosDoEntra = $this->membrosDoLote(array_column($lote, 'id'));
        $usuarios = $this->usuariosPorOid();
        $existentes = Grupo::whereIn('entra_id', array_column($lote, 'id'))->get()->keyBy(fn ($g) => Str::lower((string) $g->entra_id));

        foreach ($lote as $g) {
            if (! array_key_exists($g['id'], $membrosDoEntra)) {
                continue; // apagado no Entra depois da leitura da lista: fica como está (some na próxima importação)
            }
            $membros = [];
            foreach ($membrosDoEntra[$g['id']] as $oid) {
                $id = $usuarios[$oid] ?? null;
                $id === null ? $r['sem_cadastro']++ : $membros[$id] = true;
            }

            $grupo = $existentes[$g['id']] ?? null;
            if (! $grupo) {
                $grupo = new Grupo(['entra_id' => $g['id'], 'ativo' => true]);
                $r['novos']++;
            }
            // Grupo que a sincronização tinha desativado (sumiu do Entra) e voltou: ativo de novo.
            $voltou = $grupo->exists && ! $grupo->ativo && $grupo->desativado_pelo_entra_em !== null;
            [$novos, $saem] = DB::transaction(function () use ($grupo, $g, $membros, $voltou) {
                if ($voltou) {
                    $grupo->forceFill(['ativo' => true, 'desativado_pelo_entra_em' => null]);
                }
                $grupo->fill([
                    'nome' => $this->nomeLivre($g['nome'], $grupo),
                    'descricao' => $g['descricao'],
                    'entra_sincronizado_em' => now(),
                ])->save();

                $atuais = DB::table('grupo_usuario')->where('grupo_id', $grupo->id)->pluck('usuario_id')->map(fn ($id) => (int) $id)->all();
                $novos = array_values(array_diff(array_keys($membros), $atuais));
                $saem = array_values(array_diff($atuais, array_keys($membros)));
                foreach (array_chunk($novos, 500) as $bloco) {
                    DB::table('grupo_usuario')->insert(array_map(fn ($u) => ['grupo_id' => $grupo->id, 'usuario_id' => $u], $bloco));
                }
                foreach (array_chunk($saem, 1000) as $bloco) {
                    DB::table('grupo_usuario')->where('grupo_id', $grupo->id)->whereIntegerInRaw('usuario_id', $bloco)->delete();
                }

                return [$novos, $saem];
            });
            if ($voltou) {
                MudancaSituacaoEntra::registrar(['tipo' => 'grupo', 'grupo_id' => $grupo->id, 'acao' => 'ativado', 'sentido' => 'entra_portal',
                    'detalhe' => 'O grupo voltou a existir no Entra ID.']);
                $r['reativados'] = ($r['reativados'] ?? 0) + 1;
            }
            $r['incluidos'] += count($novos);
            $r['removidos'] += count($saem);

            // Entrou num grupo que dá perfil: desbloqueia no portal (o acesso passa a vir do grupo).
            if ($grupo->ativo && $grupo->perfisDoGrupo() !== []) {
                foreach (array_chunk($novos, 1000) as $bloco) {
                    $r['ativados'] += Usuario::whereIntegerInRaw('id', $bloco)->where('ativo', false)->podeDesbloquearPorGrupo()->update(['ativo' => true, 'atualizado_em' => now()]);
                }
            }
        }
    }

    /** Grupos do Entra que não vieram mais: inativos e sem membros (o histórico do grupo fica). */
    private function desativarSumidos(array $idsDoEntra, array &$r): void
    {
        $doEntra = array_flip($idsDoEntra);
        foreach (Grupo::whereNotNull('entra_id')->get() as $grupo) {
            if (isset($doEntra[Str::lower((string) $grupo->entra_id)])) {
                continue;
            }
            $estavaAtivo = $grupo->ativo;
            if ($estavaAtivo) {
                $r['desativados']++;
            }
            DB::transaction(function () use ($grupo, &$r, $estavaAtivo) {
                if ($estavaAtivo) {
                    $grupo->forceFill(['desativado_pelo_entra_em' => now()]);
                }
                $grupo->fill(['ativo' => false, 'entra_sincronizado_em' => now()])->save();
                $r['removidos'] += DB::table('grupo_usuario')->where('grupo_id', $grupo->id)->delete();
            });
            if ($estavaAtivo) {
                MudancaSituacaoEntra::registrar(['tipo' => 'grupo', 'grupo_id' => $grupo->id, 'acao' => 'desativado', 'sentido' => 'entra_portal',
                    'detalhe' => 'O grupo não existe mais no Entra ID.']);
            }
        }
    }

    /**
     * Membros (transitivos, só usuários) de até 20 grupos numa chamada `$batch` do Graph. Grupo com mais de uma página
     * continua pelo `@odata.nextLink`; resposta com falha passageira no lote é relida sozinha. Grupo que não existe mais
     * (404) fica de fora do resultado (não é gravado).
     *
     * @param  list<string>  $ids
     * @return array<string, list<string>> id do grupo => oids (minúsculos) dos usuários
     */
    private function membrosDoLote(array $ids): array
    {
        $caminho = fn (string $id) => "/groups/{$id}/transitiveMembers?".http_build_query(['$select' => 'id', '$top' => 999]);
        $resposta = $this->http()->post(self::GRAPH.'/$batch', ['requests' => array_map(
            fn ($i) => ['id' => (string) $i, 'method' => 'GET', 'url' => $caminho($ids[$i])],
            array_keys($ids),
        )]);
        if ($resposta->status() === 403) {
            throw $this->semPermissao();
        }
        $respostas = $resposta->successful() ? collect($resposta->json('responses') ?? [])->keyBy('id') : collect();

        $resultado = [];
        foreach ($ids as $i => $id) {
            $item = $respostas[(string) $i] ?? null;
            $status = (int) ($item['status'] ?? 0);
            if ($status === 403) {
                throw $this->semPermissao();
            }
            if ($status === 404) {
                continue;
            }
            if ($status === 200) {
                $valores = $item['body']['value'] ?? [];
                $proxima = $item['body']['@odata.nextLink'] ?? null;
                $usuarios = $this->soUsuarios($valores);
                if ($proxima) {
                    array_push($usuarios, ...$this->soUsuarios($this->paginas($proxima)));
                }
            } else {
                // Lote recusado ou falha passageira (429, 5xx) só deste grupo: lê sozinho, com novas tentativas.
                $usuarios = $this->soUsuarios($this->paginas(self::GRAPH.$caminho($id), true));
                if ($usuarios === null) {
                    continue; // 404
                }
            }
            $resultado[$id] = $usuarios;
        }

        return $resultado;
    }

    /** @return list<string>|null oids dos usuários (grupos, dispositivos e contas de serviço ficam de fora) */
    private function soUsuarios(iterable $membros): ?array
    {
        $oids = [];
        foreach ($membros as $m) {
            if ($m === null) {
                return null;
            }
            if (($m['@odata.type'] ?? '') === '#microsoft.graph.user' && ! empty($m['id'])) {
                $oids[] = Str::lower((string) $m['id']);
            }
        }

        return $oids;
    }

    /**
     * Todas as páginas de uma consulta do Graph, com até 4 tentativas em 429/5xx (respeitando o Retry-After, até 10 s).
     * Com $nuloSe404, um 404 devolve um único `null` (o grupo não existe mais).
     */
    private function paginas(string $url, bool $nuloSe404 = false): \Generator
    {
        $paginas = 0;
        while ($url && $paginas++ < 500) {
            for ($tentativa = 1; ; $tentativa++) {
                $resposta = $this->http()->get($url);
                if (! in_array($resposta->status(), [429, 500, 502, 503, 504], true) || $tentativa >= 4) {
                    break;
                }
                sleep(min(10, max(1, (int) $resposta->header('Retry-After') ?: $tentativa * 2)));
            }
            if ($resposta->status() === 403) {
                throw $this->semPermissao();
            }
            if ($nuloSe404 && $resposta->status() === 404) {
                yield null;

                return;
            }
            $dados = $resposta->throw()->json();
            yield from $dados['value'] ?? [];
            $url = $dados['@odata.nextLink'] ?? null;
        }
    }

    private function semPermissao(): RuntimeException
    {
        return new RuntimeException('O aplicativo não tem a permissão "GroupMember.Read.All" (de aplicativo, com consentimento do administrador) no Entra ID.');
    }

    private function http()
    {
        return $this->http ??= $this->usuarios->clienteGraph();
    }

    /** @return array<string, int> */
    private function usuariosPorOid(): array
    {
        return $this->usuariosPorOid ??= Usuario::pluck('id', 'entra_oid')
            ->mapWithKeys(fn ($id, $oid) => [Str::lower((string) $oid) => (int) $id])->all();
    }

    private function guardar(array $estado): void
    {
        unset($estado['excecao'], $estado['retomada'], $estado['ocupado']);
        Cache::put(self::CHAVE, $estado, now()->addHours(6));
    }

    /** Texto do resultado para a tela. */
    private function mensagem(array $r, ?array $contas): string
    {
        return "Entra ID: {$r['grupos']} grupo(s) de segurança lido(s), {$r['novos']} novo(s), {$r['desativados']} desativado(s) (sumiram do Entra); "
            ."{$r['incluidos']} membro(s) incluído(s) e {$r['removidos']} removido(s); {$r['ativados']} usuário(s) desbloqueado(s) por entrar em grupo com perfil"
            .(! empty($r['reativados']) ? "; {$r['reativados']} grupo(s) reativado(s) (voltaram ao Entra)" : '')
            .($contas !== null ? "; {$contas['criados']} conta(s) nova(s)" : '')
            .($r['sem_cadastro'] ? "; {$r['sem_cadastro']} membro(s) sem conta habilitada no portal" : '').'.';
    }

    /** O nome do grupo é único no portal: se já houver outro com o mesmo nome, acrescenta "(Entra ID)". */
    private function nomeLivre(string $nome, Grupo $grupo): string
    {
        $usado = fn (string $n) => Grupo::where('nome', $n)->when($grupo->exists, fn ($q) => $q->whereKeyNot($grupo->id))->exists();
        if (! $usado($nome)) {
            return $nome;
        }
        $alternativo = mb_substr($nome, 0, 69).' (Entra ID)';

        return $usado($alternativo) ? mb_substr($nome, 0, 60).' ('.mb_substr((string) $grupo->entra_id, 0, 8).')' : $alternativo;
    }
}
