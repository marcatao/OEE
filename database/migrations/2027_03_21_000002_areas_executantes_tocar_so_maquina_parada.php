<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Áreas executantes (pedido do usuário em 21/12/2026, prévia aprovada): check "Tocar no celular dos gestores somente
 * máquina parada" por área. Marcado (padrão) = o toque do escalonamento no aplicativo do Gestor de Manutenção e do
 * Diretor Industrial só vale para SS/OS com "Máquina parada"; desmarcado = todas. Só ACRESCENTA a coluna (nasce
 * marcada, como o usuário pediu); nenhum registro muda de significado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('os_areas_executantes', function (Blueprint $t) {
            $t->boolean('tocar_so_maquina_parada')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('os_areas_executantes', function (Blueprint $t) {
            $t->dropColumn('tocar_so_maquina_parada');
        });
    }
};
