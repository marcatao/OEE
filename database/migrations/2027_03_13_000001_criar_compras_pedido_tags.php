<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Compras (pedido do usuário em 18/12/2026): TAGS nos pedidos de compra, incluídas uma a uma (vários por pedido; o
 * apelido passa a ser só do ITEM). Pedido = filial + número da SC7. Tag removida = removido_em/por (nunca apagada).
 * Só CRIA a tabela: nenhum registro existente é alterado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compras_pedido_tags', function (Blueprint $table) {
            $table->id();
            $table->string('c7_filial', 8);   // C7_FILIAL do pedido
            $table->string('c7_num', 10);     // C7_NUM do pedido
            $table->string('tag', 40);
            $table->dateTime('criado_em')->nullable();
            $table->foreignId('criado_por_id')->nullable()->constrained('usuarios');
            $table->dateTime('atualizado_em')->nullable();
            $table->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
            $table->dateTime('removido_em')->nullable();
            $table->foreignId('removido_por_id')->nullable()->constrained('usuarios');
            $table->index(['c7_num', 'c7_filial']);
            $table->index('tag');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('compras_pedido_tags');
    }
};
