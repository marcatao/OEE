<?php

namespace App\Http\Controllers\Ferramentaria;

use App\Http\Controllers\Controller;
use App\Models\Ferramentaria\ComponenteFerramentaria;
use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Services\Ferramentaria\ComponentesFerramentaria;
use App\Services\Manutencao\FluxoOrdemServico;
use App\Support\AcessoFerramentaria;
use App\Support\AcessoOs;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Controles do componente da OS da Ferramentaria (tela da OS e Apontar horas; pedido do usuário em 17/12/2026): estado,
 * etapa atual, prioridade e "Concluir etapa" — regra única ComponentesFerramentaria. Estado e etapa: quem executa a OS;
 * prioridade: os Gestores de Projetos e da Ferramentaria. Volta para a tela de onde veio (`voltar`).
 */
class ComponenteKanbanController extends Controller
{
    public function __construct(private readonly ComponentesFerramentaria $servico) {}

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

    public function estado(Request $request, int $item): RedirectResponse
    {
        $c = $this->buscar($request, $item, false);
        $dados = $request->validate(['estado' => ['required', 'in:'.implode(',', array_keys(ComponenteFerramentaria::ESTADOS))]]);
        $this->servico->mudarEstado($c, $dados['estado'], $request->user());

        return $this->voltar($request, $c, 'Estado de '.$c->nome().': '.$c->rotuloEstado().'.');
    }

    public function etapa(Request $request, int $item): RedirectResponse
    {
        $c = $this->buscar($request, $item, false);
        $dados = $request->validate(['etapa_atual_id' => ['required', 'integer']]);
        $this->servico->mudarEtapaAtual($c, (int) $dados['etapa_atual_id'], $request->user());

        return $this->voltar($request, $c, 'Etapa atual de '.$c->nome().' alterada.');
    }

    public function prioridade(Request $request, int $item): RedirectResponse
    {
        $c = $this->buscar($request, $item, true);
        $dados = $request->validate(['prioridade' => ['required', 'integer', 'min:1', 'max:'.ComponenteFerramentaria::PRIORIDADE_MAX]]);
        $this->servico->mudarPrioridade($c, (int) $dados['prioridade'], $request->user());

        return $this->voltar($request, $c, 'Prioridade de '.$c->nome().': '.$c->fresh()->prioridade.'.');
    }

    /**
     * "Concluir etapa": encerra antes o apontamento aberto de QUEM conclui neste componente (com a descrição, se veio) e
     * só conclui se ninguém mais estiver apontando nele.
     */
    public function concluirEtapa(Request $request, int $item): RedirectResponse
    {
        $c = $this->buscar($request, $item, false);
        $meu = AcessoOs::mantenedorDo($request->user());
        $mantenedorId = $request->integer('mantenedor_id') ?: $meu?->id;
        if ($mantenedorId && $c->ordem_componente_id) {
            $aberto = ApontamentoHoras::where('ordem_componente_id', $c->ordem_componente_id)->where('mantenedor_id', $mantenedorId)->whereNull('fim')->first();
            // Só encerra o apontamento alheio quem aponta pelos outros (mesma regra do Apontar horas).
            if ($aberto && ((int) $mantenedorId === (int) $meu?->id || AcessoOs::podeAprovar($request->user(), $c->ordemServico))) {
                $outros = ApontamentoHoras::where('ordem_componente_id', $c->ordem_componente_id)->whereNull('fim')->where('id', '<>', $aberto->id)->exists();
                if (! $outros) {
                    app(FluxoOrdemServico::class)->encerrarApontamento($aberto, trim((string) $request->input('descricao')) ?: null);
                }
            }
        }
        $this->servico->concluirEtapa($c, $request->user());
        $c->refresh()->load('etapas.etapa', 'etapaAtual');

        return $this->voltar($request, $c, $c->concluido_em ? $c->nome().': todas as etapas concluídas.'
            : $c->nome().': etapa concluída, agora em '.$c->etapaAtual?->nome.' ('.$c->etapasConcluidas().' de '.$c->totalEtapas().').');
    }

    private function buscar(Request $request, int $item, bool $prioridade): ComponenteFerramentaria
    {
        $c = ComponenteFerramentaria::validos()->with(['componente', 'ordemServico'])->findOrFail($item);
        $os = $c->ordemServico;
        abort_unless($os && AcessoOs::filtrar(OrdemServico::query(), $request->user())->whereKey($os->id)->exists(), 404);
        $pode = $prioridade ? ComponentesFerramentaria::podeMudarPrioridade($request->user(), $c) : ComponentesFerramentaria::podeMexer($request->user(), $c);
        abort_unless($pode, 403, $prioridade ? 'Só os Gestores de Projetos e da Ferramentaria mudam a prioridade.' : 'Só quem executa esta OS mexe no componente.');

        return $c;
    }

    private function voltar(Request $request, ComponenteFerramentaria $c, string $mensagem): RedirectResponse
    {
        $destino = $request->input('voltar') === 'apontar'
            ? route('os.minhas', array_filter(['ordem' => $c->ordem_servico_id, 'componente' => $c->id, 'mantenedor' => $request->integer('mantenedor_id') ?: null]))
            : route('os.ordens.show', $c->ordem_servico_id).'#componentes';

        return redirect($destino)->with('ok', $mensagem);
    }
}
