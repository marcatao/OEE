<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ferramentaria — ajustes de 17/12/2026 (prévia aprovada pelo usuário). Só ACRESCENTA:
 * - `ferr_lotes`: lotes de peças de cada componente da OS (quantidade, etapa atual, estado, etapas concluídas). Os lotes
 *   das OS que já existem são criados pelo sistema na primeira vez que a OS é aberta (nada é copiado aqui);
 * - `os_apontamentos_horas.ferr_lote_id`: o lote em que o mantenedor está apontando (START no card do lote);
 * - tipos novos da SS/OS da Ferramentaria ("Troca de formação" e "Andamento"): refaz as regras CHECK de `tipo` no SQL
 *   Server com os tipos antigos + os novos (nenhum registro muda).
 */
return new class extends Migration
{
    private const TIPOS_ANTERIORES = ['corretiva', 'preventiva', 'servico_geral'];

    private const TIPOS_NOVOS = ['troca_formacao', 'andamento'];

    public function up(): void
    {
        if (! Schema::hasTable('ferr_lotes')) {
            Schema::create('ferr_lotes', function (Blueprint $t) {
                $t->id();
                $t->foreignId('ferr_componente_id')->constrained('ferr_componentes');
                $t->unsignedInteger('quantidade');
                $t->foreignId('etapa_atual_id')->nullable()->constrained('ferr_etapas'); // vazio = lote concluído
                $t->string('estado', 12)->default('andamento');                         // andamento | parado
                $t->string('concluidas', 400)->default('');                              // ids das etapas concluídas, "3,5,9"
                $t->dateTime('concluido_em')->nullable();                                // fez todas as etapas do roteiro
                $t->dateTime('encerrado_em')->nullable();                                // juntado em outro lote
                $t->unsignedBigInteger('juntado_no_id')->nullable();
                $t->dateTime('criado_em')->nullable();
                $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('atualizado_em')->nullable();
                $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
                $t->index(['ferr_componente_id', 'encerrado_em']);
            });
        }

        if (! Schema::hasColumn('os_apontamentos_horas', 'ferr_lote_id')) {
            Schema::table('os_apontamentos_horas', function (Blueprint $t) {
                $t->foreignId('ferr_lote_id')->nullable()->constrained('ferr_lotes');
            });
        }

        if (DB::getDriverName() === 'sqlsrv') {
            $this->regraTipos([...self::TIPOS_ANTERIORES, ...self::TIPOS_NOVOS]);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlsrv') {
            $this->regraTipos(self::TIPOS_ANTERIORES);
        }
        if (Schema::hasColumn('os_apontamentos_horas', 'ferr_lote_id')) {
            Schema::table('os_apontamentos_horas', function (Blueprint $t) {
                $t->dropForeign(['ferr_lote_id']);
                $t->dropColumn('ferr_lote_id');
            });
        }
        Schema::dropIfExists('ferr_lotes');
    }

    private function regraTipos(array $tipos): void
    {
        $lista = implode(', ', array_map(fn ($p) => "'{$p}'", $tipos));
        foreach (['solicitacoes_servico', 'ordens_servico'] as $tabela) {
            $existe = DB::selectOne('SELECT OBJECT_ID(?) AS id', [$tabela]);
            if ($existe !== null && $existe->id === null) {
                continue; // tabela ainda não existe neste banco (em simulação a consulta não volta nada)
            }
            $nome = "ck_{$tabela}_tipo";
            DB::statement("IF OBJECT_ID('{$nome}', 'C') IS NOT NULL ALTER TABLE {$tabela} DROP CONSTRAINT {$nome}");
            DB::statement("ALTER TABLE {$tabela} ADD CONSTRAINT {$nome} CHECK (tipo IN ({$lista}))");
        }
    }
};
