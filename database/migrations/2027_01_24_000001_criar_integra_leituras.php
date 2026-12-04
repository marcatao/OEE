<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Integra (fase 3, mural): até quando cada pessoa já leu os comentários de cada postagem que ela acompanha (é autora,
 * comentou ou curtiu). O sino avisa os comentários novos de outras pessoas depois disso, como a Intranet fazia
 * ("comentou a publicação que você está seguindo"). Tabela NOVA; nada é alterado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integra_leituras', function (Blueprint $t) {
            $t->id();
            $t->foreignId('usuario_id')->constrained('usuarios');
            $t->integer('id_post');
            $t->dateTime('comentarios_lidos_em');
            $t->unique(['usuario_id', 'id_post']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integra_leituras');
    }
};
