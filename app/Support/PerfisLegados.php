<?php

namespace App\Support;

/**
 * Perfis antigos (`legado` em `oee.perfis_acesso`) que foram SEPARADOS em perfis novos (`substituido_por`), como o
 * Webmaster em Contato + Trabalhe conosco (18/12/2026). O perfil antigo não aparece nos cadastros; para não perder o
 * acesso ao salvar, a tela já mostra marcados os perfis que o substituem.
 */
class PerfisLegados
{
    /**
     * Troca cada perfil antigo com `substituido_por` pelos perfis novos (sem repetir). Os outros ficam como estão.
     *
     * @param  list<string>  $perfis
     * @return list<string>
     */
    public static function expandir(array $perfis): array
    {
        $config = (array) config('oee.perfis_acesso', []);
        $saida = [];
        foreach ($perfis as $perfil) {
            $novos = $config[$perfil]['substituido_por'] ?? null;
            foreach ($novos ? (array) $novos : [$perfil] as $p) {
                if (! in_array($p, $saida, true)) {
                    $saida[] = $p;
                }
            }
        }

        return $saida;
    }
}
