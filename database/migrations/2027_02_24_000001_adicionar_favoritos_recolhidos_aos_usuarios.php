<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Menu lateral (pedido do usuário em 16/12/2026): "Meus favoritos" abre e fecha como as outras seções, e a escolha fica
 * guardada por pessoa (vale em qualquer computador). Só ACRESCENTA a coluna: todos começam com o grupo aberto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $t) {
            $t->boolean('menu_favoritos_recolhido')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('usuarios', function (Blueprint $t) {
            $t->dropColumn('menu_favoritos_recolhido');
        });
    }
};
