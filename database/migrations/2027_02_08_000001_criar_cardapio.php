<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cardápio (pedido do usuário em 12/12/2026): cardápio semanal (imagem) e pedidos de prato light. Só ACRESCENTA:
 * - `cardapios`: cada troca da imagem vira uma linha (a mais recente é a da tela; nada é apagado), com a semana, o
 *   arquivo no disco privado e a postagem "Cardápio" que foi publicada no Integra;
 * - `cardapio_opcoes_light`: opções do prato light (desativadas, nunca excluídas), já com as três primeiras;
 * - `cardapio_pedidos_light`: um pedido por pessoa e dia (até as 10:00, horário local), cancelado = `cancelado_em`;
 * - `integra_leituras.curtidas_lidas_em`: até quando o autor já viu as curtidas da postagem (aviso do sino).
 * Sem unidade: o cardápio é o mesmo para toda a empresa (como o Integra).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cardapios')) {
            Schema::create('cardapios', function (Blueprint $t) {
                $t->id();
                $t->date('semana_inicio');
                $t->date('semana_fim');
                $t->string('arquivo', 300);
                $t->string('tipo', 50);
                $t->unsignedInteger('tamanho')->default(0);
                $t->string('nome_original', 200)->nullable();
                $t->string('observacao', 500)->nullable();
                $t->unsignedBigInteger('id_post')->nullable()->index(); // REP001.ID_POST da postagem automática
                $t->dateTime('criado_em')->nullable();
                $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('atualizado_em')->nullable();
                $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
                $t->index('semana_inicio');
            });
        }

        if (! Schema::hasTable('cardapio_opcoes_light')) {
            Schema::create('cardapio_opcoes_light', function (Blueprint $t) {
                $t->id();
                $t->string('nome', 100);
                $t->boolean('ativo')->default(true);
                $t->unsignedInteger('ordem')->default(0);
                $t->dateTime('criado_em')->nullable();
                $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('atualizado_em')->nullable();
                $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
            });
            // Tabela nova: as três opções pedidas pelo usuário (nenhum registro existente é tocado).
            $agora = now();
            foreach (['Omelete', 'Omelete de frios', 'Filé de frango'] as $i => $nome) {
                DB::table('cardapio_opcoes_light')->insert(['nome' => $nome, 'ativo' => true, 'ordem' => $i + 1, 'criado_em' => $agora, 'atualizado_em' => $agora]);
            }
        }

        if (! Schema::hasTable('cardapio_pedidos_light')) {
            Schema::create('cardapio_pedidos_light', function (Blueprint $t) {
                $t->id();
                $t->date('dia');                                    // dia LOCAL do pedido
                $t->foreignId('usuario_id')->constrained('usuarios');
                $t->foreignId('opcao_id')->constrained('cardapio_opcoes_light');
                $t->string('observacao', 200)->nullable();
                $t->dateTime('cancelado_em')->nullable();
                $t->dateTime('criado_em')->nullable();
                $t->dateTime('atualizado_em')->nullable();
                $t->unique(['dia', 'usuario_id']);
            });
        }

        if (Schema::hasTable('integra_leituras') && ! Schema::hasColumn('integra_leituras', 'curtidas_lidas_em')) {
            Schema::table('integra_leituras', function (Blueprint $t) {
                $t->dateTime('curtidas_lidas_em')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('integra_leituras', 'curtidas_lidas_em')) {
            Schema::table('integra_leituras', fn (Blueprint $t) => $t->dropColumn('curtidas_lidas_em'));
        }
        Schema::dropIfExists('cardapio_pedidos_light');
        Schema::dropIfExists('cardapio_opcoes_light');
        Schema::dropIfExists('cardapios');
    }
};
