<?php

namespace App\Services\Site;

use App\Models\Site\ContatoSite;
use App\Models\Site\Curriculo;
use App\Models\Site\Destinatario;
use App\Models\Site\EventoSite;
use App\Services\Email\ServidorSmtp;
use RuntimeException;

/**
 * Aviso por e-mail do que chega pelo site (comando `site:enviar-avisos`, agendador a cada minuto): cada contato vai para
 * os destinatários do assunto (resposta = e-mail de quem escreveu) e cada currículo para os da vaga ou do banco de
 * talentos (com o arquivo anexado se couber). Erro de envio tenta de novo até TENTATIVAS; sem destinatário não tenta
 * mais (a mensagem fica só no portal); sem SMTP configurado espera, sem gastar tentativas.
 */
class AvisosSite
{
    public const TENTATIVAS = 5;

    /** Só avisa o que chegou nos últimos dias (SMTP desligado por muito tempo não manda e-mail velho de uma vez). */
    public const DIAS_JANELA = 7;

    /** Anexo maior que isso não vai no e-mail (só o link do portal). */
    public const ANEXO_MAX_BYTES = 10 * 1024 * 1024;

    public function __construct(private readonly ServidorSmtp $smtp, private readonly DestinatariosSite $destinatarios) {}

    /** @return array{enviados: int, erros: int, sem_destino: int, aguardando_smtp: bool} */
    public function enviarPendentes(int $limite = 30): array
    {
        $r = ['enviados' => 0, 'erros' => 0, 'sem_destino' => 0, 'aguardando_smtp' => false];
        $pendentes = fn (string $classe, string $data) => $classe::query()->whereNull('aviso_enviado_em')
            ->where('aviso_tentativas', '<', self::TENTATIVAS)
            ->where($data, '>=', now()->subDays(self::DIAS_JANELA))
            ->orderBy('id')->limit($limite);

        // Contatos gravados antes do Webmaster (sem assunto do portal) ficam só na lista: não viram e-mail.
        $contatos = $pendentes(ContatoSite::class, 'criado_em')->whereNotNull('assunto_id')->get();
        $curriculos = $pendentes(Curriculo::class, 'recebido_em')->get();
        if ($contatos->isEmpty() && $curriculos->isEmpty()) {
            return $r;
        }
        if (! $this->smtp->pronto()) {
            $r['aguardando_smtp'] = true;
            foreach ([...$contatos, ...$curriculos] as $item) {
                $item->forceFill(['aviso_erro' => 'Aguardando o servidor de e-mail (Segurança › SMTP).'])->saveQuietly();
            }

            return $r;
        }

        foreach ($contatos as $c) {
            $this->avisar($c, $this->destinatarios->enderecos(Destinatario::ASSUNTO, $c->assunto_id ? (int) $c->assunto_id : -1),
                fn (array $para) => $this->smtp->enviar($para, 'Contato pelo site: '.$c->rotuloAssunto().' — '.$c->nome, 'emails.site-contato',
                    ['contato' => $c, 'recebido' => self::local($c->criado_em), 'link' => route('webmaster.contato.mensagens.show', $c)], $c->email),
                EventoSite::CONTATO, $r);
        }
        foreach ($curriculos as $c) {
            $para = $c->oportunidade_id
                ? $this->destinatarios->enderecos(Destinatario::OPORTUNIDADE, (int) $c->oportunidade_id)
                : [];
            // Vaga sem destinatário próprio: vai para os do banco de talentos.
            if ($para === []) {
                $para = $this->destinatarios->enderecos(Destinatario::CURRICULOS, null);
            }
            $anexar = $c->arquivo_bytes <= self::ANEXO_MAX_BYTES && app(TrabalheConosco::class)->arquivoExiste($c);
            $this->avisar($c, $para,
                fn (array $para) => $this->smtp->enviar($para, 'Currículo pelo site: '.$c->vaga().' — '.$c->nome, 'emails.site-curriculo',
                    ['curriculo' => $c, 'recebido' => self::local($c->recebido_em), 'anexado' => $anexar,
                        'link' => route('webmaster.trabalhe.curriculos.show', $c)], $c->email,
                    $anexar ? [['caminho' => $c->arquivo, 'nome' => $c->arquivo_nome, 'tipo' => $c->arquivo_tipo]] : []),
                EventoSite::CURRICULO, $r);
        }

        return $r;
    }

    /** @param  list<string>  $para */
    private function avisar(ContatoSite|Curriculo $item, array $para, callable $enviar, string $registro, array &$r): void
    {
        if ($para === []) {
            $item->forceFill(['aviso_tentativas' => self::TENTATIVAS,
                'aviso_erro' => 'Sem destinatários: a mensagem ficou só no portal.'])->saveQuietly();
            $r['sem_destino']++;

            return;
        }
        try {
            $enviar($para);
            $item->forceFill(['aviso_enviado_em' => now(), 'aviso_erro' => null, 'aviso_tentativas' => $item->aviso_tentativas + 1])->saveQuietly();
            EventoSite::create(['registro' => $registro, 'registro_id' => $item->id, 'tipo' => 'aviso',
                'texto' => 'Aviso enviado para '.implode(', ', $para)]);
            $r['enviados']++;
        } catch (RuntimeException $e) {
            $item->forceFill(['aviso_tentativas' => $item->aviso_tentativas + 1, 'aviso_erro' => mb_substr($e->getMessage(), 0, 500)])->saveQuietly();
            $r['erros']++;
        }
    }

    private static function local($data): string
    {
        return $data ? $data->copy()->timezone(config('oee.fuso_exibicao'))->format('d/m/Y \à\s H:i') : '';
    }
}
