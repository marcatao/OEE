<?php

namespace App\Services\Ferramentaria;

use App\Models\Ferramentaria\ComponenteFerramentaria;
use App\Models\Ferramentaria\EtapaFerramentaria;
use App\Models\Ferramentaria\LoteFerramentaria;
use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\Mantenedor;
use App\Models\Manutencao\OrdemServico;
use App\Models\Usuario;
use App\Services\Manutencao\FilaApontamento;
use App\Support\AcessoOs;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Painel TV - Ferramentaria — "SISTEMA DE APONTAMENTOS KANBAN" (pedidos do usuário em 17/12/2026): uma coluna por etapa
 * ATIVA (na ordem do cadastro) e um CARD POR LOTE de peças, na coluna da etapa do lote, pela prioridade do componente
 * (1 primeiro; os lotes do mesmo componente juntos). Componente dividido em mais de um lote = a MESMA cor de borda em todos
 * os cards dele (8 cores, pelo id) + selo "2/4 pç". Lote concluído sai do painel. "Rodando" = alguém com apontamento de
 * horas aberto no lote (ou, nos apontamentos de antes dos lotes, no componente).
 * Pop-ups no próprio painel (18/12/2026, prévia aprovada): cada card leva os dados do lote em JSON (`cartao`) — START
 * (quem vai apontar + lote → os.apontamentos.iniciar) e, no card com apontamento aberto, o encerramento ("Encerrar horas"
 * → os.apontamentos.encerrar; "Passar peças para outra etapa" → ferramentaria.lotes.passar). "Quem vai apontar" =
 * `quem`: o "Apontar como" do FilaApontamento (o próprio e, para quem aprova OS, os outros) só com os da Ferramentaria.
 * 21/12/2026 (prévia aprovada): START de quem JÁ aponta em qualquer OS = erro no próprio pop-up (`apontando` de cada
 * pessoa da lista; o servidor confere de novo com a mesma frase, `mensagemJaApontando`); o OK do card abre o pop-up
 * (Quem → "Encerrar horas" com "Concluir a OS" ou "Passar peças", que reinicia o apontamento na etapa nova).
 */
class PainelFerramentaria
{
    public const CORES = 8;

    public function __construct(private readonly LotesFerramentaria $lotes) {}

