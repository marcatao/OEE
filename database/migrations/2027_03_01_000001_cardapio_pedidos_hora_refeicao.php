<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Horário da refeição no pedido de prato (pedido do usuário em 17/12/2026): obrigatório ao pedir pelo portal,
 * HH:MM local. Só ACRESCENTA a coluna; os pedidos antigos ficam sem horário.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cardapio_pedidos_light', function (Blueprint $t) {
            if (! Schema::hasColumn('cardapio_pedidos_light', 'hora_refeicao')) {
                $t->string('hora_refeicao', 5)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('cardapio_pedidos_light', function (Blueprint $t) {
            if (Schema::hasColumn('cardapio_pedidos_light', 'hora_refeicao')) {
                $t->dropColumn('hora_refeicao');
            }
        });
    }
};
