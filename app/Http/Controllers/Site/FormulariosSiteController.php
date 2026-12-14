<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Services\Site\ContatosSite;
use App\Services\Site\ProtecaoFormulario;
use App\Services\Site\TrabalheConosco;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Formulários do site público (sem login, sem sessão): contato e currículo do Trabalhe conosco. Proteção: token assinado
 * (ProtecaoFormulario), campo armadilha, limite por IP (rotas) e validação no servidor. Respostas em JSON para o
 * public/js/portal-formularios.js: 200 {ok, mensagem}; 422 {mensagem, erros: {campo: texto}, itens: [textos]}.
 */
class FormulariosSiteController extends Controller
{
    public function __construct(private readonly ProtecaoFormulario $protecao) {}

    public function token(): JsonResponse
    {
        return response()->json(['token' => $this->protecao->token()], 200, ['Cache-Control' => 'no-store']);
    }

    public function contato(Request $request, ContatosSite $contatos): JsonResponse
    {
        return $this->receber($request, fn () => $contatos->receber($request->only(['nome', 'email', 'telefone', 'cidade',
            'assunto_id', 'assunto', 'mensagem', 'lgpd', 'perfil', 'pagina']), $request->ip(), $request->userAgent()),
            'Mensagem enviada. Em breve entraremos em contato.');
    }

    public function curriculo(Request $request, TrabalheConosco $trabalhe): JsonResponse
    {
        return $this->receber($request, fn () => $trabalhe->receber($request->only(['nome', 'email', 'telefone', 'cidade',
            'oportunidade_id', 'area_interesse', 'linkedin', 'mensagem', 'lgpd']), $request->file('arquivo'),
            $request->ip(), $request->userAgent()),
            'Currículo recebido. Obrigado pelo interesse em trabalhar na Alumbra!');
    }

    private function receber(Request $request, callable $gravar, string $ok): JsonResponse
    {
        // Robô (armadilha preenchida): finge que deu certo e não grava nada.
        if ($this->protecao->ehRobo($request)) {
            return $this->resposta(['ok' => true, 'mensagem' => $ok]);
        }
        if ($erro = $this->protecao->conferirToken($request->input('token'))) {
            return $this->resposta(['mensagem' => $erro['mensagem'], 'erros' => [], 'itens' => [$erro['mensagem']],
                'token_invalido' => $erro['motivo']], 422);
        }
        try {
            $registro = $gravar();
        } catch (ValidationException $e) {
            $erros = array_map(fn ($l) => $l[0], $e->errors());

            return $this->resposta(['mensagem' => 'Confira os campos destacados.', 'erros' => $erros, 'itens' => array_values($erros)], 422);
        }

        return $this->resposta(['ok' => true, 'mensagem' => $ok, 'numero' => $registro->numero()]);
    }

    private function resposta(array $dados, int $status = 200): JsonResponse
    {
        return response()->json($dados, $status, ['Cache-Control' => 'no-store']);
    }
}
