<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Biblioteca (pedido do usuário em 15/12/2026): aviso SEMANAL dos livros com devolução atrasada para todos do perfil
 * Gestão de RH, que a própria gestão liga ou desliga. Uma linha só (criada na 1ª leitura, ligada). Só ACRESCENTA.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('biblioteca_configuracao')) {
            Schema::create('biblioteca_configuracao', function (Blueprint $t) {
                $t->id();
                $t->boolean('aviso_atrasos_ativo')->default(true);
                $t->dateTime('aviso_atrasos_enviado_em')->nullable();   // último envio (para não mandar duas vezes na semana)
                $t->string('aviso_atrasos_resultado', 500)->nullable(); // resumo do último envio
                $t->dateTime('criado_em')->nullable();
                $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('atualizado_em')->nullable();
                $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('biblioteca_configuracao');
    }
};
