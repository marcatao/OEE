<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Portaria › Notas fiscais (pedido do usuário em 14/12/2026): "Nota fiscal em mãos" — a NF entra sem veículo (a pessoa
 * trouxe a nota em mãos). Na PORT007 o VEICULO fica "NF EM MÃOS" e a placa vazia (como o sistema antigo lê); esta tabela
 * NOVA marca as notas registradas assim, com quem registrou. A PORT007 não muda.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portaria_notas_em_maos', function (Blueprint $t) {
            $t->integer('nota_id')->primary(); // PORT007.ID
            $t->dateTime('criado_em');
            $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portaria_notas_em_maos');
    }
};
