<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Site público › Contato (documento "Projeto site novo – reestruturação TI Alumbra", dez/2026): cada mensagem do
 * formulário de contato fica gravada aqui (base de leads), com o perfil de quem escreveu (consumidor, lojista,
 * representante, arquiteto, instalador, construtora), para nenhuma oportunidade se perder numa caixa de e-mail.
 * Tabela NOVA; nada é apagado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_contatos', function (Blueprint $t) {
            $t->id();
            $t->string('perfil', 30);
            $t->string('nome', 120);
            $t->string('email', 150);
            $t->string('telefone', 30)->nullable();
            $t->string('cidade', 120);
            $t->string('assunto', 120)->nullable();
            $t->string('mensagem', 4000);
            $t->string('pagina', 255)->nullable(); // de onde a pessoa enviou (caminho do site)
            $t->string('ip', 45)->nullable();
            $t->string('navegador', 255)->nullable();
            $t->dateTime('criado_em')->index();
            $t->index('perfil');
            $t->index('email');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_contatos');
    }
};
