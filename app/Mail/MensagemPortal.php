<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Mensagem genérica do portal (ServidorSmtp::enviar): assunto, view Blade com os dados e anexos do disco local. */
class MensagemPortal extends Mailable
{
    /**
     * @param  array<string, mixed>  $dados
     * @param  list<array{caminho: string, nome: string, tipo?: string}>  $anexosLocais
     */
    public function __construct(public string $assunto, public string $visao, public array $dados = [], public array $anexosLocais = []) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->assunto);
    }

    public function content(): Content
    {
        return new Content(view: $this->visao, with: $this->dados + ['assuntoEmail' => $this->assunto]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return array_map(function (array $a) {
            $anexo = Attachment::fromStorageDisk('local', $a['caminho'])->as($a['nome']);

            return isset($a['tipo']) ? $anexo->withMime($a['tipo']) : $anexo;
        }, $this->anexosLocais);
    }
}
