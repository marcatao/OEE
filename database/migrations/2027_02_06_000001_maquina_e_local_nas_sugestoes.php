<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sugestões de título da SS por máquina e por local (pedido do usuário em 10/12/2026). Só ACRESCENTA, em
 * `os_sugestoes_descricao`, `maquina_id` e `local_id` opcionais: sem os dois = sugestão geral da unidade (as que já
 * existem continuam assim, sem mudança).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('os_sugestoes_descricao', function (Blueprint $t) {
            if (! Schema::hasColumn('os_sugestoes_descricao', 'maquina_id')) {
                $t->foreignId('maquina_id')->nullable()->constrained('maquinas');
                $t->index('maquina_id');
            }
            if (! Schema::hasColumn('os_sugestoes_descricao', 'local_id')) {
                $t->foreignId('local_id')->nullable()->constrained('os_locais');
                $t->index('local_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('os_sugestoes_descricao', function (Blueprint $t) {
            $t->dropForeign(['maquina_id']);
            $t->dropIndex(['maquina_id']);
            $t->dropColumn('maquina_id');
            $t->dropForeign(['local_id']);
            $t->dropIndex(['local_id']);
            $t->dropColumn('local_id');
        });
    }
};
