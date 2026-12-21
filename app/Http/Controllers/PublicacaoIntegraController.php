<?php

namespace App\Http\Controllers;

use App\Models\Integra\Curtida;
use App\Models\Integra\Postagem;
use App\Models\Integra\PostagemPortal;
use App\Models\Integra\Tag;
use App\Models\Integra\TagDesativada;
use App\Models\Integra\Visualizacao;
use App\Models\Usuario;
use App\Services\Integra\AcessoIntegra;
use App\Services\Integra\CegonhaIntegra;
use App\Services\Integra\DeParaIntegra;
use App\Services\Integra\HtmlPostagem;
use App\Services\Integra\MuralIntegra;
use App\Services\Integra\PublicacaoIntegra;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Integra › publicação (fase 4): Minhas postagens, editor (rascunho automático, imagens, público, assunto, publicar ou
 * agendar), excluir, fixar, assuntos (tags) e quem viu/curtiu. Regras em App\Services\Integra\PublicacaoIntegra e
 * AcessoIntegra (permissões `integra_publicar` e `integra_moderar`).
 */
class PublicacaoIntegraController extends Controller
{
    public const SITUACOES = ['todas' => 'Todas', 'rascunho' => 'Rascunhos', 'agendada' => 'Agendadas', 'publicada' => 'Publicadas'];

    public function __construct(private readonly PublicacaoIntegra $publicacao, private readonly AcessoIntegra $acesso) {}

    public function minhas(Request $request): View
    {
        $u = $request->user();
        $moderador = $this->acesso->podeModerar($u);
        $situacao = array_key_exists((string) $request->query('situacao'), self::SITUACOES) ? (string) $request->query('situacao') : 'todas';
        $todas = $moderador && $request->query('de') === 'todos';
        $agendadas = PostagemPortal::query()->select('id_post')->where('publicar_em', '>', now());

        $q = Postagem::query()->with(['tag', 'portal', 'autor', 'publicos.grupo'])
            ->withCount(['curtidas', 'visualizacoes', 'comentarios' => fn ($c) => $c->visiveis()])
            ->when(! $todas, fn (Builder $w) => $w->where('AUTOR', $u->id)->whereIn('STATUS', [Postagem::RASCUNHO, Postagem::PUBLICADA]))
            ->when($todas, fn (Builder $w) => $w->where(fn ($s) => $s->where('STATUS', Postagem::PUBLICADA)
                ->orWhere(fn ($r) => $r->where('STATUS', Postagem::RASCUNHO)->where('AUTOR', $u->id))))
            ->when($situacao === 'rascunho', fn (Builder $w) => $w->where('STATUS', Postagem::RASCUNHO))
            ->when($situacao === 'agendada', fn (Builder $w) => $w->where('STATUS', Postagem::PUBLICADA)->whereIn('ID_POST', $agendadas))
            ->when($situacao === 'publicada', fn (Builder $w) => $w->where('STATUS', Postagem::PUBLICADA)->whereNotIn('ID_POST', $agendadas));
        $busca = trim((string) $request->query('q', ''));
        if ($busca !== '') {
            app(MuralIntegra::class)->filtrar($q, ['q' => $busca]);
        }

        return view('integra.minhas', [
            'postagens' => $q->orderByDesc('DT_DESTAQUE')->orderByDesc('ID_POST')->paginate(20)->withQueryString(),
            'situacao' => $situacao,
            'todas' => $todas,
            'moderador' => $moderador,
            'busca' => $busca,
            'texto' => app(HtmlPostagem::class),
        ]);
    }

    public function criar(Request $request): RedirectResponse
    {
        $p = $this->publicacao->novoRascunho($request->user(), $request->ip());

        return redirect()->route('integra.editar', $p->ID_POST);
    }

    public function editar(Request $request, int $postagem): View
    {
        $p = $this->editavel($request, $postagem);
        $publicos = $p->publicos()->get();
        $todos = $publicos->isEmpty() || $publicos->contains(fn ($x) => $x->grupo_id === null);
        $marcados = $publicos->pluck('grupo_id')->filter()->map(fn ($g) => (int) $g)->all();

        return view('integra.editar', [
            'post' => $p,
            'tags' => Tag::query()->where(fn ($q) => $q->ativas()->orWhere('ID_TAG', (int) $p->TAG))->orderBy('NOME_TAG')->get(),
            'grupos' => DeParaIntegra::gruposEntra()->withCount(['usuarios' => fn ($q) => $q->where('ativo', true)])->orderBy('nome')->get(),
            'todos' => $todos,
            'marcados' => $marcados,
            'totalPublico' => $this->publicacao->tamanhoDoPublico($todos, $marcados),
            'pendencias' => $this->publicacao->pendencias($p),
            'podeFixar' => $this->acesso->podeFixar($request->user(), $p),
            'fuso' => config('oee.fuso_exibicao', 'America/Sao_Paulo'),
            'cegonha' => app(CegonhaIntegra::class)->daPostagem((int) $p->ID_POST),
            'colaboradores' => Usuario::query()->where('ativo', true)->orderBy('nome')->get(['id', 'nome', 'setor', 'departamento']),
        ]);
    }

