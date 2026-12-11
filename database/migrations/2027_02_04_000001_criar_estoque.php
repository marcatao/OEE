<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tecnologia › Estoque (pedido do usuário em 10/12/2026): estoque simples de consumíveis (toner, cabos, capinhas…),
 * SEPARADO de "Materiais" (almoxarifado/compras do Protheus) e do "Inventário de TI" (patrimônio). Só ACRESCENTA:
 * - `estoque_produtos`: cadastro por unidade (TemUnidade + Auditavel), quantidade em mãos (inteiro, nunca negativa),
 *   valor unitário opcional, centro de custo; desativado, nunca excluído;
 * - `estoque_movimentacoes`: histórico de cada produto (entrada, ajuste manual, saída por OS, devolução), com a
 *   quantidade movimentada (+/−), o saldo depois, a OS (quando houver) e quem fez.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('estoque_produtos')) {
            Schema::create('estoque_produtos', function (Blueprint $t) {
                $t->id();
                $t->string('unidade', 20)->default('tecnologia')->index();
                $t->string('descricao', 200);
                $t->string('marca', 100)->nullable();
                $t->integer('quantidade')->default(0);
                $t->decimal('valor_unitario', 14, 2)->nullable();
                $t->string('centro_custo', 20)->nullable();
                $t->string('observacao', 500)->nullable();
                $t->boolean('ativo')->default(true);
                $t->dateTime('criado_em')->nullable();
                $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('atualizado_em')->nullable();
                $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
                $t->index(['ativo', 'descricao']);
            });
            if (DB::getDriverName() === 'sqlsrv') {
                DB::statement("ALTER TABLE estoque_produtos ADD CONSTRAINT ck_estoque_produtos_unidade CHECK (unidade IN ('manutencao', 'tecnologia', 'ferramentaria', 'ambos'))");
                DB::statement('ALTER TABLE estoque_produtos ADD CONSTRAINT ck_estoque_produtos_quantidade CHECK (quantidade >= 0)');
            }
        }

        if (! Schema::hasTable('estoque_movimentacoes')) {
            Schema::create('estoque_movimentacoes', function (Blueprint $t) {
                $t->id();
                $t->foreignId('produto_id')->constrained('estoque_produtos');
                $t->string('tipo', 20);                 // entrada | ajuste | saida_os | devolucao
                $t->integer('quantidade');              // movimentada: + entra, − sai
                $t->integer('saldo');                   // quantidade do produto depois do movimento
                $t->decimal('valor_unitario', 14, 2)->nullable(); // valor do produto no momento (custo da OS)
                $t->foreignId('ordem_servico_id')->nullable()->constrained('ordens_servico');
                $t->string('observacao', 500)->nullable();
                $t->foreignId('usuario_id')->nullable()->constrained('usuarios');
                $t->dateTime('criado_em');
                $t->index(['produto_id', 'id']);
                $t->index('ordem_servico_id');
            });
            if (DB::getDriverName() === 'sqlsrv') {
                DB::statement("ALTER TABLE estoque_movimentacoes ADD CONSTRAINT ck_estoque_movimentacoes_tipo CHECK (tipo IN ('entrada', 'ajuste', 'saida_os', 'devolucao'))");
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('estoque_movimentacoes');
        Schema::dropIfExists('estoque_produtos');
    }
};
