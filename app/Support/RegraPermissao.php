<?php

namespace App\Support;

use Closure;

/**
 * Regra ÚNICA de "pode abrir a página?" (pedido do usuário em 17/12/2026, Segurança › Auditoria de acessos): além do
 * sim/não, devolve DE ONDE vem o acesso e, quando não abre, o motivo. `Usuario::pode()` usa esta regra (com as origens
 * de grupo/direto carregadas só se precisar) e a auditoria a usa com todas as origens — as duas nunca divergem.
 *
 * Ordem das regras (a mesma de antes):
 *  1. permissão de todo usuário ATIVO (`oee.permissoes_todos_ativos`): abre mesmo sem perfil;
 *  2. inativo ou sem perfil: nada mais abre;
 *  3. módulo que exige o PERFIL (`oee.permissoes_exigem_perfil`): sem ele, nada abre (nem "*", grupo ou direto);
 *  4. Administrador de Tecnologia abre tudo;
 *  5. perfil com a permissão, ou com "*" (que não cobre as `oee.permissoes_restritas`);
 *  6. grupos ATIVOS e liberação direta no usuário.
 */
final class RegraPermissao
{
    /** Origens de um acesso. */
    public const TODOS = 'todos';

    public const PERFIL = 'perfil';

    public const GRUPO = 'grupo';

    public const DIRETO = 'direto';

    /** Motivos de uma permissão que existe (grupo, direto, perfil) mas não abre. */
    public const BLOQUEIO_INATIVO = 'inativo';

    public const BLOQUEIO_SEM_PERFIL = 'sem_perfil';

    public const BLOQUEIO_EXIGE_PERFIL = 'exige_perfil';

    /**
     * `$perfis` = perfis de acesso (próprios + os dos grupos ativos); `$outras` = grupos ativos e liberação direta que
     * dão a permissão (Closure = só lida se o perfil não bastar); `$gruposDosPerfis` = perfil => grupos que o dão
     * (vazio = do próprio usuário). `$cfg` = `self::configuracao()` já lida (a auditoria avalia milhares de páginas
     * de uma vez; sem ela, o config é lido a cada chamada).
     *
     * @param  list<string>  $perfis
     * @param  list<array{tipo: string, texto: string}>|Closure  $outras
     * @param  array<string, list<string>>  $gruposDosPerfis
     * @return array{pode: bool, origens: list<array{tipo: string, texto: string}>, bloqueio: ?string, perfil_exigido: ?string}
     */
    public static function avaliar(string $permissao, bool $ativo, array $perfis, array|Closure $outras = [], array $gruposDosPerfis = [],
        ?array $cfg = null): array
    {
        $cfg ??= self::configuracao();
        $perfisConfig = $cfg['perfis'];
        $todos = isset($cfg['todos'][$permissao]);
        $restrita = isset($cfg['restritas'][$permissao]);
        $exigido = $cfg['exigem'][$permissao] ?? null;
        $completa = ! $outras instanceof Closure; // auditoria: junta todas as origens

        $origens = $todos ? [['tipo' => self::TODOS, 'texto' => 'Todos os usuários ativos']] : [];
        // Função comum (não "fn": as origens são lidas na hora de devolver, não quando ela é criada).
        $resultado = function (bool $pode, ?string $bloqueio = null) use (&$origens, $exigido): array {
            return ['pode' => $pode, 'origens' => $origens, 'bloqueio' => $bloqueio,
                'perfil_exigido' => $bloqueio === self::BLOQUEIO_EXIGE_PERFIL ? $exigido : null];
        };

        if ($todos && $ativo && ! $completa) {
            return $resultado(true);
        }

        // Perfis que dão a permissão (o Administrador de Tecnologia abre tudo).
        foreach ($perfis as $perfil) {
            $doPerfil = $perfisConfig[$perfil]['permissoes'] ?? [];
            $tudo = $perfil === 'admin_tecnologia';
            $estrela = ! $restrita && in_array('*', $doPerfil, true);
            if ($tudo || $estrela || in_array($permissao, $doPerfil, true)) {
                $rotulo = $perfisConfig[$perfil]['rotulo'] ?? $perfil;
                $grupos = $gruposDosPerfis[$perfil] ?? [];
                // "amplo" = veio só do "todas as páginas" (Administrador de Tecnologia ou "*"), não de uma página
                // citada no perfil: a auditoria não trata isso como concessão de propósito.
                $amplo = $tudo || ($estrela && ! in_array($permissao, $doPerfil, true));
                $origens[] = ['tipo' => self::PERFIL, 'perfil' => $perfil, 'amplo' => $amplo, 'texto' => $rotulo
                    .($amplo ? ' (todas as páginas)' : '')
                    .($grupos ? ' — pelo grupo '.implode(', ', $grupos) : '')];
            }
        }
        $temPerfilQueDa = count($origens) > ($todos ? 1 : 0);

        // Grupos e liberação direta: só lidos se o perfil não bastou (ou na auditoria, que quer todas as origens).
        if ($completa || ! $temPerfilQueDa) {
            $origens = [...$origens, ...($outras instanceof Closure ? $outras() : $outras)];
        }

        if ($todos && $ativo) {
            return $resultado(true);
        }
        if (! $ativo) {
            return $resultado(false, self::BLOQUEIO_INATIVO);
        }
        if ($perfis === []) {
            return $resultado(false, self::BLOQUEIO_SEM_PERFIL);
        }
        if ($exigido !== null && ! in_array($exigido, $perfis, true)) {
            return $resultado(false, self::BLOQUEIO_EXIGE_PERFIL);
        }

        return $resultado($origens !== []);
    }

    /**
     * As regras do config numa forma rápida de consultar (chave => true).
     *
     * @return array{perfis: array, todos: array<string, true>, restritas: array<string, true>, exigem: array<string, string>}
     */
    public static function configuracao(): array
    {
        return [
            'perfis' => config('oee.perfis_acesso', []),
            'todos' => array_fill_keys(config('oee.permissoes_todos_ativos', []), true),
            'restritas' => array_fill_keys(config('oee.permissoes_restritas', []), true),
            'exigem' => config('oee.permissoes_exigem_perfil', []),
        ];
    }

    /** Texto do motivo de não abrir (para a tela). */
    public static function textoBloqueio(?string $bloqueio, ?string $perfilExigido = null): ?string
    {
        return match ($bloqueio) {
            self::BLOQUEIO_INATIVO => 'usuário bloqueado',
            self::BLOQUEIO_SEM_PERFIL => 'usuário sem perfil',
            self::BLOQUEIO_EXIGE_PERFIL => 'exige o perfil '.(config('oee.perfis_acesso')[$perfilExigido]['rotulo'] ?? $perfilExigido),
            default => null,
        };
    }
}
