<?php

use App\Support\ProceduresBanco;
use Illuminate\Database\Migrations\Migration;

/*
 * A procedure das OPs passa a ler a SC2010 do servidor vinculado [ALUMBRAPRD].[CMT8F4_145045_PR_PD] (OPENQUERY) no
 * lugar de Compras.dbo.SC2. O resto da lógica não muda. Só reinstala a procedure (só SQL Server): nenhum registro é
 * alterado pela migração.
 */
return new class extends Migration
{
    public function up(): void
    {
        ProceduresBanco::instalar('sp_sincronizar_ordens_producao');
    }

    public function down(): void
    {
        // A versão anterior (Compras.dbo.SC2) não é reinstalada.
    }
};
