<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fotos e vídeos anexados na ABERTURA da SS (pedido do usuário em 03/12/2026; app e portal). Ficam no disco privado
 * "local" (ss-anexos/{ss}); na aprovação viram uma interação da OS com os mesmos arquivos. Só ACRESCENTA a tabela.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ss_anexos')) {
            Schema::create('ss_anexos', function (Blueprint $t) {
                $t->id();
                $t->foreignId('solicitacao_id')->constrained('solicitacoes_servico');
                $t->foreignId('usuario_id')->nullable()->constrained('usuarios'); // quem enviou (o logado, no portal ou no app)
                $t->string('nome', 200);
                $t->string('caminho', 300);
                $t->string('mime', 120)->nullable();
                $t->unsignedBigInteger('tamanho')->default(0);
                $t->dateTime('criado_em')->nullable();
                $t->index('solicitacao_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ss_anexos');
    }
};
