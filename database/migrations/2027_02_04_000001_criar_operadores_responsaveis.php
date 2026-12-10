<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Operador responsável pela produção (pedido do usuário em 10/12/2026; regra única App\Services\OperadorResponsavel).
 * Só ACRESCENTA:
 * - `operadores_responsaveis`: cada período em que um usuário foi o operador responsável de uma máquina com uma OP —
 *   do momento em que assumiu (automático, no 1º apontamento do turno) ou foi indicado (manual) até o fim do turno
 *   (`fim`) ou até ser trocado/deixado sem responsável (`encerrado_em`). É a linha do tempo dos operadores da OP;
 * - `apontamentos_estado.operador_responsavel_id`: o operador responsável gravado em cada apontamento real (além de
 *   quem criou/alterou). Os apontamentos existentes ficam sem operador (nada é preenchido para trás).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('operadores_responsaveis')) {
            Schema::create('operadores_responsaveis', function (Blueprint $t) {
                $t->id();
                $t->foreignId('maquina_id')->constrained('maquinas');
                $t->unsignedBigInteger('ordem_producao_id')->nullable(); // OP da máquina quando assumiu (sem FK: cópia do Protheus)
                $t->foreignId('usuario_id')->constrained('usuarios');
                $t->string('origem', 12); // automatico | manual
                $t->dateTime('inicio');
                $t->dateTime('fim'); // fim do turno: a partir daí a máquina volta a ficar sem responsável
                $t->dateTime('encerrado_em')->nullable(); // trocado, deixado sem responsável ou OP trocada antes do fim
                $t->foreignId('definido_por_id')->nullable()->constrained('usuarios');
                $t->foreignId('encerrado_por_id')->nullable()->constrained('usuarios');
                $t->unsignedBigInteger('apontamento_id')->nullable(); // apontamento que fez assumir (automático)
                $t->dateTime('criado_em')->nullable();
                $t->index(['maquina_id', 'inicio'], 'ix_operadores_resp_maquina');
                $t->index(['ordem_producao_id', 'inicio'], 'ix_operadores_resp_op');
                $t->index('usuario_id');
            });
        }

        if (! Schema::hasColumn('apontamentos_estado', 'operador_responsavel_id')) {
            Schema::table('apontamentos_estado', function (Blueprint $t) {
                $t->foreignId('operador_responsavel_id')->nullable()->constrained('usuarios');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('apontamentos_estado', 'operador_responsavel_id')) {
            Schema::table('apontamentos_estado', function (Blueprint $t) {
                $t->dropConstrainedForeignId('operador_responsavel_id');
            });
        }
        Schema::dropIfExists('operadores_responsaveis');
    }
};
