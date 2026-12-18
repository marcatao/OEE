<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Compras (pedido do usuário em 18/12/2026): APELIDO de um item comprado de um fornecedor (ex.: "Linhas de celular" para
 * a CLARO S.A. + o produto da conta). Do PORTAL (a SC7 não muda): vale para todos os pedidos com o mesmo fornecedor +
 * loja + produto e aparece em todas as telas de Compras. Desativado, nunca apagado (apelido em branco = desativa).
 * Só CRIA a tabela.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compras_apelidos', function (Blueprint $table) {
            $table->id();
            $table->string('fornecedor_cod', 10);   // C7_FORNECE
            $table->string('fornecedor_loja', 4);   // C7_LOJA
            $table->string('produto', 30);          // C7_PRODUTO
            $table->string('apelido', 80);
            $table->boolean('ativo')->default(true);
            $table->dateTime('criado_em')->nullable();
            $table->foreignId('criado_por_id')->nullable()->constrained('usuarios');
            $table->dateTime('atualizado_em')->nullable();
            $table->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
            $table->unique(['fornecedor_cod', 'fornecedor_loja', 'produto']);
            $table->index('produto');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('compras_apelidos');
    }
};
