<?php

use App\Support\ProceduresBanco;
use Illuminate\Database\Migrations\Migration;

/*
 * Pedidos de venda (pedido do usuário em 16/12/2026: "ficou muito lento"): a procedure dbo.sp_sincronizar_pedidos_venda
 * passa a atualizar só os pedidos emitidos nos últimos 3 MESES (era 6; os mais antigos ficam no portal como histórico,
 * sem mexer) e filtra cada tabela do Protheus pela própria data (C9_DATALIB, D12_DTGERA, DCU_DATINI, D2_EMISSAO) para
 * usar os índices. A SD2 deixa de ser lida (a nota é o C9_NFISCAL; o dia do faturamento, o C6_DATFAT), também na
 * dbo.sp_calcular_etapas_pedidos_venda. Só reinstala as procedures: nenhum registro é alterado.
 */
return new class extends Migration
{
    public function up(): void
    {
        ProceduresBanco::instalar('sp_calcular_etapas_pedidos_venda');
        ProceduresBanco::instalar('sp_sincronizar_pedidos_venda');
    }

    public function down(): void
    {
        // Nada a desfazer: a versão anterior seria a de 6 meses.
    }
};
