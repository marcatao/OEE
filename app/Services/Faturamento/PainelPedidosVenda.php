<?php

namespace App\Services\Faturamento;

use App\Models\Faturamento\PedidoVendaEtapa;
use App\Models\PedidoVenda;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Faturamento › Pedidos de venda: lê SÓ as tabelas compiladas pela procedure dbo.sp_calcular_etapas_pedidos_venda
 * (pedidos_venda_partes, pedidos_venda_etapas, pedidos_venda_movimento_dia, pedidos_venda_produtividade,
 * pedidos_venda_tempos) e as cópias do Protheus (pedidos_venda, liberações, WMS, volumes, notas) para o detalhe.
 * Etapas por PARTE DE ITEM: os cartões somam as partes em cada etapa (em aberto = agora; faturados = dia da nota no mês).
 * Os pedidos de venda não têm unidade: quem tem a permissão vê todos.
 */
class PainelPedidosVenda
{
    public const POR_PAGINA = 50;

    /** Cartões: pedidos, itens, quantidade e valor de cada etapa. @return array<string, array{pedidos: int, itens: int, quantidade: float, valor: float}> */
    public function cartoes(FiltroPedidosVenda $filtro): array
    {
        $cartoes = array_fill_keys(array_keys(EtapasPedidoVenda::ETAPAS), ['pedidos' => 0, 'itens' => 0, 'quantidade' => 0.0, 'valor' => 0.0]);
        $linhas = $this->partes($filtro)
            ->selectRaw('etapa, COUNT(DISTINCT '.self::juntar('c5_filial', 'c5_num').') AS pedidos, COUNT(DISTINCT '
                .self::juntar('c5_filial', 'c5_num', 'c6_item').') AS itens, SUM(quantidade) AS quantidade, SUM(valor) AS valor')
            ->groupBy('etapa')->get();
        foreach ($linhas as $l) {
            if (isset($cartoes[$l->etapa])) {
                $cartoes[$l->etapa] = ['pedidos' => (int) $l->pedidos, 'itens' => (int) $l->itens, 'quantidade' => (float) $l->quantidade, 'valor' => (float) $l->valor];
            }
        }

        return $cartoes;
    }

    /**
     * Pedidos com partes nas etapas do filtro (todas, se nenhuma): valor e itens nessas etapas, desde quando, cliente e as
     * partes do pedido em cada etapa (chips da lista).
     */
    public function pedidos(FiltroPedidosVenda $filtro, int $pagina = 1, ?string $caminho = null): LengthAwarePaginator
    {
        $pagina = max(1, $pagina);
        $base = $this->partes($filtro)->when($filtro->etapas, fn ($q) => $q->whereIn('etapa', $filtro->etapas));
        $total = (clone $base)->select('c5_filial', 'c5_num')->distinct()->get()->count();
        $linhas = (clone $base)
            ->selectRaw('c5_filial, c5_num, SUM(valor) AS valor, SUM(quantidade) AS quantidade, COUNT(DISTINCT c6_item) AS itens, MIN(desde) AS desde')
            ->groupBy('c5_filial', 'c5_num')
            ->orderByRaw('MIN(desde)')->orderBy('c5_num')
            ->offset(($pagina - 1) * self::POR_PAGINA)->limit(self::POR_PAGINA)->get();

        $numeros = $linhas->pluck('c5_num')->map(fn ($n) => (string) $n)->unique()->values()->all();
        $cabecalhos = PedidoVendaEtapa::whereIn('c5_num', $numeros ?: [''])->get()->keyBy(fn ($p) => rtrim($p->c5_filial).'|'.rtrim($p->c5_num));
        $chips = $this->partes($filtro)->whereIn('c5_num', $numeros ?: [''])
            ->selectRaw('c5_filial, c5_num, etapa, SUM(valor) AS valor, SUM(quantidade) AS quantidade')
            ->groupBy('c5_filial', 'c5_num', 'etapa')->get()
            ->groupBy(fn ($c) => rtrim($c->c5_filial).'|'.rtrim($c->c5_num));

        $itens = $linhas->map(function ($l) use ($cabecalhos, $chips) {
            $chave = rtrim($l->c5_filial).'|'.rtrim($l->c5_num);
            $l->cabecalho = $cabecalhos[$chave] ?? null;
            $l->partes = ($chips[$chave] ?? collect())->sortBy(fn ($c) => EtapasPedidoVenda::ordem($c->etapa))->values();
            $l->desde = $l->desde ? CarbonImmutable::parse($l->desde, 'UTC') : null;

            return $l;
        });

        return new LengthAwarePaginator($itens, $total, self::POR_PAGINA, $pagina,
            ['path' => $caminho ?? request()->url(), 'query' => $filtro->parametros()]);
    }

