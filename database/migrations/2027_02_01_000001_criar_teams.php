<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mensagens pelo Microsoft Teams (Segurança › Parâmetros do Teams, pedido do usuário em 09/12/2026). Só tabelas NOVAS:
 * - teams_conta: a conta Microsoft 365 remetente (conectada uma vez pelo administrador; tokens CRIPTOGRAFADOS com a
 *   APP_KEY pelo cast `encrypted` do modelo); uma linha.
 * - teams_mensagens: histórico de cada envio (para quem, texto, situação, erro, quem enviou).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('teams_conta')) {
            Schema::create('teams_conta', function (Blueprint $t) {
                $t->id();
                $t->string('conta_oid', 36)->nullable();
                $t->string('conta_email', 320)->nullable();
                $t->string('conta_nome', 200)->nullable();
                $t->text('refresh_token')->nullable();     // criptografado
                $t->text('access_token')->nullable();      // criptografado
                $t->dateTime('token_expira_em')->nullable();
                $t->string('escopos', 1000)->nullable();
                $t->dateTime('conectado_em')->nullable();
                $t->foreignId('conectado_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('ultimo_uso_em')->nullable();
                $t->string('ultimo_erro', 1000)->nullable();
                $t->dateTime('criado_em')->nullable();
                $t->dateTime('atualizado_em')->nullable();
            });
        }
        if (! Schema::hasTable('teams_mensagens')) {
            Schema::create('teams_mensagens', function (Blueprint $t) {
                $t->id();
                $t->string('destino_tipo', 20);                 // usuario | canal | chat
                $t->foreignId('usuario_id')->nullable()->constrained('usuarios');
                $t->string('destino_ref', 400)->nullable();     // id do chat ou equipe|canal no Teams
                $t->string('destino_nome', 300)->nullable();
                $t->text('texto');
                $t->string('status', 20);                       // enviada | erro
                $t->string('erro', 1000)->nullable();
                $t->string('chat_id', 200)->nullable();
                $t->string('mensagem_id', 100)->nullable();
                $t->string('remetente_email', 320)->nullable();
                $t->foreignId('enviado_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('criado_em')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('teams_mensagens');
        Schema::dropIfExists('teams_conta');
    }
};