    /** Rascunho automático (JSON) e "Salvar alterações". */
    public function salvar(Request $request, int $postagem): JsonResponse|RedirectResponse
    {
        $p = $this->editavel($request, $postagem);
        $dados = $this->dadosDoEditor($request);
        $p = $this->publicacao->salvar($request->user(), $p, $dados, $request->ip());
        if ($request->expectsJson()) {
            return response()->json([
                'salvo_em' => now(config('oee.fuso_exibicao', 'America/Sao_Paulo'))->format('H:i'),
                'pendencias' => $this->publicacao->pendencias($p),
                'publico' => $this->publicacao->tamanhoDoPublico($dados['todos'], $dados['grupos']),
            ]);
        }

        return back()->with('ok', 'Alterações salvas.');
    }

    public function publicar(Request $request, int $postagem): RedirectResponse
    {
        $p = $this->editavel($request, $postagem);
        $request->validate(['publicar_em' => ['nullable', 'date']], ['publicar_em.date' => 'Data do agendamento inválida.']);
        $p = $this->publicacao->salvar($request->user(), $p, $this->dadosDoEditor($request), $request->ip());
        $quando = $request->filled('publicar_em') && $request->input('modo') === 'agendar'
            ? Carbon::parse((string) $request->input('publicar_em'), config('oee.fuso_exibicao', 'America/Sao_Paulo'))->utc() : null;
        $p = $this->publicacao->publicar($request->user(), $p, $quando, $request->ip());

        return redirect()->route('integra.show', $p->ID_POST)->with('ok', $p->agendada()
            ? 'Postagem agendada: entra no mural em '.$p->portal->publicar_em->setTimezone(config('oee.fuso_exibicao', 'America/Sao_Paulo'))->format('d/m/Y H:i').'.'
            : 'Postagem publicada no mural.');
    }

    public function voltarParaRascunho(Request $request, int $postagem): RedirectResponse
    {
        $this->publicacao->voltarParaRascunho($request->user(), $this->editavel($request, $postagem), $request->ip());

        return redirect()->route('integra.editar', $postagem)->with('ok', 'O agendamento foi cancelado: a postagem voltou para rascunho.');
    }

    public function excluir(Request $request, int $postagem): RedirectResponse
    {
        $dados = $request->validate(['motivo' => ['nullable', 'string', 'max:250']]);
        $p = Postagem::query()->findOrFail($postagem);
        $this->publicacao->excluir($request->user(), $p, $dados['motivo'] ?? null, $request->ip());

        return redirect()->route('integra.minhas')->with('ok', 'Postagem excluída: saiu do mural.');
    }

    public function fixar(Request $request, int $postagem): RedirectResponse
    {
        $dados = $request->validate(['fixado_ate' => ['nullable', 'date']], ['fixado_ate.date' => 'Data inválida.']);
        $p = Postagem::query()->findOrFail($postagem);
        $fuso = config('oee.fuso_exibicao', 'America/Sao_Paulo');
        $ate = ! empty($dados['fixado_ate']) ? Carbon::parse($dados['fixado_ate'], $fuso)->endOfDay()->utc() : null;
        $this->publicacao->fixar($request->user(), $p, $ate, $request->ip());

        return back()->with('ok', $ate ? 'Postagem fixada no topo do mural até '.$ate->setTimezone($fuso)->format('d/m/Y').'.' : 'A postagem não está mais fixada.');
    }

    public function imagem(Request $request, int $postagem): JsonResponse
    {
        $request->validate(['imagem' => ['required', 'file']], ['imagem.required' => 'Escolha a imagem.']);
        $img = $this->publicacao->enviarImagem($request->user(), $this->editavel($request, $postagem), $request->file('imagem'));

        return response()->json(['id' => $img->id, 'url' => route('integra.imagem', $img->id)]);
    }

    /** Pré-visualização do que está no editor (sem gravar). */
    public function previa(Request $request, int $postagem): View
    {
        $p = $this->editavel($request, $postagem);
        $dados = $this->dadosDoEditor($request);

        return view('integra._previa', [
            'post' => $p,
            'titulo' => trim((string) ($dados['titulo'] ?? '')),
            'html' => app(HtmlPostagem::class)->limpar((string) ($dados['mensagem'] ?? '')),
            'tag' => ($dados['tag'] ?? null) ? Tag::find($dados['tag']) : null,
            'cegonha' => app(CegonhaIntegra::class)->previa($dados['cegonha']),
        ]);
    }

