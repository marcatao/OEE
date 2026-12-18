<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Segurança › Auditoria de acessos (17/12/2026, boas práticas de auditoria). Só ACRESCENTA tabelas novas:
 * - `acessos_revisoes`: REVISÃO PERIÓDICA dos acessos de cada usuário (quem revisou, quando, resultado "adequado" ou
 *   "ajustar", observação e a IMPRESSÃO das concessões na hora — perfis próprios, grupos ativos e liberações diretas —
 *   para saber se o acesso mudou depois). Nunca apagada nem alterada: cada revisão é uma linha nova.
 * - `acessos_auditoria_eventos`: o que foi feito na própria auditoria e não é uma página aberta (exportação do CSV),
 *   com quem, quando, IP e os filtros usados. Sem retenção (não entra no `acessos:limpar-paginas`).
 * Nenhum registro existente é alterado.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('acessos_revisoes')) {
            Schema::create('acessos_revisoes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('usuario_id')->constrained('usuarios');
                $table->dateTime('revisado_em');
                $table->foreignId('revisado_por_id')->constrained('usuarios');
                $table->string('resultado', 20); // adequado | ajustar
                $table->string('observacao', 500)->nullable();
                $table->string('impressao', 64);  // SHA-256 das concessões na hora da revisão
                $table->text('concessoes')->nullable(); // JSON: perfis, grupos e liberações diretas revisados
                $table->index(['usuario_id', 'revisado_em']);
            });
        }

        if (! Schema::hasTable('acessos_auditoria_eventos')) {
            Schema::create('acessos_auditoria_eventos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('usuario_id')->constrained('usuarios');
                $table->dateTime('data_hora');
                $table->string('acao', 30);               // exportar_csv
                $table->string('detalhe', 500)->nullable(); // filtros usados, quantidade de linhas
                $table->string('ip', 45)->nullable();
                $table->index('data_hora');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('acessos_auditoria_eventos');
        Schema::dropIfExists('acessos_revisoes');
    }
};
