<?php

use App\Support\ProceduresBanco;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Velocidade da dbo.sp_sincronizar_ordens_producao (pedido do usuário em 21/12/2026): colunas NOVAS e vazias com as
 * marcas de controle do DBAccess da SC2010 (S_T_A_M_P_ = última alteração, I_N_S_D_T_ = inclusão), para a procedure ler
 * só as OPs que mudaram (a 1ª execução, com as colunas vazias, ainda lê a tabela inteira e as preenche), e o índice no
 * R_E_C_N_O_ (chave do MERGE, que não tinha índice). Só ACRESCENTA: nenhum registro existente é alterado aqui.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ordens_producao', function (Blueprint $table) {
            $table->dateTime('s_t_a_m_p_')->nullable();  // S_T_A_M_P_ da SC2010 (marca da leitura incremental)
            $table->dateTime('i_n_s_d_t_')->nullable();  // I_N_S_D_T_ da SC2010
        });
        if (! Schema::hasIndex('ordens_producao', 'ix_ordens_producao_recno')) {
            Schema::table('ordens_producao', fn (Blueprint $table) => $table->index('r_e_c_n_o_', 'ix_ordens_producao_recno'));
        }

        ProceduresBanco::instalar('sp_sincronizar_ordens_producao');
    }

    public function down(): void
    {
        Schema::table('ordens_producao', function (Blueprint $table) {
            $table->dropIndex('ix_ordens_producao_recno');
            $table->dropColumn(['s_t_a_m_p_', 'i_n_s_d_t_']);
        });
    }
};
