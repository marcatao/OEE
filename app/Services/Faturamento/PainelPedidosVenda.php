<?php

namespace App\Services\Faturamento;

use App\Models\Faturamento\PedidoVendaEtapa;
use App\Models\PedidoVenda;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Faturamento › Pedidos de venda: lê SÓ o resumo gravado pela procedure dbo.sp_calcular_etapas_pedidos_venda
 * (pedidos_venda_etapas: um pedido por linha, com o status do Protheus — C5_XSTEX — e a data de cada status) e, no
 * detalhe, os itens (pedidos_venda, SC5 + SC6).
 * Em aberto = situação de agora; faturados e cancelados = os do mês (pela data do status). Sem unidade: quem tem a
 * permissão vê todos.
 */
class PainelPedidosVenda
{
    public const POR_PAGINA = 50;

    /** Cartões: pedidos e valor de cada etapa. @return array<string, array{pedidos: int, valor: float}> */
    public function cartoes(FiltroPedidosVenda $filtro): array
    {
        $cartoes = array_fill_keys(array_keys(EtapasPedidoVenda::ETAPAS), ['pedidos' => 0, 'valor' => 0.0]);
        $linhas = $this->base($filtro)->toBase()
            ->selectRaw('etapa, COUNT(*) AS pedidos, SUM('.self::valor().') AS valor')
            ->groupBy('etapa')->get();
        foreach ($linhas as $l) {
            if (isset($cartoes[$l->etapa])) {
                $cartoes[$l->etapa] = ['pedidos' => (int) $l->pedidos, 'valor' => (float) $l->valor];
            }
        }

        return $cartoes;
    }

    /** Pedidos das etapas do filtro (todas, se nenhuma), os mais antigos na etapa primeiro. */
    public function pedidos(FiltroPedidosVenda $filtro, int $pagina = 1, ?string $caminho = null): LengthAwarePaginator
    {
        return $this->base($filtro)
            ->when($filtro->etapas, fn ($q) => $q->whereIn('etapa', $filtro->etapas))
            ->orderBy('etapa_desde')->orderBy('c5_num')
            ->paginate(self::POR_PAGINA, ['*'], 'page', max(1, $pagina))
            ->withPath($caminho ?? request()->url())
            ->appends($filtro->parametros());
    }

    /**
     * Movimento de cada dia do mês: quantos pedidos (e R$ do pedido) entraram em cada status, pela data do status no
     * Protheus (C5_XDT..). Um pedido que passou por várias etapas no mesmo dia conta em cada uma.
     *
     * @return array{dias: array<string, array{data: CarbonImmutable, etapas: array<string, object>}>, totais: array<string, array{pedidos: int, valor: float}>}
     */
    public function movimento(FiltroPedidosVenda $filtro): array
    {
        [$inicio, $fim] = $filtro->dias();
        $porDia = [];
        $totais = array_fill_keys(array_keys(EtapasPedidoVenda::ETAPAS), ['pedidos' => 0, 'valor' => 0.0]);
        foreach (EtapasPedidoVenda::ETAPAS as $etapa => $e) {
            $col = $e['coluna'];
            $linhas = DB::table('pedidos_venda_etapas')->whereBetween($col, [$inicio, $fim])
                ->selectRaw("{$col} AS dia, COUNT(*) AS pedidos, SUM(valor_total) AS valor")->groupBy($col)->get();
            foreach ($linhas as $l) {
                $porDia[$l->dia][$etapa] = (object) ['pedidos' => (int) $l->pedidos, 'valor' => (float) $l->valor];
                $totais[$etapa]['pedidos'] += (int) $l->pedidos;
                $totais[$etapa]['valor'] += (float) $l->valor;
            }
        }
        $dias = [];
        for ($d = $filtro->mes; $d->format('Ym') === $filtro->mes->format('Ym'); $d = $d->addDay()) {
            $dias[$d->format('Ymd')] = ['data' => $d, 'etapas' => $porDia[$d->format('Ymd')] ?? []];
        }

        return ['dias' => $dias, 'totais' => $totais];
    }

