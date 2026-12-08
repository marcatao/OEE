<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Apontamento de perdas (pedido do usuário em 08/12/2026): o motivo vem de uma lista fixa de defeitos (PerdaOp::DEFEITOS)
 * no lugar da observação digitada. Só ACRESCENTA a coluna; as perdas já gravadas ficam com o defeito em branco (o
 * histórico, com a observação antiga, não muda).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('perdas_op', 'defeito')) {
            Schema::table('perdas_op', fn (Blueprint $t) => $t->string('defeito', 30)->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('perdas_op', fn (Blueprint $t) => $t->dropColumn('defeito'));
    }
};