    /**
     * @return array{etapas: Collection, colunas: array<int, Collection>, rodando: array<int, true>, agora: CarbonImmutable,
     *               total: int, cores: array<int, int>, pecasTotais: array<int, int>, prioridades: array<int, ?string>}
     */
    public function dados(?Usuario $usuario = null): array
    {
        $etapas = EtapaFerramentaria::withoutGlobalScopes()->ativas()->naOrdem()->get();
        $itens = ComponenteFerramentaria::validos()->whereNull('concluido_em')->whereNotNull('ordem_servico_id')
            ->whereHas('ordemServico', fn ($q) => $q->withoutGlobalScopes()->where('unidade', 'ferramentaria')->whereIn('status', OrdemServico::STATUS_ABERTOS))
            ->with(['componente', 'etapas.etapa', 'lotes', 'ordemServico'])
            ->orderBy('prioridade')->orderBy('id')->get();
        $this->lotes->garantirTodos($itens);
        $itens->each(fn ($i) => $i->loadMissing('lotes'));
        $porItem = $itens->keyBy('id');
        $cards = LoteFerramentaria::ativos()->whereNull('concluido_em')->whereIn('ferr_componente_id', $itens->pluck('id')->all())
            ->whereIn('etapa_atual_id', $etapas->pluck('id')->all())->with('etapaAtual')->get()
            ->each(fn ($l) => $l->setRelation('item', $porItem[(int) $l->ferr_componente_id]))
            ->sortBy(fn ($l) => sprintf('%03d-%09d-%09d', (int) $l->item->prioridade, (int) $l->ferr_componente_id, (int) $l->id))->values();
        $rodando = [];
        $abertos = [];
        ApontamentoHoras::whereNull('fim')->where(fn ($q) => $q->whereIn('ferr_lote_id', $cards->pluck('id')->all())
            ->orWhere(fn ($s) => $s->whereNull('ferr_lote_id')->whereIn('ordem_componente_id', $itens->pluck('ordem_componente_id')->filter()->all())))
            ->with(['mantenedor' => fn ($q) => $q->withoutGlobalScopes()])->orderBy('inicio')
            ->get(['id', 'mantenedor_id', 'inicio', 'ferr_lote_id', 'ordem_componente_id'])
            ->each(function ($a) use (&$rodando, &$abertos, $cards) {
                foreach ($cards as $l) {
                    if ($a->ferr_lote_id ? (int) $a->ferr_lote_id === (int) $l->id : (int) $a->ordem_componente_id === (int) $l->item->ordem_componente_id) {
                        $rodando[(int) $l->id] = true;
                        $abertos[(int) $l->id][] = $a;
                    }
                }
            });
        // Cor e selo só para o componente que está em mais de um lote (os concluídos contam: as peças estão divididas).
        $cores = [];
        $pecasTotais = [];
        foreach ($itens as $item) {
            if ($item->lotes->count() > 1) {
                $cores[(int) $item->id] = ((int) $item->id % self::CORES) + 1;
                $pecasTotais[(int) $item->id] = (int) $item->quantidade;
            }
        }
        $colunas = [];
        foreach ($etapas as $e) {
            $colunas[(int) $e->id] = $cards->filter(fn ($l) => (int) $l->etapa_atual_id === (int) $e->id)->values();
        }
        $prioridades = $usuario && ComponentesFerramentaria::gerePrioridades($usuario) ? app(ComponentesFerramentaria::class)->listaPrioridades() : [];

        $quem = $usuario ? self::quemPodeApontar($usuario) : collect();
        // Quem da lista já está apontando (em QUALQUER OS): o START dele mostra o erro no pop-up.
        $rodandoQuem = $quem->isEmpty() ? collect() : ApontamentoHoras::whereNull('fim')->whereIn('mantenedor_id', $quem->pluck('id')->all())->get()->keyBy(fn ($a) => (int) $a->mantenedor_id);
        $eu = $usuario ? AcessoOs::mantenedorDo($usuario) : null;
        $porOs = [];
        $dadosCards = [];
        foreach ($cards as $l) {
            $os = $l->item->ordemServico;
            $porOs[(int) $os->id] ??= $usuario ? [AcessoOs::podeExecutar($usuario, $os), AcessoOs::podeAprovar($usuario, $os)] : [false, false];
            $dadosCards[(int) $l->id] = $this->cartao($l, $abertos[(int) $l->id] ?? [], $porOs[(int) $os->id], (int) ($pecasTotais[(int) $l->ferr_componente_id] ?? $l->quantidade));
        }

        return ['etapas' => $etapas, 'colunas' => $colunas, 'rodando' => $rodando, 'total' => $cards->count(), 'cores' => $cores,
            'pecasTotais' => $pecasTotais, 'prioridades' => $prioridades, 'agora' => CarbonImmutable::now(config('oee.fuso_exibicao')),
            'abertos' => $abertos, 'dadosCards' => $dadosCards,
            'quem' => $quem->map(fn (Mantenedor $m) => ['id' => (int) $m->id, 'nome' => $m->nomeExibicao(),
                'apontando' => isset($rodandoQuem[(int) $m->id]) ? self::mensagemJaApontando($rodandoQuem[(int) $m->id], $m->nomeExibicao()) : null])->values()->all(),
            'meuMantenedorId' => $eu ? (int) $eu->id : null];
    }

