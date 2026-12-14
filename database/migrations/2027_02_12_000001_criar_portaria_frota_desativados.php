<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Portaria › Frotas (pedido do usuário em 14/12/2026): veículo da frota DESATIVADO sai dos quadros e não sai mais em
 * serviço; o histórico (PORT005) e os relatórios continuam com ele. A PORT004 do sistema antigo não tem situação de
 * cadastro (STATUS = na empresa/em serviço), então a desativação fica nesta tabela NOVA; reativar apaga a linha (o
 * registro de quem fez cada operação fica em portaria_eventos).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portaria_frota_desativados', function (Blueprint $t) {
            $t->integer('veiculo_id')->primary(); // PORT004.ID
            $t->dateTime('desativado_em');
            $t->foreignId('desativado_por_id')->nullable()->constrained('usuarios');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portaria_frota_desativados');
    }
};
