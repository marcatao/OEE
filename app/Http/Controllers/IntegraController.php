<?php

namespace App\Http\Controllers;

use App\Models\Integra\Comentario;
use App\Models\Integra\ImagemIntegra;
use App\Models\Integra\Postagem;
use App\Services\Integra\AcessoIntegra;
use App\Services\Integra\MuralIntegra;
use App\Services\RecursosHumanos\Aniversariantes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Integra › Mural (permissão `integra`, de todo usuário ativo, mesmo sem perfil): feed com filtros, postagem, curtir,
 * comentar, visualizações e as imagens. Regras em App\Services\Integra\MuralIntegra e AcessoIntegra.
 */
class IntegraController extends Controller
{
    public function __construct(private readonly MuralIntegra $mural, private readonly AcessoIntegra $acesso) {}

    public function index(Request $request): View
    {
        $filtros = $this->filtros($request);
        // Aniversariantes (16/12/2026): a postagem do dia também sai ao abrir o mural, se o agendador ainda não publicou.
        if (! $request->boolean('parcial')) {
            app(Aniversariantes::class)->garantirPostagemDeHoje();
        }
        $pagina = max(1, (int) $request->query('pagina', 1));
        $postagens = $this->mural->feed($request->user(), $filtros, $pagina);
        $dados = ['postagens' => $postagens, 'filtros' => $filtros, 'pagina' => $pagina];

        // "Carregar mais": só a próxima página da lista.
        if ($request->boolean('parcial')) {
            return view('integra._lista', $dados);
        }

        return view('integra.index', $dados + ['facetas' => $this->mural->facetas($request->user(), $filtros['ano'])]);
    }

    public function show(Request $request, int $postagem): View
    {
        $post = $this->mural->postagem($request->user(), $postagem);
        if ($post->noAr() && $this->mural->registrarVisualizacoes($request->user(), [(int) $post->ID_POST]) !== []) {
            $post->visualizacoes_count++; // a 1ª visualização de quem abriu já entra no número do olho
        }

        $comentarios = $this->mural->comentarios($request->user(), $post);
        if ($this->mural->acompanhaCurtidas($request->user(), $post)) {
            $this->mural->marcarCurtidasLidas($request->user(), (int) $post->ID_POST); // o aviso das curtidas some
        }

        return view('integra.show', ['post' => $post, 'comentarios' => $comentarios]);
    }

    public function curtir(Request $request, int $postagem): JsonResponse
    {
        return response()->json($this->mural->curtir($request->user(), $this->mural->postagem($request->user(), $postagem)));
    }

    /** Comentários da postagem (HTML do bloco embaixo do cartão). */
    public function comentarios(Request $request, int $postagem): View
    {
        $post = $this->mural->postagem($request->user(), $postagem);

        return view('integra._comentarios', ['post' => $post, 'comentarios' => $this->mural->comentarios($request->user(), $post)]);
    }

    public function comentar(Request $request, int $postagem): JsonResponse
    {
        $dados = $request->validate(['texto' => ['required', 'string', 'max:'.MuralIntegra::COMENTARIO_MAX]],
            ['texto.required' => 'Escreva o comentário.', 'texto.max' => 'O comentário passa de '.MuralIntegra::COMENTARIO_MAX.' caracteres.']);
        $post = $this->mural->postagem($request->user(), $postagem);
        $this->mural->comentar($request->user(), $post, $dados['texto']);

        return $this->blocoDeComentarios($request, $post);
    }

    public function excluirComentario(Request $request, int $comentario): JsonResponse
    {
        $c = Comentario::query()->with(['postagem', 'portal'])->findOrFail($comentario);
        $this->mural->excluirComentario($request->user(), $c, $request->ip());

        return $this->blocoDeComentarios($request, $this->mural->postagem($request->user(), (int) $c->ID_POST));
    }

    /** Postagens que apareceram na tela (1ª visualização de cada uma). */
    public function visualizacoes(Request $request): JsonResponse
    {
        $dados = $request->validate(['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['integer']]);

        $ids = $this->mural->registrarVisualizacoes($request->user(), $dados['ids']);

        return response()->json(['registradas' => count($ids), 'ids' => $ids]);
    }

    /** Imagem de uma postagem: só para quem vê a postagem (ou quem enviou, enquanto é rascunho). */
    public function imagem(Request $request, int $imagem): StreamedResponse
    {
        $img = ImagemIntegra::findOrFail($imagem);
        $u = $request->user();
        $pode = ((int) $img->enviado_por_id === (int) $u->id)
            || ($img->id_post && $this->acesso->visiveis($u)->whereKey($img->id_post)->exists())
            // Imagem copiada da Intranet: vale para quem vê alguma postagem que a cita (".../images/NOME"). Só as da
            // Intranet: o nome das enviadas no portal vem do navegador ("image.png") e abriria a de outra pessoa.
            || ($img->origem === 'intranet' && $img->nome_original
                && $this->acesso->noMural($u)->where('MENSAGEM', 'like', '%images/'.$img->nome_original.'%')->exists());
        abort_unless($pode, 404);
        $disco = Storage::disk(config('integra.disco', 'local'));
        abort_unless($disco->exists($img->arquivo), 404);

        return $disco->response($img->arquivo, $img->nome_original ?? basename($img->arquivo), [
            'Content-Type' => $img->tipo ?: 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function blocoDeComentarios(Request $request, Postagem $post): JsonResponse
    {
        $comentarios = $this->mural->comentarios($request->user(), $post);

        return response()->json([
            'html' => view('integra._comentarios', ['post' => $post, 'comentarios' => $comentarios])->render(),
            'total' => $comentarios->count(),
        ]);
    }

    /** @return array{q: ?string, tag: ?int, ano: ?int} */
    private function filtros(Request $request): array
    {
        $q = trim((string) $request->query('q', ''));

        return [
            'q' => $q !== '' ? mb_substr($q, 0, 100) : null,
            'tag' => (int) $request->query('tag') ?: null,
            'ano' => (int) $request->query('ano') ?: null,
        ];
    }
}
