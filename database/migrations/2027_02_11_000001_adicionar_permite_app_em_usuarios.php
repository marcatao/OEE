<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Permite mobile" no cadastro do usuário (Segurança › Usuários, pedido do usuário em 12/12/2026): só quem tem a
 * marca entra e usa o aplicativo Android. Só ACRESCENTA a coluna (nasce desmarcada; nenhum registro muda).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('usuarios', 'permite_app')) {
            Schema::table('usuarios', function (Blueprint $t) {
                $t->boolean('permite_app')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('usuarios', 'permite_app')) {
            Schema::table('usuarios', function (Blueprint $t) {
                $t->dropColumn('permite_app');
            });
        }
    }
};
