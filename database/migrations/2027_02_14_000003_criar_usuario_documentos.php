<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * "Dados para documentos" do usuário (pedido do usuário em 14/12/2026, termo de comodato do Inventário de TI):
 * nacionalidade, RG, CPF e endereço, preenchidos em Segurança › Usuários (só o Administrador de Tecnologia; dado
 * PESSOAL). RG, CPF e endereço ficam CRIPTOGRAFADOS pela APP_KEY (por isso texto longo). Usados para completar o termo
 * na geração (o comodatário e o RG das testemunhas). Tabela NOVA; nada é apagado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usuario_documentos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('usuario_id')->unique()->constrained('usuarios');
            $t->string('nacionalidade', 40)->nullable();
            $t->text('rg')->nullable();
            $t->text('cpf')->nullable();
            $t->text('endereco')->nullable();
            $t->dateTime('criado_em')->nullable();
            $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
            $t->dateTime('atualizado_em')->nullable();
            $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usuario_documentos');
    }
};
