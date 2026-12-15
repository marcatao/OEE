<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sino de notificações (pedido do usuário em 15/12/2026): cada pessoa tira um item da lista pelo "X" ou abrindo o lugar
 * dele. Guarda o id ESTÁVEL do item (App\Services\Notificacoes\NotificacoesUsuario) por usuário, para ele não voltar na
 * consulta seguinte; um item que muda ganha id novo e volta. Tabela NOVA: só acrescenta.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('notificacoes_dispensadas')) {
            Schema::create('notificacoes_dispensadas', function (Blueprint $t) {
                $t->id();
                $t->foreignId('usuario_id')->constrained('usuarios');
                $t->string('notificacao_id', 190);        // id do item no sino (tipo + registro)
                $t->string('motivo', 20);                 // excluida (X) | aberta (clicou no item)
                $t->dateTime('dispensada_em');
                $t->unique(['usuario_id', 'notificacao_id'], 'uq_notificacoes_dispensadas');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notificacoes_dispensadas');
    }
};
