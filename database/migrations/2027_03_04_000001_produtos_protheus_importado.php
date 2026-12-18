<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Relatório mensal da falta de produtos (pedido do usuário em 18/12/2026): produto importado ou nacional. Duas colunas
 * NOVAS da SB1, lidas pela próxima sincronização dos produtos (só se existirem no Protheus): B1_IMPORT (S/N) e
 * B1_ORIGEM (origem da mercadoria, tabela A da CST: 1, 2, 6 e 7 = estrangeira). Só acrescenta; nada é alterado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('produtos_protheus', function (Blueprint $table) {
            if (! Schema::hasColumn('produtos_protheus', 'b1_import')) {
                $table->char('b1_import', 1)->nullable();   // B1_IMPORT (S = importado)
            }
            if (! Schema::hasColumn('produtos_protheus', 'b1_origem')) {
                $table->char('b1_origem', 1)->nullable();   // B1_ORIGEM (origem da mercadoria)
            }
        });
    }

    public function down(): void
    {
        Schema::table('produtos_protheus', function (Blueprint $table) {
            $table->dropColumn(['b1_import', 'b1_origem']);
        });
    }
};
