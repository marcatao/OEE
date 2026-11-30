<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Portaria (pedido do usuário em 30/11/2026): as tabelas do sistema antigo da Intranet, com os MESMOS nomes, campos,
 * tipos e chaves (PORT001 visitantes, PORT002 empresas, PORT003 visitas, PORT004 veículos da frota, PORT005 saídas da
 * frota, PORT006 gestores, PORT007 notas fiscais), para receber o histórico (Segurança › Importar Portaria). As pessoas
 * gravadas nelas são ids de `usuarios` (De-Para em `portaria_de_para_usuarios`). Só ACRESCENTA tabelas novas.
 * No SQL Server o texto é o do banco antigo (varchar, numeric, nchar); nos testes (SQLite), o equivalente.
 */
return new class extends Migration
{
    /** Definição de cada tabela no SQL Server (mesmos tipos do banco da Intranet). */
    private const TABELAS = [
        'PORT001' => '"ID" int not null identity(1,1) constraint "PK_PORT001" primary key, "RG" varchar(50) null, "NOME" varchar(50) null,
            "ID_EMPRESA" int null, "FOTO" varchar(max) null, "TELEFONE" varchar(50) null, "EMAIL" varchar(50) null, "RESP" int null,
            "DT_ULT_ATUIALIZAO" datetime null',
        'PORT002' => '"ID" int not null identity(1,1), "NOME" varchar(50) not null constraint "PK_PORT002" primary key, "RESP" int null,
            "DT_ULT_ALT" datetime null',
        'PORT003' => '"ID" int not null identity(1,1) constraint "PK_PORT003" primary key, "ID_VISITANTE" int null, "ID_EMPRESA" int null,
            "ID_RESPONSAVEL" int null, "DT_IN" datetime null, "DT_OUT" datetime null, "STATUS" int null, "RESPONSAVEL" int null,
            "DT_ULT_ALTERACAO" datetime null, "MOTIVO" varchar(50) null',
        'PORT004' => '"ID" int not null identity(1,1) constraint "PK_PORT004" primary key, "NOME" varchar(50) not null, "PLACA" varchar(50) null,
            "STATUS" int not null, "RESPONSAVEL" int null, "DT_ULT_ALT" datetime null, "FOTO" varchar(max) null',
        'PORT005' => '"ID" int not null identity(1,1) constraint "PK_PORT005" primary key, "ID_VEICULO" int not null, "ID_FUNCIONARIO" int not null,
            "DT_OUT" datetime null, "DT_IN" datetime null, "STATUS" int null, "RESPONSAVEL" int null, "DT_ULT_ALTERACAO" datetime null',
        'PORT006' => '"ID" int not null identity(1,1) constraint "PK_PORT006" primary key, "ID_FUNC" int not null, "VEICULO_IN" varchar(50) null,
            "PLACA_IN" varchar(50) null, "DT_IN" datetime null, "VEICULO_OUT" varchar(50) null, "PLACA_OUT" varchar(50) null,
            "DT_OUT" datetime null, "RESPONSAVEL" int null, "DT_ULT_ALT" datetime null, "STATUS" int null',
        'PORT007' => '"ID" int not null identity(1,1) constraint "PK_PORT007" primary key, "DATA_IN" datetime null, "USER_IN" int null,
            "DATA_OUT" datetime null, "USER_ALT" int null, "RG_MOTO" varchar(50) null, "NOME_MOTORISTA" varchar(50) null,
            "VEICULO" varchar(50) null, "PLACA_VEICULO" varchar(50) null, "FORNECEDOR" varchar(50) null, "RESPONSAVEL" varchar(50) null,
            "NR_NF" numeric(10,0) null, "CHAVE_NFE" varchar(150) null, "MATERIAL_DEVOLVIDO" nchar(10) null, "STATUS" int null,
            "CNPJ" nvarchar(50) null, "CD_FORNECEDOR" int null',
    ];

    /** Índices para as telas e os relatórios (consultas por período e "quem está na empresa"); não mudam os dados. */
    private const INDICES = [
        'PORT001' => [['RG'], ['NOME']],
        'PORT003' => [['STATUS'], ['DT_IN']],
        'PORT005' => [['STATUS'], ['DT_OUT']],
        'PORT006' => [['STATUS'], ['DT_IN']],
        'PORT007' => [['STATUS'], ['DATA_IN']],
    ];

    public function up(): void
    {
        if (DB::getDriverName() === 'sqlsrv') {
            foreach (self::TABELAS as $tabela => $colunas) {
                DB::statement('create table "'.$tabela.'" ('.preg_replace('/\s+/', ' ', $colunas).')');
            }
            // Mesma regra do banco antigo: o gestor não entra duas vezes no mesmo instante.
            DB::statement('create unique index "GESTOR_ENTRADA_DUP" on "PORT006" ("ID_FUNC", "DT_IN")');
            foreach (self::INDICES as $tabela => $indices) {
                foreach ($indices as $colunas) {
                    DB::statement('create index "'.strtolower($tabela.'_'.implode('_', $colunas)).'_index" on "'.$tabela.'" ("'.implode('", "', $colunas).'")');
                }
            }
        } else {
            $this->criarNoSqlite();
        }

        // De-Para das pessoas: código da Intranet (CD_FUNC) → usuário do portal. Carregado da planilha entregue ao
        // usuário e completado à mão na tela da importação (nunca a GER001).
        Schema::create('portaria_de_para_usuarios', function (Blueprint $t) {
            $t->id();
            $t->integer('cd_func')->unique();
            $t->foreignId('usuario_id')->constrained('usuarios');
            $t->string('origem', 20)->default('manual'); // planilha | manual
            $t->dateTime('criado_em')->nullable();
            $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
            $t->dateTime('atualizado_em')->nullable();
            $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
        });

        // Execuções da importação (botão da tela, em etapas): andamento por tabela e avisos.
        Schema::create('portaria_importacoes', function (Blueprint $t) {
            $t->id();
            $t->string('situacao', 20)->default('executando'); // executando | sucesso | erro | interrompida
            $t->string('tabela_atual', 10)->nullable();
            $t->text('progresso')->nullable(); // JSON: por tabela (último ID, lidos, novos, já existentes, sem De-Para...)
            $t->text('mensagem')->nullable();
            $t->foreignId('usuario_id')->nullable()->constrained('usuarios');
            $t->dateTime('iniciado_em');
            $t->dateTime('sinal_em')->nullable(); // última etapa (etapa sem sinal há muito tempo = interrompida)
            $t->dateTime('concluido_em')->nullable();
            $t->index(['situacao', 'iniciado_em']);
        });
    }

    /** Equivalente em SQLite (testes): os mesmos campos e chaves. */
    private function criarNoSqlite(): void
    {
        Schema::create('PORT001', function (Blueprint $t) {
            $t->increments('ID');
            $t->string('RG', 50)->nullable();
            $t->string('NOME', 50)->nullable();
            $t->integer('ID_EMPRESA')->nullable();
            $t->longText('FOTO')->nullable();
            $t->string('TELEFONE', 50)->nullable();
            $t->string('EMAIL', 50)->nullable();
            $t->integer('RESP')->nullable();
            $t->dateTime('DT_ULT_ATUIALIZAO')->nullable();
        });
        Schema::create('PORT002', function (Blueprint $t) {
            $t->integer('ID');
            $t->string('NOME', 50)->primary();
            $t->integer('RESP')->nullable();
            $t->dateTime('DT_ULT_ALT')->nullable();
        });
        Schema::create('PORT003', function (Blueprint $t) {
            $t->increments('ID');
            foreach (['ID_VISITANTE', 'ID_EMPRESA', 'ID_RESPONSAVEL'] as $c) {
                $t->integer($c)->nullable();
            }
            $t->dateTime('DT_IN')->nullable();
            $t->dateTime('DT_OUT')->nullable();
            $t->integer('STATUS')->nullable();
            $t->integer('RESPONSAVEL')->nullable();
            $t->dateTime('DT_ULT_ALTERACAO')->nullable();
            $t->string('MOTIVO', 50)->nullable();
        });
        Schema::create('PORT004', function (Blueprint $t) {
            $t->increments('ID');
            $t->string('NOME', 50);
            $t->string('PLACA', 50)->nullable();
            $t->integer('STATUS');
            $t->integer('RESPONSAVEL')->nullable();
            $t->dateTime('DT_ULT_ALT')->nullable();
            $t->longText('FOTO')->nullable();
        });
        Schema::create('PORT005', function (Blueprint $t) {
            $t->increments('ID');
            $t->integer('ID_VEICULO');
            $t->integer('ID_FUNCIONARIO');
            $t->dateTime('DT_OUT')->nullable();
            $t->dateTime('DT_IN')->nullable();
            $t->integer('STATUS')->nullable();
            $t->integer('RESPONSAVEL')->nullable();
            $t->dateTime('DT_ULT_ALTERACAO')->nullable();
        });
        Schema::create('PORT006', function (Blueprint $t) {
            $t->increments('ID');
            $t->integer('ID_FUNC');
            $t->string('VEICULO_IN', 50)->nullable();
            $t->string('PLACA_IN', 50)->nullable();
            $t->dateTime('DT_IN')->nullable();
            $t->string('VEICULO_OUT', 50)->nullable();
            $t->string('PLACA_OUT', 50)->nullable();
            $t->dateTime('DT_OUT')->nullable();
            $t->integer('RESPONSAVEL')->nullable();
            $t->dateTime('DT_ULT_ALT')->nullable();
            $t->integer('STATUS')->nullable();
            $t->unique(['ID_FUNC', 'DT_IN'], 'GESTOR_ENTRADA_DUP');
        });
        Schema::create('PORT007', function (Blueprint $t) {
            $t->increments('ID');
            $t->dateTime('DATA_IN')->nullable();
            $t->integer('USER_IN')->nullable();
            $t->dateTime('DATA_OUT')->nullable();
            $t->integer('USER_ALT')->nullable();
            foreach (['RG_MOTO', 'NOME_MOTORISTA', 'VEICULO', 'PLACA_VEICULO', 'FORNECEDOR', 'RESPONSAVEL'] as $c) {
                $t->string($c, 50)->nullable();
            }
            $t->decimal('NR_NF', 10, 0)->nullable();
            $t->string('CHAVE_NFE', 150)->nullable();
            $t->char('MATERIAL_DEVOLVIDO', 10)->nullable();
            $t->integer('STATUS')->nullable();
            $t->string('CNPJ', 50)->nullable();
            $t->integer('CD_FORNECEDOR')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portaria_importacoes');
        Schema::dropIfExists('portaria_de_para_usuarios');
        foreach (array_keys(self::TABELAS) as $tabela) {
            Schema::dropIfExists($tabela);
        }
    }
};
