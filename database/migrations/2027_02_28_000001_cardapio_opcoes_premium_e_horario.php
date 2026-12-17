<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prazo de cada opção de prato (pedido do usuário em 17/12/2026). Só ACRESCENTA colunas, nenhum registro muda:
 * - `premium`: prato premium = servido SÓ na sexta-feira e pedido até o horário de QUINTA (dia anterior), sempre na
 *   semana atual; nasce falso (as opções de hoje continuam normais);
 * - `hora_limite`: horário (HH:MM, local) até quando a opção pode ser pedida, trocada ou cancelada. VAZIO = o padrão:
 *   08:30 do próprio dia (normal) ou 11:00 do dia anterior (premium).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cardapio_opcoes_light', function (Blueprint $t) {
            if (! Schema::hasColumn('cardapio_opcoes_light', 'premium')) {
                $t->boolean('premium')->default(false);
            }
            if (! Schema::hasColumn('cardapio_opcoes_light', 'hora_limite')) {
                $t->string('hora_limite', 5)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('cardapio_opcoes_light', function (Blueprint $t) {
            foreach (['hora_limite', 'premium'] as $coluna) {
                if (Schema::hasColumn('cardapio_opcoes_light', $coluna)) {
                    $t->dropColumn($coluna);
                }
            }
        });
    }
};