    /**
     * Um pedido: resumo, itens e a linha do tempo dos status (data de cada um no Protheus e quantos dias ficou nele,
     * até a data do status seguinte ou até hoje).
     */
    public function pedido(string $filial, string $numero): ?array
    {
        $itens = PedidoVenda::where('c5_num', $numero)->when($filial !== '', fn ($q) => $q->where('c5_filial', $filial))
            ->orderBy('c6_item')->get();
        if ($itens->isEmpty()) {
            return null;
        }
        $filial = rtrim((string) $itens->first()->c5_filial);
        $cabecalho = PedidoVendaEtapa::where('c5_num', $numero)->where('c5_filial', $filial)->first();

        return ['cabecalho' => $cabecalho, 'itens' => $itens, 'linhaDoTempo' => self::linhaDoTempo($cabecalho)];
    }

    /**
     * Status com data, na ordem das datas (empate = ordem do processo): etapa, dia (AAAAMMDD), dias até o próximo status
     * (o atual conta até hoje; faturado/cancelado não contam) e se é o atual.
     *
     * @return list<array{etapa: string, dia: string, dias: ?int, atual: bool}>
     */
    public static function linhaDoTempo(?PedidoVendaEtapa $p): array
    {
        if (! $p) {
            return [];
        }
        $marcos = [];
        foreach (EtapasPedidoVenda::ETAPAS as $etapa => $e) {
            $dia = trim((string) $p->{$e['coluna']});
            if (preg_match('/^\d{8}$/', $dia)) {
                $marcos[] = ['etapa' => $etapa, 'dia' => $dia];
            }
        }
        usort($marcos, fn ($a, $b) => [$a['dia'], EtapasPedidoVenda::ordem($a['etapa'])] <=> [$b['dia'], EtapasPedidoVenda::ordem($b['etapa'])]);
        $hoje = CarbonImmutable::now(FiltroPedidosVenda::fuso())->startOfDay();
        foreach ($marcos as $i => &$m) {
            $m['atual'] = $m['etapa'] === $p->etapa;
            $ate = isset($marcos[$i + 1]) ? CarbonImmutable::createFromFormat('!Ymd', $marcos[$i + 1]['dia'], FiltroPedidosVenda::fuso())
                : ($m['atual'] && ! in_array($m['etapa'], EtapasPedidoVenda::ENCERRADAS, true) ? $hoje : null);
            $m['dias'] = $ate ? max(0, (int) CarbonImmutable::createFromFormat('!Ymd', $m['dia'], FiltroPedidosVenda::fuso())->diffInDays($ate, true)) : null;
        }

        return $marcos;
    }

    /** Pedidos do filtro: em aberto (agora) + faturados/cancelados com a data do status no mês; busca. */
    private function base(FiltroPedidosVenda $filtro): Builder
    {
        [$inicio, $fim] = $filtro->dias();
        $busca = $filtro->busca;

        return PedidoVendaEtapa::query()
            ->whereNotNull('etapa')
            ->where(fn ($q) => $q->whereNotIn('etapa', EtapasPedidoVenda::ENCERRADAS)
                ->orWhere(fn ($f) => $f->where('etapa', EtapasPedidoVenda::FATURADO)
                    ->whereRaw("COALESCE(NULLIF(dt_ft, ''), faturado_em) BETWEEN ? AND ?", [$inicio, $fim]))
                ->orWhere(fn ($c) => $c->where('etapa', EtapasPedidoVenda::CANCELADO)
                    ->whereRaw("COALESCE(NULLIF(dt_996, ''), c5_emissao) BETWEEN ? AND ?", [$inicio, $fim])))
            ->when($busca !== '', fn ($q) => $q->where(fn ($w) => $w->where('c5_num', 'like', "%{$busca}%")
                ->orWhere('cliente_nome', 'like', "%{$busca}%")->orWhere('c5_cliente', 'like', "%{$busca}%")
                ->orWhereIn('c5_num', DB::table('pedidos_venda')->where(fn ($p) => $p->where('c6_produto', 'like', "%{$busca}%")
                    ->orWhere('c6_descri', 'like', "%{$busca}%")->orWhere('c6_pedcli', 'like', "%{$busca}%"))->select('c5_num'))));
    }

    /** Valor de cada pedido no cartão: a faturar (em aberto), faturado ou o total (cancelado). */
    private static function valor(): string
    {
        return "CASE WHEN etapa = 'faturado' THEN valor_faturado WHEN etapa = 'cancelado' THEN valor_total ELSE valor_saldo END";
    }

    /** "AAAAMMDD" → "dd/mm/aaaa" (vazio = "-"). */
    public static function data(?string $dia): string
    {
        return PedidoVendaEtapa::data($dia);
    }
}
