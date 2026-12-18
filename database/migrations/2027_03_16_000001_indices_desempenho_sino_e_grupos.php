<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Índices de desempenho (revisão geral de 18/12/2026). Só acrescenta índices; não mexe em registros.
 * - REP005 (ID_FUNC, ID_POST): "postagens novas que a pessoa não viu" do sino (consulta a cada página e a cada minuto).
 * - REP004 (ID_FUNC, ID_POST) e (DT_COMENTARIO): comentários novos nas postagens que a pessoa acompanha (sino).
 * - REP003 (DT_CURTIU): curtidas novas nas postagens do usuário (sino).
 * - grupo_usuario (usuario_id, grupo_id): grupos de um usuário (permissões, perfis pelo grupo, público do Integra) em
 *   toda requisição; a chave primária começa por grupo_id e não serve para essa busca.
 */
return new class extends Migration
{
    private const INDICES = [
        ['REP005', 'IX_REP005_FUNC_POST', ['ID_FUNC', 'ID_POST']],
        ['REP004', 'IX_REP004_FUNC_POST', ['ID_FUNC', 'ID_POST']],
        ['REP004', 'IX_REP004_DATA', ['DT_COMENTARIO']],
        ['REP003', 'IX_REP003_DATA', ['DT_CURTIU']],
        ['grupo_usuario', 'ix_grupo_usuario_usuario', ['usuario_id', 'grupo_id']],
    ];

    public function up(): void
    {
        foreach (self::INDICES as [$tabela, $nome, $colunas]) {
            if (! Schema::hasIndex($tabela, $nome)) {
                Schema::table($tabela, fn (Blueprint $t) => $t->index($colunas, $nome));
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDICES as [$tabela, $nome]) {
            if (Schema::hasIndex($tabela, $nome)) {
                Schema::table($tabela, fn (Blueprint $t) => $t->dropIndex($nome));
            }
        }
    }
};
