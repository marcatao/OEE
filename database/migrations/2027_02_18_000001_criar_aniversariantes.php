<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recursos humanos › Aniversariantes (pedido do usuário em 16/12/2026). Só ACRESCENTA tabelas novas:
 * - `rh_aniversariantes_listas`: cada planilha enviada pela Gestão de RH para um mês (a mais recente do mês vale;
 *   nada é apagado);
 * - `rh_aniversariantes`: as pessoas de cada lista (dia, nome, setor, registro) e o vínculo com o usuário do portal
 *   (automático pelo registro/nome ou escolhido à mão);
 * - `rh_aniversarios_postagens`: a postagem automática do Integra de cada dia (um dia = uma postagem, nunca duas).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rh_aniversariantes_listas')) {
            Schema::create('rh_aniversariantes_listas', function (Blueprint $t) {
                $t->id();
                $t->unsignedSmallInteger('ano');
                $t->unsignedTinyInteger('mes');
                $t->string('arquivo_nome', 200)->nullable();
                $t->unsignedInteger('total')->default(0);
                $t->dateTime('criado_em')->nullable();
                $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('atualizado_em')->nullable();
                $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
                $t->index(['ano', 'mes']);
            });
        }

        if (! Schema::hasTable('rh_aniversariantes')) {
            Schema::create('rh_aniversariantes', function (Blueprint $t) {
                $t->id();
                $t->foreignId('lista_id')->constrained('rh_aniversariantes_listas');
                $t->unsignedTinyInteger('dia');
                $t->string('nome', 150);
                $t->string('setor', 100)->nullable();
                $t->string('registro', 30)->nullable(); // REG da planilha (matrícula)
                $t->foreignId('usuario_id')->nullable()->constrained('usuarios');
                $t->string('vinculo', 10)->nullable(); // auto | manual (null = sem vínculo)
                $t->dateTime('criado_em')->nullable();
                $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('atualizado_em')->nullable();
                $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
                $t->index(['lista_id', 'dia']);
            });
        }

        if (! Schema::hasTable('rh_aniversarios_postagens')) {
            Schema::create('rh_aniversarios_postagens', function (Blueprint $t) {
                $t->id();
                $t->string('dia', 10)->unique(); // AAAA-MM-DD (dia local)
                $t->unsignedBigInteger('id_post')->nullable()->index(); // REP001.ID_POST
                $t->unsignedInteger('total')->default(0);
                $t->dateTime('criado_em')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rh_aniversarios_postagens');
        Schema::dropIfExists('rh_aniversariantes');
        Schema::dropIfExists('rh_aniversariantes_listas');
    }
};
