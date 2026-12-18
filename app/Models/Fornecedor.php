<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Fornecedor do Protheus (cópia da SA2010 do servidor vinculado ALUMBRAPRD). Só a procedure
 * dbo.sp_sincronizar_fornecedores grava aqui (só o que mudou, pelos campos S_T_A_M_P_ / I_N_S_D_T_); ela e a dos pedidos
 * de compra ligam os itens ao fornecedor (pedidos_compra_protheus.fornecedor_id).
 */
class Fornecedor extends Model
{
    public $timestamps = false;

    protected $table = 'fornecedores';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['r_e_c_n_o_' => 'integer', 'sincronizado_em' => 'datetime', 's_t_a_m_p_' => 'datetime', 'i_n_s_d_t_' => 'datetime'];
    }

    /** "000123/01 — RAZÃO SOCIAL". */
    public function rotulo(): string
    {
        return rtrim((string) $this->a2_cod).'/'.rtrim((string) $this->a2_loja).' — '.rtrim((string) $this->a2_nome);
    }

    /** Nome curto para listas: fantasia, senão a razão social. */
    public function nomeCurto(): string
    {
        return trim((string) $this->a2_nreduz) ?: trim((string) $this->a2_nome);
    }

    public function bloqueado(): bool
    {
        return trim((string) $this->a2_msblql) === '1';
    }
}