    /** Movimento de cada dia do mês: liberado, separado, conferido e faturado (quantidade, valor, pedidos, itens). */
    public function movimento(FiltroPedidosVenda $filtro): array
    {
        [$inicio, $fim] = $filtro->dias();
        $linhas = DB::table('pedidos_venda_movimento_dia')->whereBetween('dia', [$inicio, $fim])->get()
            ->groupBy('dia')->map(fn ($g) => $g->keyBy('indicador'));
        $dias = [];
        for ($d = $filtro->mes; $d->format('Ym') === $filtro->mes->format('Ym'); $d = $d->addDay()) {
            $dias[$d->format('Ymd')] = ['data' => $d, 'indicadores' => $linhas[$d->format('Ymd')] ?? collect()];
        }
        $totais = [];
        foreach (['liberado', 'separado', 'conferido', 'faturado'] as $ind) {
            $totais[$ind] = ['quantidade' => 0.0, 'valor' => 0.0];
            foreach ($linhas as $g) {
                $totais[$ind]['quantidade'] += (float) ($g[$ind]->quantidade ?? 0);
                $totais[$ind]['valor'] += (float) ($g[$ind]->valor ?? 0);
            }
        }

        return ['dias' => $dias, 'totais' => $totais];
    }

    /**
     * Produtividade do mês por funcionário: separação (D12) e embalagem (DCU), com o detalhe de cada dia.
     *
     * @return Collection<int, object>
     */
    public function produtividade(FiltroPedidosVenda $filtro): Collection
    {
        [$inicio, $fim] = $filtro->dias();
        $linhas = DB::table('pedidos_venda_produtividade')->whereBetween('dia', [$inicio, $fim])->orderBy('dia')->get();

        return $linhas->groupBy('funcionario')->map(function ($g, $codigo) {
            $soma = fn (string $atividade, string $campo) => (float) $g->where('atividade', $atividade)->sum($campo);

            return (object) [
                'codigo' => (string) $codigo,
                'nome' => (string) ($g->pluck('funcionario_nome')->filter()->first() ?? ''),
                'separado_quantidade' => $soma('separacao', 'quantidade'),
                'separado_valor' => $soma('separacao', 'valor'),
                'separado_movimentos' => (int) $soma('separacao', 'movimentos'),
                'separado_minutos' => (int) $soma('separacao', 'minutos'),
                'embalado_volumes' => (int) $soma('embalagem', 'movimentos'),
                'embalado_pedidos' => (int) $soma('embalagem', 'pedidos'),
                'embalado_valor' => $soma('embalagem', 'valor'),
                'embalado_minutos' => (int) $soma('embalagem', 'minutos'),
                'dias' => $g->groupBy('dia'),
            ];
        })->sortByDesc(fn ($f) => $f->separado_valor + $f->embalado_valor)->values();
    }

