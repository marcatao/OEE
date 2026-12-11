<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quadro "Estoque" da OS (pedido do usuário em 10/12/2026; portal e app): os produtos do estoque de consumíveis usados
 * em cada OS. Só ACRESCENTA a tabela `os_estoque_itens`: produto, quantidade, valor unitário do momento (custo da OS),
 * quem lançou e as linhas do histórico do estoque (saída e, ao remover ou cancelar a OS, devolução). Item removido não
 * é apagado: fica com `removido_em/por` e sai da lista e do custo.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('os_estoque_itens')) {
            return;
        }
        Schema::create('os_estoque_itens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ordem_servico_id')->constrained('ordens_servico');
            $t->foreignId('produto_id')->constrained('estoque_produtos');
            $t->integer('quantidade');
            $t->decimal('valor_unitario', 14, 2)->nullable();
            $t->foreignId('movimento_saida_id')->nullable()->constrained('estoque_movimentacoes');
            $t->foreignId('movimento_devolucao_id')->nullable()->constrained('estoque_movimentacoes');
            $t->dateTime('removido_em')->nullable();
            $t->foreignId('removido_por_id')->nullable()->constrained('usuarios');
            $t->string('motivo_remocao', 200)->nullable();
            $t->dateTime('criado_em')->nullable();
            $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
            $t->dateTime('atualizado_em')->nullable();
            $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
            $t->index(['ordem_servico_id', 'removido_em']);
            $t->index('produto_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('os_estoque_itens');
    }
};
