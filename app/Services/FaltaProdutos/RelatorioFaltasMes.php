<?php

namespace App\Services\FaltaProdutos;

use App\Models\FaltaProduto;
use App\Models\ProdutoProtheus;
use App\Services\CustoOrdemProducao;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Relatório gerencial (comercial) da falta de produtos de UM mês — pedido do usuário em 18/12/2026; abre ao clicar no
 * gráfico "Faltantes × atendidas" da tela Falta de produtos (sem item no menu, mesma permissão `falta_produtos`).
 *
 * Mês = mês LOCAL da solicitação (solicitado_em), só os meses que têm faltas. Uma linha por PRODUTO com tipo (produto
 * BN = B1_TIPOBN) e grupo (código + nome da SBM, cópia grupos_produto) da SB1, importado (B1_IMPORT = S ou B1_ORIGEM estrangeira) ou nacional, faltas, quantidades, pedidos e valores e o
 * tempo de entrega (solicitação → atendimento, das faltas atendidas).
 *
 * Valores: ZB5_VLPED é o valor TOTAL do pedido, então soma UMA vez por pedido (filial + número, o maior valor visto)
 * em cada agrupamento (produto, tipo, grupo, cliente e no total); por isso a soma das linhas pode passar do total. O
 * "valor do item" vem dos pedidos de venda copiados no portal (C6_VALOR do produto no pedido), quando o pedido está lá.
 * Cliente da falta = C5_CLIENTE + C5_LOJACLI do pedido (faltas_produto.c5_cliente, pela procedure das faltas; senão o do
 * pedido de venda copiado) com o NOME do cadastro "clientes" (SA1).
 *
 * Filtros por coluna (COLUNAS): texto = contém, lista = igual, número = "10", ">10", "<5", "10-20" (tempos em horas).
 * O navegador filtra na hora (public/oee/js/relatorio-faltas.js) e a planilha .xlsx usa os MESMOS filtros (aplicar()).
 */
final class RelatorioFaltasMes
{
    /** Origens da SB1 (tabela A da CST) que são mercadoria estrangeira. */
    public const ORIGENS_ESTRANGEIRAS = ['1', '2', '6', '7'];

    /** Colunas da tabela: chave => [rótulo, tipo (texto | lista | numero | moeda | tempo | pct)]. */
    public const COLUNAS = [
        'codigo' => ['Produto', 'texto'],
        'descricao' => ['Descrição', 'texto'],
        'tipo' => ['Tipo', 'lista'],
        'grupo' => ['Grupo', 'lista'],
        'importado' => ['Origem', 'lista'],
        'faltas' => ['Faltas', 'numero'],
        'abertas' => ['Em aberto', 'numero'],
        'solicitada' => ['Qtd. solicitada', 'numero'],
        'atendida' => ['Qtd. atendida', 'numero'],
        'saldo' => ['Saldo', 'numero'],
        'atendimento_pct' => ['% atendido', 'pct'],
        'pedidos' => ['Pedidos', 'numero'],
        'valor_pedidos' => ['Valor dos pedidos', 'moeda'],
        'valor_itens' => ['Valor do item', 'moeda'],
        'tempo_medio' => ['Entrega média', 'tempo'],
        'tempo_maximo' => ['Maior entrega', 'tempo'],
        'clientes' => ['Clientes', 'texto'],
    ];

    public const ORIGENS = ['importado' => 'Importado', 'nacional' => 'Nacional', 'sem' => 'Sem informação'];

    public function __construct(private CustoOrdemProducao $custo) {}

