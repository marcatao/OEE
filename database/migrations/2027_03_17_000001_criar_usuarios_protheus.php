<?php

use App\Support\ProceduresBanco;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Usuários do Protheus (pedido do usuário em 21/12/2026): cópia do cadastro SYS_USR (e, sem ele, dos compradores da
 * SY1) feita pela procedure dos pedidos de compra — código (USR_ID, o mesmo do C7_USER e do CR_USER), login
 * (USR_CODIGO), nome, e-mail e bloqueio. Serve para gravar o ID e o login do Protheus no usuário do portal vinculado
 * em Compras › Aprovadores. Só CRIA a tabela (vazia): nenhum registro existente é alterado.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('usuarios_protheus')) {
            Schema::create('usuarios_protheus', function (Blueprint $table) {
                $table->id();
                $table->string('codigo', 10)->unique(); // USR_ID
                $table->string('login', 25)->nullable(); // USR_CODIGO
                $table->string('nome', 60)->nullable();  // USR_NOME (ou Y1_NOME)
                $table->string('email', 100)->nullable(); // USR_EMAIL
                $table->boolean('bloqueado')->nullable(); // USR_MSBLQL = '1'
                $table->dateTime('sincronizado_em')->nullable();
            });
        }

        ProceduresBanco::instalar('sp_sincronizar_pedidos_compra');
    }

    public function down(): void
    {
        Schema::dropIfExists('usuarios_protheus');
    }
};
