<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Situação nova da OS "Aguardando solicitante" (pedido do usuário em 09/12/2026): a regra CHECK de
 * `ordens_servico.status` (só no SQL Server) passa a aceitar `aguard_solicitante` (cabe nos 20 caracteres da coluna e de
 * `os_historico.status_anterior|status_novo`). Só refaz a regra com a lista completa; nenhum registro muda.
 */
return new class extends Migration
{
    private const ANTERIORES = ['aberta', 'em_execucao', 'aguardando_material', 'concluida', 'encerrada', 'cancelada'];

    public function up(): void
    {
        if (DB::getDriverName() === 'sqlsrv') {
            $this->regra([...self::ANTERIORES, 'aguard_solicitante']);
        }
    }

    public function down(): void
    {
        // Sem volta automática: OS já gravadas como "aguard_solicitante" seriam recusadas pela regra antiga.
    }

    private function regra(array $situacoes): void
    {
        $existe = DB::selectOne('SELECT OBJECT_ID(?) AS id', ['ordens_servico']);
        if ($existe !== null && $existe->id === null) {
            return; // tabela ainda não existe neste banco (em simulação, como no banco:documentar, a consulta não volta nada)
        }
        $lista = implode(', ', array_map(fn ($s) => "'{$s}'", $situacoes));
        DB::statement("IF OBJECT_ID('ck_ordens_servico_status', 'C') IS NOT NULL ALTER TABLE ordens_servico DROP CONSTRAINT ck_ordens_servico_status");
        DB::statement("ALTER TABLE ordens_servico ADD CONSTRAINT ck_ordens_servico_status CHECK (status IN ({$lista}))");
    }
};
