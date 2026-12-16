<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gatilhos Teams SS (pedido do usuário em 16/12/2026): o destino do aviso é o SOLICITANTE daquele chamado, não uma lista
 * fixa. Só ACRESCENTA teams_gatilho_avisos.usuario_id (quem recebe o aviso; vazio = os destinos do gatilho, como antes).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('teams_gatilho_avisos', 'usuario_id')) {
            Schema::table('teams_gatilho_avisos', function (Blueprint $t) {
                $t->foreignId('usuario_id')->nullable()->constrained('usuarios');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('teams_gatilho_avisos', 'usuario_id')) {
            Schema::table('teams_gatilho_avisos', function (Blueprint $t) {
                $t->dropConstrainedForeignId('usuario_id');
            });
        }
    }
};