    /**
     * "Quem vai apontar" do START: o "Apontar como" do Apontar horas (FilaApontamento::opcoes — o próprio e, para quem
     * aprova OS, os mantenedores ativos das mesmas áreas), só os da Ferramentaria (unidade ou área executante). O próprio
     * usuário sempre primeiro (padrão).
     *
     * @return Collection<int, Mantenedor>
     */
    public static function quemPodeApontar(Usuario $usuario): Collection
    {
        $eu = AcessoOs::mantenedorDo($usuario);

        return FilaApontamento::opcoes($usuario)
            ->each(fn (Mantenedor $m) => $m->loadMissing('areas'))
            ->filter(fn (Mantenedor $m) => ($eu && (int) $m->id === (int) $eu->id) || in_array($m->unidade, ['ferramentaria', 'ambos'], true)
                || $m->areas->contains(fn ($a) => $a->unidade === 'ferramentaria'))
            ->values();
    }

    /**
     * "<nome> já está apontando na OS <nº> — <componente>. Para encerrar as horas ou concluir, use o OK dessa OS."
     * (pedido do usuário em 21/12/2026). Componente = o do lote/componente do apontamento; sem ele, o título da OS.
     */
    public static function mensagemJaApontando(ApontamentoHoras $a, string $nome): string
    {
        $os = OrdemServico::withoutGlobalScopes()->find($a->ordem_servico_id);
        $item = $a->ferr_lote_id ? LoteFerramentaria::find($a->ferr_lote_id)?->item : null;
        $item ??= $a->ordem_componente_id ? ComponenteFerramentaria::where('ordem_componente_id', $a->ordem_componente_id)->first() : null;
        $oque = $item?->nome() ?: (string) ($os?->titulo ?: 'sem componente');

        return "{$nome} já está apontando na OS ".str_pad((string) $a->ordem_servico_id, 6, '0', STR_PAD_LEFT)." — {$oque}. Para encerrar as horas ou concluir, use o OK dessa OS.";
    }

    /**
     * Dados do card para os pop-ups (JSON no atributo do card).
     *
     * @param  list<ApontamentoHoras>  $abertos
     * @param  array{0: bool, 1: bool}  $acesso  [executa a OS, aponta pelos outros]
     */
    private function cartao(LoteFerramentaria $l, array $abertos, array $acesso, int $pecasTotal): array
    {
        $item = $l->item;
        $os = $item->ordemServico;
        [$destinos, $padrao] = $this->lotes->opcoesDoOk($item, $l);
        $fuso = config('oee.fuso_exibicao');

        return [
            'lote' => (int) $l->id,
            'os' => str_pad((string) $os->id, 6, '0', STR_PAD_LEFT),
            'descricao' => (string) ($os->titulo ?: mb_strimwidth((string) $os->descricao, 0, 140, '…')),
            'componente' => $item->nome(),
            'foto' => $item->imagem_caminho ? route('ferramentaria.componentes.imagem', $item->id) : null,
            'etapa' => (string) ($l->etapaAtual?->nome ?? ''),
            'pecas' => (int) $l->quantidade,
            'pecasTotal' => $pecasTotal,
            'estado' => (string) $l->estado,
            'iniciar' => route('os.apontamentos.iniciar', $os->id),
            'passar' => route('ferramentaria.lotes.passar', $l->id),
            'executa' => $acesso[0],
            'outros' => $acesso[1],
            'destinos' => $destinos->map(fn ($e) => ['id' => (int) $e->etapa_id, 'nome' => (string) $e->etapa?->nome])->values()->all(),
            'padrao' => $padrao,
            'abertos' => collect($abertos)->map(fn (ApontamentoHoras $a) => [
                'mantenedor' => (int) $a->mantenedor_id,
                'nome' => $a->mantenedor?->nomeExibicao() ?? 'Mantenedor',
                'desde' => $a->inicio->setTimezone($fuso)->format('H:i'),
                'desdeTs' => $a->inicio->getTimestamp(),
                'encerrar' => route('os.apontamentos.encerrar', $a->id),
            ])->values()->all(),
        ];
    }
}
