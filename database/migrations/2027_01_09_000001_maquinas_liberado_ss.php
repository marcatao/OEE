<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Liberado para SS" nas máquinas (pedido do usuário em 30/11/2026): campo do PORTAL nas máquinas que vêm do Protheus.
 * Com SIM, a máquina aparece para abrir chamado (SS) mesmo INATIVA. Só ACRESCENTA a coluna; o padrão SIM (decidido
 * pelo usuário: "por padrão todas sobem como sim") vale para as existentes e para as que a sincronização trouxer.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('maquinas', 'liberado_ss')) {
            Schema::table('maquinas', fn (Blueprint $t) => $t->boolean('liberado_ss')->default(true));
        }
    }

    public function down(): void
    {
        Schema::table('maquinas', fn (Blueprint $t) => $t->dropColumn('liberado_ss'));
    }
};
