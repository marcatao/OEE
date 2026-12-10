<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Integra (antes da produção, 10/12/2026): os TEXTOS das tabelas da Intranet passam a nvarchar (Unicode) no SQL Server,
 * para o histórico entrar sem perder acentos fora do Latin-1, emojis e símbolos colados (o varchar troca por "?"); o
 * NOME_TAG ganha folga (255). Só ALARGA o tipo da coluna: nenhum registro é alterado (e as tabelas estão vazias até a
 * 1ª importação). No SQLite (testes) o texto já é Unicode: nada a fazer.
 */
return new class extends Migration
{
    private const COLUNAS = [
        ['REP001', 'MENSAGEM', 'nvarchar(max)'],
        ['REP001', 'ID_GRUPO', 'nvarchar(max)'],
        ['REP002', 'NOME_TAG', 'nvarchar(255)'],
        ['REP004', 'DN_COMENTARIO', 'nvarchar(max)'],
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlsrv') {
            return;
        }
        foreach (self::COLUNAS as [$tabela, $coluna, $tipo]) {
            DB::statement("ALTER TABLE [{$tabela}] ALTER COLUMN [{$coluna}] {$tipo} NULL");
        }
    }

    public function down(): void
    {
        // Nada a desfazer: voltar para varchar poderia perder caracteres.
    }
};