    /**
     * Meses (AAAA-MM, mais recente primeiro) com faltas solicitadas.
     *
     * @return array<string, string> chave => "dezembro de 2026"
     */
    public function meses(): array
    {
        // Guardado até a próxima mudança da cópia (quantidade, maior id e última sincronização): a tela das faltas
        // chama a cada abertura e a leitura percorre a tabela inteira.
        $assinatura = FaltaProduto::query()->selectRaw('COUNT(*) as n, MAX(id) as maior, MAX(sincronizado_em) as sinc')->first();
        $chave = 'falta-produtos:meses:'.md5(json_encode([(int) $assinatura?->n, (int) $assinatura?->maior,
            (string) $assinatura?->sinc, FiltroFaltaProdutos::fuso()]));

        return Cache::remember($chave, now()->addDay(), fn () => $this->lerMeses());
    }

    /** @return array<string, string> */
    private function lerMeses(): array
    {
        $fuso = FiltroFaltaProdutos::fuso();
        $meses = [];
        FaltaProduto::validas()->whereNotNull('solicitado_em')->orderBy('id')
            ->select(['id', 'solicitado_em'])
            ->chunkById(5000, function ($bloco) use (&$meses, $fuso) {
                foreach ($bloco as $f) {
                    $meses[$f->solicitado_em->setTimezone($fuso)->format('Y-m')] = true;
                }
            });
        krsort($meses);

        return collect(array_keys($meses))->mapWithKeys(fn ($m) => [$m => self::nomeMes($m)])->all();
    }

    public static function nomeMes(string $chave): string
    {
        $nomes = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro',
            'novembro', 'dezembro'];
        [$a, $m] = array_map('intval', explode('-', $chave));

