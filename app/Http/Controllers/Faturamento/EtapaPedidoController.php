<?php

namespace App\Http\Controllers\Faturamento;

use App\Http\Controllers\Controller;
use App\Models\Faturamento\TipoOperacaoPedido;
use App\Services\Faturamento\EtapasPedidoVenda;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Faturamento › Etapas dos pedidos: as regras das etapas (fixas, definidas pelo usuário em 16/12/2026 e calculadas na
 * procedure dbo.sp_calcular_etapas_pedidos_venda), o botão "Recalcular agora" (só chama a procedure) e os tipos de
 * operação (C6_OPER) que a sincronização lê (TipoOperacaoPedidoController).
 */
class EtapaPedidoController extends Controller
{
    public function index(): View
    {
        return view('faturamento.etapas.index', [
            'etapas' => EtapasPedidoVenda::ETAPAS,
            // Tipos de operação (C6_OPER) que a procedure sincroniza: ativos primeiro, pelo número.
            'tiposOperacao' => TipoOperacaoPedido::with('atualizadoPor:id,nome', 'criadoPor:id,nome')->get()
                ->sortBy(fn ($t) => [$t->ativo ? 0 : 1, (int) $t->codigo])->values(),
        ]);
    }

    /** Recalcula etapas, indicadores e tempos com o que já está no portal (EXEC da procedure; não lê o Protheus). */
    public function recalcular(EtapasPedidoVenda $etapas): RedirectResponse
    {
        $alterados = $etapas->recalcular();

        return redirect()->route('faturamento.etapas.index')
            ->with('ok', 'Etapas recalculadas: '.($alterados === 1 ? '1 pedido mudou.' : "{$alterados} pedidos mudaram."));
    }
}
