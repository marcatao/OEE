<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ordens de serviço › Locais (pedido do usuário em 09/12/2026): salas, banheiros, escritórios… com cadastro próprio
 * (até aqui ficavam como Ativos). Só ACRESCENTA:
 * - `os_locais`: cadastro por unidade (TemUnidade + Auditavel), desativado e nunca excluído;
 * - `local_id` (vazio) em `solicitacoes_servico` e `ordens_servico` (onde é o serviço, junto ou não do recurso) e em
 *   `os_ativos` (onde fica o ativo; a coluna de texto `local` continua com o valor antigo).
 * Converter os ativos que são lugares em Locais NÃO é feito aqui: fica para o usuário decidir (comando separado).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('os_locais')) {
            Schema::create('os_locais', function (Blueprint $t) {
                $t->id();
                $t->string('unidade', 20)->default('manutencao')->index();
                $t->string('codigo', 30)->unique();
                $t->string('nome', 120);
                $t->string('tipo', 60)->nullable()->index();      // ex.: Sala de reunião, Banheiro
                $t->foreignId('edificacao_id')->nullable()->constrained('edificacoes');
                $t->string('andar', 30)->nullable();               // andar/piso
                $t->string('centro_custo', 20)->nullable();
                $t->string('observacao', 500)->nullable();
                $t->boolean('ativo')->default(true);
                $t->dateTime('criado_em')->nullable();
                $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('atualizado_em')->nullable();
                $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
                $t->index('edificacao_id');
            });
            if (DB::getDriverName() === 'sqlsrv') {
                DB::statement("ALTER TABLE os_locais ADD CONSTRAINT ck_os_locais_unidade CHECK (unidade IN ('manutencao', 'tecnologia', 'ferramentaria', 'ambos'))");
            }
        }

        foreach (['solicitacoes_servico', 'ordens_servico', 'os_ativos'] as $tabela) {
            if (! Schema::hasColumn($tabela, 'local_id')) {
                Schema::table($tabela, function (Blueprint $t) {
                    $t->foreignId('local_id')->nullable()->constrained('os_locais');
                    $t->index('local_id');
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['solicitacoes_servico', 'ordens_servico', 'os_ativos'] as $tabela) {
            Schema::table($tabela, function (Blueprint $t) {
                $t->dropForeign(['local_id']);
                $t->dropIndex(['local_id']);
                $t->dropColumn('local_id');
            });
        }
        Schema::dropIfExists('os_locais');
    }
};
