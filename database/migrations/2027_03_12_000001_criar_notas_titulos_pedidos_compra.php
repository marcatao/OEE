<?php

use App\Support\ProceduresBanco;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Compras › Visão por centro de custo (pedido do usuário em 18/12/2026: "valor e valor pago, se houver a NF lançada
 * para aquele pedido" e "ver os títulos que geraram"): cópias do Protheus SÓ pela procedure
 * dbo.sp_sincronizar_notas_pedidos_compra (servidor vinculado [ALUMBRAPRD].[CMT8F4_145045_PR_PD], MERGE pelo
 * R_E_C_N_O_, só o que mudou pelos campos S_T_A_M_P_ / I_N_S_D_T_):
 * - notas_entrada_compra = SD1010 com pedido (D1_PEDIDO) + prefixo/número dos títulos da nota (F1_PREFIXO, F1_DUPL da SF1010);
 * - titulos_pagar_compra = SE2010 gerados pela nota de entrada (E2_ORIGEM MATA100/MATA103).
 * Só CRIA tabelas e instala a procedure: nenhum registro existente é alterado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notas_entrada_compra', function (Blueprint $table) {
            $table->id();
            $table->string('d1_filial', 8)->default('');   // D1_FILIAL
            $table->string('d1_doc', 12)->default('');     // D1_DOC     (número da nota)
            $table->string('d1_serie', 3)->default('');    // D1_SERIE
            $table->string('d1_fornece', 10)->default(''); // D1_FORNECE
            $table->string('d1_loja', 4)->default('');     // D1_LOJA
            $table->string('d1_item', 4)->default('');     // D1_ITEM
            $table->string('d1_cod', 30)->default('');     // D1_COD     (produto)
            $table->string('d1_pedido', 10)->default('');  // D1_PEDIDO  (pedido de compra, C7_NUM)
            $table->string('d1_itempc', 4)->default('');   // D1_ITEMPC  (item do pedido, C7_ITEM)
            $table->float('d1_quant')->default(0);         // D1_QUANT
            $table->float('d1_vunit')->default(0);         // D1_VUNIT
            $table->float('d1_total')->default(0);         // D1_TOTAL
            $table->float('d1_valipi')->default(0);        // D1_VALIPI
            $table->char('d1_emissao', 8)->default('');    // D1_EMISSAO (emissão da nota, AAAAMMDD)
            $table->char('d1_dtdigit', 8)->default('');    // D1_DTDIGIT (lançamento, AAAAMMDD)
            $table->string('f1_prefixo', 3)->default('');  // F1_PREFIXO (prefixo dos títulos)
            $table->string('f1_dupl', 12)->default('');    // F1_DUPL    (número dos títulos; vazio = a nota não gerou título)
            $table->dateTime('s_t_a_m_p_')->nullable();
            $table->dateTime('i_n_s_d_t_')->nullable();
            $table->integer('r_e_c_n_o_');                 // R_E_C_N_O_ da SD1 (chave)
            $table->dateTime('sincronizado_em')->nullable();
            $table->unique('r_e_c_n_o_');
            $table->index(['d1_pedido', 'd1_filial']);
            $table->index(['f1_dupl', 'd1_fornece', 'd1_loja']);
        });

        Schema::create('titulos_pagar_compra', function (Blueprint $table) {
            $table->id();
            $table->string('e2_filial', 8)->default('');   // E2_FILIAL
            $table->string('e2_prefixo', 3)->default('');  // E2_PREFIXO
            $table->string('e2_num', 12)->default('');     // E2_NUM
            $table->string('e2_parcela', 3)->default('');  // E2_PARCELA
            $table->string('e2_tipo', 3)->default('');     // E2_TIPO
            $table->string('e2_fornece', 10)->default(''); // E2_FORNECE
            $table->string('e2_loja', 4)->default('');     // E2_LOJA
            $table->char('e2_emissao', 8)->default('');    // E2_EMISSAO
            $table->char('e2_vencrea', 8)->default('');    // E2_VENCREA (vencimento real)
            $table->char('e2_baixa', 8)->default('');      // E2_BAIXA   (data da última baixa)
            $table->float('e2_valor')->default(0);         // E2_VALOR
            $table->float('e2_saldo')->default(0);         // E2_SALDO   (0 = pago)
            $table->string('e2_hist', 40)->default('');    // E2_HIST
            $table->string('e2_origem', 10)->default('');  // E2_ORIGEM
            $table->dateTime('s_t_a_m_p_')->nullable();
            $table->dateTime('i_n_s_d_t_')->nullable();
            $table->integer('r_e_c_n_o_');                 // R_E_C_N_O_ da SE2 (chave)
            $table->dateTime('sincronizado_em')->nullable();
            $table->unique('r_e_c_n_o_');
            $table->index(['e2_num', 'e2_fornece', 'e2_loja']);
        });

        ProceduresBanco::instalar('sp_sincronizar_notas_pedidos_compra');
    }

    public function down(): void
    {
        Schema::dropIfExists('titulos_pagar_compra');
        Schema::dropIfExists('notas_entrada_compra');
    }
};
