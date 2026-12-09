<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Edificação (pedido do usuário em 09/12/2026): a organização da fábrica passa a ser Planta (unidade de negócio, ex.:
 * MATRIZ) → Edificação (Galpão 01, Prédio administrativo…) → Linha → Máquina. Só ACRESCENTA:
 * - `edificacoes`: cadastro por planta e unidade, desativado e nunca excluído (TemUnidade + Auditavel);
 * - `linhas.edificacao_id`: a edificação da linha (vazia nas linhas que já existem: continuam só na planta).
 * Reorganizar os cadastros que já existem (plantas atuais → edificações da MATRIZ) NÃO é feito aqui: fica para o
 * usuário decidir (pela tela ou por um comando separado).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('edificacoes')) {
            Schema::create('edificacoes', function (Blueprint $t) {
                $t->id();
                $t->string('unidade', 20)->default('manutencao')->index();
                $t->foreignId('planta_id')->constrained('plantas');
                $t->string('codigo', 20);
                $t->string('nome', 120);
                $t->boolean('ativo')->default(true);
                $t->dateTime('criado_em')->nullable();
                $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('atualizado_em')->nullable();
                $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
                $t->unique(['planta_id', 'codigo']);
            });
            if (DB::getDriverName() === 'sqlsrv') {
                DB::statement("ALTER TABLE edificacoes ADD CONSTRAINT ck_edificacoes_unidade CHECK (unidade IN ('manutencao', 'tecnologia', 'ferramentaria', 'ambos'))");
            }
        }
        if (! Schema::hasColumn('linhas', 'edificacao_id')) {
            Schema::table('linhas', function (Blueprint $t) {
                $t->foreignId('edificacao_id')->nullable()->constrained('edificacoes');
                $t->index('edificacao_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('linhas', function (Blueprint $t) {
            $t->dropForeign(['edificacao_id']);
            $t->dropIndex(['edificacao_id']);
            $t->dropColumn('edificacao_id');
        });
        Schema::dropIfExists('edificacoes');
    }
};
