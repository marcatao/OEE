<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Site\ContatoSite;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Formulário de contato do site público: grava a mensagem na base de leads (site_contatos). Sem sessão e sem login:
 * a proteção é o limite por IP (rota com throttle) e o campo escondido "website" (robôs preenchem; a resposta finge
 * sucesso e nada é gravado). Respostas em JSON no formato que o js do site lê (itens = avisos de cada campo).
 */
class ContatoSiteController extends Controller
{
    public function enviar(Request $request): JsonResponse
    {
        if (trim((string) $request->input('website', '')) !== '') {
            return response()->json(['ok' => true]);
        }

        $v = Validator::make($request->all(), [
            'perfil' => ['required', Rule::in(array_keys(ContatoSite::PERFIS))],
            'nome' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150'],
            'telefone' => ['nullable', 'string', 'max:30'],
            'cidade' => ['required', 'string', 'max:120'],
            'assunto' => ['nullable', 'string', 'max:120'],
            'mensagem' => ['required', 'string', 'max:4000'],
            'lgpd' => ['accepted'],
            'pagina' => ['nullable', 'string', 'max:255'],
        ], [
            'perfil.required' => 'Escolha o seu perfil.',
            'perfil.in' => 'Escolha o seu perfil.',
            'nome.required' => 'Informe o seu nome.',
            'email.required' => 'Informe o seu e-mail.',
            'email.email' => 'Informe um e-mail válido.',
            'cidade.required' => 'Informe a cidade ou região.',
            'mensagem.required' => 'Escreva a mensagem.',
            'mensagem.max' => 'A mensagem pode ter até 4.000 caracteres.',
            'lgpd.accepted' => 'Aceite a política de privacidade.',
            '*.max' => 'Um dos campos passou do tamanho permitido.',
        ]);

        if ($v->fails()) {
            return response()->json([
                'mensagem' => 'Confira os campos do formulário.',
                'itens' => array_values(array_unique($v->errors()->all())),
            ], 422);
        }

        $d = $v->validated();
        $pagina = (string) ($d['pagina'] ?? '');

        ContatoSite::create([
            'perfil' => $d['perfil'],
            'nome' => trim($d['nome']),
            'email' => mb_strtolower(trim($d['email'])),
            'telefone' => isset($d['telefone']) ? trim($d['telefone']) : null,
            'cidade' => trim($d['cidade']),
            'assunto' => isset($d['assunto']) ? trim($d['assunto']) : null,
            'mensagem' => trim($d['mensagem']),
            // Só o caminho do próprio site (nunca um endereço de fora).
            'pagina' => preg_match('~^/[^\s]*$~', $pagina) ? $pagina : null,
            'ip' => $request->ip(),
            'navegador' => mb_substr((string) $request->userAgent(), 0, 255),
            'criado_em' => now(),
        ]);

        return response()->json(['ok' => true]);
    }
}
