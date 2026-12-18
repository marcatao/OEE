<?php

namespace App\Services\Compras;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Compras › Visão por centro de custo (pedido do usuário em 18/12/2026): quanto foi comprado num centro de custo no mês
 * escolhido e nos 12 meses anteriores (gráfico), pelos pedidos de compra copiados da SC7 (pedidos_compra_protheus).
 * Regra ÚNICA do valor comprado de um item:
 *   - mês = mês da EMISSÃO do pedido (C7_EMISSAO);
 *   - rejeitado na alçada (C7_CONAPRO = R) não conta;
 *   - resíduo eliminado (C7_RESIDUO) conta só o que foi entregue (C7_QUJE × C7_PRECO); senão o total do item (C7_TOTAL);
 *   - recebido = entregue × preço; a receber = saldo × preço dos itens ainda em aberto; aguardando aprovação = valor dos
 *     itens em aberto com C7_CONAPRO = B.
 * Centro de custo: ORIGEM = C7_CC (padrão) ou DESTINO = C7_CC_DES. Abre no mês atual e no CC da Tecnologia
 * (CC_PADRAO_TEXTO na descrição).
 */
final class VisaoCentroCusto
{
    /** Texto procurado na descrição do CC para abrir a tela (sem acento, maiúsculas). */
    public const CC_PADRAO_TEXTO = 'TECNOLOGIA';

    public const MESES_ANTES = 12;

    /** Lado do centro de custo => coluna e rótulo. */
    public const LADOS = [
        'origem' => ['coluna' => 'c7_cc', 'rotulo' => 'Origem (C7_CC)'],
        'destino' => ['coluna' => 'c7_cc_des', 'rotulo' => 'Destino (C7_CC_DES)'],
    ];

    public function __construct(private PainelPedidosCompra $painel) {}

    /**
     * Centros de custo que aparecem nos pedidos (origem ou destino), com a descrição da CTT.
     *
     * @return array<string, string> código => "código — descrição"
     */
    public function centros(): array
    {
        $codigos = DB::table('pedidos_compra_protheus')->distinct()->pluck('c7_cc')
            ->merge(DB::table('pedidos_compra_protheus')->whereNotNull('c7_cc_des')->distinct()->pluck('c7_cc_des'))
            ->map(fn ($c) => trim((string) $c))->filter()->unique()->sort()->values();
        $nomes = $this->painel->descricoesCc($codigos->all());

        return $codigos->mapWithKeys(fn ($c) => [$c => $c.(isset($nomes[$c]) && $nomes[$c] !== '' ? ' — '.$nomes[$c] : '')])->all();
    }

    /** CC da Tecnologia (pela descrição), senão o primeiro da lista. */
    public static function centroPadrao(array $centros): ?string
    {
        foreach ($centros as $codigo => $rotulo) {
            if (str_contains(Str::upper(Str::ascii($rotulo)), self::CC_PADRAO_TEXTO)) {
                return (string) $codigo;
            }
        }

        return $centros === [] ? null : (string) array_key_first($centros);
    }

    /** Valor comprado do item (ver a regra da classe). */
    public static function valorComprado(object $i): float
    {
        return trim((string) $i->c7_residuo) !== '' ? min((float) $i->c7_quje, (float) $i->c7_quant) * (float) $i->c7_preco : (float) $i->c7_total;
    }

