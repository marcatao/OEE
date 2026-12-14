<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Webmaster › Contato (14/12/2026): o atendimento das mensagens do site na base de leads `site_contatos` (criada em
 * 2027_02_14_000002). Só ACRESCENTA colunas, nada muda nos registros que já existem (ficam como "Novo", sem assunto
 * cadastrado e fora dos avisos por e-mail): assunto do portal, situação, responsável, quando foi aberta, aviso por e-mail
 * e quem alterou.
 */
return new class extends Migration
{
    private const COLUNAS = ['assunto_id', 'situacao', 'responsavel_id', 'lido_em', 'aviso_enviado_em', 'aviso_tentativas',
        'aviso_erro', 'atualizado_em', 'atualizado_por_id'];

    public function up(): void
    {
        if (Schema::hasColumn('site_contatos', 'situacao')) {
            return;
        }
        Schema::table('site_contatos', function (Blueprint $t) {
            $t->foreignId('assunto_id')->nullable()->constrained('site_assuntos_contato');
            $t->string('situacao', 20)->default('novo');    // novo | em_atendimento | respondido | arquivado
            $t->foreignId('responsavel_id')->nullable()->constrained('usuarios');
            $t->dateTime('lido_em')->nullable();
            $t->dateTime('aviso_enviado_em')->nullable();
            $t->integer('aviso_tentativas')->default(0);
            $t->string('aviso_erro', 500)->nullable();
            $t->dateTime('atualizado_em')->nullable();
            $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
        });
        Schema::table('site_contatos', function (Blueprint $t) {
            $t->index(['situacao', 'criado_em']);
            $t->index('assunto_id');
            $t->index(['aviso_enviado_em', 'aviso_tentativas']);
        });
    }

    public function down(): void
    {
        Schema::table('site_contatos', function (Blueprint $t) {
            $t->dropIndex(['situacao', 'criado_em']);
            $t->dropIndex(['assunto_id']);
            $t->dropIndex(['aviso_enviado_em', 'aviso_tentativas']);
            $t->dropForeign(['assunto_id']);
            $t->dropForeign(['responsavel_id']);
            $t->dropForeign(['atualizado_por_id']);
            $t->dropColumn(self::COLUNAS);
        });
    }
};
