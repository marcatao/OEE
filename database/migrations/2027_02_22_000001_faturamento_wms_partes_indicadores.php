<?php

use App\Support\ProceduresBanco;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Faturamento › Pedidos de venda com o WMS (pedido do usuário em 16/12/2026): etapas POR ITEM, movimento do dia em R$ e
 * produtividade por funcionário. Tudo gravado pela procedure dbo.sp_sincronizar_pedidos_venda (o portal só lê):
 * - pedidos_venda_liberacoes ganha C9_BLWMS, C9_IDDCF (liga à D12) e C9_CARGA;
 * - pedidos_venda_wms: cópia da D12010 (serviços do WMS de cada liberação: tarefa, atividade, status, operador, datas);
 * - pedidos_venda_volumes: cópia da DCU010 (montagem de volumes / conferência: operador = embalador, início e fim);
 * - pedidos_venda_notas: itens faturados da SD2010 (D2_PEDIDO + D2_ITEMPV), para o faturado do dia;
 * - compiladas por dbo.sp_calcular_etapas_pedidos_venda: pedidos_venda_partes (quanto de cada item está em cada etapa),
 *   pedidos_venda_etapas_vistas (primeira e última vez que o portal viu o item em cada etapa), pedidos_venda_tempos
 *   (início e fim de cada etapa por item e por pedido), pedidos_venda_movimento_dia (liberado, separado, conferido e
 *   faturado por dia) e pedidos_venda_produtividade (separado e embalado por funcionário e dia).
 * Só ACRESCENTA (colunas e tabelas novas): nenhum registro existente é alterado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos_venda_liberacoes', function (Blueprint $table) {
            $table->string('c9_blwms', 2)->default('');      // C9_BLWMS (bloqueio do WMS; 05 = liberado pelo WMS)
            $table->string('c9_iddcf', 6)->default('');      // C9_IDDCF (liga aos serviços da D12: D12_IDDCF)
            $table->string('c9_carga', 6)->default('');      // C9_CARGA
        });

        Schema::create('pedidos_venda_wms', function (Blueprint $table) {
            $table->id();
            $table->string('d12_filial', 8)->default('');
            $table->string('d12_doc', 10)->default('');      // D12_DOC   = número do pedido
            $table->string('d12_serie', 4)->default('');     // D12_SERIE = item do pedido
            $table->string('d12_produt', 30)->default('');
            $table->string('d12_iddcf', 6)->default('');     // = C9_IDDCF
            $table->string('d12_idmov', 10)->default('');    // movimento (uma ou mais atividades)
            $table->char('d12_status', 1)->default('');      // 0 estornada, 1 executada, 2 interrompida, 3 em execução, 4 a executar
            $table->string('d12_servic', 3)->default('');
            $table->string('d12_tarefa', 3)->default('');
            $table->string('d12_ativid', 3)->default('');
            $table->string('d12_ordati', 2)->default('');
            $table->float('d12_qtdori')->default(0);
            $table->float('d12_qtdmov')->default(0);
            $table->char('d12_dtgera', 8)->default('');      // geração do movimento (entra em separação)
            $table->string('d12_hrgera', 8)->default('');
            $table->char('d12_datini', 8)->default('');
            $table->string('d12_horini', 8)->default('');
            $table->char('d12_datfim', 8)->default('');
            $table->string('d12_horfim', 8)->default('');
            $table->string('d12_rechum', 6)->default('');    // recurso humano (DCD_CODFUN)
            $table->string('recurso_nome', 30)->default(''); // DCD_NOMFUN
            $table->string('d12_endori', 15)->default('');
            $table->string('d12_enddes', 15)->default('');
            $table->string('d12_carga', 6)->default('');
            $table->char('c5_emissao', 8)->default('');      // janela de 6 meses da procedure
            $table->integer('r_e_c_n_o_');
            $table->dateTime('sincronizado_em')->nullable();
            $table->unique('r_e_c_n_o_');
            $table->index(['d12_doc', 'd12_filial']);
            $table->index('d12_iddcf');
            $table->index('d12_datfim');
        });

        Schema::create('pedidos_venda_volumes', function (Blueprint $table) {
            $table->id();
            $table->string('dcu_filial', 8)->default('');
            $table->string('dcu_pedido', 10)->default('');
            $table->string('dcu_carga', 6)->default('');
            $table->string('dcu_codmnt', 6)->default('');
            $table->string('dcu_codvol', 10)->default('');
            $table->char('dcu_datini', 8)->default('');
            $table->string('dcu_horini', 8)->default('');
            $table->char('dcu_datfim', 8)->default('');
            $table->string('dcu_horfim', 8)->default('');
            $table->string('dcu_operad', 6)->default('');    // embalador
            $table->string('dcu_nomope', 30)->default('');
            $table->char('dcu_stconf', 1)->default('');      // 1 não conferido, 2 conferido
            $table->char('dcu_origem', 1)->default('');      // 1 pedido, 2 carga
            $table->string('dcu_docto', 9)->default('');
            $table->char('c5_emissao', 8)->default('');
            $table->integer('r_e_c_n_o_');
            $table->dateTime('sincronizado_em')->nullable();
            $table->unique('r_e_c_n_o_');
            $table->index(['dcu_pedido', 'dcu_filial']);
            $table->index('dcu_datini');
        });

        Schema::create('pedidos_venda_notas', function (Blueprint $table) {
            $table->id();
            $table->string('d2_filial', 8)->default('');
            $table->string('d2_pedido', 10)->default('');
            $table->string('d2_itempv', 4)->default('');
            $table->string('d2_doc', 9)->default('');
            $table->string('d2_serie', 3)->default('');
            $table->string('d2_cod', 30)->default('');
            $table->char('d2_emissao', 8)->default('');
            $table->float('d2_quant')->default(0);
            $table->float('d2_prcven')->default(0);
            $table->float('d2_total')->default(0);
            $table->char('c5_emissao', 8)->default('');
            $table->integer('r_e_c_n_o_');
            $table->dateTime('sincronizado_em')->nullable();
            $table->unique('r_e_c_n_o_');
            $table->index(['d2_pedido', 'd2_filial']);
            $table->index('d2_emissao');
        });

        Schema::create('pedidos_venda_partes', function (Blueprint $table) {
            $table->id();
            $table->string('c5_filial', 8)->default('');
            $table->string('c5_num', 10)->default('');
            $table->string('c6_item', 4)->default('');
            $table->string('etapa', 30);                       // aguardando_faltas | carteira | expedicao | separacao | conferencia | logistica | aguardando_faturamento | faturado
            $table->float('quantidade')->default(0);
            $table->float('valor')->default(0);
            $table->dateTime('desde')->nullable();             // UTC: desde quando esta parte está na etapa
            $table->char('dia_referencia', 8)->default('');    // faturado: dia da nota (filtro do mês)
            $table->index(['etapa', 'c5_num']);
            $table->index(['c5_num', 'c5_filial']);
        });

        Schema::create('pedidos_venda_etapas_vistas', function (Blueprint $table) {
            $table->id();
            $table->string('c5_filial', 8)->default('');
            $table->string('c5_num', 10)->default('');
            $table->string('c6_item', 4)->default('');
            $table->string('etapa', 30);
            $table->dateTime('primeira_vez');
            $table->dateTime('ultima_vez');
            $table->unique(['c5_num', 'c5_filial', 'c6_item', 'etapa']);
        });

        Schema::create('pedidos_venda_tempos', function (Blueprint $table) {
            $table->id();
            $table->string('c5_filial', 8)->default('');
            $table->string('c5_num', 10)->default('');
            $table->string('c6_item', 4)->default('');         // '' = o pedido todo
            $table->string('etapa', 30);
            $table->dateTime('inicio')->nullable();            // UTC
            $table->dateTime('fim')->nullable();               // UTC; null = ainda na etapa
            $table->integer('minutos')->nullable();
            $table->string('origem', 20)->default('');         // protheus (datas reais) | portal (visto na sincronização)
            $table->index(['c5_num', 'c5_filial', 'c6_item']);
        });

        Schema::create('pedidos_venda_movimento_dia', function (Blueprint $table) {
            $table->id();
            $table->char('dia', 8);                            // AAAAMMDD (horário de Brasília)
            $table->string('indicador', 20);                   // liberado | separado | conferido | faturado
            $table->float('quantidade')->default(0);
            $table->float('valor')->default(0);
            $table->integer('pedidos')->default(0);
            $table->integer('itens')->default(0);
            $table->unique(['dia', 'indicador']);
        });

        Schema::create('pedidos_venda_produtividade', function (Blueprint $table) {
            $table->id();
            $table->char('dia', 8);
            $table->string('atividade', 20);                   // separacao (D12) | embalagem (DCU)
            $table->string('funcionario', 6)->default('');
            $table->string('funcionario_nome', 30)->default('');
            $table->float('quantidade')->default(0);           // peças separadas (separação)
            $table->float('valor')->default(0);                // R$ separado; embalagem: R$ do pedido rateado pelos volumes
            $table->integer('movimentos')->default(0);         // movimentos (separação) ou volumes (embalagem)
            $table->integer('pedidos')->default(0);
            $table->integer('itens')->default(0);
            $table->integer('minutos')->default(0);            // tempo de trabalho (início → fim)
            $table->index(['dia', 'atividade']);
            $table->index('funcionario');
        });

        ProceduresBanco::instalar('sp_calcular_etapas_pedidos_venda');
        ProceduresBanco::instalar('sp_sincronizar_pedidos_venda');
    }

    public function down(): void
    {
        foreach (['pedidos_venda_produtividade', 'pedidos_venda_movimento_dia', 'pedidos_venda_tempos', 'pedidos_venda_etapas_vistas',
            'pedidos_venda_partes', 'pedidos_venda_notas', 'pedidos_venda_volumes', 'pedidos_venda_wms'] as $tabela) {
            Schema::dropIfExists($tabela);
        }
        Schema::table('pedidos_venda_liberacoes', function (Blueprint $table) {
            $table->dropColumn(['c9_blwms', 'c9_iddcf', 'c9_carga']);
        });
    }
};
