<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gestão de RH separada por tela (pedido do usuário em 17/12/2026): perfis novos Gestão do Integra (`rh_integra`),
 * Controle do Cardápio (`rh_cardapio`), Controle da Biblioteca (`rh_biblioteca`) e Controle dos Aniversariantes
 * (`rh_aniversariantes`). A regra CHECK de `usuario_perfis.perfil` (só no SQL Server) precisa aceitar os valores novos,
 * senão o cadastro do usuário dá erro ao gravar. Só refaz a regra; `gestao_rh` continua aceito (as linhas antigas
 * ficam como estão) e nenhum registro muda.
 */
return new class extends Migration
{
    private const PERFIS_ANTERIORES = ['operador', 'admin_producao', 'admin_tecnologia', 'mantenedor_producao', 'mantenedor_tecnologia',
        'solicitante_manutencao', 'solicitante_tecnologia', 'solicitante_ferramentaria', 'mantenedor_ferramentaria', 'admin_ferramentaria',
        'portaria', 'faturamento', 'gestao_rh', 'webmaster', 'gestor_projetos', 'gestor_ferramentaria'];

    private const PERFIS_NOVOS = ['rh_integra', 'rh_cardapio', 'rh_biblioteca', 'rh_aniversariantes'];

    public function up(): void
    {
        if (DB::getDriverName() === 'sqlsrv') {
            $this->regra([...self::PERFIS_ANTERIORES, ...self::PERFIS_NOVOS]);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlsrv') {
            $this->regra(self::PERFIS_ANTERIORES);
        }
    }

    private function regra(array $perfis): void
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
