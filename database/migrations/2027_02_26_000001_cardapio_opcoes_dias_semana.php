<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Opções de prato por dia da semana (pedido do usuário em 17/12/2026). Só ACRESCENTA colunas:
 * - `dias_semana`: dias ISO em que a opção aparece para pedir ("1,2,3" = seg, ter, qua; 7 = domingo). VAZIO = todos os
 *   dias, então as opções que já existem continuam aparecendo como antes (nenhum registro é alterado);
 * - `excluido_em`/`excluido_por_id`: "Excluir" dos gestores do cardápio. A linha fica (os pedidos antigos apontam para
 *   ela), só some das telas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cardapio_opcoes_light', function (Blueprint $t) {
            if (! Schema::hasColumn('cardapio_opcoes_light', 'dias_semana')) {
                $t->string('dias_semana', 20)->nullable();
            }
            if (! Schema::hasColumn('cardapio_opcoes_light', 'excluido_em')) {
                $t->dateTime('excluido_em')->nullable();
                $t->foreignId('excluido_por_id')->nullable()->constrained('usuarios');
            }
        });
    }

    public function down(): void
    {
        Schema::table('cardapio_opcoes_light', function (Blueprint $t) {
            if (Schema::hasColumn('cardapio_opcoes_light', 'excluido_por_id')) {
                $t->dropConstrainedForeignId('excluido_por_id');
            }
            foreach (['excluido_em', 'dias_semana'] as $coluna) {
                if (Schema::hasColumn('cardapio_opcoes_light', $coluna)) {
                    $t->dropColumn($coluna);
                }
            }
        });
    }
};
