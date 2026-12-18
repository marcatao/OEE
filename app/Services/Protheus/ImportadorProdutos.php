<?php

namespace App\Services\Protheus;

use Illuminate\Support\Facades\Schema;

/**
 * Produtos do Protheus: cópia da SB1 (banco Compras) em produtos_protheus. Chave: B1_FILIAL + B1_COD.
 */
class ImportadorProdutos extends ImportadorEspelho
{
    public const CAMPOS = ['B1_FILIAL', 'B1_COD', 'B1_DESC', 'B1_TIPO', 'B1_UM', 'B1_GRUPO', 'B1_MSBLQL', 'D_E_L_E_T_', 'R_E_C_N_O_'];

    /**
     * Campos lidos: os de CAMPOS e, se a tabela de origem tiver, B1_QB (quantidade base da estrutura) e B1_PESO (peso
     * unitário, kg: o PU do apontamento de perdas), B1_IMPORT e B1_ORIGEM (importado ou nacional) e
     * B1_TIPOBN (tipo do produto BN) — relatório mensal da falta de produtos.
     */
    public function campos(): array
    {
        $tabela = (string) config('protheus.sincronizacoes.produtos.tabela_origem', 'SB1');
        $extras = array_filter(['B1_QB', 'B1_PESO', 'B1_IMPORT', 'B1_ORIGEM', 'B1_TIPOBN'],
            fn ($c) => rescue(fn () => Schema::connection('protheus')->hasColumn($tabela, $c), false, report: false));

        return [...self::CAMPOS, ...$extras];
    }

    protected function tabela(): string
    {
        return 'produtos_protheus';
    }

    protected function colunasChave(): array
    {
        return ['b1_filial', 'b1_cod'];
    }

    protected function colunaBusca(): string
    {
        return 'b1_cod';
    }

    protected function linhaDestino(array $l): ?array
    {
        $codigo = self::texto($l, 'B1_COD', 30);
        if ($codigo === '') {
            return null;
        }

        return [
            'b1_filial' => self::texto($l, 'B1_FILIAL', 8),
            'b1_cod' => $codigo,
            'b1_desc' => self::texto($l, 'B1_DESC', 120),
            'b1_tipo' => self::texto($l, 'B1_TIPO', 2),
            'b1_um' => self::texto($l, 'B1_UM', 2),
            'b1_grupo' => self::texto($l, 'B1_GRUPO', 10),
            'b1_qb' => isset($l['B1_QB']) && (float) $l['B1_QB'] > 0 ? (float) $l['B1_QB'] : null,
            'b1_peso' => isset($l['B1_PESO']) && (float) $l['B1_PESO'] > 0 ? (float) $l['B1_PESO'] : null,
            'b1_import' => array_key_exists('B1_IMPORT', $l) ? (self::texto($l, 'B1_IMPORT', 1) ?: null) : null,
            'b1_origem' => array_key_exists('B1_ORIGEM', $l) ? (self::texto($l, 'B1_ORIGEM', 1) ?: null) : null,
            'b1_tipobn' => array_key_exists('B1_TIPOBN', $l) ? (self::texto($l, 'B1_TIPOBN', 10) ?: null) : null,
            'b1_msblql' => ($l['B1_MSBLQL'] ?? '') === '1' ? '1' : '2',
            'd_e_l_e_t_' => self::excluida($l),
            'r_e_c_n_o_' => isset($l['R_E_C_N_O_']) ? (int) $l['R_E_C_N_O_'] : null,
        ];
    }
}
