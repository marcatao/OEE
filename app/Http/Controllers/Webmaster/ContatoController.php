<?php

namespace App\Http\Controllers\Webmaster;

use App\Http\Controllers\Controller;
use App\Models\Site\AssuntoContato;
use App\Models\Site\ContatoSite;
use App\Models\Site\Destinatario;
use App\Models\Usuario;
use App\Services\Email\ServidorSmtp;
use App\Services\Site\ContatosSite;
use App\Services\Site\DestinatariosSite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/**
 * Webmaster › Contato (permissão `webmaster_contato`): mensagens recebidas pelo formulário do site (gestão) e os
 * assuntos do campo "Qual é o objetivo do contato?" com quem recebe cada um. Regras em App\Services\Site\ContatosSite.
 */
class ContatoController extends Controller
{
    public function __construct(private readonly ContatosSite $contatos, private readonly DestinatariosSite $destinatarios) {}

    // ---------------------------------------------------------------- mensagens

    public function mensagens(Request $request): View
    {
        $filtros = $request->only(['situacao', 'assunto', 'perfil', 'responsavel', 'de', 'ate', 'busca']);

        return view('webmaster.contato.mensagens', [
            'filtros' => $filtros,
            'lista' => $this->contatos->consulta($filtros, $request->user())->paginate(25)->withQueryString(),
            'contagens' => $this->contatos->contagens(),
            'assuntos' => AssuntoContato::query()->orderBy('nome')->get(['id', 'nome', 'excluido_em']),
            'smtpPronto' => app(ServidorSmtp::class)->pronto(),
        ]);
    }

    public function mensagem(Request $request, ContatoSite $contato): View
    {
        $this->contatos->marcarLido($contato);

        return view('webmaster.contato.mensagem', [
            'c' => $contato->load(['responsavel', 'eventos.usuario', 'assuntoCadastro']),
            'usuarios' => Usuario::query()->where('ativo', true)->orderBy('nome')->get(['id', 'nome']),
            'smtpPronto' => app(ServidorSmtp::class)->pronto(),
            'destinos' => $contato->assunto_id
                ? $this->destinatarios->resumo($this->destinatarios->de(Destinatario::ASSUNTO, (int) $contato->assunto_id)) : '',
        ]);
    }

    public function atualizarMensagem(Request $request, ContatoSite $contato): RedirectResponse
    {
        $dados = $request->validate([
            'situacao' => ['required', 'string'],
            'responsavel_id' => ['nullable', 'integer'],
        ]);
        $mudou = $this->contatos->atualizar($contato, $request->user(), $dados['situacao'],
            isset($dados['responsavel_id']) ? (int) $dados['responsavel_id'] : null);

        return back()->with('ok', $mudou ? 'Atendimento atualizado.' : 'Nada mudou.');
    }

    public function anotar(Request $request, ContatoSite $contato): RedirectResponse
    {
        $dados = $request->validate(['texto' => ['required', 'string', 'max:2000']], [], ['texto' => 'anotação']);
        $this->contatos->anotar($contato, $request->user(), $dados['texto']);

        return redirect()->to(route('webmaster.contato.mensagens.show', $contato).'#historico')->with('ok', 'Anotação gravada.');
    }

    public function responder(Request $request, ContatoSite $contato): RedirectResponse
    {
        $dados = $request->validate(['resposta' => ['required', 'string', 'max:'.ContatosSite::RESPOSTA_MAX]], [], ['resposta' => 'resposta']);
        try {
            $this->contatos->responder($contato, $request->user(), $dados['resposta']);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('erro', ContatosSite::falhaEnvio($e));
        }

        return redirect()->to(route('webmaster.contato.mensagens.show', $contato).'#historico')
            ->with('ok', 'Resposta enviada para '.$contato->email.'.');
    }

    // ---------------------------------------------------------------- assuntos

    public function assuntos(Request $request): View
    {
        $assuntos = AssuntoContato::query()->naoExcluidos()->withCount('contatos')->with('destinatarios.usuario')
            ->orderBy('ordem')->orderBy('nome')->get();

        return view('webmaster.contato.assuntos', [
            'assuntos' => $assuntos,
            'editar' => $request->integer('editar') ?: null,
            'novo' => $request->boolean('novo'),
            'destinatarios' => $this->destinatarios,
            'semDestino' => $assuntos->where('ativo', true)->filter(fn ($a) => $a->destinatarios->isEmpty())->count(),
        ]);
    }

    public function salvarAssunto(Request $request, ?AssuntoContato $assunto = null): RedirectResponse
    {
        abort_if($assunto?->excluido_em !== null, 404);
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:100'],
            'descricao' => ['nullable', 'string', 'max:255'],
            'ativo' => ['nullable', 'boolean'],
            'usuarios' => ['nullable', 'array'],
            'usuarios.*' => ['integer'],
            'emails' => ['nullable', 'string', 'max:3000'],
        ], [], ['nome' => 'nome', 'descricao' => 'descrição']);
        $dados['ativo'] = $request->boolean('ativo', $assunto === null || $assunto->ativo);
        $salvo = $this->contatos->salvarAssunto($assunto, $dados, $dados['usuarios'] ?? [], $dados['emails'] ?? null);

        return redirect()->route('webmaster.contato.assuntos')
            ->with('ok', 'Assunto "'.$salvo->nome.'" gravado. O site mostra a mudança em até 5 minutos.');
    }

    public function alternarAssunto(AssuntoContato $assunto): RedirectResponse
    {
        abort_if($assunto->excluido_em !== null, 404);
        $this->contatos->alternarAssunto($assunto);

        return back()->with('ok', $assunto->ativo ? 'Assunto "'.$assunto->nome.'" voltou para o site.' : 'Assunto "'.$assunto->nome.'" saiu do site.');
    }

    public function excluirAssunto(Request $request, AssuntoContato $assunto): RedirectResponse
    {
        abort_if($assunto->excluido_em !== null, 404);
        $this->contatos->excluirAssunto($assunto, $request->user());

        return redirect()->route('webmaster.contato.assuntos')
            ->with('ok', 'Assunto "'.$assunto->nome.'" excluído. As mensagens já recebidas continuam na lista.');
    }

    public function ordenarAssuntos(Request $request): RedirectResponse
    {
        $dados = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']]);
        $this->contatos->ordenarAssuntos($dados['ids']);

        return back()->with('ok', 'Ordem gravada.');
    }
}
