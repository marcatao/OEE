<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Segurança › Sincronização com o Entra ID (pedido do usuário em 18/12/2026): agenda (dias e horários) da sincronização
 * automática de usuários e grupos, a situação (ativo/desativado) espelhada entre o Entra ID e o portal e o histórico.
 * Só ACRESCENTA tabelas e colunas novas (todas vazias/nulas): nenhum registro existente é alterado.
 * - `entra_sincronizacao_agenda`: UMA linha com a configuração (sem linha = o padrão do código, igual ao de antes).
 * - `entra_sincronizacao_historico`: cada alteração da configuração (quem, quando, antes e depois).
 * - `entra_sincronizacoes`: cada execução (agendada ou pedida na tela), com o resumo.
 * - `entra_sincronizacao_mudancas`: cada usuário/grupo ativado ou desativado por ela (e o reflexo no Entra ID).
 * - `usuarios.entra_conta_habilitada|entra_situacao_em`: situação da conta no Entra ID na última leitura;
 *   `usuarios.bloqueado_no_portal_em`: desativado à mão no portal sem chegar ao Entra (a sincronização não reativa).
 * - `grupos.desativado_pelo_entra_em`: grupo desativado porque sumiu do Entra (volta sozinho se reaparecer).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('entra_sincronizacao_agenda')) {
            Schema::create('entra_sincronizacao_agenda', function (Blueprint $table) {
                $table->id();
                $table->boolean('ativo')->default(true);
                $table->string('dias_semana', 20)->default('1,2,3,4,5,6,7'); // ISO: 1 = segunda … 7 = domingo
                $table->string('horarios', 100)->default('04:47');           // "HH:MM,HH:MM" (horário local)
                $table->boolean('usuarios')->default(true);
                $table->boolean('grupos')->default(true);
                $table->boolean('espelhar_situacao')->default(false);  // Entra ID → portal
                $table->boolean('refletir_no_entra')->default(false);  // portal → Entra ID
                $table->dateTime('executar_agora_em')->nullable();      // "Sincronizar agora" na fila
                $table->foreignId('executar_agora_por_id')->nullable()->constrained('usuarios');
                $table->dateTime('atualizado_em')->nullable();
                $table->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
            });
        }

        if (! Schema::hasTable('entra_sincronizacao_historico')) {
            Schema::create('entra_sincronizacao_historico', function (Blueprint $table) {
                $table->id();
                $table->dateTime('alterado_em');
                $table->foreignId('alterado_por_id')->constrained('usuarios');
                $table->string('resumo', 1000);
                $table->text('antes')->nullable();  // JSON
                $table->text('depois')->nullable(); // JSON
                $table->index('alterado_em');
            });
        }

        if (! Schema::hasTable('entra_sincronizacoes')) {
            Schema::create('entra_sincronizacoes', function (Blueprint $table) {
                $table->id();
                $table->string('origem', 20); // agendada | manual
                $table->foreignId('solicitado_por_id')->nullable()->constrained('usuarios');
                $table->dateTime('iniciado_em');
                $table->dateTime('terminado_em')->nullable();
                $table->string('situacao', 20); // executando | sucesso | erro
                $table->text('resumo')->nullable(); // JSON
                $table->string('mensagem', 1000)->nullable();
                $table->index(['origem', 'iniciado_em']);
            });
        }

        if (! Schema::hasTable('entra_sincronizacao_mudancas')) {
            Schema::create('entra_sincronizacao_mudancas', function (Blueprint $table) {
                $table->id();
                $table->foreignId('sincronizacao_id')->nullable()->constrained('entra_sincronizacoes');
                $table->dateTime('data_hora');
                $table->string('tipo', 10);    // usuario | grupo
                $table->foreignId('usuario_id')->nullable()->constrained('usuarios');
                $table->foreignId('grupo_id')->nullable()->constrained('grupos');
                $table->string('acao', 30);    // ativado | desativado | ativado_no_entra | desativado_no_entra | erro_no_entra
                $table->string('sentido', 20); // entra_portal | portal_entra
                $table->foreignId('feito_por_id')->nullable()->constrained('usuarios');
                $table->string('detalhe', 500)->nullable();
                $table->index('data_hora');
            });
        }

        Schema::table('usuarios', function (Blueprint $table) {
            if (! Schema::hasColumn('usuarios', 'entra_conta_habilitada')) {
                $table->boolean('entra_conta_habilitada')->nullable();
            }
            if (! Schema::hasColumn('usuarios', 'entra_situacao_em')) {
                $table->dateTime('entra_situacao_em')->nullable();
            }
            if (! Schema::hasColumn('usuarios', 'bloqueado_no_portal_em')) {
                $table->dateTime('bloqueado_no_portal_em')->nullable();
            }
        });
        Schema::table('grupos', function (Blueprint $table) {
            if (! Schema::hasColumn('grupos', 'desativado_pelo_entra_em')) {
                $table->dateTime('desativado_pelo_entra_em')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('grupos', fn (Blueprint $table) => $table->dropColumn('desativado_pelo_entra_em'));
        Schema::table('usuarios', fn (Blueprint $table) => $table->dropColumn(['entra_conta_habilitada', 'entra_situacao_em', 'bloqueado_no_portal_em']));
        Schema::dropIfExists('entra_sincronizacao_mudancas');
        Schema::dropIfExists('entra_sincronizacoes');
        Schema::dropIfExists('entra_sincronizacao_historico');
        Schema::dropIfExists('entra_sincronizacao_agenda');
    }
};
