<?php

use App\Support\ProceduresBanco;
use Illuminate\Database\Migrations\Migration;

/*
 * A procedure da falta de produtos passa a ler a ZB5010 do servidor vinculado [ALUMBRAPRD].[CMT8F4_145045_PR_PD]
 * (OPENQUERY) no lugar de Compras.dbo.ZB5. O resto da lógica não muda. Só reinstala a procedure (só SQL Server):
 * nenhum registro é alterado pela migração.
 */
return new class extends Migration
{
    public function up(): void
    {
        ProceduresBanco::instalar('sp_sincronizar_faltas_produto');
    }

    public function down(): void
    {
        // A versão anterior (Compras.dbo.ZB5) não é reinstalada.
    }
};
