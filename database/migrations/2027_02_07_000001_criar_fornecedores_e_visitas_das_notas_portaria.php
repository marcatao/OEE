<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Portaria › Notas fiscais (pedido do usuário em 11/12/2026, entrada da NF como no sistema antigo):
 * - `portaria_fornecedores`: fornecedor pelo CNPJ da chave da NF-e (só a Portaria; sem vínculo com a SA2). Ao ler a
 *   chave, o CNPJ cadastrado traz o nome; CNPJ novo exige o cadastro (nome). Vai para PORT007.FORNECEDOR.
 * - `portaria_nota_visitas`: o motorista que entra com notas também vira uma VISITA (PORT003, motivo "Entrega"); a
 *   saída é dada como a de qualquer visita e fecha as notas ligadas (e vice-versa).
 * Tabelas NOVAS; as PORT não mudam.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portaria_fornecedores', function (Blueprint $t) {
            $t->id();
            $t->string('cnpj', 14);                 // só os dígitos (da chave da NF-e)
            $t->string('nome', 50);                 // maiúsculas (vai para PORT007.FORNECEDOR)
            $t->string('origem', 20)->default('portal'); // portal | historico (nome lido das notas antigas)
            $t->dateTime('criado_em')->nullable();
            $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
            $t->dateTime('atualizado_em')->nullable();
            $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
            $t->unique('cnpj');
        });

        Schema::create('portaria_nota_visitas', function (Blueprint $t) {
            $t->id();
            $t->integer('nota_id');                 // PORT007.ID
            $t->integer('visita_id');               // PORT003.ID
            $t->dateTime('criado_em')->nullable();
            $t->unique('nota_id');
            $t->index('visita_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portaria_nota_visitas');
        Schema::dropIfExists('portaria_fornecedores');
    }
};
