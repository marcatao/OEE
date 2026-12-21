<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Centro de custo MANUAL do usuário (pedido do usuário em 21/12/2026; Segurança › Usuários › "Dados para documentos"):
 * preenchido, vale no lugar do centro de custo do Entra ID (`local_escritorio`) em todo o portal; vazio = continua o do
 * Entra ID. Quem e quando mudou ficam junto. Só ACRESCENTA colunas (todas vazias): nenhum registro muda.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $t) {
            $t->string('centro_custo_manual', 20)->nullable();
            $t->dateTime('centro_custo_manual_em')->nullable();
            $t->unsignedBigInteger('centro_custo_manual_por_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('usuarios', function (Blueprint $t) {
            $t->dropColumn(['centro_custo_manual', 'centro_custo_manual_em', 'centro_custo_manual_por_id']);
        });
    }
};
