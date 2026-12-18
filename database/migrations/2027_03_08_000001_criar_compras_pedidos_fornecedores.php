<?php

use App\Support\ProceduresBanco;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Módulo Compras (pedido do usuário em 18/12/2026): cópias do Protheus, lidas do servidor vinculado
 * [ALUMBRAPRD].[CMT8F4_145045_PR_PD] SÓ pelas procedures (MERGE pelo R_E_C_N_O_, só o que mudou desde a última
 * integração pelos campos de controle S_T_A_M_P_ / I_N_S_D_T_, guardados aqui para servir de marca):
 * - fornecedores               = SA2010 (dbo.sp_sincronizar_fornecedores);
 * - pedidos_compra_protheus    = SC7010, um item por linha (dbo.sp_sincronizar_pedidos_compra);
 * - pedidos_compra_aprovacoes  = SCR010 dos pedidos (PC, IP, AE) + nome do aprovador da SAK010 (mesma procedure).
 * "pedidos_compra" (sem sufixo) é OUTRA tabela: os pedidos que o portal gera pela muro ZP1/ZP2 nas Ordens de serviço.
 * Só CRIA tabelas e instala procedures: nenhum registro existente é alterado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fornecedores', function (Blueprint $table) {
            $table->id();
            $table->string('a2_filial', 8)->default('');   // A2_FILIAL (em branco = compartilhado)
            $table->string('a2_cod', 10)->default('');     // A2_COD
            $table->string('a2_loja', 4)->default('');     // A2_LOJA
            $table->string('a2_nome', 60)->default('');    // A2_NOME   (razão social)
            $table->string('a2_nreduz', 40)->default('');  // A2_NREDUZ (nome fantasia)
            $table->char('a2_tipo', 1)->default('');       // A2_TIPO   (F física, J jurídica, X estrangeiro)
            $table->string('a2_cgc', 20)->default('');     // A2_CGC    (CNPJ/CPF)
            $table->string('a2_inscr', 20)->default('');   // A2_INSCR  (inscrição estadual)
            $table->string('a2_end', 80)->default('');     // A2_END
            $table->string('a2_bairro', 40)->default('');  // A2_BAIRRO
            $table->string('a2_mun', 60)->default('');     // A2_MUN
            $table->char('a2_est', 2)->default('');        // A2_EST
            $table->string('a2_cep', 10)->default('');     // A2_CEP
            $table->string('a2_ddd', 5)->default('');      // A2_DDD
            $table->string('a2_tel', 30)->default('');     // A2_TEL
            $table->string('a2_email', 255)->default('');  // A2_EMAIL
            $table->string('a2_contato', 40)->default(''); // A2_CONTATO
            $table->char('a2_msblql', 1)->default('');     // A2_MSBLQL (1 = bloqueado)
            $table->dateTime('s_t_a_m_p_')->nullable();    // S_T_A_M_P_ (última alteração no Protheus; marca da integração)
            $table->dateTime('i_n_s_d_t_')->nullable();    // I_N_S_D_T_ (inclusão no Protheus)
            $table->integer('r_e_c_n_o_');                 // R_E_C_N_O_ de origem (chave)
            $table->dateTime('sincronizado_em')->nullable();
            $table->unique('r_e_c_n_o_');
            $table->index(['a2_cod', 'a2_loja']);
            $table->index('a2_nome');
        });

        Schema::create('pedidos_compra_protheus', function (Blueprint $table) {
            $table->id();
            $table->string('c7_filial', 8)->default('');     // C7_FILIAL
            $table->char('c7_tipo', 1)->default('');         // C7_TIPO    (1 pedido de compra, 2 autorização de entrega)
            $table->string('c7_num', 10)->default('');       // C7_NUM     (número do pedido)
            $table->string('c7_item', 4)->default('');       // C7_ITEM
            $table->string('c7_produto', 30)->default('');   // C7_PRODUTO (SB1)
            $table->string('c7_descri', 60)->default('');    // C7_DESCRI
            $table->string('c7_um', 2)->default('');         // C7_UM
            $table->float('c7_quant')->default(0);           // C7_QUANT   (quantidade pedida)
            $table->float('c7_preco')->default(0);           // C7_PRECO   (preço unitário)
            $table->float('c7_total')->default(0);           // C7_TOTAL   (valor do item)
            $table->float('c7_quje')->default(0);            // C7_QUJE    (quantidade já entregue)
            $table->char('c7_emissao', 8)->default('');      // C7_EMISSAO (AAAAMMDD)
            $table->char('c7_datprf', 8)->default('');       // C7_DATPRF  (entrega prevista, AAAAMMDD)
            $table->string('c7_fornece', 10)->default('');   // C7_FORNECE (SA2)
            $table->string('c7_loja', 4)->default('');       // C7_LOJA
            $table->string('c7_cond', 3)->default('');       // C7_COND    (condição de pagamento)
            $table->string('c7_cc', 20)->default('');        // C7_CC      (centro de custo)
            $table->string('c7_local', 4)->default('');      // C7_LOCAL   (armazém)
            $table->string('c7_obs', 120)->default('');      // C7_OBS
            $table->string('c7_numsc', 10)->default('');     // C7_NUMSC   (solicitação de compra de origem)
            $table->char('c7_conapro', 1)->default('');      // C7_CONAPRO (L liberado, B bloqueado/aguardando, R rejeitado)
            $table->string('c7_aprov', 10)->default('');     // C7_APROV   (grupo de aprovação)
            $table->char('c7_residuo', 1)->default('');      // C7_RESIDUO (S = resíduo eliminado)
            $table->char('c7_encer', 1)->default('');        // C7_ENCER   (E = encerrado)
            $table->string('c7_user', 10)->default('');      // C7_USER    (código do comprador no Protheus)
            $table->string('c7_contato', 30)->default('');   // C7_CONTATO
            $table->integer('c7_moeda')->default(1);         // C7_MOEDA
            $table->float('c7_vldesc')->default(0);          // C7_VLDESC  (desconto)
            $table->float('c7_valipi')->default(0);          // C7_VALIPI  (IPI)
            $table->unsignedBigInteger('fornecedor_id')->nullable(); // fornecedores.id (pelas procedures; sem FK: a SA2 pode sair)
            $table->dateTime('s_t_a_m_p_')->nullable();      // S_T_A_M_P_ (marca da integração)
            $table->dateTime('i_n_s_d_t_')->nullable();      // I_N_S_D_T_
            $table->integer('r_e_c_n_o_');                   // R_E_C_N_O_ da SC7 (chave)
            $table->dateTime('sincronizado_em')->nullable();
            $table->unique('r_e_c_n_o_');
            $table->index(['c7_num', 'c7_filial']);
            $table->index('c7_emissao');
            $table->index('c7_datprf');
            $table->index(['c7_fornece', 'c7_loja']);
            $table->index('fornecedor_id');
        });

        Schema::create('pedidos_compra_aprovacoes', function (Blueprint $table) {
            $table->id();
            $table->string('cr_filial', 8)->default('');     // CR_FILIAL
            $table->string('cr_num', 50)->default('');       // CR_NUM     (número do documento = C7_NUM)
            $table->string('cr_tipo', 2)->default('');       // CR_TIPO    (PC pedido, IP pedido por item, AE autorização de entrega)
            $table->string('cr_nivel', 2)->default('');      // CR_NIVEL   (nível da alçada)
            $table->string('cr_user', 10)->default('');      // CR_USER    (usuário do Protheus que aprova; usuarios.id_protheus)
            $table->string('cr_aprov', 10)->default('');     // CR_APROV   (aprovador, SAK)
            $table->string('cr_grupo', 10)->default('');     // CR_GRUPO   (grupo de aprovação, SAL)
            $table->string('cr_status', 2)->default('');     // CR_STATUS  (01 aguarda nível anterior, 02 aguardando, 03 liberado, 04 bloqueado, 05 liberado por outro, 06 rejeitado)
            $table->char('cr_emissao', 8)->default('');      // CR_EMISSAO (AAAAMMDD)
            $table->char('cr_datalib', 8)->default('');      // CR_DATALIB (data da liberação)
            $table->float('cr_total')->default(0);           // CR_TOTAL
            $table->string('cr_userlib', 10)->default('');   // CR_USERLIB (quem liberou)
            $table->string('aprovador_nome', 60)->default(''); // AK_NOME da SAK010 (pelo CR_APROV)
            $table->dateTime('s_t_a_m_p_')->nullable();
            $table->dateTime('i_n_s_d_t_')->nullable();
            $table->integer('r_e_c_n_o_');                   // R_E_C_N_O_ da SCR (chave)
            $table->dateTime('sincronizado_em')->nullable();
            $table->unique('r_e_c_n_o_');
            $table->index(['cr_num', 'cr_filial']);
            $table->index(['cr_status', 'cr_aprov']);
        });

        // Só no SQL Server (as tabelas só são alimentadas pelas procedures). O filtro de alterados vem antes.
        ProceduresBanco::instalar('sp_protheus_filtro_alterados');
        ProceduresBanco::instalar('sp_sincronizar_fornecedores');
        ProceduresBanco::instalar('sp_sincronizar_pedidos_compra');
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlsrv') {
            foreach (['sp_sincronizar_pedidos_compra', 'sp_sincronizar_fornecedores', 'sp_protheus_filtro_alterados'] as $p) {
                DB::unprepared("IF OBJECT_ID('dbo.{$p}', 'P') IS NOT NULL DROP PROCEDURE dbo.{$p}");
            }
        }
        Schema::dropIfExists('pedidos_compra_aprovacoes');
        Schema::dropIfExists('pedidos_compra_protheus');
        Schema::dropIfExists('fornecedores');
    }
};
