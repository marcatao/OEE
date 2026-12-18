<?php

use App\Support\ProceduresBanco;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Compras › Pedidos de compra (informado pelo usuário em 18/12/2026): C7_CC é o centro de custo de ORIGEM e C7_CC_DES o
 * de DESTINO; e o nome do comprador (C7_USER → SYS_USR/SY1). Colunas NOVAS e vazias: c7_cc_des (NULL = ainda não lida →
 * a procedure relê a SC7 inteira uma vez) e comprador_nome. A coluna c7_xccori fica como está, sem uso.
 * Só ACRESCENTA: nenhum registro existente é alterado aqui.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos_compra_protheus', function (Blueprint $table) {
            $table->string('c7_cc_des', 20)->nullable();      // C7_CC_DES (CC de destino)
            $table->string('comprador_nome', 60)->nullable(); // nome do usuário do C7_USER (SYS_USR / SY1)
            $table->index('c7_cc');
            $table->index('c7_cc_des');
        });

        ProceduresBanco::instalar('sp_sincronizar_pedidos_compra');
    }

    public function down(): void
    {
        Schema::table('pedidos_compra_protheus', function (Blueprint $table) {
            $table->dropIndex(['c7_cc']);
            $table->dropIndex(['c7_cc_des']);
            $table->dropColumn(['c7_cc_des', 'comprador_nome']);
        });
    }
};
