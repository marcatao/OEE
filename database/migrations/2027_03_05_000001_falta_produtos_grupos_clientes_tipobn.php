<?php

use App\Support\ProceduresBanco;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Relatório mensal da falta de produtos (pedido do usuário em 18/12/2026):
 * - grupos_produto: cópia NOVA da SBM010 (nome dos grupos de produto), pela procedure dbo.sp_sincronizar_grupos_produto;
 * - produtos_protheus.b1_tipobn: B1_TIPOBN da SB1 (no lugar do tipo quando o produto é BN), lido pela sincronização;
 * - faltas_produto.c5_cliente / c5_lojacli: cliente do pedido da falta (SC5 pelo ZB5_FILIAL + ZB5_PEDIDO), preenchidos
 *   pela procedure das faltas — o nome vem do cadastro "clientes" (SA1).
 * Só ACRESCENTA (tabela nova e colunas vazias); nenhum registro existente é alterado aqui.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('grupos_produto')) {
            Schema::create('grupos_produto', function (Blueprint $table) {
                $table->id();
                $table->string('bm_filial', 8)->default('');  // BM_FILIAL (em branco = compartilhado)
                $table->string('bm_grupo', 10)->default('');  // BM_GRUPO
                $table->string('bm_desc', 60)->default('');   // BM_DESC
                $table->integer('r_e_c_n_o_');                // R_E_C_N_O_ de origem (chave)
                $table->dateTime('sincronizado_em')->nullable();
                $table->unique('r_e_c_n_o_');
                $table->index('bm_grupo');
            });
        }

        Schema::table('produtos_protheus', function (Blueprint $table) {
            if (! Schema::hasColumn('produtos_protheus', 'b1_tipobn')) {
                $table->string('b1_tipobn', 10)->nullable();   // B1_TIPOBN (tipo do produto BN)
            }
        });

        Schema::table('faltas_produto', function (Blueprint $table) {
            if (! Schema::hasColumn('faltas_produto', 'c5_cliente')) {
                $table->string('c5_cliente', 10)->nullable();  // C5_CLIENTE do pedido da falta
                $table->string('c5_lojacli', 4)->nullable();   // C5_LOJACLI
            }
        });

        // Só no SQL Server.
        ProceduresBanco::instalar('sp_sincronizar_grupos_produto');
        ProceduresBanco::instalar('sp_sincronizar_faltas_produto');
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlsrv') {
            DB::unprepared("IF OBJECT_ID('dbo.sp_sincronizar_grupos_produto', 'P') IS NOT NULL DROP PROCEDURE dbo.sp_sincronizar_grupos_produto");
        }
        Schema::table('faltas_produto', function (Blueprint $table) {
            $table->dropColumn(['c5_cliente', 'c5_lojacli']);
        });
        Schema::table('produtos_protheus', function (Blueprint $table) {
            $table->dropColumn('b1_tipobn');
        });
        Schema::dropIfExists('grupos_produto');
    }
};
