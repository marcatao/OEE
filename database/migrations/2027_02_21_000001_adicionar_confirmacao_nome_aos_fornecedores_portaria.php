<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Portaria › Notas fiscais (pedido do usuário em 16/12/2026): o nome do fornecedor pode ser corrigido UMA vez, na
 * entrada da nota; depois fica confirmado (travado). O CNPJ nunca muda (vem da chave da NF-e). Só ACRESCENTA colunas:
 * os registros que já existem não mudam (os de origem "portal" foram digitados pelo porteiro e contam como confirmados
 * pela regra do código, `FornecedorPortaria::confirmado()`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portaria_fornecedores', function (Blueprint $t) {
            $t->dateTime('nome_confirmado_em')->nullable();
            $t->foreignId('nome_confirmado_por_id')->nullable()->constrained('usuarios');
        });
    }

    public function down(): void
    {
        Schema::table('portaria_fornecedores', function (Blueprint $t) {
            $t->dropConstrainedForeignId('nome_confirmado_por_id');
            $t->dropColumn('nome_confirmado_em');
        });
    }
};
