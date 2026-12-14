<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SmtpConfiguracao;
use App\Services\Email\ServidorSmtp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Segurança › SMTP (perfil:admin_tecnologia): servidor de e-mail do portal (avisos do site, respostas aos contatos).
 * A senha nunca volta para a tela: em branco = mantém a gravada.
 */
class SmtpController extends Controller
{
    public function __construct(private readonly ServidorSmtp $smtp) {}

    public function index(Request $request): View
    {
        return view('admin.smtp', [
            'c' => $this->smtp->configuracao() ?? new SmtpConfiguracao(['porta' => 587, 'criptografia' => 'tls', 'tempo_limite' => 15,
                'verificar_certificado' => true, 'ativo' => true, 'remetente_nome' => 'Alumbra']),
            'pronto' => $this->smtp->pronto(),
            'emailTeste' => $request->user()->email,
        ]);
    }

    public function salvar(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'host' => ['required', 'string', 'max:150', 'regex:/^[A-Za-z0-9.\-]+$/'],
            'porta' => ['required', 'integer', 'between:1,65535'],
            'criptografia' => ['required', Rule::in(array_keys(SmtpConfiguracao::CRIPTOGRAFIAS))],
            'usuario' => ['nullable', 'string', 'max:150'],
            'senha' => ['nullable', 'string', 'max:500'],
            'remetente_email' => ['required', 'email', 'max:150'],
            'remetente_nome' => ['required', 'string', 'max:100'],
            'tempo_limite' => ['required', 'integer', 'between:5,60'],
        ], ['host.regex' => 'Use só o nome do servidor (ex.: smtp.office365.com), sem "smtp://" nem porta.'],
            ['host' => 'servidor', 'remetente_email' => 'e-mail do remetente', 'remetente_nome' => 'nome do remetente',
                'tempo_limite' => 'tempo limite']);
        $dados['ativo'] = $request->boolean('ativo');
        $dados['verificar_certificado'] = $request->boolean('verificar_certificado');
        $this->smtp->salvar($dados, $request->user(), $request->boolean('apagar_senha'));

        return redirect()->route('admin.smtp')->with('ok', 'Configuração gravada. Use "Enviar teste" para conferir.');
    }

    public function testar(Request $request): RedirectResponse
    {
        $dados = $request->validate(['email_teste' => ['required', 'email', 'max:150']], [], ['email_teste' => 'e-mail do teste']);
        $erro = $this->smtp->testar($dados['email_teste'], $request->user());

        return redirect()->route('admin.smtp')->withInput()
            ->with($erro ? 'erro' : 'ok', $erro ? 'O teste falhou: '.$erro : 'E-mail de teste enviado para '.$dados['email_teste'].'. Confira a caixa de entrada.');
    }
}
