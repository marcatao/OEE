<?php

use App\Support\ProceduresBanco;
use Illuminate\Database\Migrations\Migration;

/*
 * Pedidos de venda: a procedure dbo.sp_sincronizar_pedidos_venda parava com "Invalid column name 'DCU_NOMOPE'" (campo
 * virtual na DCU010). Agora o nome do embalador vem da DCD010 pelo DCU_OPERAD e os campos opcionais da DCU são lidos
 * só se existirem como coluna. Só reinstala a procedure: nenhum registro é alterado.
 */
return new class extends Migration
{
    public function up(): void
    {
        ProceduresBanco::instalar('sp_sincronizar_pedidos_venda');
    }

    public function down(): void
    {
        // A versão anterior da procedure não volta (ela falhava no servidor).
    }
};
