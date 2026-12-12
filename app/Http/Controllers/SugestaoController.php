<?php

namespace App\Http\Controllers;

use App\Models\Sugestoes\Sugestao;
use App\Services\Sugestoes\SugestoesMelhorias;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sugestões e melhorias (permissão `sugestoes`, de todo usuário ativo; responder = `sugestoes_gerenciar`). Regras em
 * App\Services\Sugestoes\SugestoesMelhorias.
 */
class SugestaoController extends Controller
{
    public function __construct(private readonly SugestoesMelhorias $sugestoes) {}

    public function index(Request $request): View
    {
        $u = $request->user();
        $gerencia = $this->sugestoes->podeGerenciar($u);
        $todas = $gerencia && $request->query('ver') === 'todas';
        $filtros = $request->only(['situacao', 'tipo', 'busca']);

        return view('sugestoes.index', [
            'gerencia' => $gerencia,
            'todas' => $todas,
            'filtros' => $filtros,
            'lista' => $this->sugestoes->consulta($u, $todas, $filtros)->paginate(20)->withQueryString(),
            'contagens' => $this->sugestoes->contagens($u, $todas),
            'modulos' => $this->sugestoes->modulos(),
            'moduloPadrao' => array_key_exists((string) $request->query('modulo'), $this->sugestoes->modulos()) ? $request->query('modulo') : '',
            'pagina' => (string) $request->query('pagina', ''),
            'abrirFormulario' => $request->boolean('nova') || $request->filled('modulo'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'tipo' => ['required', 'string'],
            'modulo' => ['nullable', 'string', 'max:60'],
            'titulo' => ['required', 'string', 'max:'.SugestoesMelhorias::TITULO_MAX],
            'descricao' => ['required', 'string', 'max:'.SugestoesMelhorias::DESCRICAO_MAX],
            'pagina' => ['nullable', 'string', 'max:1000'],
            'imagem' => ['nullable', 'file', 'max:'.SugestoesMelhorias::IMAGEM_MAX_KB],
        ], [], ['titulo' => 'título', 'descricao' => 'descrição', 'imagem' => 'imagem']);
        $s = $this->sugestoes->criar($request->user(), $dados, $request->file('imagem'));

        return redirect()->route('sugestoes.show', $s)
            ->with('ok', 'Obrigado! A sua '.mb_strtolower(SugestoesMelhorias::TIPOS[$s->tipo]).' '.$s->numero().' foi enviada. Você é avisado no sino quando ela for respondida.');
    }

    public function show(Request $request, Sugestao $sugestao): View
    {
        $u = $request->user();
        abort_unless($this->sugestoes->podeVer($u, $sugestao), 404);
        $this->sugestoes->marcarLida($u, $sugestao);

        return view('sugestoes.show', [
            's' => $sugestao->load(['autor', 'respondidoPor']),
            'gerencia' => $this->sugestoes->podeGerenciar($u),
            'modulo' => $this->sugestoes->nomeModulo($sugestao->modulo),
        ]);
    }

    public function imagem(Request $request, Sugestao $sugestao): StreamedResponse
    {
        abort_unless($this->sugestoes->podeVer($request->user(), $sugestao), 404);
        abort_unless($sugestao->arquivo && Storage::disk('local')->exists($sugestao->arquivo), 404);

        return Storage::disk('local')->response($sugestao->arquivo, null, [
            'Content-Type' => $sugestao->arquivo_tipo ?: 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function responder(Request $request, Sugestao $sugestao): RedirectResponse
    {
        $dados = $request->validate([
            'situacao' => ['required', 'string'],
            'resposta' => ['nullable', 'string', 'max:'.SugestoesMelhorias::RESPOSTA_MAX],
        ]);
        $antes = [$sugestao->situacao, $sugestao->resposta];
        $this->sugestoes->responder($sugestao, $request->user(), $dados['situacao'], $dados['resposta'] ?? null);
        $mudou = $antes !== [$sugestao->situacao, $sugestao->resposta];

        return redirect()->route('sugestoes.show', $sugestao)
            ->with('ok', $mudou ? 'Resposta gravada: quem enviou recebe o aviso no sino.' : 'Nada mudou.');
    }
}
