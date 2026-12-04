<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Componentes da OS (pedido do usuário em 04/12/2026). Só ACRESCENTA:
 * - `os_mantenedores.tipo_hora` (homem | maquina): coluna nova com o padrão "homem" — os cadastros atuais ficam como
 *   hora homem, como pedido;
 * - `os_componentes`: cadastro de componentes ("submáquina"), por unidade, desativado e nunca excluído;
 * - `os_ordem_componentes`: componentes incluídos numa OS (prioridade, prazo, % de andamento, situação; "excluir" só
 *   marca `excluido_em/por`);
 * - `os_apontamentos_horas.ordem_componente_id`: o apontamento de horas feito num componente (vazio = da OS, como hoje).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('os_mantenedores', 'tipo_hora')) {
            Schema::table('os_mantenedores', function (Blueprint $t) {
                $t->string('tipo_hora', 10)->default('homem');
            });
        }

        if (! Schema::hasTable('os_componentes')) {
            Schema::create('os_componentes', function (Blueprint $t) {
                $t->id();
                $t->string('unidade', 20)->default('manutencao')->index();
                $t->string('codigo', 30)->unique();
                $t->string('descricao', 150);
                $t->foreignId('maquina_id')->nullable()->constrained('maquinas'); // máquina de que faz parte (opcional)
                $t->string('observacao', 500)->nullable();
                $t->boolean('ativo')->default(true);
                $t->dateTime('criado_em')->nullable();
                $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('atualizado_em')->nullable();
                $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
                $t->index('maquina_id');
            });
        }

        if (! Schema::hasTable('os_ordem_componentes')) {
            Schema::create('os_ordem_componentes', function (Blueprint $t) {
                $t->id();
                $t->foreignId('ordem_servico_id')->constrained('ordens_servico');
                $t->foreignId('componente_id')->constrained('os_componentes');
                $t->string('prioridade', 10)->default('media');
                $t->date('prazo')->nullable();                    // data limite para concluir (dia local)
                $t->unsignedTinyInteger('percentual')->default(0); // andamento 0 a 100
                $t->string('situacao', 12)->default('andamento');  // andamento | concluido | cancelado
                $t->dateTime('concluido_em')->nullable();
                $t->string('cancelamento_motivo', 500)->nullable();
                $t->string('observacao', 500)->nullable();
                $t->dateTime('excluido_em')->nullable();
                $t->foreignId('excluido_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('criado_em')->nullable();
                $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('atualizado_em')->nullable();
                $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
                $t->index('ordem_servico_id');
                $t->index(['situacao', 'prazo']);
            });
        }

        if (! Schema::hasColumn('os_apontamentos_horas', 'ordem_componente_id')) {
            Schema::table('os_apontamentos_horas', function (Blueprint $t) {
                $t->foreignId('ordem_componente_id')->nullable()->constrained('os_ordem_componentes');
                $t->index('ordem_componente_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('os_apontamentos_horas', function (Blueprint $t) {
            $t->dropForeign(['ordem_componente_id']);
            $t->dropIndex(['ordem_componente_id']);
            $t->dropColumn('ordem_componente_id');
        });
        Schema::dropIfExists('os_ordem_componentes');
        Schema::dropIfExists('os_componentes');
        Schema::table('os_mantenedores', function (Blueprint $t) {
            $t->dropColumn('tipo_hora');
        });
    }
};
