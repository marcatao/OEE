<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Favoritos do menu lateral (pedido do usuário em 16/12/2026): a estrela ao lado de cada tela do menu guarda a tela
 * aqui (nome da rota) e ela aparece no grupo "Meus favoritos", logo abaixo do Integra. Preferência da pessoa: tirar a
 * estrela apaga a linha dela (como a curtida). Tabela NOVA: só acrescenta.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('usuario_favoritos')) {
            Schema::create('usuario_favoritos', function (Blueprint $t) {
                $t->id();
                $t->foreignId('usuario_id')->constrained('usuarios');
                $t->string('rota', 150);                  // nome da rota da tela (o mesmo do link do menu)
                $t->unsignedInteger('ordem')->default(0); // ordem no grupo (a de inclusão)
                $t->dateTime('criado_em');
                $t->unique(['usuario_id', 'rota'], 'uq_usuario_favoritos');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('usuario_favoritos');
    }
};
