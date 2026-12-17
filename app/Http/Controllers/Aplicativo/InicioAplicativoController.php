<?php

namespace App\Http\Controllers\Aplicativo;

use App\Http\Controllers\CardapioController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\IntegraController;
use App\Http\Controllers\PerfilController;
use App\Models\Usuario;
use App\Services\Aplicativo\InicioAplicativo;
use App\Services\Cardapio\CardapioSemanal;
use App\Services\FotoPerfil;
use App\Services\Integra\MuralIntegra;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tela inicial e perfil do aplicativo (app 0.27.0+, pedido do usuário em 12/12/2026): painéis do início
 * (InicioAplicativo), postagem do Integra, cardápio e pedidos de prato, e o perfil com a troca da foto (FotoPerfil: portal
 * e Entra ID). As imagens reaproveitam os controladores do portal (mesmas regras de quem vê o quê).
 */
class InicioAplicativoController extends Controller
{
    public function __construct(private InicioAplicativo $inicio) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->inicio->montar($request->user()));
    }

    public function postagem(Request $request, MuralIntegra $mural, int $postagem): JsonResponse
    {
        $p = $mural->postagem($request->user(), $postagem);
        $mural->registrarVisualizacoes($request->user(), [(int) $p->ID_POST]);

        return response()->json(['postagem' => $this->inicio->postagem($p)]);
    }

    public function imagemIntegra(Request $request, int $imagem): Response
    {
        return app(IntegraController::class)->imagem($request, $imagem);
    }

    public function imagemCardapio(CardapioSemanal $cardapio): Response
    {
        $atual = $cardapio->atual();
        abort_unless($atual !== null, 404);

        return app(CardapioController::class)->imagem($atual);
    }

    public function pedirLight(Request $request, CardapioSemanal $cardapio): JsonResponse
    {
        $dados = $request->validate(['opcao_id' => ['required', 'integer'], 'observacao' => ['nullable', 'string', 'max:500'],
            'dia' => ['nullable', 'string', 'max:10'], // dia AAAA-MM-DD da semana atual (sem = hoje, apps antigos)
            'hora_refeicao' => ['nullable', 'string', 'max:8']]); // HH:MM; o app ainda não envia (sem = mantém o do pedido)
        $cardapio->pedir($request->user(), (int) $dados['opcao_id'], $dados['observacao'] ?? null, $dados['dia'] ?? null,
            $dados['hora_refeicao'] ?? null);

        return response()->json(['cardapio' => $this->inicio->cardapio($request->user())]);
    }

    public function cancelarLight(Request $request, CardapioSemanal $cardapio): JsonResponse
    {
        $dia = $request->input('dia');
        $cardapio->cancelar($request->user(), is_string($dia) && $dia !== '' ? $dia : null);

        return response()->json(['cardapio' => $this->inicio->cardapio($request->user())]);
    }

    /** Foto de um usuário (a própria, ou de quem aparece no Integra): a mesma regra do portal. */
    public function foto(Request $request, Usuario $usuario): Response
    {
        return app(PerfilController::class)->foto($request, $usuario);
    }

    /** Dados que o funcionário ajusta no perfil (os mesmos do "Meu perfil" do portal). */
    public function salvarPerfil(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'setor' => ['nullable', 'string', 'max:120'],
            'cargo' => ['nullable', 'string', 'max:120'],
            'email_contato' => ['nullable', 'email', 'max:320'],
            'celular' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+()\-\s.]{8,40}$/'],
        ], [
            'email_contato.email' => 'Informe um e-mail válido.',
            'celular.regex' => 'Informe o celular só com números, espaços, parênteses, + ou -. Ex.: (11) 99999-9999.',
        ]);
        $u = $request->user();
        $u->fill($dados)->save();

        return response()->json(['ok' => true, 'mensagem' => 'Perfil atualizado.']);
    }

    /** Foto nova (o app manda já recortada e com zoom): portal + Entra ID. */
    public function salvarFoto(Request $request, FotoPerfil $foto): JsonResponse
    {
        $request->validate(['foto' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.FotoPerfil::MAX_KB]], [
            'foto.required' => 'Escolha a foto.', 'foto.image' => 'A foto precisa ser uma imagem.',
            'foto.mimes' => 'A foto precisa ser JPG, PNG ou WEBP.', 'foto.max' => 'A foto é grande demais.',
        ]);
        $u = $request->user();
        $resultado = $foto->trocar($u, $request->file('foto')->get());

        return response()->json(['ok' => true, 'entra' => $resultado['entra'], 'mensagem' => $resultado['mensagem'],
            'foto_versao' => substr(sha1((string) $u->fresh()->foto), 0, 12)]);
    }
}
