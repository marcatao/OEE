<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cadastro de operadores (Produção › Operadores, pedido do usuário em 12/12/2026). Só ACRESCENTA:
 * - `operadores`: o operador é um USUÁRIO do portal (como o mantenedor), com unidade, matrícula, centro de custo,
 *   calendário e até 3 turnos por dia (mesmas colunas do os_mantenedores). Só os operadores ativos daqui aparecem
 *   como operador responsável no apontamento de produção; a responsabilidade termina no fim do turno DELE.
 * - Tipo de dia "hora_extra" no calendário (Hora extra, o dia todo): dia trabalhado e, no aplicativo, operadores e
 *   mantenedores entram a qualquer hora desse dia. No SQL Server a regra CHECK do tipo é refeita com o tipo novo
 *   (nenhum registro muda).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('operadores')) {
            Schema::create('operadores', function (Blueprint $t) {
                $t->id();
                $t->string('unidade', 20)->default('manutencao');
                $t->foreignId('usuario_id')->constrained('usuarios');
                $t->string('nome', 120);                       // cópia do nome do login (relatórios)
                $t->string('matricula', 20)->nullable();
                $t->string('centro_custo', 20)->nullable();
                $t->foreignId('calendario_id')->nullable()->constrained('calendarios');
                $t->string('jornada_inicio', 5)->nullable();   // horário do 1º dia (como os mantenedores)
                $t->string('jornada_fim', 5)->nullable();
                $t->smallInteger('intervalo_min')->default(60);
                $t->string('dias_semana', 7)->default('12345'); // ISO: 1 = segunda ... 7 = domingo
                $t->string('horarios_semana', 200)->nullable(); // envelope de cada dia (JornadaSemanal)
                $t->string('turnos_semana', 1000)->nullable();  // até 3 turnos por dia (JSON)
                $t->boolean('ativo')->default(true);
                $t->dateTime('criado_em')->nullable();
                $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('atualizado_em')->nullable();
                $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
                $t->unique('usuario_id');
                $t->index(['unidade', 'ativo']);
            });
        }

        if (DB::getDriverName() === 'sqlsrv') {
            DB::statement("IF OBJECT_ID('ck_calendario_dias_tipo', 'C') IS NOT NULL ALTER TABLE calendario_dias DROP CONSTRAINT ck_calendario_dias_tipo");
            DB::statement("ALTER TABLE calendario_dias ADD CONSTRAINT ck_calendario_dias_tipo CHECK (tipo IN ('feriado', 'ponte', 'folga', 'compensacao', 'util', 'hora_extra'))");
            DB::statement("IF OBJECT_ID('ck_operadores_unidade', 'C') IS NULL ALTER TABLE operadores ADD CONSTRAINT ck_operadores_unidade CHECK (unidade IN ('manutencao', 'tecnologia', 'ferramentaria', 'ambos'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('operadores');
    }
};
