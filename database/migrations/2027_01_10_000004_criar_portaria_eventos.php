<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Portaria: registro de quem fez cada operação (melhoria aceita pelo usuário em 30/11/2026). As tabelas PORT guardam
 * só o ÚLTIMO responsável (a saída sobrescreve quem deu a entrada, como no sistema antigo); aqui fica cada entrada,
 * saída, retorno, cadastro e exclusão, com quem, quando e de qual endereço. Tabela NOVA; nada é alterado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portaria_eventos', function (Blueprint $t) {
            $t->id();
            $t->string('tabela', 10);              // PORT001 … PORT007
            $t->integer('registro_id');            // ID do registro na tabela
            $t->string('acao', 30);                // entrada | saida | retorno | cadastro | exclusao
            $t->string('detalhe', 255)->nullable();
            $t->foreignId('usuario_id')->nullable()->constrained('usuarios');
            $t->string('ip', 45)->nullable();
            $t->dateTime('em');
            $t->index(['tabela', 'registro_id']);
            $t->index('em');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portaria_eventos');
    }
};
