<?php

use App\Support\ProceduresBanco;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Compras › Pedidos de compra (pedido do usuário em 18/12/2026): centro de custo de ORIGEM do item (C7_XCCORI, campo da
 * SC7 que o OEEPCJOB grava; o DESTINO já é o C7_CC). Coluna NOVA e vazia (NULL = ainda não lida: a procedure relê a
 * SC7 inteira uma vez). Reinstala as procedures (CC de origem e o vínculo com o fornecedor em qualquer filial).
 * Só ACRESCENTA: nenhum registro existente é alterado aqui.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos_compra_protheus', function (Blueprint $table) {
            $table->string('c7_xccori', 20)->nullable(); // C7_XCCORI (CC de origem; vazio = sem o campo no Protheus)
        });

        ProceduresBanco::instalar('sp_sincronizar_fornecedores');
        ProceduresBanco::instalar('sp_sincronizar_pedidos_compra');
    }

    public function down(): void
    {
        Schema::table('pedidos_compra_protheus', function (Blueprint $table) {
            $table->dropColumn('c7_xccori');
        });
    }
};
