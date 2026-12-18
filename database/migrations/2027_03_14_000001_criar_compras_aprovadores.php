<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Compras › Aprovadores (pedido do usuário em 18/12/2026): vínculo de cada aprovador do Protheus (alçada SCR/SAK,
 * CR_APROV = AK_COD) com um usuário do portal. Desvincular = usuario_id vazio (a linha fica, com quem alterou).
 * Só CRIA a tabela: nenhum registro existente é alterado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compras_aprovadores', function (Blueprint $table) {
            $table->id();
            $table->string('aprovador_cod', 10);      // CR_APROV / AK_COD
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios');
            $table->dateTime('criado_em')->nullable();
            $table->foreignId('criado_por_id')->nullable()->constrained('usuarios');
            $table->dateTime('atualizado_em')->nullable();
            $table->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
            $table->unique('aprovador_cod');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('compras_aprovadores');
    }
};
