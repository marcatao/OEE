<?php

namespace App\Services;

use App\Models\Grupo;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Copia do Entra ID os GRUPOS DE SEGURANÇA e os membros de cada um (pedido do usuário em 30/11/2026: "Entra manda" —
 * toda inclusão e exclusão de membros é feita no Entra; o portal só copia). Grupos do Microsoft 365 (Unified) ficam de
 * fora. No portal o administrador escolhe, por grupo, as páginas e os perfis que ele dá.
 *
 * - Grupo novo no Entra → grupo novo no portal (ativo, sem páginas e sem perfis até o administrador marcar).
 * - Nome/descrição seguem o Entra; membros = membros do Entra (inclusive de grupos dentro do grupo), só os que já estão
 *   cadastrados no portal (a importação de usuários roda antes).
 * - Grupo que sumiu do Entra → inativo no portal e sem membros (nunca é apagado).
 * - Quem ENTRA num grupo que dá perfil e estava bloqueado no portal é desbloqueado (o porteiro novo entra só por estar
 *   no grupo). Quem sai do grupo perde as páginas e os perfis que vinham dele.
 *
 * Precisa da permissão de APLICATIVO "GroupMember.Read.All" (com consentimento do administrador) no registro do
 * aplicativo, além da "User.Read.All" da importação de usuários.
 */
class ImportadorGruposEntra
{
    private const GRAPH = 'https://graph.microsoft.com/v1.0';

    public function __construct(private ImportadorUsuariosEntra $usuarios) {}

    /** @return array{grupos: int, novos: int, desativados: int, incluidos: int, removidos: int, ativados: int, sem_cadastro: int} */
    public function importar(): array
    {
        $http = $this->usuarios->clienteGraph();
        $r = ['grupos' => 0, 'novos' => 0, 'desativados' => 0, 'incluidos' => 0, 'removidos' => 0, 'ativados' => 0, 'sem_cadastro' => 0];

        $doEntra = [];
        foreach ($this->paginas($http, self::GRAPH.'/groups?'.http_build_query([
            '$filter' => 'securityEnabled eq true',
            '$select' => 'id,displayName,description,groupTypes,securityEnabled',
            '$top' => 999,
        ])) as $g) {
            // Grupo do Microsoft 365 (Teams/Outlook) também pode ter segurança ligada: fica de fora.
            if (in_array('Unified', $g['groupTypes'] ?? [], true) || ($g['securityEnabled'] ?? false) !== true || empty($g['id'])) {
                continue;
            }
            $doEntra[Str::lower($g['id'])] = $g;
        }

        $usuarios = Usuario::pluck('id', 'entra_oid')->mapWithKeys(fn ($id, $oid) => [Str::lower((string) $oid) => (int) $id])->all();
        $ativar = [];
        foreach ($doEntra as $entraId => $g) {
            $r['grupos']++;
            $grupo = Grupo::where('entra_id', $entraId)->first();
            if (! $grupo) {
                $grupo = new Grupo(['entra_id' => $entraId, 'ativo' => true]);
                $r['novos']++;
            }
            $grupo->fill([
                'nome' => $this->nomeLivre(mb_substr(trim((string) ($g['displayName'] ?? '')) ?: $entraId, 0, 80), $grupo),
                'descricao' => mb_substr(trim((string) ($g['description'] ?? '')), 0, 300) ?: null,
                'entra_sincronizado_em' => now(),
            ])->save();

            $membros = [];
            foreach ($this->paginas($http, self::GRAPH."/groups/{$entraId}/transitiveMembers?".http_build_query(['$select' => 'id', '$top' => 999])) as $m) {
                if (($m['@odata.type'] ?? '') !== '#microsoft.graph.user') {
                    continue; // grupos, dispositivos e contas de serviço
                }
                $id = $usuarios[Str::lower((string) ($m['id'] ?? ''))] ?? null;
                $id === null ? $r['sem_cadastro']++ : $membros[$id] = true;
            }
            $atuais = DB::table('grupo_usuario')->where('grupo_id', $grupo->id)->pluck('usuario_id')->map(fn ($id) => (int) $id)->all();
            $novos = array_values(array_diff(array_keys($membros), $atuais));
            $saem = array_values(array_diff($atuais, array_keys($membros)));
            DB::transaction(function () use ($grupo, $novos, $saem) {
                foreach (array_chunk($novos, 500) as $bloco) {
                    DB::table('grupo_usuario')->insert(array_map(fn ($u) => ['grupo_id' => $grupo->id, 'usuario_id' => $u], $bloco));
                }
                foreach (array_chunk($saem, 1000) as $bloco) {
                    DB::table('grupo_usuario')->where('grupo_id', $grupo->id)->whereIntegerInRaw('usuario_id', $bloco)->delete();
                }
            });
            $r['incluidos'] += count($novos);
            $r['removidos'] += count($saem);
            if ($grupo->ativo && $grupo->perfisDoGrupo() !== []) {
                array_push($ativar, ...$novos);
            }
        }

        // Grupos do Entra que não vieram mais: inativos e sem membros (o histórico do grupo fica).
        foreach (Grupo::whereNotNull('entra_id')->get() as $grupo) {
            if (isset($doEntra[Str::lower($grupo->entra_id)])) {
                continue;
            }
            if ($grupo->ativo) {
                $r['desativados']++;
            }
            $grupo->fill(['ativo' => false, 'entra_sincronizado_em' => now()])->save();
            $r['removidos'] += DB::table('grupo_usuario')->where('grupo_id', $grupo->id)->delete();
        }

        // Entrou num grupo que dá perfil: desbloqueia no portal (o acesso passa a vir do grupo).
        foreach (array_chunk(array_values(array_unique($ativar)), 1000) as $bloco) {
            $r['ativados'] += Usuario::whereIntegerInRaw('id', $bloco)->where('ativo', false)->update(['ativo' => true, 'atualizado_em' => now()]);
        }

        return $r;
    }

    /** Todas as páginas de uma consulta do Graph. */
    private function paginas($http, string $url): \Generator
    {
        $paginas = 0;
        while ($url && $paginas++ < 500) {
            $resposta = $http->get($url);
            if ($resposta->status() === 403) {
                throw new RuntimeException('O aplicativo não tem a permissão "GroupMember.Read.All" (de aplicativo, com consentimento do administrador) no Entra ID.');
            }
            $dados = $resposta->throw()->json();
            yield from $dados['value'] ?? [];
            $url = $dados['@odata.nextLink'] ?? null;
        }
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
