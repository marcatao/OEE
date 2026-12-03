<?php

namespace Tests\Unit;

use Tests\TestCase;

/**
 * A regra CHECK `ck_usuario_perfis_perfil` (só no SQL Server; os testes rodam em SQLite e não a pegam) precisa ter
 * TODOS os perfis de config('oee.perfis_acesso'): perfil novo sem migração = erro 500 ao gravar o usuário no servidor.
 */
class RegraPerfisBancoTest extends TestCase
{
    public function test_a_ultima_regra_do_banco_aceita_todos_os_perfis(): void
    {
        $arquivos = collect(glob(database_path('migrations/*.php')))
            ->filter(fn ($f) => str_contains(file_get_contents($f), 'ck_usuario_perfis_perfil'))
            ->sort()->values();
        $this->assertNotEmpty($arquivos);
        $ultima = file_get_contents($arquivos->last());

        foreach (array_keys(config('oee.perfis_acesso')) as $perfil) {
            $this->assertStringContainsString("'{$perfil}'", $ultima,
                "Perfil '{$perfil}' fora da regra ck_usuario_perfis_perfil: crie uma migração que refaça a regra (veja ".basename($arquivos->last()).').');
        }
    }
}
