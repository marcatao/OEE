<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Portaria: cadastro de MOTORISTAS (pedido do usuário em 30/11/2026, tela de Notas fiscais): o motorista é cadastrado
 * uma vez (RG + nome) e pode ter UM OU MAIS veículos (descrição + placa). Na entrada da nota fiscal, escolher o
 * motorista e o veículo preenche os campos de texto da PORT007 (RG_MOTO, NOME_MOTORISTA, VEICULO, PLACA_VEICULO),
 * que continuam iguais ao sistema antigo. Tabelas NOVAS; as PORT não mudam. Tamanhos iguais aos da PORT007 (50).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portaria_motoristas', function (Blueprint $t) {
            $t->id();
            $t->string('rg', 50);                   // como foi digitado (vai para PORT007.RG_MOTO)
            $t->string('rg_normalizado', 50);       // só letras e números, maiúsculas (não repete)
            $t->string('nome', 50);
            $t->string('telefone', 50)->nullable();
            $t->boolean('ativo')->default(true);    // desativado, nunca excluído
            $t->string('origem', 20)->default('portal'); // portal | historico (montado das notas da Intranet)
            $t->dateTime('criado_em')->nullable();
            $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
            $t->dateTime('atualizado_em')->nullable();
            $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
            $t->unique('rg_normalizado');
            $t->index('nome');
        });

        Schema::create('portaria_motorista_veiculos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('motorista_id')->constrained('portaria_motoristas');
            $t->string('veiculo', 50);              // ex.: CARRETA, STRADA (vai para PORT007.VEICULO)
            $t->string('placa', 50);                // como foi digitada; carreta pode ter duas: "EFW3692/DPC9444"
            $t->string('placa_normalizada', 50);    // só letras e números, maiúsculas
            $t->boolean('ativo')->default(true);
            $t->dateTime('criado_em')->nullable();
            $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
            $t->dateTime('atualizado_em')->nullable();
            $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
            $t->unique(['motorista_id', 'placa_normalizada']);
            $t->index('placa_normalizada');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portaria_motorista_veiculos');
        Schema::dropIfExists('portaria_motoristas');
    }
};
