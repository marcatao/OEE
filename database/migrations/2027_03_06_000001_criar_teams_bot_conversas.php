<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bot do Teams (avaliação da SS com botões, pedido do usuário em 18/12/2026): a conversa pessoal do bot com cada
 * usuário (id da conversa + serviceUrl do Bot Framework). Tabela NOVA; nada existente muda.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('teams_bot_conversas')) {
            Schema::create('teams_bot_conversas', function (Blueprint $t) {
                $t->id();
                $t->foreignId('usuario_id')->unique()->constrained('usuarios');
                $t->string('conversa_id', 400);
                $t->string('service_url', 300);
                $t->dateTime('criado_em')->nullable();
                $t->dateTime('atualizado_em')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('teams_bot_conversas');
    }
};
