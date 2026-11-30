<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Grupos do Entra ID no portal (pedido do usuário em 30/11/2026): só GRUPOS DE SEGURANÇA; os MEMBROS são mantidos no
 * Entra (inclusão e exclusão só lá; o portal copia na importação). No portal o administrador define, por grupo, as
 * páginas (como já era) e agora também os PERFIS que o grupo dá (ex.: gp_portaria → perfil Portaria). Só acrescenta
 * colunas vazias; nenhum grupo existente muda.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('grupos', function (Blueprint $t) {
            $t->string('entra_id', 36)->nullable();               // id do grupo no Entra ID (vazio = grupo criado no portal)
            $t->dateTime('entra_sincronizado_em')->nullable();    // última leitura dos membros no Entra
            $t->text('perfis')->nullable();                       // JSON: perfis que o grupo dá aos membros
            $t->index('entra_id');
        });
    }

    public function down(): void
    {
        Schema::table('grupos', function (Blueprint $t) {
            $t->dropIndex(['entra_id']);
            $t->dropColumn(['entra_id', 'entra_sincronizado_em', 'perfis']);
        });
    }
};
