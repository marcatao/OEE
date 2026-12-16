<?php

use App\Support\ProceduresBanco;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Pedidos de venda (pedido do usuário em 16/12/2026): o status vem do SC5, campo C5_XSTEX (AX carteira, AL expedição,
 * EX separação, EC conferência, AT logística, AF aguardando faturamento, FT faturado, 996 cancelado), com a data de cada
 * status (C5_XDTAX … C5_XDT996). A SC9, D12, DCU e SD2 deixam de ser lidas. Acrescenta as colunas em pedidos_venda (cópia
 * do SC5 em cada item) e em pedidos_venda_etapas (resumo do pedido) e reinstala as duas procedures.
 * Só ACRESCENTA colunas: nenhum registro existente é alterado. As tabelas antigas da SC9/WMS ficam no banco sem uso; para
 * apagá-las há o comando "php artisan faturamento:remover-tabelas-wms --confirmar" (separado, como pede o CLAUDE.md).
 */
return new class extends Migration
{
    private const DATAS = ['ax', 'al', 'ex', 'ec', 'at', 'af', 'ft', '996'];

    public function up(): void
    {
        Schema::table('pedidos_venda', function (Blueprint $table) {
            $table->string('c5_xstex', 3)->default('');          // C5_XSTEX (status do pedido)
            foreach (self::DATAS as $d) {
                $table->char('c5_xdt'.$d, 8)->default('');        // C5_XDT.. (data do status, AAAAMMDD)
            }
        });
        Schema::table('pedidos_venda_etapas', function (Blueprint $table) {
            $table->string('status_protheus', 3)->default('');   // C5_XSTEX
            foreach (self::DATAS as $d) {
                $table->char('dt_'.$d, 8)->default('');
            }
        });

        ProceduresBanco::instalar('sp_calcular_etapas_pedidos_venda');
        ProceduresBanco::instalar('sp_sincronizar_pedidos_venda');
    }

    public function down(): void
    {
        Schema::table('pedidos_venda_etapas', function (Blueprint $table) {
            $table->dropColumn(['status_protheus', ...array_map(fn ($d) => 'dt_'.$d, self::DATAS)]);
        });
        Schema::table('pedidos_venda', function (Blueprint $table) {
            $table->dropColumn(['c5_xstex', ...array_map(fn ($d) => 'c5_xdt'.$d, self::DATAS)]);
        });
    }
};
