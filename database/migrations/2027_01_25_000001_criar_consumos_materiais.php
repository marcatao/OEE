<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Apontamento de consumo de materiais (pedido do usuário em 07/12/2026; antes era o papel "Requisição de Material").
 * Só ACRESCENTA (tabelas novas).
 * - consumos_materiais: cada apontamento (máquina, OP atual da máquina, turno pelo horário, quem e quando, observação),
 *   com a unidade da máquina (TemUnidade) e auditoria. Excluir NÃO apaga: grava excluido_em/por.
 * - consumos_materiais_itens: um produto do empenho da OP (SD4, D4_COD) por linha, em kg: consumo do turno (material,
 *   master, aditivo, moído) e as saídas (descarte, moído gerado, sobra final).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('consumos_materiais')) {
            Schema::create('consumos_materiais', function (Blueprint $t) {
                $t->id();
                $t->string('unidade', 20)->default('manutencao');     // a da máquina
                $t->foreignId('maquina_id')->constrained('maquinas');
                $t->foreignId('ordem_producao_id')->constrained('ordens_producao');
                $t->unsignedTinyInteger('turno')->nullable();         // turno da máquina no horário (null = fora de turno)
                $t->dateTime('apontado_em');                          // UTC
                $t->date('dia');                                      // dia local do apontamento
                $t->string('origem', 12)->default('aplicativo');      // aplicativo | portal
                $t->string('observacao', 500)->nullable();
                $t->dateTime('excluido_em')->nullable();
                $t->foreignId('excluido_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('criado_em')->nullable();
                $t->foreignId('criado_por_id')->nullable()->constrained('usuarios'); // responsável (usuário logado)
                $t->dateTime('atualizado_em')->nullable();
                $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
                $t->index(['maquina_id', 'ordem_producao_id', 'excluido_em'], 'consumos_materiais_maquina_op');
                $t->index(['ordem_producao_id', 'excluido_em']);
            });
        }
        if (! Schema::hasTable('consumos_materiais_itens')) {
            Schema::create('consumos_materiais_itens', function (Blueprint $t) {
                $t->id();
                $t->foreignId('consumo_material_id')->constrained('consumos_materiais');
                $t->string('produto', 30);                            // D4_COD do empenho
                $t->string('descricao', 120)->nullable();             // B1_DESC na hora
                $t->string('um', 2)->nullable();                      // B1_UM na hora
                $t->decimal('consumo_material', 18, 4)->default(0);   // kg
                $t->decimal('consumo_master', 18, 4)->default(0);
                $t->decimal('consumo_aditivo', 18, 4)->default(0);
                $t->decimal('consumo_moido', 18, 4)->default(0);
                $t->decimal('descarte', 18, 4)->default(0);
                $t->decimal('moido_gerado', 18, 4)->default(0);
                $t->decimal('sobra_final', 18, 4)->default(0);
                $t->index(['consumo_material_id', 'produto']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('consumos_materiais_itens');
        Schema::dropIfExists('consumos_materiais');
    }
};
