<?php

namespace App\Services\Faturamento;

use Illuminate\Support\Facades\DB;

/**
 * Etapas dos pedidos de venda (Faturamento › Pedidos de venda). O status vem do PRÓPRIO Protheus (pedido do usuário em
 * 16/12/2026): campo C5_XSTEX do SC5, com a data de cada status (C5_XDTAX … C5_XDT996). Quem grava é SÓ o banco: a
 * procedure dbo.sp_calcular_etapas_pedidos_venda (chamada no fim de dbo.sp_sincronizar_pedidos_venda) resume um pedido
 * por linha em pedidos_venda_etapas, com o status e as datas (colunas dt_ax … dt_996).
 * Esta classe guarda os nomes, os códigos e a ordem das etapas (telas e assistente) e pede o recálculo à procedure.
 */
class EtapasPedidoVenda
{
    public const CARTEIRA = 'carteira';

    public const FATURADO = 'faturado';

    public const CANCELADO = 'cancelado';

    /** Etapas encerradas: contam pelo dia do status no mês; as outras são a situação de agora. */
    public const ENCERRADAS = [self::FATURADO, self::CANCELADO];

    /** Etapas na ordem do processo: código do C5_XSTEX, campo da data no Protheus e coluna da data no portal. */
    public const ETAPAS = [
        'carteira' => ['rotulo' => 'Em carteira', 'codigo' => 'AX', 'campo' => 'C5_XDTAX', 'coluna' => 'dt_ax'],
        'expedicao' => ['rotulo' => 'Em expedição', 'codigo' => 'AL', 'campo' => 'C5_XDTAL', 'coluna' => 'dt_al'],
        'separacao' => ['rotulo' => 'Em separação', 'codigo' => 'EX', 'campo' => 'C5_XDTEX', 'coluna' => 'dt_ex'],
        'conferencia' => ['rotulo' => 'Em conferência', 'codigo' => 'EC', 'campo' => 'C5_XDTEC', 'coluna' => 'dt_ec'],
        'logistica' => ['rotulo' => 'Na logística', 'codigo' => 'AT', 'campo' => 'C5_XDTAT', 'coluna' => 'dt_at'],
        'aguardando_faturamento' => ['rotulo' => 'Aguardando faturamento', 'codigo' => 'AF', 'campo' => 'C5_XDTAF', 'coluna' => 'dt_af'],
        'faturado' => ['rotulo' => 'Faturados', 'codigo' => 'FT', 'campo' => 'C5_XDTFT', 'coluna' => 'dt_ft'],
        'cancelado' => ['rotulo' => 'Cancelados', 'codigo' => '996', 'campo' => 'C5_XDT996', 'coluna' => 'dt_996'],
    ];

    public static function ordem(?string $etapa): int
    {
        $i = array_search($etapa, array_keys(self::ETAPAS), true);

        return $i === false ? PHP_INT_MAX : $i;
    }

    /** @return array<string, string> etapa => rótulo */
    public static function rotulos(): array
    {
        return array_map(fn ($e) => $e['rotulo'], self::ETAPAS);
    }

    public static function rotulo(?string $etapa): string
    {
        return self::ETAPAS[$etapa]['rotulo'] ?? 'Encerrado';
    }

    /** Etapa de um código do C5_XSTEX (vazio ou desconhecido = null). */
    public static function doCodigo(?string $codigo): ?string
    {
        $codigo = strtoupper(trim((string) $codigo));
        foreach (self::ETAPAS as $chave => $e) {
            if ($e['codigo'] === $codigo) {
                return $chave;
            }
        }

        return null;
    }

    /**
     * Recalcula o resumo dos pedidos com o que já está no portal. O portal SÓ chama a procedure (no SQL Server); em outro
     * banco (testes em SQLite) não há o que rodar. Devolve quantos pedidos mudaram.
     */
    public function recalcular(): int
    {
        if (DB::getDriverName() !== 'sqlsrv') {
            return 0;
        }

        return (int) (DB::select('EXEC dbo.sp_calcular_etapas_pedidos_venda')[0]->alterados ?? 0);
    }
}
