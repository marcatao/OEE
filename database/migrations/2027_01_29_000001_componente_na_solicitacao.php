<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Componente na SS (pedido do usuário em 09/12/2026): quem abre a SS pode escolher um componente (os_componentes,
 * "submáquina") com ou sem a máquina; na aprovação ele entra no quadro "Componentes" da OS. Só ACRESCENTA a coluna
 * `solicitacoes_servico.componente_id` (vazia nas SS que já existem).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('solicitacoes_servico', 'componente_id')) {
            Schema::table('solicitacoes_servico', function (Blueprint $t) {
                $t->foreignId('componente_id')->nullable()->constrained('os_componentes');
                $t->index('componente_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('solicitacoes_servico', function (Blueprint $t) {
            $t->dropForeign(['componente_id']);
            $t->dropIndex(['componente_id']);
            $t->dropColumn('componente_id');
        });
    }
};
