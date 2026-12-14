<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo Webmaster (pedido do usuário em 14/12/2026): o portal edita partes do site público. Só ACRESCENTA tabelas:
 * - `site_assuntos_contato`: assuntos do campo "Qual é o objetivo do contato?" do site (desativados/excluídos, nunca
 *   apagados). Nascem com os 9 assuntos que o site já mostrava, sem destinatários;
 * - `site_destinatarios`: quem recebe cada contato (por assunto), cada currículo de uma oportunidade e os currículos sem
 *   vaga (banco de talentos): usuário do portal ou e-mail digitado;
 * - `site_curriculos`: currículos que chegam pelo Trabalhe conosco (gestão no portal), com a situação e o aviso por e-mail
 *   (os contatos ficam na `site_contatos` que já existia; o atendimento entra na migração seguinte, só acrescentando);
 * - `site_oportunidades`: vagas mostradas na página Trabalhe conosco;
 * - `site_eventos`: histórico do atendimento (notas, situação, responsável, resposta enviada);
 * - `smtp_configuracao`: servidor de e-mail do portal (uma linha; senha criptografada pela APP_KEY).
 */
return new class extends Migration
{
    private const ASSUNTOS = ['Dúvidas e sugestões', 'Representantes', 'Recursos humanos', 'Qualidade', 'Marketing e comunicação',
        'Especificações do produto / Onde comprar', 'Cotações (Construtoras e instaladoras)', 'Visita', 'Atendimento a LGPD'];

    public function up(): void
    {
        if (! Schema::hasTable('site_assuntos_contato')) {
            Schema::create('site_assuntos_contato', function (Blueprint $t) {
                $t->id();
                $t->string('nome', 100);
                $t->string('descricao', 255)->nullable();   // só no portal: para que serve o assunto
                $t->integer('ordem')->default(0);
                $t->boolean('ativo')->default(true);
                $t->dateTime('excluido_em')->nullable();
                $t->foreignId('excluido_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('criado_em')->nullable();
                $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('atualizado_em')->nullable();
                $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
                $t->index(['excluido_em', 'ativo', 'ordem']);
            });
            $agora = now();
            foreach (self::ASSUNTOS as $i => $nome) {
                DB::table('site_assuntos_contato')->insert(['nome' => $nome, 'ordem' => ($i + 1) * 10, 'ativo' => true,
                    'criado_em' => $agora, 'atualizado_em' => $agora]);
            }
        }

        if (! Schema::hasTable('site_destinatarios')) {
            Schema::create('site_destinatarios', function (Blueprint $t) {
                $t->id();
                $t->string('origem', 20);                       // assunto | oportunidade | curriculos
                $t->unsignedBigInteger('origem_id')->nullable(); // id do assunto/oportunidade (vazio = banco de talentos)
                $t->foreignId('usuario_id')->nullable()->constrained('usuarios');
                $t->string('email', 150)->nullable();
                $t->dateTime('criado_em')->nullable();
                $t->index(['origem', 'origem_id']);
            });
            if (DB::getDriverName() === 'sqlsrv') {
                DB::statement("ALTER TABLE site_destinatarios ADD CONSTRAINT ck_site_destinatarios_origem CHECK (origem IN ('assunto', 'oportunidade', 'curriculos'))");
            }
        }

        if (! Schema::hasTable('site_oportunidades')) {
            Schema::create('site_oportunidades', function (Blueprint $t) {
                $t->id();
                $t->string('titulo', 120);
                $t->string('area', 80)->nullable();
                $t->string('local', 100);
                $t->string('tipo_contratacao', 30);             // clt | estagio | aprendiz | temporario | pj
                $t->string('modalidade', 20);                   // presencial | hibrido | remoto
                $t->text('descricao');
                $t->text('requisitos')->nullable();
                $t->text('beneficios')->nullable();
                $t->string('situacao', 20)->default('rascunho'); // rascunho | publicada | encerrada
                $t->date('publicar_ate')->nullable();           // depois deste dia sai do site sozinha
                $t->dateTime('publicada_em')->nullable();
                $t->dateTime('excluido_em')->nullable();
                $t->foreignId('excluido_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('criado_em')->nullable();
                $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('atualizado_em')->nullable();
                $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
                $t->index(['excluido_em', 'situacao']);
            });
        }

        if (! Schema::hasTable('site_curriculos')) {
            Schema::create('site_curriculos', function (Blueprint $t) {
                $t->id();
                $t->foreignId('oportunidade_id')->nullable()->constrained('site_oportunidades');
                $t->string('oportunidade_titulo', 120)->nullable(); // cópia (vazio = banco de talentos)
                $t->string('nome', 120);
                $t->string('email', 150);
                $t->string('telefone', 30);
                $t->string('cidade', 100);
                $t->string('area_interesse', 80)->nullable();
                $t->string('linkedin', 255)->nullable();
                $t->text('mensagem')->nullable();
                $t->string('arquivo', 255);                     // disco local (privado), pasta curriculos/
                $t->string('arquivo_nome', 150);
                $t->string('arquivo_tipo', 100);
                $t->integer('arquivo_bytes');
                $t->string('situacao', 20)->default('novo');    // novo | em_analise | selecionado | nao_selecionado | arquivado
                $t->foreignId('responsavel_id')->nullable()->constrained('usuarios');
                $t->string('ip', 45)->nullable();
                $t->string('navegador', 255)->nullable();
                $t->dateTime('recebido_em');
                $t->dateTime('lido_em')->nullable();
                $t->dateTime('aviso_enviado_em')->nullable();
                $t->integer('aviso_tentativas')->default(0);
                $t->string('aviso_erro', 500)->nullable();
                $t->dateTime('atualizado_em')->nullable();
                $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
                $t->index(['situacao', 'recebido_em']);
                $t->index(['oportunidade_id', 'recebido_em']);
                $t->index(['aviso_enviado_em', 'aviso_tentativas']);
            });
        }

        if (! Schema::hasTable('site_eventos')) {
            Schema::create('site_eventos', function (Blueprint $t) {
                $t->id();
                $t->string('registro', 20);                     // contato | curriculo
                $t->unsignedBigInteger('registro_id');
                $t->string('tipo', 20);                         // nota | situacao | responsavel | resposta | aviso
                $t->text('texto')->nullable();
                $t->foreignId('usuario_id')->nullable()->constrained('usuarios');
                $t->dateTime('criado_em');
                $t->index(['registro', 'registro_id', 'id']);
            });
        }

        if (! Schema::hasTable('smtp_configuracao')) {
            Schema::create('smtp_configuracao', function (Blueprint $t) {
                $t->id();
                $t->string('host', 150);
                $t->integer('porta')->default(587);
                $t->string('criptografia', 10)->default('tls'); // tls | ssl | nenhuma
                $t->string('usuario', 150)->nullable();
                $t->text('senha')->nullable();                  // criptografada (APP_KEY)
                $t->string('remetente_email', 150);
                $t->string('remetente_nome', 100);
                $t->integer('tempo_limite')->default(15);
                $t->boolean('verificar_certificado')->default(true);
                $t->boolean('ativo')->default(true);
                $t->dateTime('ultimo_teste_em')->nullable();
                $t->boolean('ultimo_teste_ok')->nullable();
                $t->string('ultimo_teste_erro', 500)->nullable();
                $t->dateTime('criado_em')->nullable();
                $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('atualizado_em')->nullable();
                $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('smtp_configuracao');
        Schema::dropIfExists('site_eventos');
        Schema::dropIfExists('site_curriculos');
        Schema::dropIfExists('site_oportunidades');
        Schema::dropIfExists('site_destinatarios');
        Schema::dropIfExists('site_assuntos_contato');
    }
};
