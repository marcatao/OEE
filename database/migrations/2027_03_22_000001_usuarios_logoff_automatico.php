<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Logoff automático (pedido do usuário em 21/12/2026; Segurança › Usuários › editar): `usuarios.logoff_automatico` =
 * horário LOCAL "HH:MM" em que a sessão do portal e do aplicativo é encerrada todo dia (vazio = sem logoff automático).
 * `registros_login.evento` marca linhas que não são tentativas de login ("logoff_automatico"); as antigas ficam vazias.
 * Só ACRESCENTA colunas (todas vazias): nenhum registro muda.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $t) {
            $t->string('logoff_automatico', 5)->nullable();
        });
        Schema::table('registros_login', function (Blueprint $t) {
            $t->string('evento', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('usuarios', function (Blueprint $t) {
            $t->dropColumn('logoff_automatico');
        });
        Schema::table('registros_login', function (Blueprint $t) {
            $t->dropColumn('evento');
        });
    }
};