        return ($nomes[$m - 1] ?? '?').' de '.$a;
    }

    /**
     * @param  array<string, string>  $filtros  filtro de cada coluna (COLUNAS)
     * @return array{mes: string, linhas: list<array>, resumo: array, por_tipo: list<array>, por_grupo: list<array>,
     *               por_origem: list<array>, clientes: list<array>, opcoes: array<string, list<string>>, tem_origem: bool}
     */
    public function montar(string $mes, array $filtros = []): array
    {
        $fuso = FiltroFaltaProdutos::fuso();
        $inicio = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $mes.'-01 00:00:00', $fuso);
        $faltas = FaltaProduto::validas()
            ->where('solicitado_em', '>=', $inicio->utc())->where('solicitado_em', '<', $inicio->addMonth()->utc())
            ->orderBy('solicitado_em')->get();

        $produtos = $this->custo->produtos($faltas->map->produto());
        $pedidos = $this->pedidosDeVenda($faltas);
        $chavePedido = fn (FaltaProduto $f) => trim((string) $f->zb5_pedido) !== ''
            ? trim((string) $f->zb5_filial).'|'.trim((string) $f->zb5_pedido) : null;
        $grupos = $this->nomesDosGrupos($produtos);
        $nomeCliente = $this->clientesDasFaltas($faltas, $pedidos, $chavePedido);
        $clienteDe = fn (FaltaProduto $f) => $nomeCliente[$f->id] ?? null;

        $linhas = $faltas->groupBy(fn (FaltaProduto $f) => $f->produto())->map(function (Collection $grupo, string $codigo) use ($produtos, $pedidos, $chavePedido, $grupos, $clienteDe) {
            /** @var ProdutoProtheus|null $p */
            $p = $produtos[$codigo] ?? null;
            $validas = $grupo->reject(fn (FaltaProduto $f) => $f->status() === 'D');
            $tempos = $grupo->map->minutosAtendimento()->filter(fn ($m) => $m !== null);
            $solicitada = (float) $validas->sum('zb5_qtdsol');
            $atendida = (float) $validas->sum('zb5_qtdate');
            $chaves = $grupo->map($chavePedido)->filter()->unique();
            $valorItens = 0.0;
            foreach ($chaves as $chave) {
                $valorItens += (float) ($pedidos[$chave]['itens'][$codigo] ?? 0);
            }
            $clientes = $grupo->map($clienteDe)->filter()->unique()->sort()->values();
            $codGrupo = trim((string) $p?->b1_grupo);

            return [
                'codigo' => $codigo,
                'descricao' => $p?->descricao() ?? '',
                'tipo' => self::tipo($p),
                'grupo' => $codGrupo === '' ? '' : $codGrupo.(isset($grupos[$codGrupo]) ? ' – '.$grupos[$codGrupo] : ''),
                'importado' => self::origem($p),
                'faltas' => $grupo->count(),
                'abertas' => $grupo->filter(fn (FaltaProduto $f) => $f->emAberto())->count(),
                'canceladas' => $grupo->count() - $validas->count(),
                'solicitada' => $solicitada,
                'atendida' => $atendida,
                'saldo' => (float) $grupo->sum(fn (FaltaProduto $f) => $f->saldo()),
                'atendimento_pct' => $solicitada > 0 ? min(1, $atendida / $solicitada) : null,
                'pedidos' => $chaves->count(),
                'valor_pedidos' => self::somaPorPedido($grupo, $chavePedido),
                'valor_itens' => $valorItens,
                'tempo_medio' => $tempos->isEmpty() ? null : $tempos->avg(),
                'tempo_maximo' => $tempos->max(),
                'clientes' => $clientes->implode(', '),
                // Valor de cada pedido (filial|número => ZB5_VLPED, o maior): o navegador soma cada pedido uma vez no total.
                'valores_pedidos' => $grupo->filter($chavePedido)->groupBy($chavePedido)->map(fn (Collection $g) => (float) $g->max('zb5_vlped'))->all(),
                '_faltas' => $grupo,
            ];
        })->sortByDesc('valor_pedidos')->values();

        $linhas = self::aplicar($linhas, $filtros);
        $todas = $linhas->flatMap(fn ($l) => $l['_faltas']);

        $agrupar = function (callable $chave, int $limite = 0) use ($linhas, $chavePedido) {
            $r = $linhas->groupBy($chave)->map(function (Collection $ls, $nome) use ($chavePedido) {
                $fs = $ls->flatMap(fn ($l) => $l['_faltas']);
                $tempos = $fs->map->minutosAtendimento()->filter(fn ($m) => $m !== null);

                return ['nome' => (string) $nome, 'produtos' => $ls->count(), 'faltas' => $fs->count(),
                    'pedidos' => $fs->map($chavePedido)->filter()->unique()->count(),
                    'valor' => self::somaPorPedido($fs, $chavePedido),
                    'tempo_medio' => $tempos->isEmpty() ? null : $tempos->avg()];
            })->sortByDesc('valor')->values();

            return $limite ? $r->take($limite)->values()->all() : $r->all();
        };

        $tempos = $todas->map->minutosAtendimento()->filter(fn ($m) => $m !== null);
        $validas = $todas->reject(fn (FaltaProduto $f) => $f->status() === 'D');
        $solicitada = (float) $validas->sum('zb5_qtdsol');
        $atendida = (float) $validas->sum('zb5_qtdate');

        return [
            'mes' => $mes,
            'linhas' => $linhas->map(fn ($l) => collect($l)->except('_faltas')->all())->all(),
            'resumo' => [
                'faltas' => $todas->count(),
                'produtos' => $linhas->count(),
                'abertas' => $todas->filter(fn (FaltaProduto $f) => $f->emAberto())->count(),
                'concluidas' => $todas->filter(fn (FaltaProduto $f) => $f->status() === 'C')->count(),
                'canceladas' => $todas->filter(fn (FaltaProduto $f) => $f->status() === 'D')->count(),
                'pedidos' => $todas->map($chavePedido)->filter()->unique()->count(),
                'valor_pedidos' => self::somaPorPedido($todas, $chavePedido),
                'valor_itens' => (float) $linhas->sum('valor_itens'),
                'solicitada' => $solicitada,
                'atendida' => $atendida,
                'saldo' => (float) $linhas->sum('saldo'),
                'atendimento_pct' => $solicitada > 0 ? min(1, $atendida / $solicitada) : null,
                'tempo_medio' => $tempos->isEmpty() ? null : $tempos->avg(),
                'tempo_maximo' => $tempos->max(),
                'importados' => $linhas->where('importado', 'importado')->count(),
            ],
            'por_tipo' => $agrupar(fn ($l) => $l['tipo'] !== '' ? $l['tipo'] : '—'),
            'por_grupo' => $agrupar(fn ($l) => $l['grupo'] !== '' ? $l['grupo'] : '—', 10),
            'por_origem' => collect($agrupar(fn ($l) => $l['importado']))
                ->map(fn ($o) => ['rotulo' => self::ORIGENS[$o['nome']] ?? $o['nome']] + $o)->all(),
            'clientes' => $this->clientes($todas, $clienteDe, $chavePedido),
            'opcoes' => [
                'tipo' => collect($linhas)->pluck('tipo')->filter()->unique()->sort()->values()->all(),
                'grupo' => collect($linhas)->pluck('grupo')->filter()->unique()->sort()->values()->all(),
                'importado' => array_values(array_intersect(array_keys(self::ORIGENS), collect($linhas)->pluck('importado')->unique()->all())),
            ],
            'tem_origem' => Schema::hasColumn('produtos_protheus', 'b1_import'),
        ];
    }

    /** Tipo do produto (B1_TIPO); produto BN mostra o B1_TIPOBN, quando preenchido. */
    public static function tipo(?ProdutoProtheus $p): string
    {
        $tipo = trim((string) $p?->b1_tipo);
        $tipoBn = trim((string) $p?->getAttribute('b1_tipobn'));

        return strtoupper($tipo) === 'BN' && $tipoBn !== '' ? $tipoBn : $tipo;
    }

    /**
     * Nome de cada grupo (SBM, cópia grupos_produto): o da filial do produto, senão o compartilhado, senão qualquer um.
     *
     * @param  iterable<ProdutoProtheus>  $produtos
     * @return array<string, string> código => nome
     */
    private function nomesDosGrupos(iterable $produtos): array
    {
        if (! Schema::hasTable('grupos_produto')) {
            return [];
        }
        $codigos = collect($produtos)->map(fn ($p) => trim((string) $p?->b1_grupo))->filter()->unique()->values();
        $r = [];
        foreach ($codigos->chunk(1000) as $bloco) {
            DB::table('grupos_produto')->whereIn('bm_grupo', $bloco->all())->where('bm_desc', '<>', '')
                ->orderByRaw("CASE WHEN bm_filial = '' THEN 0 ELSE 1 END")->orderBy('id')
                ->get(['bm_grupo', 'bm_desc'])
                ->each(function ($g) use (&$r) {
                    $r[trim((string) $g->bm_grupo)] ??= trim((string) $g->bm_desc);
                });
        }

        return $r;
    }

    /**
     * Cliente de cada falta (id => nome): C5_CLIENTE + C5_LOJACLI gravados na falta (procedure das faltas) ou os do
     * pedido de venda copiado; nome do cadastro "clientes" (razão social; sem cadastro, o nome do pedido ou o código).
     *
     * @return array<int, string>
     */
    private function clientesDasFaltas(Collection $faltas, array $pedidos, callable $chavePedido): array
    {
        $codigos = [];
        foreach ($faltas as $f) {
            $cod = trim((string) $f->getAttribute('c5_cliente'));
            $loja = trim((string) $f->getAttribute('c5_lojacli'));
            $pv = $pedidos[$chavePedido($f) ?? ''] ?? null;
            if ($cod === '' && $pv) {
                [$cod, $loja] = [$pv['cliente_cod'], $pv['cliente_loja']];
            }
            if ($cod !== '') {
                $codigos[$f->id] = [$cod, $loja, $pv['cliente'] ?? ''];
            }
        }
        $cadastro = [];
        if ($codigos && Schema::hasTable('clientes')) {
            $unicos = collect($codigos)->pluck(0)->unique()->values();
            foreach ($unicos->chunk(1000) as $bloco) {
                DB::table('clientes')->whereIn('a1_cod', $bloco->all())
                    ->orderByRaw("CASE WHEN a1_filial = '' THEN 0 ELSE 1 END")->orderBy('id')
                    ->get(['a1_cod', 'a1_loja', 'a1_nome', 'a1_nreduz'])
                    ->each(function ($c) use (&$cadastro) {
                        $nome = trim((string) $c->a1_nome) ?: trim((string) $c->a1_nreduz);
                        if ($nome !== '') {
                            $cadastro[trim((string) $c->a1_cod).'|'.trim((string) $c->a1_loja)] ??= $nome;
                            $cadastro[trim((string) $c->a1_cod).'|*'] ??= $nome;
                        }
                    });
            }
        }

        return collect($codigos)->map(function (array $c) use ($cadastro) {
            [$cod, $loja, $doPedido] = $c;

            return $cadastro[$cod.'|'.$loja] ?? $cadastro[$cod.'|*']
                ?? ($doPedido !== '' && $doPedido !== $cod ? $doPedido : 'Cliente '.$cod.($loja !== '' ? '/'.$loja : ''));
        })->all();
    }

    /** importado | nacional | sem (sem as colunas preenchidas: antes da próxima sincronização dos produtos). */
    public static function origem(?ProdutoProtheus $p): string
    {
        $import = strtoupper(trim((string) $p?->getAttribute('b1_import')));
        $origem = trim((string) $p?->getAttribute('b1_origem'));
        if ($import === 'S' || in_array($origem, self::ORIGENS_ESTRANGEIRAS, true)) {
            return 'importado';
        }

        return $import !== '' || $origem !== '' ? 'nacional' : 'sem';
    }

    /**
     * Filtros por coluna (os mesmos do navegador).
     *
     * @param  Collection<int, array>  $linhas
     * @param  array<string, string>  $filtros
     */
    public static function aplicar(Collection $linhas, array $filtros): Collection
    {
        foreach ($filtros as $coluna => $valor) {
            $valor = trim((string) $valor);
            if ($valor === '' || ! isset(self::COLUNAS[$coluna])) {
                continue;
            }
            $tipo = self::COLUNAS[$coluna][1];
            $linhas = $linhas->filter(function (array $l) use ($coluna, $valor, $tipo) {
                $v = $l[$coluna] ?? null;

                return match ($tipo) {
                    'texto' => str_contains(self::semAcento((string) $v), self::semAcento($valor)),
                    'lista' => (string) $v === $valor,
                    default => self::confereNumero($v === null ? null : self::naUnidade((float) $v, $tipo), $valor),
                };
            });
        }

        return $linhas->values();
    }

    /** Valor como a pessoa vê/digita: tempos em horas, porcentagem de 0 a 100. */
    private static function naUnidade(float $v, string $tipo): float
    {
        return match ($tipo) {
            'tempo' => $v / 60,
            'pct' => $v * 100,
            default => $v,
        };
    }

    /** "10" (≥ 10), ">10", ">=10", "<5", "<=5", "=3", "10-20" (faixa). Expressão inválida não filtra. */
    public static function confereNumero(?float $v, string $expr): bool
    {
        $expr = str_replace([' ', ','], ['', '.'], $expr);
        if (preg_match('/^(-?\d+(?:\.\d+)?)-(\d+(?:\.\d+)?)$/', $expr, $m)) {
            return $v !== null && $v >= (float) $m[1] && $v <= (float) $m[2];
        }
        if (! preg_match('/^(>=|<=|>|<|=)?(-?\d+(?:\.\d+)?)$/', $expr, $m)) {
            return true;
        }
        if ($v === null) {
            return false;
        }
        $n = (float) $m[2];

        return match ($m[1]) {
            '>' => $v > $n,
            '<' => $v < $n,
            '<=' => $v <= $n,
            '=' => abs($v - $n) < 0.0001,
            default => $v >= $n,
        };
    }

    private static function semAcento(string $t): string
    {
        return mb_strtolower(Str::ascii($t));
    }

    /** ZB5_VLPED somado UMA vez por pedido (o maior valor visto); falta sem pedido entra sozinha. */
    private static function somaPorPedido(Collection $faltas, callable $chavePedido): float
    {
        return (float) $faltas->groupBy(fn (FaltaProduto $f) => $chavePedido($f) ?? 'sem-'.$f->id)
            ->map(fn (Collection $g) => (float) $g->max('zb5_vlped'))->sum();
    }

    /**
     * Pedidos de venda copiados no portal (só os que existem lá): cliente e valor de cada produto no pedido.
     * Chave = filial|número da falta; o pedido de outra filial com o mesmo número só vale se não houver o da filial.
     *
     * @return array<string, array{cliente: string, cliente_cod: string, cliente_loja: string, itens: array<string, float>}>
     */
    private function pedidosDeVenda(Collection $faltas): array
    {
        if (! Schema::hasTable('pedidos_venda')) {
            return [];
        }
        $numeros = $faltas->map(fn (FaltaProduto $f) => trim((string) $f->zb5_pedido))->filter()->unique()->values();
        $linhas = collect();
        foreach ($numeros->chunk(1000) as $bloco) {
            $linhas = $linhas->concat(DB::table('pedidos_venda')->whereIn('c5_num', $bloco->all())
                ->get(['c5_filial', 'c5_num', 'c5_cliente', 'c5_lojacli', 'cliente_nome', 'c6_produto', 'c6_valor']));
        }
        $porNumero = $linhas->groupBy(fn ($l) => trim((string) $l->c5_num));
        $r = [];
        foreach ($faltas as $f) {
            $num = trim((string) $f->zb5_pedido);
            $chave = trim((string) $f->zb5_filial).'|'.$num;
            if ($num === '' || isset($r[$chave]) || ! isset($porNumero[$num])) {
                continue;
            }
            $doPedido = $porNumero[$num];
            $mesmaFilial = $doPedido->filter(fn ($l) => trim((string) $l->c5_filial) === trim((string) $f->zb5_filial));
            if ($mesmaFilial->isNotEmpty()) {
                $doPedido = $mesmaFilial;
            } elseif ($doPedido->pluck('c5_filial')->unique()->count() > 1) {
                continue; // mesmo número em filiais diferentes e nenhuma é a da falta: não dá para saber qual é.
            }
            $primeira = $doPedido->first();
            $r[$chave] = [
                'cliente' => trim((string) $primeira->cliente_nome),
                'cliente_cod' => trim((string) $primeira->c5_cliente),
                'cliente_loja' => trim((string) $primeira->c5_lojacli),
                'itens' => $doPedido->groupBy(fn ($l) => rtrim((string) $l->c6_produto))->map(fn ($g) => (float) $g->sum('c6_valor'))->all(),
            ];
        }

        return $r;
    }

    /** Clientes mais afetados: valor dos pedidos (uma vez cada), faltas e produtos. */
    private function clientes(Collection $faltas, callable $clienteDe, callable $chavePedido): array
    {
        return $faltas->filter($clienteDe)
            ->groupBy($clienteDe)
            ->map(fn (Collection $fs, $nome) => [
                'nome' => (string) $nome,
                'pedidos' => $fs->map($chavePedido)->filter()->unique()->count(),
                'faltas' => $fs->count(),
                'produtos' => $fs->map->produto()->unique()->count(),
                'valor' => self::somaPorPedido($fs, $chavePedido),
            ])->sortByDesc('valor')->take(10)->values()->all();
    }
}
