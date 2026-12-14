<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Biblioteca (pedido do usuário em 14/12/2026): o acervo da "Biblioteca Claudio Barberini" da Intranet antiga
 * (INTRANET.dbo.INF_BIBLI_*) em tabelas NOVAS do portal. Só ACRESCENTA tabelas:
 * - cadastros de apoio (INF_BIBLI_AUTOR, _EDITORA, _CATEGORIA, _CAMINHO = localização, _DOADOR): `biblioteca_autores`,
 *   `biblioteca_editoras`, `biblioteca_categorias`, `biblioteca_localizacoes`, `biblioteca_doadores` (desativados,
 *   nunca excluídos; `intranet_id` = código antigo);
 * - `biblioteca_livros` (INF_BIBLI_LIVRO): `codigo` = CD_LIVRO (número do livro na etiqueta, único), capa no disco
 *   privado, `situacao_intranet` = DN_STATUS antigo, `id_post` = postagem "Livro novo" no Integra;
 * - `biblioteca_emprestimos` (INF_BIBLI_MOVIMENTO): retirada, devolução prevista, prorrogações, devolução, atraso,
 *   dias abonados e multa; pessoa = `usuarios.id` pelo De-Para da Intranet (`portaria_de_para_usuarios`);
 * - `biblioteca_reservas`: a "Reserva" da Intranet 5 (antes era só um e-mail para o RH) vira fila de espera.
 * Sem unidade: a biblioteca é da empresa toda (como o Cardápio).
 */
return new class extends Migration
{
    private const APOIO = ['biblioteca_autores', 'biblioteca_editoras', 'biblioteca_categorias', 'biblioteca_localizacoes', 'biblioteca_doadores'];

    public function up(): void
    {
        foreach (self::APOIO as $tabela) {
            if (! Schema::hasTable($tabela)) {
                Schema::create($tabela, function (Blueprint $t) {
                    $t->id();
                    $t->string('nome', 200);
                    $t->boolean('ativo')->default(true);
                    $t->unsignedInteger('intranet_id')->nullable()->index();
                    $this->auditoria($t);
                    $t->index('nome');
                });
            }
        }

        if (! Schema::hasTable('biblioteca_livros')) {
            Schema::create('biblioteca_livros', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('codigo')->unique();          // CD_LIVRO (etiqueta do livro)
                $t->string('titulo', 300);
                $t->string('subtitulo', 300)->nullable();
                $t->foreignId('autor_id')->nullable()->constrained('biblioteca_autores');
                $t->foreignId('editora_id')->nullable()->constrained('biblioteca_editoras');
                $t->foreignId('categoria_id')->nullable()->constrained('biblioteca_categorias');
                $t->foreignId('localizacao_id')->nullable()->constrained('biblioteca_localizacoes');
                $t->foreignId('doador_id')->nullable()->constrained('biblioteca_doadores');
                $t->string('isbn', 20)->nullable()->index();
                $t->unsignedSmallInteger('ano')->nullable();
                $t->unsignedSmallInteger('paginas')->nullable();
                $t->text('sinopse')->nullable();                   // DN_BRIEFING
                $t->string('capa', 300)->nullable();               // caminho no disco privado
                $t->string('capa_origem', 20)->nullable();         // intranet | upload | web
                $t->dateTime('capa_buscada_em')->nullable();       // última busca automática na web
                $t->boolean('ativo')->default(true);               // false = fora do acervo (indisponível)
                $t->string('motivo_indisponivel', 200)->nullable();
                $t->string('situacao_intranet', 50)->nullable();   // DN_STATUS da Intranet, como veio
                $t->string('origem', 20)->default('portal');       // intranet | portal
                $t->unsignedBigInteger('id_post')->nullable();     // REP001.ID_POST da postagem "Livro novo"
                $t->dateTime('cadastrado_em')->nullable();         // DT_IMPL da Intranet ou o cadastro no portal
                $this->auditoria($t);
                $t->index('titulo');
            });
        }

        if (! Schema::hasTable('biblioteca_emprestimos')) {
            Schema::create('biblioteca_emprestimos', function (Blueprint $t) {
                $t->id();
                $t->foreignId('livro_id')->constrained('biblioteca_livros');
                $t->foreignId('usuario_id')->nullable()->constrained('usuarios'); // vazio = CD_FUNC sem De-Para
                $t->unsignedInteger('intranet_cd_func')->nullable();
                $t->unsignedInteger('intranet_id')->nullable()->index();          // CD_MOVIMENTO
                $t->dateTime('saida_em');
                $t->date('devolucao_prevista');
                $t->unsignedTinyInteger('prorrogacoes')->default(0);
                $t->dateTime('devolvido_em')->nullable();
                $t->unsignedInteger('dias_atraso')->default(0);
                $t->unsignedInteger('dias_abonados')->default(0);
                $t->decimal('multa', 8, 2)->default(0);
                $t->string('observacao', 500)->nullable();
                $t->string('observacao_devolucao', 500)->nullable();
                $t->string('bibliotecaria', 120)->nullable();                      // nome gravado pela Intranet
                $t->foreignId('emprestado_por_id')->nullable()->constrained('usuarios');
                $t->foreignId('devolvido_por_id')->nullable()->constrained('usuarios');
                $this->auditoria($t);
                $t->index(['livro_id', 'devolvido_em']);
                $t->index(['usuario_id', 'devolvido_em']);
            });
        }

        if (! Schema::hasTable('biblioteca_reservas')) {
            Schema::create('biblioteca_reservas', function (Blueprint $t) {
                $t->id();
                $t->foreignId('livro_id')->constrained('biblioteca_livros');
                $t->foreignId('usuario_id')->constrained('usuarios');
                $t->string('situacao', 20)->default('aguardando'); // aguardando | atendida | cancelada
                $t->string('observacao', 300)->nullable();
                $t->dateTime('atendida_em')->nullable();
                $t->foreignId('emprestimo_id')->nullable()->constrained('biblioteca_emprestimos');
                $t->dateTime('cancelada_em')->nullable();
                $t->foreignId('cancelada_por_id')->nullable()->constrained('usuarios');
                $this->auditoria($t);
                $t->index(['livro_id', 'situacao']);
                $t->index(['usuario_id', 'situacao']);
            });
        }
    }

    public function down(): void
    {
        foreach (['biblioteca_reservas', 'biblioteca_emprestimos', 'biblioteca_livros', ...array_reverse(self::APOIO)] as $tabela) {
            Schema::dropIfExists($tabela);
        }
    }

    private function auditoria(Blueprint $t): void
    {
        $t->dateTime('criado_em')->nullable();
        $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
        $t->dateTime('atualizado_em')->nullable();
        $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
    }
};
