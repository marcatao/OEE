<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Integra › Cegonha (pedido do usuário em 21/12/2026: o antigo post "Cegonha" da Intranet, com a foto do bebê de um
 * colaborador). Só ACRESCENTA a tabela `integra_cegonhas`: uma linha por postagem do tipo Cegonha (REP001.ID_POST) com
 * os dados do bebê e o colaborador ligado ao login (ele recebe no sino as curtidas e os comentários da postagem).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('integra_cegonhas')) {
            return;
        }
        Schema::create('integra_cegonhas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('id_post')->unique(); // REP001.ID_POST
            $t->string('nome_bebe', 80)->nullable();
            $t->date('nascimento')->nullable();
            $t->string('sexo', 10)->default('menino'); // menino | menina (artigo e cores do cartão)
            $t->foreignId('usuario_id')->nullable()->constrained('usuarios'); // colaborador (pai/mãe)
            $t->string('parentesco', 20)->default('pai'); // pai | mae
            $t->string('setor', 100)->nullable();
            $t->dateTime('criado_em')->nullable();
            $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
            $t->dateTime('atualizado_em')->nullable();
            $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
            $t->index('usuario_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integra_cegonhas');
    }
};
