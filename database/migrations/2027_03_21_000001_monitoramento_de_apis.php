<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Segurança › Monitoramento de APIs (pedido do usuário em 21/12/2026; projeto "Gerenciador de APIs da Intranet" trazido
 * para o portal): as APIs EXTERNAS que a empresa usa ou publica (Protheus REST, Mercanet, site, portaria…) — catálogo
 * com dono, criticidade e LGPD, verificação ativa dos endpoints, incidentes, consumidores e chaves, telemetria e
 * trilha de alterações. Só ACRESCENTA tabelas (nenhuma tabela existente muda):
 * - `monitor_apis` (cadastro; desativada, nunca excluída) e `monitor_apis_endpoints` (removido = `excluido_em`).
 * - `monitor_apis_verificacoes`: cada verificação (retenção `apis.monitor.dias_verificacoes`).
 * - `monitor_apis_incidentes` e `monitor_apis_alertas` (aberto/restabelecido: gatilho do Teams e e-mail ao responsável).
 * - `monitor_apis_consumidores` e `monitor_apis_chaves` (só o SHA-256 da chave; revogar = `revogada_em`).
 * - `monitor_apis_requisicoes`: acessos enviados pelas APIs (telemetria; retenção `apis.monitor.dias_requisicoes`).
 * - `monitor_apis_eventos`: quem fez o quê, com antes/depois (sem segredos; nunca apagada).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('monitor_apis')) {
            Schema::create('monitor_apis', function (Blueprint $t) {
                $t->id();
                $t->string('codigo', 60)->unique();
                $t->string('nome', 150);
                $t->text('descricao')->nullable();
                $t->string('sistema_origem', 40);            // protheus, site, portaria, mercanet, oee, outro
                $t->string('ambiente', 20)->default('producao');
                $t->string('base_url', 500);
                $t->string('versao', 20)->nullable();
                $t->string('situacao', 20)->default('rascunho'); // rascunho, ativa, depreciada, desativada
                $t->string('criticidade', 10)->default('media');
                $t->foreignId('responsavel_id')->nullable()->constrained('usuarios');
                $t->string('responsavel_email', 160)->nullable(); // quando o responsável não é usuário do portal
                $t->string('auth_tipo', 20)->default('nenhuma');  // nenhuma, basic, bearer, apikey, oauth2
                $t->string('auth_cabecalho', 60)->nullable();
                $t->text('auth_valor_cifrado')->nullable();       // credencial do monitor (APP_KEY)
                $t->string('documentacao_url', 500)->nullable();
                $t->string('openapi_url', 500)->nullable();
                $t->boolean('dados_pessoais')->default(false);
                $t->boolean('validar_tls')->default(true);
                $t->unsignedSmallInteger('falhas_para_incidente')->default(3);
                $t->unsignedInteger('limite_req_min')->nullable();
                $t->date('descontinuacao_em')->nullable();
                $t->dateTime('cert_expira_em')->nullable();
                $t->dateTime('cert_verificado_em')->nullable();
                $t->dateTime('criado_em')->nullable();
                $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('atualizado_em')->nullable();
                $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
                $t->index(['situacao', 'criticidade']);
            });
        }

        if (! Schema::hasTable('monitor_apis_endpoints')) {
            Schema::create('monitor_apis_endpoints', function (Blueprint $t) {
                $t->id();
                $t->foreignId('api_id')->constrained('monitor_apis');
                $t->string('metodo', 7)->default('GET');
                $t->string('caminho', 300);
                $t->string('descricao', 200)->nullable();
                $t->boolean('monitorar')->default(true);
                $t->unsignedSmallInteger('status_esperado')->default(200);
                $t->unsignedSmallInteger('timeout_s')->default(10);
                $t->unsignedSmallInteger('intervalo_min')->default(5);
                $t->unsignedInteger('latencia_alerta_ms')->nullable();
                $t->dateTime('ultima_verificacao_em')->nullable();
                $t->boolean('ultimo_ok')->nullable();
                $t->unsignedSmallInteger('falhas_seguidas')->default(0);
                $t->dateTime('excluido_em')->nullable();
                $t->foreignId('excluido_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('criado_em')->nullable();
                $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('atualizado_em')->nullable();
                $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
                $t->index(['monitorar', 'ultima_verificacao_em']);
            });
        }

        if (! Schema::hasTable('monitor_apis_verificacoes')) {
            Schema::create('monitor_apis_verificacoes', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('endpoint_id');
                $t->unsignedBigInteger('api_id');
                $t->dateTime('executado_em');
                $t->unsignedSmallInteger('status_http')->nullable();
                $t->unsignedInteger('latencia_ms')->nullable();
                $t->boolean('ok');
                $t->string('erro', 400)->nullable();
                $t->index(['api_id', 'executado_em']);
                $t->index(['endpoint_id', 'executado_em']);
                $t->index('executado_em');
            });
        }

        if (! Schema::hasTable('monitor_apis_incidentes')) {
            Schema::create('monitor_apis_incidentes', function (Blueprint $t) {
                $t->id();
                $t->foreignId('api_id')->constrained('monitor_apis');
                $t->unsignedBigInteger('endpoint_id')->nullable();
                $t->string('tipo', 20)->default('disponibilidade'); // disponibilidade, certificado
                $t->string('severidade', 10)->default('media');
                $t->string('resumo', 300);
                $t->dateTime('aberto_em');
                $t->dateTime('reconhecido_em')->nullable();
                $t->foreignId('reconhecido_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('fechado_em')->nullable();
                $t->string('fechamento', 20)->nullable();           // automatico, manual
                $t->foreignId('fechado_por_id')->nullable()->constrained('usuarios');
                $t->text('nota')->nullable();
                $t->index(['api_id', 'fechado_em']);
            });
        }

        if (! Schema::hasTable('monitor_apis_alertas')) {
            Schema::create('monitor_apis_alertas', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('incidente_id');
                $t->unsignedBigInteger('api_id');
                $t->string('tipo', 20);                 // aberto, restabelecido
                $t->string('titulo', 200);
                $t->text('texto');
                $t->dateTime('criado_em');
                $t->dateTime('email_enviado_em')->nullable();
                $t->unsignedSmallInteger('email_tentativas')->default(0);
                $t->string('email_erro', 300)->nullable();
                $t->index('email_enviado_em');
            });
        }

        if (! Schema::hasTable('monitor_apis_consumidores')) {
            Schema::create('monitor_apis_consumidores', function (Blueprint $t) {
                $t->id();
                $t->string('nome', 150);
                $t->string('tipo', 20)->default('sistema'); // sistema, parceiro, usuario
                $t->string('contato_nome', 120)->nullable();
                $t->string('contato_email', 160)->nullable();
                $t->text('observacao')->nullable();
                $t->boolean('ativo')->default(true);
                $t->dateTime('criado_em')->nullable();
                $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('atualizado_em')->nullable();
                $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
            });
        }

        if (! Schema::hasTable('monitor_apis_chaves')) {
            Schema::create('monitor_apis_chaves', function (Blueprint $t) {
                $t->id();
                $t->foreignId('api_id')->constrained('monitor_apis');
                $t->foreignId('consumidor_id')->nullable()->constrained('monitor_apis_consumidores');
                $t->string('tipo', 12)->default('consumo');  // consumo, telemetria
                $t->string('descricao', 150)->nullable();
                $t->string('prefixo', 16)->unique();
                $t->string('hash', 64);                       // SHA-256 da chave completa
                $t->string('escopos', 300)->nullable();
                $t->dateTime('expira_em')->nullable();
                $t->dateTime('revogada_em')->nullable();
                $t->foreignId('revogada_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('ultimo_uso_em')->nullable();
                $t->dateTime('criado_em')->nullable();
                $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('atualizado_em')->nullable();
                $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
                $t->index(['api_id', 'tipo']);
            });
        }

        if (! Schema::hasTable('monitor_apis_requisicoes')) {
            Schema::create('monitor_apis_requisicoes', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('api_id');
                $t->unsignedBigInteger('chave_id')->nullable();
                $t->dateTime('ocorrido_em');
                $t->string('metodo', 7);
                $t->string('caminho', 300);
                $t->unsignedSmallInteger('status');
                $t->unsignedInteger('latencia_ms')->nullable();
                $t->string('ip', 45)->nullable();
                $t->string('consumidor', 100)->nullable();
                $t->index(['api_id', 'ocorrido_em']);
                $t->index('ocorrido_em');
            });
        }

        if (! Schema::hasTable('monitor_apis_eventos')) {
            Schema::create('monitor_apis_eventos', function (Blueprint $t) {
                $t->id();
                $t->foreignId('usuario_id')->nullable()->constrained('usuarios');
                $t->string('acao', 30);
                $t->string('entidade', 40);
                $t->unsignedBigInteger('entidade_id')->nullable();
                $t->string('resumo', 300)->nullable();
                $t->text('antes')->nullable();
                $t->text('depois')->nullable();
                $t->string('ip', 45)->nullable();
                $t->dateTime('data_hora');
                $t->index(['entidade', 'entidade_id']);
                $t->index('data_hora');
            });
        }
    }

    public function down(): void
    {
        foreach (['eventos', 'requisicoes', 'chaves', 'consumidores', 'alertas', 'incidentes', 'verificacoes', 'endpoints'] as $n) {
            Schema::dropIfExists('monitor_apis_'.$n);
        }
        Schema::dropIfExists('monitor_apis');
    }
};
