<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Consumo manual (pedido do usuário em 08/12/2026): aprovação no portal do envio ao Protheus. Só ACRESCENTA colunas.
 * - status_protheus: pendente (padrão) | aprovado (aprovado no portal, ainda não enviado) | enviado (o envio, que vem
 *   depois). Aprovado ou enviado não se edita nem se exclui (desfazer a aprovação volta para pendente).
 * - aprovado_em/aprovado_por_id: quem aprovou; enviado_protheus_em: para o envio futuro.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consumos_materiais', function (Blueprint $t) {
            if (! Schema::hasColumn('consumos_materiais', 'status_protheus')) {
                $t->string('status_protheus', 12)->default('pendente');
            }
            if (! Schema::hasColumn('consumos_materiais', 'aprovado_em')) {
                $t->dateTime('aprovado_em')->nullable();
                $t->foreignId('aprovado_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('enviado_protheus_em')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('consumos_materiais', function (Blueprint $t) {
            $t->dropConstrainedForeignId('aprovado_por_id');
            $t->dropColumn(['status_protheus', 'aprovado_em', 'enviado_protheus_em']);
        });
    }
};
