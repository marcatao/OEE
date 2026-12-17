<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo Ferramentaria (pedido do usuário em 17/12/2026, prévia aprovada). Só ACRESCENTA:
 * - perfis `gestor_projetos` e `gestor_ferramentaria`: refaz a regra CHECK de `usuario_perfis.perfil` (SQL Server);
 * - `ferr_ferramentas`: cadastro de ferramentas/moldes do portal (separado da SH4 do Protheus);
 * - `ferr_etapas`: etapas do Kanban (nascem as 9 iniciais — tabela NOVA, nenhum registro existente muda);
 * - `solicitacoes_servico`: ferramenta/molde do portal, prazo de entrega e o nível da aprovação em 2 níveis
 *   (1 = aguardando o Gestor de Projetos, 2 = aguardando o Gestor da Ferramentaria) com quem fez a 1ª aprovação;
 * - `ordens_servico`: ferramenta/molde do portal e prazo de entrega (copiados da SS);
 * - `ferr_componentes`: componentes de cada SS/OS da Ferramentaria (imagem, quantidade, prioridade 1–50, estado, etapa
 *   atual) e `ferr_componente_etapas` (etapas marcadas de cada um, com quem concluiu e quando).
 */
return new class extends Migration
{
    private const PERFIS_ANTERIORES = ['operador', 'admin_producao', 'admin_tecnologia', 'mantenedor_producao', 'mantenedor_tecnologia',
        'solicitante_manutencao', 'solicitante_tecnologia', 'solicitante_ferramentaria', 'mantenedor_ferramentaria', 'admin_ferramentaria',
        'portaria', 'faturamento', 'gestao_rh', 'webmaster'];

    private const PERFIS_NOVOS = ['gestor_projetos', 'gestor_ferramentaria'];

    private const ETAPAS = ['FRESA/TORNO', 'T. TÉRMICO', 'RETÍFICA', 'CNC DESBASTE', 'CNC ACABAMENTO', 'FIO', 'PENETRAÇÃO', 'BANCADA', 'EXTERNO'];

    public function up(): void
    {
        if (DB::getDriverName() === 'sqlsrv') {
            $this->regraPerfis([...self::PERFIS_ANTERIORES, ...self::PERFIS_NOVOS]);
        }

        $auditoria = function (Blueprint $t) {
            $t->dateTime('criado_em')->nullable();
            $t->foreignId('criado_por_id')->nullable()->constrained('usuarios');
            $t->dateTime('atualizado_em')->nullable();
            $t->foreignId('atualizado_por_id')->nullable()->constrained('usuarios');
        };

        if (! Schema::hasTable('ferr_ferramentas')) {
            Schema::create('ferr_ferramentas', function (Blueprint $t) use ($auditoria) {
                $t->id();
                $t->string('unidade', 20)->default('ferramentaria')->index();
                $t->string('codigo', 30)->unique();
                $t->string('descricao', 150);
                $t->string('observacao', 500)->nullable();
                $t->boolean('ativo')->default(true);
                $auditoria($t);
            });
        }

        if (! Schema::hasTable('ferr_etapas')) {
            Schema::create('ferr_etapas', function (Blueprint $t) use ($auditoria) {
                $t->id();
                $t->string('unidade', 20)->default('ferramentaria')->index();
                $t->unsignedSmallInteger('ordem');
                $t->string('nome', 60);
                $t->boolean('ativo')->default(true);
                $auditoria($t);
                $t->index(['ativo', 'ordem']);
            });
            $agora = now();
            foreach (self::ETAPAS as $i => $nome) {
                DB::table('ferr_etapas')->insert(['unidade' => 'ferramentaria', 'ordem' => $i + 1, 'nome' => $nome, 'ativo' => true, 'criado_em' => $agora]);
            }
        }

        if (! Schema::hasColumn('solicitacoes_servico', 'ferramenta_molde_id')) {
            Schema::table('solicitacoes_servico', function (Blueprint $t) {
                $t->foreignId('ferramenta_molde_id')->nullable()->constrained('ferr_ferramentas');
                $t->date('prazo_entrega')->nullable();
                $t->unsignedTinyInteger('aprovacao_nivel')->nullable();
                $t->foreignId('aprovado_projetos_por_id')->nullable()->constrained('usuarios');
                $t->dateTime('aprovado_projetos_em')->nullable();
            });
        }

        if (! Schema::hasColumn('ordens_servico', 'ferramenta_molde_id')) {
            Schema::table('ordens_servico', function (Blueprint $t) {
                $t->foreignId('ferramenta_molde_id')->nullable()->constrained('ferr_ferramentas');
                $t->date('prazo_entrega')->nullable();
            });
        }

        if (! Schema::hasTable('ferr_componentes')) {
            Schema::create('ferr_componentes', function (Blueprint $t) use ($auditoria) {
                $t->id();
                $t->foreignId('solicitacao_id')->constrained('solicitacoes_servico');
                $t->foreignId('ordem_servico_id')->nullable()->constrained('ordens_servico');
                $t->foreignId('ordem_componente_id')->nullable()->constrained('os_ordem_componentes');
                $t->foreignId('componente_id')->constrained('os_componentes');
                $t->unsignedInteger('quantidade');
                $t->unsignedSmallInteger('prioridade');            // 1 a 50, única entre as "em uso" (1 = mais prioritária)
                $t->string('imagem_caminho', 255)->nullable();
                $t->string('imagem_nome', 150)->nullable();
                $t->string('imagem_mime', 80)->nullable();
                $t->string('estado', 12)->default('andamento');    // andamento | parado
                $t->foreignId('etapa_atual_id')->nullable()->constrained('ferr_etapas');
                $t->dateTime('concluido_em')->nullable();          // todas as etapas marcadas concluídas
                $t->dateTime('excluido_em')->nullable();
                $t->foreignId('excluido_por_id')->nullable()->constrained('usuarios');
                $auditoria($t);
                $t->index('solicitacao_id');
                $t->index('ordem_servico_id');
                $t->index('prioridade');
            });
        }

        if (! Schema::hasTable('ferr_componente_etapas')) {
            Schema::create('ferr_componente_etapas', function (Blueprint $t) {
                $t->id();
                $t->foreignId('ferr_componente_id')->constrained('ferr_componentes');
                $t->foreignId('etapa_id')->constrained('ferr_etapas');
                $t->unsignedSmallInteger('ordem');
                $t->dateTime('concluida_em')->nullable();
                $t->foreignId('concluida_por_id')->nullable()->constrained('usuarios');
                $t->unique(['ferr_componente_id', 'etapa_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ferr_componente_etapas');
        Schema::dropIfExists('ferr_componentes');
        Schema::table('ordens_servico', function (Blueprint $t) {
            $t->dropForeign(['ferramenta_molde_id']);
            $t->dropColumn(['ferramenta_molde_id', 'prazo_entrega']);
        });
        Schema::table('solicitacoes_servico', function (Blueprint $t) {
            $t->dropForeign(['ferramenta_molde_id']);
            $t->dropForeign(['aprovado_projetos_por_id']);
            $t->dropColumn(['ferramenta_molde_id', 'prazo_entrega', 'aprovacao_nivel', 'aprovado_projetos_por_id', 'aprovado_projetos_em']);
        });
        Schema::dropIfExists('ferr_etapas');
        Schema::dropIfExists('ferr_ferramentas');
        if (DB::getDriverName() === 'sqlsrv') {
            $this->regraPerfis(self::PERFIS_ANTERIORES);
        }
    }

    private function regraPerfis(array $perfis): void
    {
        $existe = DB::selectOne('SELECT OBJECT_ID(?) AS id', ['usuario_perfis']);
        if ($existe !== null && $existe->id === null) {
            return; // tabela ainda não existe neste banco (em simulação, como no banco:documentar, a consulta não volta nada)
        }
        $lista = implode(', ', array_map(fn ($p) => "'{$p}'", $perfis));
        DB::statement("IF OBJECT_ID('ck_usuario_perfis_perfil', 'C') IS NOT NULL ALTER TABLE usuario_perfis DROP CONSTRAINT ck_usuario_perfis_perfil");
        DB::statement("ALTER TABLE usuario_perfis ADD CONSTRAINT ck_usuario_perfis_perfil CHECK (perfil IN ({$lista}))");
    }
};
