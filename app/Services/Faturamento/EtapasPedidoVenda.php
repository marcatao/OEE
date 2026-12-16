<?php

namespace App\Services\Faturamento;

use Illuminate\Support\Facades\DB;

/**
 * Etapas dos pedidos de venda (Faturamento › Pedidos de venda). Quem calcula é SÓ o banco: a procedure
 * dbo.sp_calcular_etapas_pedidos_venda (chamada no fim de dbo.sp_sincronizar_pedidos_venda), POR PARTE DE ITEM, com as
 * regras do usuário (16/12/2026): SC9 com nota = faturado; C9_BLWMS 05 + C5_TRANSP preenchido = aguardando faturamento;
 * D12 + conferência (DCU) em andamento = em conferência; C9_BLWMS 05 sem transportadora = na logística; D12 = em
 * separação; SC9 sem D12 = em expedição; saldo sem SC9 = em carteira, ou aguardando faltas com falta aberta na ZB5.
 * Esta classe guarda os nomes e a ordem das etapas (telas e assistente) e pede o recálculo à procedure.
 */
class EtapasPedidoVenda
{
    public const CARTEIRA = 'carteira';

    public const FATURADO = 'faturado';

    /** Etapas na ordem do processo (a ordem decide a "mais atrasada" do pedido). */
    public const ETAPAS = [
        'carteira' => ['rotulo' => 'Em carteira', 'descricao' => 'saldo do item ainda sem liberação (SC9)'],
        'aguardando_faltas' => ['rotulo' => 'Aguardando faltas', 'descricao' => 'sem liberação e com falta aberta (ZB5)'],
        'expedicao' => ['rotulo' => 'Em expedição', 'descricao' => 'liberado (SC9), sem serviço do WMS'],
        'separacao' => ['rotulo' => 'Em separação', 'descricao' => 'com serviço do WMS (D12)'],
        'conferencia' => ['rotulo' => 'Em conferência', 'descricao' => 'conferência / embalagem iniciada (DCU)'],
        'logistica' => ['rotulo' => 'Na logística', 'descricao' => 'liberado pelo WMS (05), sem transportadora'],
        'aguardando_faturamento' => ['rotulo' => 'Aguardando faturamento', 'descricao' => 'liberado pelo WMS e com transportadora'],
        'faturado' => ['rotulo' => 'Faturados', 'descricao' => 'nota na liberação (C9_NFISCAL), no mês'],
    ];

    /** Status da D12 (D12_STATUS). */
    public const STATUS_D12 = ['0' => 'Estornada', '1' => 'Executada', '2' => 'Interrompida', '3' => 'Em execução', '4' => 'A executar'];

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

    /**
     * Recalcula etapas, indicadores e tempos. O portal SÓ chama a procedure (no SQL Server); em outro banco (testes em
     * SQLite) não há o que rodar. Devolve quantos pedidos mudaram no resumo.
     */
    public function recalcular(): int
    {
        if (DB::getDriverName() !== 'sqlsrv') {
            return 0;
        }

        return (int) (DB::select('EXEC dbo.sp_calcular_etapas_pedidos_venda')[0]->alterados ?? 0);
    }
}
