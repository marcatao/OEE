<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Escalonamento da Manutenção (pedido do usuário em 18/12/2026, prévia aprovada): SS sem atendimento ou OS sem
 * conclusão além da meta da área avisam o Gestor de Manutenção e, passado o tempo de "Escalar diretor", o Diretor
 * Industrial. Só ACRESCENTA: colunas novas nas áreas executantes, as tabelas do escalonamento e os dois perfis novos na
 * regra CHECK de `usuario_perfis.perfil` (só no SQL Server). Nenhum registro muda.
 */
return new class extends Migration
{
    private const PERFIS_ANTERIORES = ['operador', 'admin_producao', 'admin_tecnologia', 'mantenedor_producao', 'mantenedor_tecnologia',
        'solicitante_manutencao', 'solicitante_tecnologia', 'solicitante_ferramentaria', 'mantenedor_ferramentaria', 'admin_ferramentaria',
        'portaria', 'faturamento', 'gestao_rh', 'webmaster', 'gestor_projetos', 'gestor_ferramentaria',
        'rh_integra', 'rh_cardapio', 'rh_biblioteca', 'rh_aniversariantes', 'wm_contato', 'wm_trabalhe'];

    private const PERFIS_NOVOS = ['gestor_manutencao', 'diretor_industrial'];

    public function up(): void
    {
        Schema::table('os_areas_executantes', function (Blueprint $t) {
            // Minutos depois do aviso ao Gestor de Manutenção para avisar o Diretor Industrial (vazio = não escala).
            $t->integer('escalar_diretor_atendimento_min')->nullable();
            $t->integer('escalar_diretor_reparo_min')->nullable();
        });

        Schema::create('os_escalonamentos', function (Blueprint $t) {
            $t->id();
            $t->string('tipo', 12); // atendimento | reparo
            $t->string('nivel', 10); // gestor | diretor
            $t->foreignId('solicitacao_id')->nullable()->constrained('solicitacoes_servico');
            $t->foreignId('ordem_servico_id')->nullable()->constrained('ordens_servico');
            $t->unsignedBigInteger('area_executante_id')->nullable();
            // Uma linha por chamado + tipo + nível: "atendimento:ss:12:gestor", "reparo:os:40:diretor".
            $t->string('chave', 60)->unique();
            $t->timestamp('contagem_desde')->nullable(); // abertura da SS (atendimento) ou 1º apontamento (reparo)
            $t->integer('limite_min')->nullable(); // minutos que valiam quando avisou (meta ou meta + escalar)
            $t->timestamp('avisado_em');
            $t->timestamp('resolvido_em')->nullable(); // atendida, concluída, cancelada…
            $t->string('motivo_resolvido', 120)->nullable();
            $t->index(['nivel', 'resolvido_em']);
        });

        Schema::create('os_escalonamento_cientes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('escalonamento_id')->constrained('os_escalonamentos');
            $t->foreignId('usuario_id')->constrained('usuarios');
            $t->string('origem', 10); // portal | app
            $t->timestamp('ciente_em');
            $t->unique(['escalonamento_id', 'usuario_id']);
        });

        if (DB::getDriverName() === 'sqlsrv') {
            $this->regra([...self::PERFIS_ANTERIORES, ...self::PERFIS_NOVOS]);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlsrv') {
            $this->regra(self::PERFIS_ANTERIORES);
        }
        Schema::dropIfExists('os_escalonamento_cientes');
        Schema::dropIfExists('os_escalonamentos');
        Schema::table('os_areas_executantes', function (Blueprint $t) {
            $t->dropColumn(['escalar_diretor_atendimento_min', 'escalar_diretor_reparo_min']);
        });
    }

    private function regra(array $perfis): void
    {
        $existe = DB::selectOne('SELECT OBJECT_ID(?) AS id', ['usuario_perfis']);
        if ($existe !== null && $existe->id === null) {
            return;
        }
        $lista = implode(', ', array_map(fn ($p) => "'{$p}'", $perfis));
        DB::statement("IF OBJECT_ID('ck_usuario_perfis_perfil', 'C') IS NOT NULL ALTER TABLE usuario_perfis DROP CONSTRAINT ck_usuario_perfis_perfil");
        DB::statement("ALTER TABLE usuario_perfis ADD CONSTRAINT ck_usuario_perfis_perfil CHECK (perfil IN ({$lista}))");
    }
};
