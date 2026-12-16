<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Foto sincronizada nos dois sentidos com o Microsoft Entra ID (pedido do usuário em 16/12/2026): guarda a "versão"
 * (@odata.mediaEtag) da foto do Entra ID que o portal viu por último. Quando ela muda, o portal baixa a foto nova
 * (`usuarios:sincronizar-fotos`). Coluna NOVA, vazia: só acrescenta.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('usuarios', 'foto_entra_etag')) {
            Schema::table('usuarios', function (Blueprint $t) {
                $t->string('foto_entra_etag', 200)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('usuarios', 'foto_entra_etag')) {
            Schema::table('usuarios', function (Blueprint $t) {
                $t->dropColumn('foto_entra_etag');
            });
        }
    }
};
