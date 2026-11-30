<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ordens de serviço › Ativos (pedido do usuário em 30/11/2026): equipamentos NÃO produtivos que a manutenção atende
 * (ar-condicionado, compressor, empilhadeira, portão…), cadastrados só no portal, e o vínculo deles na SS e na OS
 * (`ativo_manutencao_id`, no lugar da máquina). Só ACRESCENTA: tabela nova e a coluna vazia nas SS e OS.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('os_ativos')) {
            Schema::create('os_ativos', function (Blueprint $t) {
                $t->id();
                $t->string('unidade', 20)->default('manutencao')->index();
                $t->string('codigo', 30)->unique();           // código ou patrimônio
                $t->string('descricao', 150);
                $t->string('tipo', 60)->nullable()->index();   // ex.: Ar-condicionado, Compressor
                $t->string('local', 120)->nullable();          // onde fica (prédio, sala, setor)
                $t->string('centro_custo', 20)->nullable();
                $t->string('marca_modelo', 100)->nullable();
                $t->string('numero_serie', 60)->nullable();
                $t->string('observacao', 500)->nullable();
                $t->boolean('ativo')->default(true);
                $t->dateTime('criado_em')->nullable();
                $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('atualizado_em')->nullable();
                $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
            });
        }

        foreach (['solicitacoes_servico', 'ordens_servico'] as $tabela) {
            if (! Schema::hasColumn($tabela, 'ativo_manutencao_id')) {
                Schema::table($tabela, function (Blueprint $t) {
                    $t->foreignId('ativo_manutencao_id')->nullable()->constrained('os_ativos');
                    $t->index('ativo_manutencao_id');
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['solicitacoes_servico', 'ordens_servico'] as $tabela) {
            Schema::table($tabela, function (Blueprint $t) {
                $t->dropForeign(['ativo_manutencao_id']);
                $t->dropIndex(['ativo_manutencao_id']);
                $t->dropColumn('ativo_manutencao_id');
            });
        }
        Schema::dropIfExists('os_ativos');
    }
};
