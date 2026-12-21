<?php

namespace App\Http\Controllers\Ferramentaria;

use App\Http\Controllers\Controller;
use App\Models\Ferramentaria\ComponenteFerramentaria;
use App\Models\Ferramentaria\LoteFerramentaria;
use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Services\Ferramentaria\ComponentesFerramentaria;
use App\Services\Ferramentaria\LotesFerramentaria;
use App\Services\Manutencao\FluxoOrdemServico;
use App\Support\AcessoFerramentaria;
use App\Support\AcessoOs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Controles do componente da OS da Ferramentaria (tela da OS, Apontar horas e Painel TV; pedidos do usuário em 17/12/2026):
 * prioridade (regra ComponentesFerramentaria: Gestores e Administrador de Ferramentaria) e os LOTES de peças — estado,
 * dividir e OK (regra LotesFerramentaria: quem executa a OS). Volta para a tela de onde veio (`voltar`).
 */
class ComponenteKanbanController extends Controller
{
    public function __construct(private readonly ComponentesFerramentaria $servico, private readonly LotesFerramentaria $lotes) {}

    /** Imagem do componente: quem vê a SS/OS, ou quem abre o painel da Ferramentaria. */
    public function imagem(Request $request, int $item): Response
    {
        $c = ComponenteFerramentaria::findOrFail($item);
        $u = $request->user();
        $vePainel = AcessoFerramentaria::pode($u, 'ferr_painel');
        if (! $vePainel) {
            AcessoOs::filtrar(SolicitacaoServico::query(), $u)->findOrFail($c->solicitacao_id);
        }
        abort_unless($c->imagem_caminho && Storage::disk('local')->exists($c->imagem_caminho), 404, 'Imagem não encontrada neste servidor.');
        $resposta = response()->file(Storage::disk('local')->path($c->imagem_caminho), ['Content-Type' => $c->imagem_mime ?: 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=86400']);
        $nome = (string) ($c->imagem_nome ?: 'imagem.jpg');
        $resposta->setContentDisposition('inline', str_replace(['/', '\\'], '-', $nome), preg_replace('/[^A-Za-z0-9._ -]/', '_', Str::ascii($nome)) ?: 'imagem.jpg');

        return $resposta;
    }

    /** Prioridade do componente (Gestores e Administrador de Ferramentaria). */
    public function prioridade(Request $request, int $item): RedirectResponse
    {
        $c = $this->buscar($request, $item, true);
        $dados = $request->validate(['prioridade' => ['required', 'integer', 'min:1', 'max:'.ComponenteFerramentaria::PRIORIDADE_MAX]]);
        $this->servico->mudarPrioridade($c, (int) $dados['prioridade'], $request->user());

        return $this->voltar($request, $c, 'Prioridade de '.$c->nome().': '.$c->fresh()->prioridade.'.');
    }

    /** Estado do lote (Andamento, Pendente, Parado ou Concluído). */
    public function loteEstado(Request $request, int $lote): RedirectResponse
    {
        [$l, $c] = $this->buscarLote($request, $lote);
        $dados = $request->validate(['estado' => ['required', 'in:'.implode(',', array_keys(LoteFerramentaria::ESTADOS))]]);
        $this->lotes->mudarEstado($l, $dados['estado'], $request->user());

        return $this->voltar($request, $c, $c->nome().': lote de '.$l->rotuloPecas().' '.mb_strtolower(LoteFerramentaria::ESTADOS[$dados['estado']]).'.', $l->id);
    }

    /** "Dividir lote": N peças para outra etapa do roteiro. */
    public function dividir(Request $request, int $lote): RedirectResponse
    {
        [$l, $c] = $this->buscarLote($request, $lote);
        $dados = $request->validate(['quantidade' => ['required', 'integer', 'min:1'], 'etapa_id' => ['required', 'integer']],
            ['quantidade.required' => 'Informe quantas peças saem do lote.', 'etapa_id.required' => 'Escolha a etapa.']);
        $novo = $this->lotes->dividir($l, (int) $dados['quantidade'], (int) $dados['etapa_id'], $request->user());

        return $this->voltar($request, $c, $c->nome().': '.$dados['quantidade'].' pç foram para '.($novo->etapaAtual?->nome ?? 'a etapa escolhida').'.', $novo->id);
    }

    /**
     * OK do lote: encerra antes o apontamento aberto de QUEM dá o OK neste lote (com a descrição, se veio) e só conclui a
     * etapa se ninguém mais estiver apontando nele.
     */
    public function ok(Request $request, int $lote): RedirectResponse
    {
        [$l, $c] = $this->buscarLote($request, $lote);
        $dados = $request->validate(['proxima_etapa_id' => ['nullable', 'integer'], 'descricao' => ['nullable', 'string', 'max:1000']]);
        $this->encerrarDoMantenedor($request, $l, $c, $dados['descricao'] ?? null, true);
        $de = $l->etapaAtual?->nome;
        $this->lotes->ok($l, isset($dados['proxima_etapa_id']) ? (int) $dados['proxima_etapa_id'] : null, $request->user());
        $l->refresh();
        $c->refresh();

        return $this->voltar($request, $c, $c->concluido_em ? $c->nome().': todas as peças concluíram o roteiro.'
            : $c->nome().": {$de} concluída para ".$l->rotuloPecas().($l->etapa_atual_id ? ', agora em '.$l->etapaAtual?->nome : ' — lote concluído').'.', $l->juntado_no_id ?? $l->id);
    }

    /**
     * "Passar peças para outra etapa" (pop-up de encerramento do Painel TV, 18/12/2026): encerra o apontamento de quem foi
     * escolhido neste lote e dá o OK em `quantidade` peças (todas = o lote inteiro; menos = só elas vão, o resto fica).
     */
    public function passar(Request $request, int $lote): RedirectResponse|JsonResponse
    {
        [$l, $c] = $this->buscarLote($request, $lote);
        // Pelo pop-up do OK do Painel TV (21/12/2026): descrição obrigatória e o apontamento de quem passou as peças
        // RECOMEÇA sozinho no lote da etapa nova (`reiniciar`).
        $doPainel = $request->input('voltar') === 'painel';
        $dados = $request->validate(['quantidade' => ['required', 'integer', 'min:1', 'max:'.$l->quantidade], 'proxima_etapa_id' => ['nullable', 'integer'],
            'descricao' => [$doPainel ? 'required' : 'nullable', 'string', 'max:1000']], ['quantidade.required' => 'Informe quantas peças passam.',
                'quantidade.max' => 'O lote tem '.$l->rotuloPecas().'.', 'descricao.required' => 'Descreva o serviço feito.']);
        $quantidade = (int) $dados['quantidade'];
        $todas = $quantidade === (int) $l->quantidade;
        $de = $l->etapaAtual?->nome;
        // Numa transação: OK recusado (etapa, quantidade, outra pessoa apontando) = o apontamento também não é encerrado.
        $reiniciado = null;
        DB::transaction(function () use ($request, $l, $c, $dados, $todas, $quantidade, &$reiniciado) {
            $encerrado = $this->encerrarDoMantenedor($request, $l, $c, $dados['descricao'] ?? null, $todas);
            $destino = $this->lotes->ok($l, isset($dados['proxima_etapa_id']) ? (int) $dados['proxima_etapa_id'] : null, $request->user(), $quantidade);
            if ($request->boolean('reiniciar') && $encerrado && $destino) {
                $mantenedor = $encerrado->mantenedor()->withoutGlobalScopes()->first();
                app(FluxoOrdemServico::class)->iniciarApontamento($c->ordemServico, $mantenedor, $request->user(), (int) $c->ordem_componente_id ?: null, (int) $destino->id);
                $reiniciado = $mantenedor->nomeExibicao().' continua apontando, agora em '.($destino->etapaAtual?->nome ?? 'a etapa nova').'.';
            }
        });
        $c->refresh();
        $mensagem = ($c->concluido_em ? $c->nome().': todas as peças concluíram o roteiro.' : $c->nome().": {$quantidade} pç concluíram {$de}.")
            .($reiniciado ? ' '.$reiniciado : '');
        if ($doPainel && $request->expectsJson()) {
            return response()->json(['ok' => true, 'mensagem' => $mensagem]);
        }

        return $this->voltar($request, $c, $mensagem);
    }

    /**
     * Encerra o apontamento aberto de quem foi escolhido (`mantenedor_id`; padrão = o próprio) neste lote, com a descrição.
     * O alheio só quem aponta pelos outros (mesma regra do Apontar horas). $soSemOutros: só encerra se ninguém mais estiver
     * apontando no lote (o OK do lote inteiro, que recusa nesse caso, não deve encerrar à toa).
     */
    private function encerrarDoMantenedor(Request $request, LoteFerramentaria $l, ComponenteFerramentaria $c, ?string $descricao, bool $soSemOutros): ?ApontamentoHoras
    {
        $meu = AcessoOs::mantenedorDo($request->user());
        $mantenedorId = $request->integer('mantenedor_id') ?: $meu?->id;
        if (! $mantenedorId) {
            return null;
        }
        $aberto = $this->lotes->apontando($l, $c)->firstWhere('mantenedor_id', $mantenedorId);
        if ($aberto && ((int) $mantenedorId === (int) $meu?->id || AcessoOs::podeAprovar($request->user(), $c->ordemServico))
            && (! $soSemOutros || $this->lotes->apontando($l, $c, (int) $mantenedorId)->isEmpty())) {
            app(FluxoOrdemServico::class)->encerrarApontamento($aberto, trim((string) $descricao) ?: 'OK da etapa '.$l->etapaAtual?->nome);

            return $aberto;
        }

        return null;
    }

    private function buscar(Request $request, int $item, bool $prioridade): ComponenteFerramentaria
    {
        $c = ComponenteFerramentaria::validos()->with(['componente', 'ordemServico'])->findOrFail($item);
        $os = $c->ordemServico;
        abort_unless($os && AcessoOs::filtrar(OrdemServico::query(), $request->user())->whereKey($os->id)->exists(), 404);
        $pode = $prioridade ? ComponentesFerramentaria::podeMudarPrioridade($request->user(), $c) : ComponentesFerramentaria::podeMexer($request->user(), $c);
        abort_unless($pode, 403, $prioridade ? 'Só os Gestores de Projetos e da Ferramentaria e o Administrador de Ferramentaria mudam a prioridade.' : 'Só quem executa esta OS mexe nos lotes do componente.');

        return $c;
    }

    /** @return array{0: LoteFerramentaria, 1: ComponenteFerramentaria} */
    private function buscarLote(Request $request, int $lote): array
    {
        $l = LoteFerramentaria::ativos()->findOrFail($lote);

        return [$l, $this->buscar($request, (int) $l->ferr_componente_id, false)];
    }

    /** Volta para a tela de onde veio: OS (padrão), Apontar horas ou o Painel TV. */
    private function voltar(Request $request, ComponenteFerramentaria $c, string $mensagem, ?int $loteId = null): RedirectResponse
    {
        $destino = match ($request->input('voltar')) {
            'apontar' => route('os.minhas', array_filter(['ordem' => $c->ordem_servico_id, 'componente' => $c->id, 'lote' => $loteId,
                'mantenedor' => $request->integer('mantenedor_id') ?: null])),
            'painel' => route('ferramentaria.painel'),
            default => route('os.ordens.show', $c->ordem_servico_id).($loteId ? '#lote-'.$loteId : '#componentes'),
        };

        // No painel a mensagem tem chave própria (a TV não mostra avisos de outras telas).
        return redirect($destino)->with($request->input('voltar') === 'painel' ? 'painel_ok' : 'ok', $mensagem);
    }
}