    /**
     * Dados da tela: mês escolhido (cartões, fornecedores, pedidos) e a série dos 13 meses.
     *
     * @return array{meses: list<array{mes: CarbonImmutable, valor: float, pedidos: int}>, resumo: array, fornecedores: list<array>, apelidos: list<array>, pedidos: list<object>}
     */
    public function dados(string $centro, CarbonImmutable $mes, string $lado = 'origem'): array
    {
        $coluna = self::LADOS[$lado]['coluna'] ?? 'c7_cc';
        $primeiro = $mes->startOfMonth()->subMonthsNoOverflow(self::MESES_ANTES);
        $itens = DB::table('pedidos_compra_protheus')
            ->where($coluna, $centro)
            ->whereBetween('c7_emissao', [$primeiro->format('Ymd'), $mes->endOfMonth()->format('Ymd')])
            ->where('c7_conapro', '<>', 'R')
            ->get(['c7_filial', 'c7_num', 'c7_item', 'c7_emissao', 'c7_quant', 'c7_quje', 'c7_preco', 'c7_total', 'c7_residuo',
                'c7_encer', 'c7_conapro', 'c7_datprf', 'c7_fornece', 'c7_loja', 'fornecedor_id', 'c7_user', 'comprador_nome',
                'c7_produto', 'c7_descri', 'c7_cc', 'c7_cc_des', 'c7_obs', 'c7_um']);

        $porMes = $itens->groupBy(fn ($i) => substr((string) $i->c7_emissao, 0, 6));
        $meses = [];
        for ($m = $primeiro; $m->lte($mes); $m = $m->addMonthNoOverflow()) {
            $doMes = $porMes->get($m->format('Ym'), collect());
            $meses[] = ['mes' => $m, 'valor' => (float) $doMes->sum(fn ($i) => self::valorComprado($i)),
                'pedidos' => $doMes->map(fn ($i) => $i->c7_filial.'|'.$i->c7_num)->unique()->count()];
        }

        $hoje = CarbonImmutable::now(PainelPedidosCompra::fuso())->format('Ymd');
        $doMes = $porMes->get($mes->format('Ym'), collect());
        $aberto = fn ($i) => PainelPedidosCompra::situacaoItem($i, $hoje) !== 'encerrado';
        $anteriores = collect($meses)->slice(0, -1)->where('valor', '>', 0);
        $media = $anteriores->isEmpty() ? null : $anteriores->avg('valor');
        $comprado = (float) $doMes->sum(fn ($i) => self::valorComprado($i));
        $resumo = [
            'comprado' => $comprado,
            'pedidos' => $doMes->map(fn ($i) => $i->c7_filial.'|'.$i->c7_num)->unique()->count(),
            'recebido' => (float) $doMes->sum(fn ($i) => min((float) $i->c7_quje, (float) $i->c7_quant) * (float) $i->c7_preco),
            'a_receber' => (float) $doMes->filter($aberto)->sum(fn ($i) => max(0, (float) $i->c7_quant - (float) $i->c7_quje) * (float) $i->c7_preco),
            'aprovacao' => (float) $doMes->filter(fn ($i) => $aberto($i) && trim((string) $i->c7_conapro) === 'B')->sum(fn ($i) => (float) $i->c7_total),
            'media' => $media,
            'variacao' => $media ? ($comprado - $media) / $media : null,
            'total_periodo' => (float) collect($meses)->sum('valor'),
        ];

        // Apelidos (fornecedor + produto) dos itens do mês.
        $mapa = (new ApelidosCompras)->mapa($doMes);
        $porApelido = $doMes->groupBy(fn ($i) => ApelidosCompras::doItem($mapa, $i) ?? '')
            ->map(fn ($g, $apelido) => ['apelido' => $apelido, 'valor' => (float) $g->sum(fn ($i) => self::valorComprado($i)),
                'pedidos' => $g->map(fn ($i) => $i->c7_filial.'|'.$i->c7_num)->unique()->count()])
            ->sortByDesc('valor')->values()->all();

        // Um pedido por linha (mês escolhido).
        $pedidos = $doMes->groupBy(fn ($i) => rtrim((string) $i->c7_filial).'|'.rtrim((string) $i->c7_num))
            ->map(function (Collection $linhas) use ($hoje, $mapa) {
                $p = $linhas->first();
                $situacoes = $linhas->map(fn ($i) => PainelPedidosCompra::situacaoItem($i, $hoje));

                return (object) [
                    'c7_filial' => rtrim((string) $p->c7_filial), 'c7_num' => rtrim((string) $p->c7_num),
                    'emissao' => (string) $linhas->min('c7_emissao'), 'fornece' => $p->c7_fornece, 'loja' => $p->c7_loja,
                    'fornecedor_id' => $linhas->pluck('fornecedor_id')->filter()->first(),
                    'comprador' => trim((string) $linhas->pluck('comprador_nome')->filter()->first()) ?: trim((string) $p->c7_user),
                    'valor' => (float) $linhas->sum(fn ($i) => self::valorComprado($i)),
                    'itens' => $linhas->count(),
                    'lista_itens' => $linhas->sortBy('c7_item')->map(fn ($i) => (object) [
                        'item' => trim((string) $i->c7_item), 'produto' => trim((string) $i->c7_produto),
                        'descricao' => trim((string) $i->c7_descri), 'quantidade' => (float) $i->c7_quant,
                        'um' => trim((string) $i->c7_um), 'valor' => self::valorComprado($i),
                        'cc_destino' => trim((string) $i->c7_cc_des),
                        'apelido' => ApelidosCompras::doItem($mapa, $i),
                        'editar' => ApelidosCompras::itensParaEditar([$i], $mapa)[0],
                    ])->values()->all(),
                    'cc_destino' => $linhas->pluck('c7_cc_des')->map(fn ($c) => trim((string) $c))->filter()->unique()->values()->all(),
                    'observacoes' => $linhas->sortBy('c7_item')->map(fn ($i) => ['item' => trim((string) $i->c7_item), 'texto' => trim((string) $i->c7_obs)])
                        ->filter(fn ($o) => $o['texto'] !== '')->unique('texto')->values()->all(),
                    'apelido_itens' => ApelidosCompras::itensParaEditar($linhas, $mapa),
                    'situacao' => match (true) {
                        $situacoes->contains('aprovacao') => 'aprovacao',
                        $situacoes->contains('atrasado') => 'atrasado',
                        $situacoes->contains('aprovado') => 'aprovado',
                        default => 'encerrado',
                    },
                ];
            })->sortByDesc('valor')->values();

        $fornecedores = $this->painel->fornecedoresDe($pedidos);
        $notas = (new NotasTitulosPedidos)->dosPedidos($pedidos);
        $aprovadores = $this->aprovadoresDe($pedidos);
        $ccs = $this->painel->descricoesCc($pedidos->pluck('cc_destino')->flatten()->all());
        foreach ($pedidos as $p) {
            $chave = $p->c7_filial.'|'.$p->c7_num;
            $f = $fornecedores[$chave] ?? null;
            $p->fornecedor_nome = $f ? trim((string) $f->a2_nome) : 'Fornecedor '.rtrim((string) $p->fornece).' (sem cadastro)';
            $p->notas = $notas[$chave] ?? null;
            $p->aprovado_por = $aprovadores[$chave] ?? [];
            $p->cc_destino_nomes = array_map(fn ($c) => ['codigo' => $c, 'nome' => $ccs[$c] ?? ''], $p->cc_destino);
        }
        $tags = (new TagsPedidosCompra)->dosPedidos($pedidos);
        foreach ($pedidos as $p) {
            $p->tags = $tags[TagsPedidosCompra::chave($p->c7_filial, $p->c7_num)] ?? [];
        }
        // Por tag: um pedido com várias tags entra em cada uma (o total das tags pode passar do comprado).
        $porTag = [];
        foreach ($pedidos as $p) {
            foreach ($p->tags as $t) {
                $porTag[$t['tag']] ??= ['tag' => $t['tag'], 'valor' => 0.0, 'pedidos' => 0];
                $porTag[$t['tag']]['valor'] += $p->valor;
                $porTag[$t['tag']]['pedidos']++;
            }
        }
        $porTag = collect($porTag)->sortByDesc('valor')->values()->all();
        $resumo['nf'] = (float) $pedidos->sum(fn ($p) => $p->notas['valor_nf'] ?? 0);
        $resumo['pago'] = (float) $pedidos->sum(fn ($p) => $p->notas['pago'] ?? 0);
        $resumo['a_pagar'] = (float) $pedidos->sum(fn ($p) => $p->notas['a_pagar'] ?? 0);
        $principais = $pedidos->groupBy('fornecedor_nome')
            ->map(fn ($g, $nome) => ['nome' => $nome, 'valor' => (float) $g->sum('valor'), 'pedidos' => $g->count()])
            ->sortByDesc('valor')->take(5)->values()->all();

        return ['meses' => $meses, 'resumo' => $resumo, 'fornecedores' => $principais, 'apelidos' => $porApelido, 'tags' => $porTag, 'pedidos' => $pedidos->all()];
    }

    /**
     * Quem aprovou cada pedido: alçada (SCR) com CR_STATUS 03, na ordem do nível.
     *
     * @return array<string, list<array{nome: string, data: string}>> "filial|número" => aprovadores
     */
    private function aprovadoresDe(Collection $pedidos): array
    {
        $mapa = [];
        foreach ($pedidos->pluck('c7_num')->unique()->chunk(500) as $bloco) {
            DB::table('pedidos_compra_aprovacoes')->where('cr_status', '03')->whereIn('cr_num', $bloco->values()->all())
                ->orderBy('cr_nivel')->get()
                ->each(function ($a) use (&$mapa) {
                    $mapa[rtrim((string) $a->cr_filial).'|'.trim((string) $a->cr_num)][] = [
                        'nome' => trim((string) $a->aprovador_nome) ?: 'Aprovador '.trim((string) $a->cr_aprov),
                        'data' => (string) $a->cr_datalib,
                    ];
                });
        }

        return $mapa;
    }
}
