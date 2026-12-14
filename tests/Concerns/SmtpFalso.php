<?php

namespace Tests\Concerns;

use App\Mail\MensagemPortal;
use App\Models\SmtpConfiguracao;
use App\Services\Email\ServidorSmtp;
use RuntimeException;

/** Servidor de e-mail dos testes: guarda as mensagens em vez de conectar no SMTP (ou falha, se pedido). */
class SmtpFalso extends ServidorSmtp
{
    /** @var list<MensagemPortal> */
    public array $enviadas = [];

    public ?string $falhar = null;

    protected function despachar(SmtpConfiguracao $c, MensagemPortal $mensagem): void
    {
        if ($this->falhar !== null) {
            throw new RuntimeException($this->falhar);
        }
        $this->enviadas[] = $mensagem;
    }

    /** Liga o falso no container com uma configuração gravada e ativa. */
    public static function instalar(bool $configurado = true): self
    {
        if ($configurado) {
            SmtpConfiguracao::create(['host' => 'smtp.teste.local', 'porta' => 587, 'criptografia' => 'tls', 'usuario' => 'portal@alumbra.com.br',
                'senha' => 'segredo', 'remetente_email' => 'nao-responda@alumbra.com.br', 'remetente_nome' => 'Alumbra',
                'tempo_limite' => 15, 'verificar_certificado' => true, 'ativo' => true]);
        }
        $falso = new self;
        app()->instance(ServidorSmtp::class, $falso);

        return $falso;
    }
}
