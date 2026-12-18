<?php

namespace App\Services\Compras;

use App\Models\Fornecedor;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Compras › Pedidos de compra (pedido do usuário em 18/12/2026): painel dos pedidos de compra do Protheus — regra ÚNICA
 * da situação de cada pedido, dos cartões, da lista, de "quem pode aprovar" e da página do pedido.
 * Lê só as cópias gravadas pela procedure dbo.sp_sincronizar_pedidos_compra (pedidos_compra_protheus = SC7, um item por
 * linha; pedidos_compra_aprovacoes = SCR) e o cadastro de fornecedores (SA2).
 *
 * Situação do ITEM (pelos campos do Protheus, calculada na consulta):
 *   encerrado = resíduo eliminado (C7_RESIDUO) ou C7_ENCER = 'E' ou entregue tudo (C7_QUJE >= C7_QUANT);
 *   senão C7_CONAPRO 'B' = aguardando aprovação, 'R' = rejeitado, o resto ('L' ou vazio = sem alçada) = aprovado, a receber;
 *   aprovado com a entrega prevista (C7_DATPRF) antes de hoje = atrasado.
 * Situação do PEDIDO (o item mais "atrás" manda): algum item aguardando aprovação = aprovacao; senão algum aprovado a
 * receber = atrasado (se algum atrasado) ou aprovado; senão algum rejeitado = rejeitado; senão encerrado.
 */
final class PainelPedidosCompra
{
    /** Situação do pedido => rótulo, classe de cor (.pc-*) e se está em aberto. */
    public const SITUACOES = [
        'aprovacao' => ['rotulo' => 'Aguardando aprovação', 'aberto' => true],
        'aprovado' => ['rotulo' => 'Aprovado, a receber', 'aberto' => true],
        'atrasado' => ['rotulo' => 'Atrasado', 'aberto' => true],
        'rejeitado' => ['rotulo' => 'Rejeitado', 'aberto' => false],
        'encerrado' => ['rotulo' => 'Encerrado', 'aberto' => false],
    ];

    /**
     * Cartões do painel (clicáveis: filtram a lista) => rótulo, situações que somam, explicação e valor mostrado
     * (saldo a receber para os em aberto; total do pedido para os outros).
     */
    public const CARTOES = [
        'pendentes' => ['rotulo' => 'Pendentes', 'situacoes' => ['aprovacao', 'aprovado', 'atrasado'], 'texto' => 'em aberto: falta aprovar ou receber', 'valor' => 'saldo'],
        'aprovacao' => ['rotulo' => 'Faltam aprovação', 'situacoes' => ['aprovacao'], 'texto' => 'bloqueados na alçada (C7_CONAPRO = B)', 'valor' => 'saldo'],
        'aprovados' => ['rotulo' => 'Aprovados', 'situacoes' => ['aprovado', 'atrasado'], 'texto' => 'liberados, aguardando a entrega', 'valor' => 'saldo'],
        'atrasados' => ['rotulo' => 'Atrasados', 'situacoes' => ['atrasado'], 'texto' => 'aprovados com a entrega prevista vencida', 'valor' => 'saldo'],
        'encerrados' => ['rotulo' => 'Encerrados', 'situacoes' => ['encerrado'], 'texto' => 'entregues ou eliminados, emitidos no período', 'valor' => 'total'],
        'rejeitados' => ['rotulo' => 'Rejeitados', 'situacoes' => ['rejeitado'], 'texto' => 'reprovados na alçada (C7_CONAPRO = R)', 'valor' => 'total'],
    ];

    /** CR_STATUS da SCR => rótulo. */
    public const STATUS_APROVACAO = [
        '01' => 'Aguardando o nível anterior',
        '02' => 'Aguardando aprovação',
        '03' => 'Aprovado',
        '04' => 'Bloqueado',
        '05' => 'Aprovado por outro aprovador',
        '06' => 'Rejeitado',
    ];

    public const POR_PAGINA = 25;

    public static function fuso(): string
    {
        return (string) config('oee.fuso_exibicao', 'America/Sao_Paulo');
    }

