<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gatilho do Teams "Falta de produto atendida ou alterada" (pedido do usuário em 21/12/2026: toda alteração da ZB5 vira
 * aviso no grupo). Guarda o ÚLTIMO estado de cada falta que o gatilho já viu, para saber O QUE mudou (de → para) e não
 * avisar de novo o mesmo estado. Tabela nova: nada existente muda.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('teams_faltas_estado')) {
            return;
        }
        Schema::create('teams_faltas_estado', function (Blueprint $table) {
            $table->unsignedBigInteger('falta_id')->primary();   // faltas_produto.id
            $table->char('zb5_status', 1)->default('P');
            $table->float('zb5_qtdsol')->default(0);
            $table->float('zb5_qtdate')->default(0);
            $table->string('zb5_produt', 16)->default('');
            $table->string('zb5_pedido', 6)->default('');
            $table->boolean('excluida')->default(false);
            $table->dateTime('visto_em')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teams_faltas_estado');
    }
};
