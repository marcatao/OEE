<?php

namespace App\Services\Email;

use App\Mail\MensagemPortal;
use App\Models\SmtpConfiguracao;
use App\Models\Usuario;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

/**
 * Servidor de e-mail (SMTP) do portal — regra ÚNICA de envio de e-mail (Segurança › SMTP, só o Administrador de
 * Tecnologia configura). A configuração fica em `smtp_configuracao` (senha criptografada pela APP_KEY) e o envio usa um
 * mailer montado na hora com ela (Mail::build), sem depender do .env. Sem servidor configurado e ativo, nada é enviado
 * (quem chama decide se tenta de novo depois).
 */
class ServidorSmtp
{
    public function configuracao(): ?SmtpConfiguracao
    {
        return SmtpConfiguracao::query()->orderBy('id')->first();
    }

    public function pronto(): bool
    {
        $c = $this->configuracao();

        return $c !== null && $c->ativo && $c->host !== '' && $c->remetente_email !== '';
    }

    /**
     * Grava a configuração (uma linha). Senha em branco = mantém a gravada; $apagarSenha = tira a senha.
     *
     * @param  array<string, mixed>  $dados
     */
    public function salvar(array $dados, Usuario $por, bool $apagarSenha = false): SmtpConfiguracao
    {
        $c = $this->configuracao() ?? new SmtpConfiguracao;
        $senha = (string) ($dados['senha'] ?? '');
        unset($dados['senha']);
        $c->fill($dados);
        if ($apagarSenha) {
            $c->senha = null;
        } elseif ($senha !== '') {
            $c->senha = $senha;
        }
        if ($c->isDirty()) {
            // Mudou o servidor: o último teste não vale mais.
            $c->ultimo_teste_ok = null;
            $c->ultimo_teste_erro = null;
        }
        $c->save();

        return $c;
    }

    /**
     * Envia uma mensagem. Lança RuntimeException com texto legível quando não há servidor ou o envio falha.
     *
     * @param  list<string>|string  $para
     * @param  list<array{caminho: string, nome: string, tipo?: string}>  $anexos  arquivos do disco local
     */
    public function enviar(array|string $para, string $assunto, string $view, array $dados = [], ?string $responderPara = null,
        array $anexos = [], ?SmtpConfiguracao $configuracao = null): void
    {
        $c = $configuracao ?? $this->configuracao();
        if ($c === null || ! $c->ativo) {
            throw new RuntimeException('O servidor de e-mail (SMTP) não está configurado ou está desligado (Segurança › SMTP).');
        }
        $para = array_values(array_unique(array_filter(array_map('trim', (array) $para))));
        if ($para === []) {
            throw new RuntimeException('Sem destinatário.');
        }

        $mensagem = new MensagemPortal($assunto, $view, $dados, $anexos);
        $mensagem->from($c->remetente_email, $c->remetente_nome)->to($para);
        if ($responderPara) {
            $mensagem->replyTo($responderPara);
        }

        try {
            $this->despachar($c, $mensagem);
        } catch (Throwable $e) {
            throw new RuntimeException(self::erroLegivel($e), 0, $e);
        }
    }

    /** Teste da tela: manda uma mensagem curta e guarda o resultado na configuração. */
    public function testar(string $email, Usuario $por): ?string
    {
        $c = $this->configuracao();
        if ($c === null) {
            return 'Grave a configuração antes de testar.';
        }
        $erro = null;
        try {
            $this->enviar($email, 'Teste de e-mail — '.config('oee.nome'), 'emails.teste-smtp',
                ['por' => $por->nome, 'servidor' => $c->host.':'.$c->porta], configuracao: tap(clone $c, fn ($x) => $x->ativo = true));
        } catch (RuntimeException $e) {
            $erro = mb_substr($e->getMessage(), 0, 500);
        }
        $c->forceFill(['ultimo_teste_em' => now(), 'ultimo_teste_ok' => $erro === null, 'ultimo_teste_erro' => $erro])->saveQuietly();

        return $erro;
    }

    /** Monta o mailer com a configuração gravada e envia (os testes trocam esta parte). */
    protected function despachar(SmtpConfiguracao $c, MensagemPortal $mensagem): void
    {
        Mail::build($this->transporte($c))->send($mensagem);
    }

    /** @return array<string, mixed> configuração do transporte smtp do Laravel/Symfony */
    public function transporte(SmtpConfiguracao $c): array
    {
        return [
            'transport' => 'smtp',
            'scheme' => $c->criptografia === 'ssl' ? 'smtps' : 'smtp',
            'host' => $c->host,
            'port' => $c->porta,
            'username' => $c->usuario ?: null,
            'password' => $c->usuario ? $c->senha : null,
            'timeout' => max(5, min(60, (int) $c->tempo_limite)),
            // STARTTLS obrigatório no "tls"; no "nenhuma" nem tenta (servidor interno sem certificado).
            'auto_tls' => $c->criptografia !== 'nenhuma',
            'require_tls' => $c->criptografia === 'tls',
            'verify_peer' => (bool) $c->verificar_certificado,
        ];
    }

    /** Mensagem de erro sem senha e curta o bastante para a tela e o histórico. */
    public static function erroLegivel(Throwable $e): string
    {
        $texto = trim(preg_replace('/\s+/', ' ', $e->getMessage()) ?? '');
        $dicas = [
            '535' => 'usuário ou senha recusados pelo servidor',
            'Connection could not be established' => 'não foi possível conectar ao servidor (endereço, porta ou firewall)',
            'timed out' => 'o servidor não respondeu a tempo',
            'certificate' => 'o certificado do servidor não foi aceito',
            'STARTTLS' => 'o servidor não aceitou a criptografia escolhida',
        ];
        foreach ($dicas as $trecho => $dica) {
            if (stripos($texto, $trecho) !== false) {
                return mb_substr(ucfirst($dica).'. Detalhe: '.$texto, 0, 500);
            }
        }

        return mb_substr($texto !== '' ? $texto : $e::class, 0, 500);
    }
}