    /** "AAAAMMDD" do Protheus => "dd/mm/aaaa" (vazio ou inválido = "—"). */
    public static function data(?string $valor): string
    {
        $valor = trim((string) $valor);

        return preg_match('/^(\d{4})(\d{2})(\d{2})$/', $valor, $m) ? "{$m[3]}/{$m[2]}/{$m[1]}" : '—';
    }

    /**
     * Pedidos (um por linha, já com a situação) que entram no painel: todos os que têm item em aberto, de qualquer data,
     * e os outros emitidos no período. A busca procura no número, produto, descrição e fornecedor.
     *
     * @return Collection<int, object>
     */
    public function pedidos(FiltroPedidosCompra $filtro): Collection
    {
        $hoje = CarbonImmutable::now(self::fuso())->format('Ymd');
        $enc = "(c7_residuo <> '' OR c7_encer = 'E' OR c7_quje >= c7_quant)";
        $livre = "NOT {$enc} AND c7_conapro NOT IN ('B', 'R')";

        $consulta = DB::table('pedidos_compra_protheus')
            ->selectRaw("c7_filial, c7_num, MIN(c7_emissao) AS emissao, COUNT(*) AS itens,
                SUM(CASE WHEN {$enc} THEN 1 ELSE 0 END) AS encerrados,
                SUM(CASE WHEN NOT {$enc} AND c7_conapro = 'B' THEN 1 ELSE 0 END) AS bloqueados,
                SUM(CASE WHEN NOT {$enc} AND c7_conapro = 'R' THEN 1 ELSE 0 END) AS rejeitados,
                SUM(CASE WHEN {$livre} THEN 1 ELSE 0 END) AS abertos,
                SUM(CASE WHEN {$livre} AND c7_datprf <> '' AND c7_datprf < ? THEN 1 ELSE 0 END) AS atrasados,
                MIN(CASE WHEN NOT {$enc} AND c7_datprf <> '' THEN c7_datprf END) AS entrega,
                SUM(c7_total) AS total,
                SUM(CASE WHEN NOT {$enc} AND c7_quant > c7_quje THEN (c7_quant - c7_quje) * c7_preco ELSE 0 END) AS saldo,
                MAX(c7_fornece) AS fornece, MAX(c7_loja) AS loja, MAX(fornecedor_id) AS fornecedor_id,
                MAX(c7_user) AS comprador, MAX(c7_aprov) AS grupo, MAX(c7_tipo) AS tipo,
                MIN(c7_cc) AS cco_min, MAX(c7_cc) AS cco_max,
                MIN(COALESCE(c7_cc_des, '')) AS ccd_min, MAX(COALESCE(c7_cc_des, '')) AS ccd_max,
                MAX(COALESCE(comprador_nome, '')) AS comprador_nome", [$hoje])
            ->groupBy('c7_filial', 'c7_num')
            ->havingRaw("SUM(CASE WHEN {$enc} THEN 0 ELSE 1 END) > 0 OR MIN(c7_emissao) BETWEEN ? AND ?",
                [$filtro->de->format('Ymd'), $filtro->ate->format('Ymd')]);

        if ($filtro->busca !== '') {
            $termo = '%'.mb_strtoupper($filtro->busca).'%';
            $consulta->whereIn('c7_num', fn ($q) => $q->select('c7_num')->from('pedidos_compra_protheus')
                ->where(fn ($w) => $w->where('c7_num', 'like', $termo)->orWhereRaw('UPPER(c7_produto) LIKE ?', [$termo])
                    ->orWhereRaw('UPPER(c7_descri) LIKE ?', [$termo])->orWhereRaw('UPPER(comprador_nome) LIKE ?', [$termo])
                    ->orWhereExists(fn ($a) => $a->selectRaw('1')->from('compras_apelidos')->where('compras_apelidos.ativo', true)
                        ->whereColumn('compras_apelidos.produto', 'pedidos_compra_protheus.c7_produto')
                        ->whereColumn('compras_apelidos.fornecedor_cod', 'pedidos_compra_protheus.c7_fornece')
                        ->whereColumn('compras_apelidos.fornecedor_loja', 'pedidos_compra_protheus.c7_loja')
                        ->whereRaw('UPPER(compras_apelidos.apelido) LIKE ?', [$termo]))
                    ->orWhereExists(fn ($t) => $t->selectRaw('1')->from('compras_pedido_tags')->whereNull('compras_pedido_tags.removido_em')
                        ->whereColumn('compras_pedido_tags.c7_num', 'pedidos_compra_protheus.c7_num')
                        ->whereColumn('compras_pedido_tags.c7_filial', 'pedidos_compra_protheus.c7_filial')
                        ->whereRaw('UPPER(compras_pedido_tags.tag) LIKE ?', [$termo]))
                    ->orWhereIn('fornecedor_id', fn ($f) => $f->select('id')->from('fornecedores')
                        ->whereRaw('UPPER(a2_nome) LIKE ?', [$termo])->orWhereRaw('UPPER(a2_nreduz) LIKE ?', [$termo])
                        ->orWhere('a2_cgc', 'like', $termo))));
        }

        return $consulta->get()->map(function ($p) {
            foreach (['itens', 'encerrados', 'bloqueados', 'rejeitados', 'abertos', 'atrasados'] as $c) {
                $p->{$c} = (int) $p->{$c};
            }
            $p->total = (float) $p->total;
            $p->saldo = (float) $p->saldo;
            $p->c7_filial = rtrim((string) $p->c7_filial);
            $p->c7_num = rtrim((string) $p->c7_num);
            $p->situacao = self::situacao($p);

            return $p;
        });
    }

    /** Situação do pedido pelas contagens dos itens (ver o comentário da classe). */
    public static function situacao(object $p): string
    {
        return match (true) {
            (int) $p->bloqueados > 0 => 'aprovacao',
            (int) $p->abertos > 0 => (int) $p->atrasados > 0 ? 'atrasado' : 'aprovado',
            (int) $p->rejeitados > 0 => 'rejeitado',
            default => 'encerrado',
        };
    }

    /**
     * Quantidade de pedidos e valor de cada cartão. Encerrados só os emitidos no período (os em aberto entram sempre).
     *
     * @return array<string, array{pedidos: int, valor: float}>
     */
    public function cartoes(Collection $pedidos, FiltroPedidosCompra $filtro): array
    {
        $cartoes = [];
        foreach (self::CARTOES as $chave => $c) {
            $doCartao = $this->doCartao($pedidos, $chave, $filtro);
            $cartoes[$chave] = ['pedidos' => $doCartao->count(), 'valor' => (float) $doCartao->sum($c['valor'])];
        }

        return $cartoes;
    }

    /** Pedidos de um cartão (encerrados e rejeitados: só os emitidos no período). */
    public function doCartao(Collection $pedidos, string $cartao, FiltroPedidosCompra $filtro): Collection
    {
        $situacoes = self::CARTOES[$cartao]['situacoes'] ?? [];
        $de = $filtro->de->format('Ymd');
        $ate = $filtro->ate->format('Ymd');

        return $pedidos->filter(fn ($p) => in_array($p->situacao, $situacoes, true)
            && (self::SITUACOES[$p->situacao]['aberto'] || ($p->emissao >= $de && $p->emissao <= $ate)))->values();
    }

    /** Lista paginada do cartão escolhido, com fornecedor e quem precisa aprovar. */
    public function lista(Collection $pedidos, FiltroPedidosCompra $filtro, int $pagina, string $caminho): LengthAwarePaginator
    {
        $lista = $this->doCartao($pedidos, $filtro->cartao, $filtro)
            ->sortBy(fn ($p) => [$p->situacao === 'atrasado' ? 0 : 1, $p->entrega ?: '99999999', $p->emissao, $p->c7_num])->values();
        $pagina = max(1, $pagina);
        $itens = $lista->forPage($pagina, self::POR_PAGINA)->values();

        $fornecedores = $this->fornecedoresDe($itens);
        $aguardando = $this->aguardandoPorPedido($itens->where('situacao', 'aprovacao'));
        foreach ($itens as $p) {
            $chave = $p->c7_filial.'|'.$p->c7_num;
            $p->fornecedor = $fornecedores[$chave] ?? null;
            $p->fornecedor_nome = $p->fornecedor ? trim((string) $p->fornecedor->a2_nome) : 'Fornecedor '.rtrim((string) $p->fornece).' (sem cadastro)';
            $p->aprovadores = $aguardando[$chave] ?? [];
            // C7_CC = origem; C7_CC_DES = destino (informado pelo usuário em 18/12/2026).
            $p->cc_origem = self::ccUnico($p->cco_min, $p->cco_max);
            $p->cc_destino = self::ccUnico($p->ccd_min, $p->ccd_max);
        }
        // Apelidos (fornecedor + produto) dos itens dos pedidos da página.
        $linhas = $this->itensDosPedidos($itens);
        $mapa = (new ApelidosCompras)->mapa($linhas->flatten(1));
        $tags = (new TagsPedidosCompra)->dosPedidos($itens);
        foreach ($itens as $p) {
            $p->apelido_itens = ApelidosCompras::itensParaEditar($linhas->get($p->c7_filial.'|'.$p->c7_num, []), $mapa);
            $p->tags = $tags[TagsPedidosCompra::chave($p->c7_filial, $p->c7_num)] ?? [];
        }
        $descricoes = $this->descricoesCc($itens->flatMap(fn ($p) => [$p->cc_destino, $p->cc_origem])->all());
        foreach ($itens as $p) {
            $p->cc_destino_nome = $descricoes[$p->cc_destino ?? ''] ?? null;
            $p->cc_origem_nome = $descricoes[$p->cc_origem ?? ''] ?? null;
        }

        return new LengthAwarePaginator($itens, $lista->count(), self::POR_PAGINA, $pagina, ['path' => $caminho, 'query' => $filtro->parametros()]);
    }

    /**
     * "Quem pode aprovar": aprovadores (SCR com CR_STATUS 02) dos pedidos aguardando aprovação, com a quantidade, o
     * valor, o mais antigo e os pedidos; o usuário do portal quando o CR_USER é o "ID Protheus" de alguém.
     *
     * @return list<array{aprovador: string, codigo: string, usuario: ?Usuario, pedidos: int, valor: float, desde: string, numeros: list<string>}>
     */
    public function quemPodeAprovar(Collection $pedidos): array
    {
        $chaves = $pedidos->where('situacao', 'aprovacao')->mapWithKeys(fn ($p) => [$p->c7_filial.'|'.$p->c7_num => true]);
        if ($chaves->isEmpty()) {
            return [];
        }
        $linhas = DB::table('pedidos_compra_aprovacoes')->where('cr_status', '02')->get()
            ->filter(fn ($a) => $chaves->has(rtrim((string) $a->cr_filial).'|'.trim((string) $a->cr_num)));
        $usuarios = $this->usuariosProtheus($linhas->pluck('cr_user')->all());

        return $linhas->groupBy(fn ($a) => trim((string) $a->cr_aprov) ?: trim((string) $a->cr_user))
            ->map(function ($grupo, $codigo) use ($usuarios) {
                $primeira = $grupo->first();
                $porPedido = $grupo->unique(fn ($a) => rtrim((string) $a->cr_filial).'|'.trim((string) $a->cr_num));

                return [
                    'aprovador' => trim((string) $primeira->aprovador_nome) ?: 'Aprovador '.$codigo,
                    'codigo' => (string) $codigo,
                    'usuario' => $usuarios[trim((string) $primeira->cr_user)] ?? null,
                    'pedidos' => $porPedido->count(),
                    'valor' => (float) $porPedido->sum('cr_total'),
                    'desde' => (string) $porPedido->min('cr_emissao'),
                    'numeros' => $porPedido->map(fn ($a) => trim((string) $a->cr_num))->sort()->values()->all(),
                ];
            })->sortByDesc('pedidos')->values()->all();
    }

    /**
     * Fornecedor (cadastro sincronizado da SA2) de cada pedido ("filial|número" => Fornecedor): pelo vínculo gravado
     * pela procedure ou, sem ele, pelo C7_FORNECE + C7_LOJA (prefere a filial do pedido, depois a compartilhada).
     *
     * @return array<string, Fornecedor>
     */
    public function fornecedoresDe(Collection $pedidos): array
    {
        $porId = Fornecedor::whereIntegerInRaw('id', $pedidos->pluck('fornecedor_id')->filter()->map(fn ($i) => (int) $i)->unique()->all())
            ->get()->keyBy(fn ($f) => (int) $f->id);
        $semVinculo = $pedidos->filter(fn ($p) => ! $p->fornecedor_id || ! $porId->has((int) $p->fornecedor_id));
        $porCodigo = $semVinculo->isEmpty() ? collect() : Fornecedor::whereIn('a2_cod', $semVinculo->map(fn ($p) => rtrim((string) $p->fornece))->unique()->values()->all())
            ->get()->groupBy(fn ($f) => rtrim((string) $f->a2_cod).'|'.rtrim((string) $f->a2_loja));

        $mapa = [];
        foreach ($pedidos as $p) {
            $f = $p->fornecedor_id ? $porId->get((int) $p->fornecedor_id) : null;
            if (! $f) {
                $f = ($porCodigo->get(rtrim((string) $p->fornece).'|'.rtrim((string) $p->loja)) ?? collect())
                    ->sortBy(fn ($c) => match (true) {
                        rtrim((string) $c->a2_filial) === $p->c7_filial => 0,
                        rtrim((string) $c->a2_filial) === '' => 1,
                        str_starts_with($p->c7_filial, rtrim((string) $c->a2_filial)) => 2,
                        default => 3,
                    })->first();
            }
            if ($f) {
                $mapa[$p->c7_filial.'|'.$p->c7_num] = $f;
            }
        }

        return $mapa;
    }

    /** Um só centro de custo nos itens = o código; vários = "varios"; nenhum = null. */
    private static function ccUnico(?string $min, ?string $max): ?string
    {
        $min = trim((string) $min);
        $max = trim((string) $max);
        if ($max === '') {
            return null;
        }

        // Itens sem CC não contam como "outro" centro de custo.
        return $min === $max || $min === '' ? $max : 'varios';
    }

    /**
     * Itens (fornecedor, loja, produto, descrição) dos pedidos dados, por "filial|número".
     *
     * @return Collection<string, Collection<int, object>>
     */
    public function itensDosPedidos(Collection $pedidos): Collection
    {
        if ($pedidos->isEmpty()) {
            return collect();
        }
        $chaves = $pedidos->mapWithKeys(fn ($p) => [rtrim((string) $p->c7_filial).'|'.rtrim((string) $p->c7_num) => true]);
        $linhas = collect();
        foreach ($pedidos->pluck('c7_num')->unique()->chunk(500) as $bloco) {
            $linhas = $linhas->merge(DB::table('pedidos_compra_protheus')->whereIn('c7_num', $bloco->values()->all())
                ->orderBy('c7_item')->get(['c7_filial', 'c7_num', 'c7_fornece', 'c7_loja', 'c7_produto', 'c7_descri']));
        }

        return $linhas->groupBy(fn ($i) => rtrim((string) $i->c7_filial).'|'.rtrim((string) $i->c7_num))
            ->filter(fn ($g, $chave) => $chaves->has($chave));
    }

    /** @return array<string, string> código do CC => descrição (cadastro de centros de custo, cópia da CTT) */
    public function descricoesCc(array $codigos): array
    {
        $codigos = array_values(array_unique(array_filter(array_map(fn ($c) => trim((string) $c), $codigos), fn ($c) => $c !== '' && $c !== 'varios')));
        if ($codigos === []) {
            return [];
        }

        return DB::table('centros_custo')->whereIn('ctt_custo', $codigos)->where('d_e_l_e_t_', '<>', '*')
            ->get(['ctt_custo', 'ctt_desc01'])
            ->mapWithKeys(fn ($c) => [rtrim((string) $c->ctt_custo) => rtrim((string) $c->ctt_desc01)])->all();
    }

    /** Pedido (filial opcional): itens, fornecedor, aprovações (alçada) e situação. */
    public function pedido(string $filial, string $numero): ?array
    {
        $itens = DB::table('pedidos_compra_protheus')->where('c7_num', $numero)
            ->when($filial !== '', fn ($q) => $q->where('c7_filial', $filial))->orderBy('c7_item')->get();
        if ($itens->isEmpty()) {
            return null;
        }
        $filial = rtrim((string) $itens->first()->c7_filial);
        $itens = $itens->where('c7_filial', $itens->first()->c7_filial)->values();
        $filtro = FiltroPedidosCompra::padrao();
        $resumo = $this->pedidos($filtro->com(['busca' => $numero, 'de' => CarbonImmutable::create(1900, 1, 1, 0, 0, 0, self::fuso())]))
            ->first(fn ($p) => $p->c7_filial === $filial && $p->c7_num === $numero);
        $fornecedor = $resumo ? ($this->fornecedoresDe(collect([$resumo]))[$filial.'|'.$numero] ?? null) : null;
        $ccs = $this->descricoesCc(array_merge($itens->pluck('c7_cc')->all(), $itens->pluck('c7_cc_des')->all()));
        $apelidos = (new ApelidosCompras)->mapa($itens);
        $apelidoItens = ApelidosCompras::itensParaEditar($itens, $apelidos);
        $aprovacoes = DB::table('pedidos_compra_aprovacoes')->where('cr_filial', $filial)->where('cr_num', $numero)
            ->orderBy('cr_nivel')->orderBy('cr_aprov')->get();
        $usuarios = $this->usuariosProtheus($aprovacoes->pluck('cr_user')->all());

        $tags = (new TagsPedidosCompra)->dosPedidos([(object) ['c7_filial' => $filial, 'c7_num' => $numero]])[TagsPedidosCompra::chave($filial, $numero)] ?? [];

        return compact('itens', 'filial', 'fornecedor', 'aprovacoes', 'usuarios', 'resumo', 'ccs', 'apelidos', 'apelidoItens', 'tags') + ['numero' => $numero];
    }

    /** Situação de um item (para a tabela de itens do pedido). */
    public static function situacaoItem(object $i, ?string $hoje = null): string
    {
        $hoje ??= CarbonImmutable::now(self::fuso())->format('Ymd');
        if (trim((string) $i->c7_residuo) !== '' || trim((string) $i->c7_encer) === 'E' || (float) $i->c7_quje >= (float) $i->c7_quant) {
            return 'encerrado';
        }

        return match (trim((string) $i->c7_conapro)) {
            'B' => 'aprovacao',
            'R' => 'rejeitado',
            default => trim((string) $i->c7_datprf) !== '' && $i->c7_datprf < $hoje ? 'atrasado' : 'aprovado',
        };
    }

    /** Aprovadores com CR_STATUS 02 de cada pedido ("filial|número" => nomes). */
    private function aguardandoPorPedido(Collection $pedidos): array
    {
        if ($pedidos->isEmpty()) {
            return [];
        }
        $numeros = $pedidos->pluck('c7_num')->unique()->values();
        $mapa = [];
        foreach ($numeros->chunk(500) as $bloco) {
            DB::table('pedidos_compra_aprovacoes')->where('cr_status', '02')->whereIn('cr_num', $bloco->all())->get()
                ->each(function ($a) use (&$mapa) {
                    $mapa[rtrim((string) $a->cr_filial).'|'.trim((string) $a->cr_num)][] = trim((string) $a->aprovador_nome) ?: 'Aprovador '.trim((string) $a->cr_aprov);
                });
        }

        return array_map(fn ($nomes) => array_values(array_unique($nomes)), $mapa);
    }

    /** @return array<string, Usuario> CR_USER => usuário do portal com esse "ID Protheus". */
    private function usuariosProtheus(array $codigos): array
    {
        $codigos = array_values(array_unique(array_filter(array_map(fn ($c) => trim((string) $c), $codigos))));
        if ($codigos === []) {
            return [];
        }

        return Usuario::whereIn('id_protheus', $codigos)->get()->keyBy(fn ($u) => trim((string) $u->id_protheus))->all();
    }
}
