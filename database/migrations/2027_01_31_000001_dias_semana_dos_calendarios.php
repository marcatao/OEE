<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Escala da semana do calendário (pedido do usuário em 09/12/2026): "Dias úteis da semana" (1 = segunda … 7 = domingo),
 * ex.: "23456" = terça a sábado. Só ACRESCENTA a coluna com o padrão "12345" (segunda a sexta), que é exatamente a regra
 * de hoje: os calendários que já existem continuam iguais e as exceções (feriados e ajustes) não mudam.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('calendarios', 'dias_semana')) {
            Schema::table('calendarios', fn (Blueprint $t) => $t->string('dias_semana', 7)->default('12345'));
        }
    }

    public function down(): void
    {
        Schema::table('calendarios', fn (Blueprint $t) => $t->dropColumn('dias_semana'));
    }
};
