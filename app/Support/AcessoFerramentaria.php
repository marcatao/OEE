<?php

namespace App\Support;

use App\Models\Usuario;

/**
 * Módulo Ferramentaria (17/12/2026): as telas abrem com a permissão (ferr_*) E com a unidade Ferramentaria habilitada
 * nos perfis — o "*" dos administradores de outras áreas não basta (não enxergariam nada da Ferramentaria). Incluir e
 * editar cadastros: só o Administrador de Ferramentaria.
 */
final class AcessoFerramentaria
{
    public static function habilitada(Usuario $u): bool
    {
        return in_array('ferramentaria', AcessoOs::unidadesHabilitadas($u), true);
    }

    public static function exigir(Usuario $u): void
    {
        abort_unless(self::habilitada($u), 403, 'Sem a unidade Ferramentaria nos seus perfis.');
    }

    public static function podeCadastrar(Usuario $u): bool
    {
        return $u->temPerfil('admin_ferramentaria');
    }

    /** Pode ver a tela/menu (permissão + unidade). */
    public static function pode(Usuario $u, string $permissao): bool
    {
        return $u->pode($permissao) && self::habilitada($u);
    }
}
