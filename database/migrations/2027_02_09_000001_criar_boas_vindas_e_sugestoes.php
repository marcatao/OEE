<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Boas-vindas e sugestões (pedido do usuário em 12/12/2026). Só ACRESCENTA:
 * - `usuarios.boas_vindas_em`: quando a pessoa terminou (ou pulou) o tour de boas-vindas. Nasce vazia para todos, então
 *   cada pessoa vê o tour uma vez no próximo acesso (nenhum registro existente é alterado);
 * - `sugestoes`: sugestões, melhorias e problemas enviados por qualquer usuário ativo, com a situação e a resposta de
 *   quem gerencia (nunca excluídas; a recusada fica com a situação "recusada").
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('usuarios', 'boas_vindas_em')) {
            Schema::table('usuarios', function (Blueprint $t) {
                $t->dateTime('boas_vindas_em')->nullable();
            });
        }

        if (! Schema::hasTable('sugestoes')) {
            Schema::create('sugestoes', function (Blueprint $t) {
                $t->id();
                $t->foreignId('usuario_id')->constrained('usuarios');
                $t->string('tipo', 20);                 // sugestao | melhoria | problema
                $t->string('modulo', 60)->nullable();   // módulo do portal (ModuloAtual) ou "Outro"
                $t->string('titulo', 150);
                $t->text('descricao');
                $t->string('arquivo', 300)->nullable(); // imagem opcional (disco privado, pasta sugestoes/)
                $t->string('arquivo_tipo', 50)->nullable();
                $t->string('pagina', 300)->nullable();  // endereço de onde a pessoa veio (ajuda a entender)
                $t->string('situacao', 20)->default('nova'); // nova | em_analise | planejada | feita | recusada
                $t->text('resposta')->nullable();
                $t->foreignId('respondido_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('respondido_em')->nullable();  // última mudança de situação/resposta (aviso ao autor)
                $t->dateTime('autor_leu_em')->nullable();   // até quando o autor já viu a resposta
                $t->dateTime('criado_em')->nullable();
                $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('atualizado_em')->nullable();
                $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
                $t->index('situacao');
                $t->index(['usuario_id', 'respondido_em']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sugestoes');
        if (Schema::hasColumn('usuarios', 'boas_vindas_em')) {
            Schema::table('usuarios', function (Blueprint $t) {
                $t->dropColumn('boas_vindas_em');
            });
        }
    }
};
