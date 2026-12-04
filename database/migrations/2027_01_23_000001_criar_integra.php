<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Integra (mural da empresa; pedido do usuário em 04/12/2026): as tabelas do Integra da Intranet 4, com os MESMOS nomes e
 * campos (REP001 postagens, REP001_ grupos de cada postagem, REP002 tags, REP003 curtidas, REP004 comentários, REP005
 * visualizações), para receber o histórico (Segurança › Importar Integra). Pessoas = ids de `usuarios` (De-Para da
 * Intranet em `portaria_de_para_usuarios`, o mesmo CD_FUNC); grupos da Intranet (PRT016) ligados aos do portal em
 * `integra_de_para_grupos`. O que o portal precisa a mais fica em tabelas NOVAS (integra_*), sem mudar o significado de
 * nenhuma coluna da Intranet. Só ACRESCENTA tabelas.
 *
 * Tipos: lidos do código da Intranet 4 (modelos e controlador); os textos ficaram largos (varchar(max)/varchar(500))
 * para nada ser cortado na importação. Confirmar com Claude outputs/integra-mapear-tabelas.sql ANTES da 1ª importação.
 * Índices por ID_POST (feed, contagens) são do portal; o banco antigo não foi consultado.
 */
return new class extends Migration
{
    /** Definição no SQL Server (varchar e datetime, como as tabelas da Intranet). */
    private const TABELAS = [
        'REP001' => '"ID_POST" int not null identity(1,1) constraint "PK_REP001" primary key, "AUTOR" int null, "MENSAGEM" varchar(max) null,
            "TAG" int null, "ID_GRUPO" varchar(500) null, "STATUS" int null, "DT_POST" datetime null, "DT_DESTAQUE" datetime null',
        'REP001_' => '"ID_POST" int not null, "ID_GRUPO" int not null',
        'REP002' => '"ID_TAG" int not null identity(1,1) constraint "PK_REP002" primary key, "NOME_TAG" varchar(100) null, "DN_USUARIO" int null',
        'REP003' => '"ID_CURTIDA" int not null identity(1,1) constraint "PK_REP003" primary key, "ID_POST" int null, "ID_FUNC" int null,
            "DT_CURTIU" datetime null',
        'REP004' => '"ID_COMENTARIO" int not null identity(1,1) constraint "PK_REP004" primary key, "ID_POST" int null, "ID_FUNC" int null,
            "DN_COMENTARIO" varchar(max) null, "DT_COMENTARIO" datetime null',
        'REP005' => '"ID_VISUALIZACAO" int not null identity(1,1) constraint "PK_REP005" primary key, "ID_POST" int null, "ID_FUNC" int null,
            "DT_VISUALIZACAO" datetime null',
    ];

    /** Índices do portal (consultas do feed e das contagens por postagem). */
    private const INDICES = [
        'REP001' => ['IX_REP001_STATUS_DESTAQUE' => ['STATUS', 'DT_DESTAQUE'], 'IX_REP001_AUTOR' => ['AUTOR']],
        'REP001_' => ['IX_REP001__POST' => ['ID_POST', 'ID_GRUPO']],
        'REP003' => ['IX_REP003_POST_FUNC' => ['ID_POST', 'ID_FUNC']],
        'REP004' => ['IX_REP004_POST' => ['ID_POST', 'DT_COMENTARIO']],
        'REP005' => ['IX_REP005_POST_FUNC' => ['ID_POST', 'ID_FUNC']],
    ];

    public function up(): void
    {
        if (DB::getDriverName() === 'sqlsrv') {
            foreach (self::TABELAS as $tabela => $colunas) {
                DB::statement('create table "'.$tabela.'" ('.preg_replace('/\s+/', ' ', $colunas).')');
            }
        } else {
            $this->criarNoSqlite();
        }
        foreach (self::INDICES as $tabela => $indices) {
            foreach ($indices as $nome => $colunas) {
                Schema::table($tabela, fn (Blueprint $t) => $t->index($colunas, $nome));
            }
        }

        // Dados do portal de cada postagem (1 para 1 com a REP001): agendamento, fixar no topo, edição e exclusão.
        // A exclusão também grava STATUS = 9 na REP001 (nada é apagado).
        Schema::create('integra_postagens', function (Blueprint $t) {
            $t->integer('id_post')->primary();
            $t->string('titulo', 150)->nullable();
            $t->dateTime('publicar_em')->nullable();      // agendada: só aparece a partir daqui
            $t->dateTime('publicado_em')->nullable();
            $t->foreignId('publicado_por_id')->nullable()->constrained('usuarios');
            $t->dateTime('fixado_ate')->nullable();        // fixada no topo do mural até esta data
            $t->boolean('avisar_email')->default(false);
            $t->dateTime('editado_em')->nullable();        // editada depois de publicada ("editado" no post)
            $t->foreignId('editado_por_id')->nullable()->constrained('usuarios');
            $t->dateTime('excluido_em')->nullable();
            $t->foreignId('excluido_por_id')->nullable()->constrained('usuarios');
            $t->string('origem', 20)->default('portal');   // portal | intranet
            $t->index(['publicar_em']);
            $t->index(['fixado_ate']);
        });

        // Público de cada postagem no portal: grupo do portal ou "Todos" (grupo_id nulo). A REP001_ guarda o grupo da
        // Intranet (PRT016) como veio.
        Schema::create('integra_publicos', function (Blueprint $t) {
            $t->id();
            $t->integer('id_post');
            $t->foreignId('grupo_id')->nullable()->constrained('grupos');
            $t->unique(['id_post', 'grupo_id']);
            $t->index('grupo_id');
        });

        // De-Para dos grupos da Intranet (PRT016) para os grupos do portal. todos = o grupo vale para todo mundo (o 33
        // da Intranet). Sem linha (ou sem grupo e sem todos) = postagem só para os moderadores até ser ligado.
        Schema::create('integra_de_para_grupos', function (Blueprint $t) {
            $t->id();
            $t->integer('id_grupo_intranet')->unique();
            $t->string('nome_intranet', 150)->nullable();
            $t->foreignId('grupo_id')->nullable()->constrained('grupos');
            $t->boolean('todos')->default(false);
            $t->dateTime('criado_em')->nullable();
            $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
            $t->dateTime('atualizado_em')->nullable();
            $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
        });

        // Tags desativadas (a REP002 não tem situação): some da escolha, as postagens antigas continuam com ela.
        Schema::create('integra_tags_desativadas', function (Blueprint $t) {
            $t->integer('id_tag')->primary();
            $t->dateTime('desativada_em');
            $t->foreignId('desativada_por_id')->nullable()->constrained('usuarios');
        });

        // Comentário excluído (escondido, nunca apagado da REP004) ou editado.
        Schema::create('integra_comentarios', function (Blueprint $t) {
            $t->integer('id_comentario')->primary();
            $t->dateTime('editado_em')->nullable();
            $t->dateTime('excluido_em')->nullable();
            $t->foreignId('excluido_por_id')->nullable()->constrained('usuarios');
        });

        // Quem fez cada operação: criar, editar, publicar, agendar, fixar, excluir postagem ou comentário, tags.
        Schema::create('integra_eventos', function (Blueprint $t) {
            $t->id();
            $t->integer('id_post')->nullable();
            $t->integer('id_comentario')->nullable();
            $t->integer('id_tag')->nullable();
            $t->string('acao', 30);
            $t->text('detalhes')->nullable(); // JSON
            $t->foreignId('usuario_id')->nullable()->constrained('usuarios');
            $t->string('ip', 45)->nullable();
            $t->dateTime('em');
            $t->index(['id_post', 'em']);
            $t->index('em');
        });

        // Imagens das postagens (enviadas no portal ou copiadas da Intranet 4), no disco privado do portal.
        Schema::create('integra_imagens', function (Blueprint $t) {
            $t->id();
            $t->integer('id_post')->nullable();
            $t->string('arquivo', 255)->unique();          // caminho no disco (pasta integra/)
            $t->string('nome_original', 255)->nullable();  // na Intranet: o nome em public/images
            $t->string('tipo', 100)->nullable();
            $t->unsignedBigInteger('tamanho')->nullable();
            $t->string('origem', 20)->default('portal');   // portal | intranet
            $t->foreignId('enviado_por_id')->nullable()->constrained('usuarios');
            $t->dateTime('enviado_em');
            $t->index('id_post');
            $t->index('nome_original');
        });

        // Execuções da importação do histórico (botão em etapas, como a da Portaria).
        Schema::create('integra_importacoes', function (Blueprint $t) {
            $t->id();
            $t->string('situacao', 20)->default('executando'); // executando | sucesso | erro | interrompida
            $t->string('tabela_atual', 20)->nullable();
            $t->text('progresso')->nullable();                 // JSON por tabela
            $t->text('mensagem')->nullable();
            $t->foreignId('usuario_id')->nullable()->constrained('usuarios');
            $t->dateTime('iniciado_em');
            $t->dateTime('sinal_em')->nullable();
            $t->dateTime('concluido_em')->nullable();
            $t->index(['situacao', 'iniciado_em']);
        });
    }

    /** Equivalente em SQLite (testes): os mesmos campos e chaves. */
    private function criarNoSqlite(): void
    {
        Schema::create('REP001', function (Blueprint $t) {
            $t->increments('ID_POST');
            $t->integer('AUTOR')->nullable();
            $t->longText('MENSAGEM')->nullable();
            $t->integer('TAG')->nullable();
            $t->string('ID_GRUPO', 500)->nullable();
            $t->integer('STATUS')->nullable();
            $t->dateTime('DT_POST')->nullable();
            $t->dateTime('DT_DESTAQUE')->nullable();
        });
        Schema::create('REP001_', function (Blueprint $t) {
            $t->integer('ID_POST');
            $t->integer('ID_GRUPO');
        });
        Schema::create('REP002', function (Blueprint $t) {
            $t->increments('ID_TAG');
            $t->string('NOME_TAG', 100)->nullable();
            $t->integer('DN_USUARIO')->nullable();
        });
        Schema::create('REP003', function (Blueprint $t) {
            $t->increments('ID_CURTIDA');
            $t->integer('ID_POST')->nullable();
            $t->integer('ID_FUNC')->nullable();
            $t->dateTime('DT_CURTIU')->nullable();
        });
        Schema::create('REP004', function (Blueprint $t) {
            $t->increments('ID_COMENTARIO');
            $t->integer('ID_POST')->nullable();
            $t->integer('ID_FUNC')->nullable();
            $t->longText('DN_COMENTARIO')->nullable();
            $t->dateTime('DT_COMENTARIO')->nullable();
        });
        Schema::create('REP005', function (Blueprint $t) {
            $t->increments('ID_VISUALIZACAO');
            $t->integer('ID_POST')->nullable();
            $t->integer('ID_FUNC')->nullable();
            $t->dateTime('DT_VISUALIZACAO')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['integra_importacoes', 'integra_imagens', 'integra_eventos', 'integra_comentarios', 'integra_tags_desativadas',
            'integra_de_para_grupos', 'integra_publicos', 'integra_postagens'] as $tabela) {
            Schema::dropIfExists($tabela);
        }
        foreach (array_keys(self::TABELAS) as $tabela) {
            Schema::dropIfExists($tabela);
        }
    }
};
