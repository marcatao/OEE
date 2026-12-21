<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Segurança › Controle de APIs (pedido do usuário em 21/12/2026): consultar e gerenciar as APIs que o portal oferece
 * (app Android, integrador IoT, bot do Teams, formulários do site). Só ACRESCENTA tabelas:
 * - `controle_apis`: situação de uma API inteira (`api:app`) ou de um endpoint (`rota:api.app.maquinas`) — só as
 *   que já foram mexidas (sem linha = ativa); `controle_apis_historico`: quem suspendeu/reativou, quando e por quê.
 * - `uso_apis`: contadores por HORA, endpoint, método e faixa de resposta (2xx..5xx), com tempo total e máximo —
 *   uma linha por combinação, não por chamada (o app consulta a cada poucos segundos).
 * - `erros_apis`: cada chamada com resposta 4xx/5xx (retenção `apis.dias_erros`, comando `apis:limpar`).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('controle_apis')) {
            Schema::create('controle_apis', function (Blueprint $t) {
                $t->id();
                $t->string('chave', 150)->unique();   // api:app | rota:api.app.maquinas
                $t->boolean('ativo')->default(true);
                $t->string('motivo', 300)->nullable();
                $t->dateTime('atualizado_em')->nullable();
                $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
            });
        }
        if (! Schema::hasTable('controle_apis_historico')) {
            Schema::create('controle_apis_historico', function (Blueprint $t) {
                $t->id();
                $t->string('chave', 150)->index();
                $t->boolean('ativo');                 // situação depois da alteração
                $t->string('motivo', 300)->nullable();
                $t->dateTime('data_hora')->index();
                $t->foreignId('usuario_id')->nullable()->constrained('usuarios');
            });
        }
        if (! Schema::hasTable('uso_apis')) {
            Schema::create('uso_apis', function (Blueprint $t) {
                $t->id();
                $t->dateTime('hora');                 // início da hora (UTC)
                $t->string('api', 20);
                $t->string('rota', 150);
                $t->string('metodo', 7);
                $t->unsignedSmallInteger('faixa');    // 2, 3, 4 ou 5 (2xx..5xx)
                $t->unsignedInteger('chamadas')->default(0);
                $t->unsignedBigInteger('duracao_total_ms')->default(0);
                $t->unsignedInteger('duracao_max_ms')->default(0);
                $t->unique(['hora', 'rota', 'metodo', 'faixa']);
                $t->index(['api', 'hora']);
            });
        }
        if (! Schema::hasTable('erros_apis')) {
            Schema::create('erros_apis', function (Blueprint $t) {
                $t->id();
                $t->dateTime('data_hora')->index();
                $t->string('api', 20);
                $t->string('rota', 150);
                $t->string('metodo', 7);
                $t->string('caminho', 300);
                $t->unsignedSmallInteger('status');
                $t->unsignedInteger('duracao_ms')->default(0);
                $t->foreignId('usuario_id')->nullable()->constrained('usuarios');
                $t->string('ip', 45)->nullable();
                $t->string('mensagem', 300)->nullable();
                $t->index(['api', 'data_hora']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('erros_apis');
        Schema::dropIfExists('uso_apis');
        Schema::dropIfExists('controle_apis_historico');
        Schema::dropIfExists('controle_apis');
    }
};
