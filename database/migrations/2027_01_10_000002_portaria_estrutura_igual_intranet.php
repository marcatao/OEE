<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Portaria: deixa as tabelas PORT001–PORT007 IDÊNTICAS aos scripts da Intranet enviados pelo usuário (30/11/2026),
 * caso a versão anterior da migração da Portaria já tenha rodado: tira os índices que tinham sido acrescentados e troca
 * o índice único GESTOR_ENTRADA_DUP pela CONSTRAINT UNIQUE do banco antigo. Só estrutura (índices); nenhum registro é
 * alterado. Onde a migração já nasceu certa, não faz nada.
 */
return new class extends Migration
{
    private const INDICES_A_MAIS = [
        'PORT001' => ['port001_rg_index', 'port001_nome_index'],
        'PORT003' => ['port003_status_index', 'port003_dt_in_index'],
        'PORT005' => ['port005_status_index', 'port005_dt_out_index'],
        'PORT006' => ['port006_status_index', 'port006_dt_in_index'],
        'PORT007' => ['port007_status_index', 'port007_data_in_index'],
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlsrv') {
            return;
        }
        foreach (self::INDICES_A_MAIS as $tabela => $indices) {
            foreach ($indices as $indice) {
                DB::statement("IF EXISTS (SELECT 1 FROM sys.indexes WHERE name = '{$indice}' AND object_id = OBJECT_ID('dbo.{$tabela}')) "
                    ."DROP INDEX [{$indice}] ON [dbo].[{$tabela}]");
            }
        }
        DB::statement("IF EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'GESTOR_ENTRADA_DUP' AND object_id = OBJECT_ID('dbo.PORT006') AND is_unique_constraint = 0) "
            .'BEGIN DROP INDEX [GESTOR_ENTRADA_DUP] ON [dbo].[PORT006]; '
            .'ALTER TABLE [dbo].[PORT006] ADD CONSTRAINT [GESTOR_ENTRADA_DUP] UNIQUE NONCLUSTERED ([ID_FUNC], [DT_IN]); END');
    }

    public function down(): void
    {
        // Nada a desfazer: a estrutura certa é a da Intranet.
    }
};
