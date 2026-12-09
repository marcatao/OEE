<?php

namespace Tests\Unit;

use App\Models\Manutencao\OrdemServico;
use Tests\TestCase;

/**
 * A regra CHECK `ck_ordens_servico_status` (só no SQL Server; os testes rodam em SQLite e não a pegam) precisa ter
 * TODAS as situações de OrdemServico::STATUS, que cabem na coluna (20 caracteres): situação nova sem migração = erro
 * 500 ao gravar a OS no servidor.
 */
class RegraStatusOsBancoTest extends TestCase
{
    public function test_a_ultima_regra_do_banco_aceita_todas_as_situacoes_da_os(): void
    {
        $arquivos = collect(glob(database_path('migrations/*.php')))
            ->filter(fn ($f) => str_contains(file_get_contents($f), 'ck_ordens_servico_status'))
            ->sort()->values();
        $this->assertNotEmpty($arquivos);
        $ultima = file_get_contents($arquivos->last());

        foreach (array_keys(OrdemServico::STATUS) as $status) {
            $this->assertLessThanOrEqual(20, strlen($status), "Situação '{$status}' não cabe em ordens_servico.status (20).");
            $this->assertStringContainsString("'{$status}'", $ultima,
                "Situação '{$status}' fora da regra ck_ordens_servico_status: crie uma migração que refaça a regra (veja ".basename($arquivos->last()).').');
        }
    }
}