    public function criarTag(Request $request): JsonResponse
    {
        $dados = $request->validate(['nome' => ['required', 'string', 'max:'.PublicacaoIntegra::TAG_MAX]], ['nome.required' => 'Escreva o nome do assunto.']);
        $tag = $this->publicacao->criarTag($request->user(), $dados['nome'], $request->ip());

        return response()->json(['id' => (int) $tag->ID_TAG, 'nome' => trim($tag->NOME_TAG)]);
    }

    public function tags(): View
    {
        $usos = Postagem::query()->whereIn('STATUS', [Postagem::RASCUNHO, Postagem::PUBLICADA])->whereNotNull('TAG')
            ->selectRaw('TAG, count(*) as total')->groupBy('TAG')->pluck('total', 'TAG')->mapWithKeys(fn ($t, $id) => [(int) $id => (int) $t]);

        return view('integra.tags', [
            'tags' => Tag::query()->with(['criador', 'desativacao'])->orderBy('NOME_TAG')->get(),
            'usos' => $usos,
            'desativadas' => TagDesativada::pluck('id_tag')->map(fn ($i) => (int) $i)->flip(),
        ]);
    }

    public function renomearTag(Request $request, int $tag): RedirectResponse
    {
        $dados = $request->validate(['nome' => ['required', 'string', 'max:'.PublicacaoIntegra::TAG_MAX]], ['nome.required' => 'Escreva o nome do assunto.']);
        $t = $this->publicacao->renomearTag($request->user(), Tag::findOrFail($tag), $dados['nome'], $request->ip());

        return back()->with('ok', "Assunto renomeado para \"{$t->NOME_TAG}\".");
    }

    public function alternarTag(Request $request, int $tag): RedirectResponse
    {
        $t = Tag::findOrFail($tag);
        $ativa = $this->publicacao->alternarTag($request->user(), $t, $request->ip());

        return back()->with('ok', $ativa ? "Assunto \"{$t->NOME_TAG}\" reativado." : "Assunto \"{$t->NOME_TAG}\" desativado: não aparece mais para novas postagens.");
    }

    /** Quantas pessoas veem com o público escolhido (o editor mostra enquanto marca). */
    public function publico(Request $request): JsonResponse
    {
        return response()->json(['total' => $this->publicacao->tamanhoDoPublico($request->boolean('todos'),
            array_values(array_filter(array_map('intval', (array) $request->query('grupos', [])))))]);
    }

    /** Quem curtiu e quem viu (só o autor e os moderadores). */
    public function audiencia(Request $request, int $postagem): View
    {
        $u = $request->user();
        $p = Postagem::query()->findOrFail($postagem);
        if (! $this->acesso->podeVer($u, $p) || ! $this->acesso->podeVerAudiencia($u, $p)) {
            throw new NotFoundHttpException;
        }

        return view('integra._audiencia', [
            'curtidas' => Curtida::query()->with('usuario')->where('ID_POST', $p->ID_POST)->orderByDesc('DT_CURTIU')->limit(1000)->get(),
            'vistas' => Visualizacao::query()->with('usuario')->where('ID_POST', $p->ID_POST)->orderByDesc('DT_VISUALIZACAO')->limit(1000)->get(),
        ]);
    }

    private function editavel(Request $request, int $id): Postagem
    {
        $p = Postagem::query()->with(['portal', 'tag'])->find($id);
        if (! $p || ! $this->acesso->podeEditar($request->user(), $p)) {
            throw new NotFoundHttpException;
        }

        return $p;
    }

    /** @return array{titulo: ?string, mensagem: ?string, tag: ?int, todos: bool, grupos: list<int>} */
    private function dadosDoEditor(Request $request): array
    {
        $d = $request->validate([
            'titulo' => ['nullable', 'string', 'max:'.PublicacaoIntegra::TITULO_MAX],
            'mensagem' => ['nullable', 'string'],
            'tag' => ['nullable', 'integer'],
            'publico' => ['nullable', 'in:todos,grupos'],
            'grupos' => ['nullable', 'array', 'max:500'],
            'grupos.*' => ['integer'],
        ] + app(CegonhaIntegra::class)->regras(), [
            'titulo.max' => 'O título passa de '.PublicacaoIntegra::TITULO_MAX.' caracteres.',
            'cegonha_nome.max' => 'O nome do bebê passa de '.CegonhaIntegra::NOME_MAX.' caracteres.',
            'cegonha_nascimento.date_format' => 'Data de nascimento inválida.',
        ]);

        return [
            'titulo' => $d['titulo'] ?? null,
            'mensagem' => $d['mensagem'] ?? null,
            'tag' => isset($d['tag']) ? (int) $d['tag'] : null,
            'todos' => ($d['publico'] ?? 'todos') === 'todos',
            'grupos' => array_map('intval', $d['grupos'] ?? []),
            // Cegonha (21/12/2026): tipo de postagem do mesmo editor; null = postagem comum.
            'cegonha' => app(CegonhaIntegra::class)->doEditor($d),
        ];
    }
}