    /** Tudo de um pedido: cabeçalho, itens com partes, SC9, serviços do WMS, notas, volumes e tempos. */
    public function pedido(string $filial, string $numero): ?array
    {
        $itens = PedidoVenda::where('c5_num', $numero)->when($filial !== '', fn ($q) => $q->where('c5_filial', $filial))
            ->orderBy('c6_item')->get();
        if ($itens->isEmpty()) {
            return null;
        }
        $filial = rtrim((string) $itens->first()->c5_filial);
        $porItem = fn (Collection $c, string $campo) => $c->groupBy(fn ($r) => trim((string) $r->{$campo}));
        $liberacoes = DB::table('pedidos_venda_liberacoes')->where('c9_pedido', $numero)->where('c9_filial', $filial)
            ->orderBy('c9_item')->orderBy('c9_sequen')->get();
        $cargas = $liberacoes->pluck('c9_carga')->map(fn ($c) => trim((string) $c))->filter()->unique()->values()->all();

        return [
            'cabecalho' => PedidoVendaEtapa::where('c5_num', $numero)->where('c5_filial', $filial)->first(),
            'itens' => $itens,
            'partes' => $porItem(DB::table('pedidos_venda_partes')->where('c5_num', $numero)->where('c5_filial', $filial)->get(), 'c6_item'),
            'liberacoes' => $porItem($liberacoes, 'c9_item'),
            'wms' => $porItem(DB::table('pedidos_venda_wms')->where('d12_doc', $numero)->where('d12_filial', $filial)
                ->orderBy('d12_dtgera')->orderBy('d12_hrgera')->orderBy('d12_ordati')->get(), 'd12_serie'),
            'notas' => $porItem(DB::table('pedidos_venda_notas')->where('d2_pedido', $numero)->where('d2_filial', $filial)
                ->orderBy('d2_emissao')->get(), 'd2_itempv'),
            'volumes' => DB::table('pedidos_venda_volumes')->where('dcu_filial', $filial)
                ->where(fn ($q) => $q->where('dcu_pedido', $numero)->when($cargas, fn ($w) => $w->orWhereIn('dcu_carga', $cargas)))
                ->orderBy('dcu_datini')->orderBy('dcu_horini')->get(),
            'tempos' => $porItem(DB::table('pedidos_venda_tempos')->where('c5_num', $numero)->where('c5_filial', $filial)->get(), 'c6_item'),
        ];
    }

    /** Partes do filtro: em aberto (agora) + faturadas com a nota no mês; busca por pedido, cliente ou produto. */
    private function partes(FiltroPedidosVenda $filtro): Builder
    {
        [$inicio, $fim] = $filtro->dias();
        $busca = $filtro->busca;

        return DB::table('pedidos_venda_partes')
            ->where(fn ($q) => $q->where('etapa', '<>', EtapasPedidoVenda::FATURADO)
                ->orWhere(fn ($f) => $f->where('etapa', EtapasPedidoVenda::FATURADO)->whereBetween('dia_referencia', [$inicio, $fim])))
            ->when($busca !== '', fn ($q) => $q->where(fn ($w) => $w->where('c5_num', 'like', "%{$busca}%")
                ->orWhereIn('c5_num', DB::table('pedidos_venda_etapas')->where(fn ($c) => $c->where('cliente_nome', 'like', "%{$busca}%")
                    ->orWhere('c5_cliente', 'like', "%{$busca}%"))->select('c5_num'))
                ->orWhereIn('c5_num', DB::table('pedidos_venda')->where(fn ($p) => $p->where('c6_produto', 'like', "%{$busca}%")
                    ->orWhere('c6_descri', 'like', "%{$busca}%")->orWhere('c6_pedcli', 'like', "%{$busca}%"))->select('c5_num'))));
    }

    /** Junta colunas com "|" (CONCAT no SQL Server; || no SQLite dos testes). */
    private static function juntar(string ...$colunas): string
    {
        return DB::getDriverName() === 'sqlite'
            ? implode(" || '|' || ", $colunas)
            : 'CONCAT('.implode(", '|', ", $colunas).')';
    }

    /** "AAAAMMDD" (+ "HH:MM:SS") → "dd/mm/aaaa [HH:MM]" (vazio = "-"). */
    public static function data(?string $dia, ?string $hora = null): string
    {
        $d = trim((string) $dia);
        if (! preg_match('/^(\d{4})(\d{2})(\d{2})$/', $d, $m)) {
            return '-';
        }
        $h = trim((string) $hora);

        return "{$m[3]}/{$m[2]}/{$m[1]}".($h !== '' ? ' '.substr($h, 0, 5) : '');
    }

    /** Minutos → "2 d 3 h", "4 h 10 min", "25 min". */
    public static function duracao(?int $minutos): string
    {
        if ($minutos === null) {
            return '-';
        }
        $m = max(0, $minutos);

        return match (true) {
            $m >= 1440 => intdiv($m, 1440).' d '.intdiv($m % 1440, 60).' h',
            $m >= 60 => intdiv($m, 60).' h '.($m % 60).' min',
            default => $m.' min',
        };
    }
}
