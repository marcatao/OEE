<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Portaria › Gestores (pedido do usuário em 30/11/2026): veículos de cada gestor cadastrados uma vez (descrição + placa
 * conferida), para o porteiro ESCOLHER na entrada e na saída em vez de digitar. Tabela NOVA; a PORT006 não muda (o
 * escolhido vai para VEICULO_IN/PLACA_IN ou VEICULO_OUT/PLACA_OUT, como no sistema antigo).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portaria_gestor_veiculos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('usuario_id')->constrained('usuarios'); // o gestor
            $t->string('veiculo', 50);
            $t->string('placa', 50);
            $t->string('placa_normalizada', 50);
            $t->boolean('ativo')->default(true);
            $t->string('origem', 20)->default('portal'); // portal | historico (usado antes na Intranet)
            $t->dateTime('criado_em')->nullable();
            $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
            $t->dateTime('atualizado_em')->nullable();
            $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
            $t->unique(['usuario_id', 'placa_normalizada']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portaria_gestor_veiculos');
    }
};
