<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gatilhos de mensagens pelo Teams (Segurança › Parâmetros do Teams, pedido do usuário em 09/12/2026). Só ACRESCENTA:
 * - teams_gatilhos: um por gatilho do catálogo (App\Services\Teams\GatilhosTeams), ligado ou não, e a "marca" de onde
 *   começou a vigiar (último id visto, ativado em) — o que já existia ao ligar não vira mensagem;
 * - teams_gatilho_destinos: usuários do portal e grupos do Teams que recebem;
 * - teams_gatilho_avisos: um por acontecimento (chave única por gatilho = nunca avisa duas vezes), com o texto e a
 *   situação do envio (pendente, enviado, erro) e para quem já foi;
 * - teams_mensagens.gatilho_id: o histórico mostra que a mensagem veio de um gatilho.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('teams_gatilhos')) {
            Schema::create('teams_gatilhos', function (Blueprint $t) {
                $t->id();
                $t->string('chave', 60)->unique();
                $t->boolean('ativo')->default(false);
                $t->dateTime('ativado_em')->nullable();
                $t->unsignedBigInteger('ultimo_id')->nullable();
                $t->dateTime('verificado_em')->nullable();
                $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('criado_em')->nullable();
                $t->dateTime('atualizado_em')->nullable();
            });
        }
        if (! Schema::hasTable('teams_gatilho_destinos')) {
            Schema::create('teams_gatilho_destinos', function (Blueprint $t) {
                $t->id();
                $t->foreignId('gatilho_id')->constrained('teams_gatilhos');
                $t->string('tipo', 20);                          // usuario | grupo
                $t->foreignId('usuario_id')->nullable()->constrained('usuarios');
                $t->string('grupo_ref', 400)->nullable();        // canal:{equipe}|{canal} ou chat:{id}
                $t->string('grupo_nome', 300)->nullable();
                $t->dateTime('criado_em')->nullable();
            });
        }
        if (! Schema::hasTable('teams_gatilho_avisos')) {
            Schema::create('teams_gatilho_avisos', function (Blueprint $t) {
                $t->id();
                $t->foreignId('gatilho_id')->constrained('teams_gatilhos');
                $t->string('chave', 200);
                $t->unsignedBigInteger('registro_id')->nullable();
                $t->text('texto');
                $t->string('situacao', 20)->index();             // pendente | enviado | erro
                $t->unsignedSmallInteger('tentativas')->default(0);
                $t->string('enviados', 2000)->nullable();        // ids dos destinos que já receberam (JSON)
                $t->string('erro', 1000)->nullable();
                $t->dateTime('criado_em')->nullable();
                $t->dateTime('enviado_em')->nullable();
                $t->unique(['gatilho_id', 'chave']);
            });
        }
        if (! Schema::hasColumn('teams_mensagens', 'gatilho_id')) {
            Schema::table('teams_mensagens', fn (Blueprint $t) => $t->foreignId('gatilho_id')->nullable()->constrained('teams_gatilhos'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('teams_mensagens', 'gatilho_id')) {
            Schema::table('teams_mensagens', function (Blueprint $t) {
                $t->dropConstrainedForeignId('gatilho_id');
            });
        }
        Schema::dropIfExists('teams_gatilho_avisos');
        Schema::dropIfExists('teams_gatilho_destinos');
        Schema::dropIfExists('teams_gatilhos');
    }
};
