<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Preventivas com vários responsáveis e centro de custo próprio (pedido do usuário em 10/12/2026). Só ACRESCENTA:
 * - `os_plano_preventiva_responsaveis`: os mantenedores responsáveis de cada preventiva (todos entram na OS gerada);
 *   `os_planos_preventiva.responsavel_id` continua gravado como o PRINCIPAL (o primeiro), sem mudar de significado;
 * - `os_planos_preventiva.centro_custo`: vem da máquina ou, sem máquina, escolhido no cadastro.
 * O responsável atual de cada preventiva é COPIADO para a tabela nova (pedido explícito do usuário: "migre o
 * responsavel_id atual de cada preventiva para ela, sem perder dados"); nenhum registro existente é alterado.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('os_plano_preventiva_responsaveis')) {
            Schema::create('os_plano_preventiva_responsaveis', function (Blueprint $t) {
                $t->id();
                $t->foreignId('plano_preventiva_id')->constrained('os_planos_preventiva');
                $t->foreignId('mantenedor_id')->constrained('os_mantenedores');
                $t->unsignedSmallInteger('ordem')->default(0);
                $t->dateTime('criado_em')->nullable();
                $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
                $t->unique(['plano_preventiva_id', 'mantenedor_id'], 'uq_plano_prev_resp');
                $t->index('mantenedor_id');
            });

            // Cópia do responsável atual (só INSERT na tabela nova).
            DB::table('os_plano_preventiva_responsaveis')->insertUsing(
                ['plano_preventiva_id', 'mantenedor_id', 'ordem', 'criado_em'],
                DB::table('os_planos_preventiva')->whereNotNull('responsavel_id')
                    ->select(['id', 'responsavel_id', DB::raw('0'), DB::raw('CURRENT_TIMESTAMP')])
            );
        }

        if (! Schema::hasColumn('os_planos_preventiva', 'centro_custo')) {
            Schema::table('os_planos_preventiva', function (Blueprint $t) {
                $t->string('centro_custo', 20)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('os_plano_preventiva_responsaveis');
        if (Schema::hasColumn('os_planos_preventiva', 'centro_custo')) {
            Schema::table('os_planos_preventiva', fn (Blueprint $t) => $t->dropColumn('centro_custo'));
        }
    }
};
