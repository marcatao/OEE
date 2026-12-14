<?php

namespace App\Services\Biblioteca;

use App\Models\Biblioteca\Configuracao;
use App\Models\Biblioteca\Emprestimo;
use App\Models\Biblioteca\Reserva;
use App\Models\Usuario;
use App\Services\Email\ServidorSmtp;
use App\Services\Teams\MensageiroTeams;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * Notificações da Biblioteca (pedido do usuário em 15/12/2026) — regra ÚNICA:
 * - SEMANAL (agendador `biblioteca:avisos`, segunda-feira 08:00 local): a Gestão de RH (todos os usuários ativos com o
 *   perfil `gestao_rh`) recebe a lista dos livros com devolução atrasada; cada LEITOR com livro atrasado recebe o lembrete
 *   para devolver. Por e-mail (Segurança › SMTP) e, se a conta remetente do Teams estiver conectada, também pelo Teams.
 *   Sem atraso = nada é enviado. Uma vez por semana (o envio fica registrado na configuração).
 * - O parâmetro `biblioteca_configuracao.aviso_atrasos_ativo` (Balcão, só a gestão) liga ou desliga TODAS as notificações
 *   da biblioteca para todos: o aviso semanal e os avisos do sino (NotificacoesUsuario).
 */
class AvisosBiblioteca
{
    public function __construct(private readonly ServidorSmtp $smtp, private readonly MensageiroTeams $teams) {}

    public function ligados(): bool
    {
        try {
            return Configuracao::atual()->aviso_atrasos_ativo;
        } catch (Throwable) {
            return true; // tabela ainda não criada: o padrão é ligado
        }
    }

    public function alternar(Usuario $u, bool $ativo): Configuracao
    {
        $c = Configuracao::atual();
        $c->update(['aviso_atrasos_ativo' => $ativo]);

        return $c;
    }

    /** Todos do perfil Gestão de RH (próprio ou pelo grupo), ativos. @return Collection<int, Usuario> */
    public function gestao(): Collection
    {
        return Usuario::query()->where('ativo', true)->orderBy('nome')->get()->filter(fn (Usuario $u) => $u->temPerfil('gestao_rh'))->values();
    }

    /** @return Collection<int, Emprestimo> empréstimos atrasados, o mais antigo primeiro */
    public function atrasados(): Collection
    {
        return Emprestimo::query()->abertos()->with(['livro', 'usuario'])
            ->where('devolucao_prevista', '<', Emprestimo::hoje()->format('Y-m-d'))
            ->orderBy('devolucao_prevista')->get();
    }

    /**
     * Envio semanal. `forcar` = botão "Enviar agora" (vale mesmo com envio nesta semana, mas não com os avisos desligados).
     *
     * @return array{enviado: bool, motivo: string}
     */
    public function enviarSemanal(bool $forcar = false): array
    {
        $c = Configuracao::atual();
        if (! $c->aviso_atrasos_ativo) {
            return ['enviado' => false, 'motivo' => 'As notificações da biblioteca estão desligadas.'];
        }
        $semana = Emprestimo::hoje()->startOfWeek()->utc();
        if (! $forcar && $c->aviso_atrasos_enviado_em && $c->aviso_atrasos_enviado_em->gte($semana)) {
            return ['enviado' => false, 'motivo' => 'O aviso desta semana já foi enviado.'];
        }
        $atrasados = $this->atrasados();
        if ($atrasados->isEmpty()) {
            $this->registrar($c, 'Nenhum livro atrasado: nada enviado.');

            return ['enviado' => false, 'motivo' => 'Nenhum livro atrasado.'];
        }

        $email = 0;
        $teams = 0;
        $falhas = [];
        // Gestão de RH: a lista inteira.
        foreach ($this->gestao() as $g) {
            [$e, $t, $f] = $this->entregar($g, 'Biblioteca: '.$atrasados->count().' '.($atrasados->count() === 1 ? 'livro atrasado' : 'livros atrasados'),
                'emails.biblioteca-atrasos-gestao', ['atrasados' => $atrasados, 'nome' => $g->nome], $this->textoGestao($atrasados));
            $email += $e;
            $teams += $t;
            $falhas = array_merge($falhas, $f);
        }
        // Cada leitor com livro atrasado: o lembrete dele.
        foreach ($atrasados->whereNotNull('usuario_id')->groupBy('usuario_id') as $doLeitor) {
            $leitor = $doLeitor->first()->usuario;
            if (! $leitor || ! $leitor->ativo) {
                continue;
            }
            [$e, $t, $f] = $this->entregar($leitor, 'Biblioteca: devolva '.($doLeitor->count() === 1 ? 'o livro emprestado' : 'os livros emprestados'),
                'emails.biblioteca-atrasos-leitor', ['emprestimos' => $doLeitor, 'nome' => $leitor->nome], $this->textoLeitor($doLeitor));
            $email += $e;
            $teams += $t;
            $falhas = array_merge($falhas, $f);
        }

        $resumo = $atrasados->count().' atrasado(s); '.$email.' e-mail(s) e '.$teams.' mensagem(ns) no Teams'
            .($falhas ? '. Falhas: '.Str::limit(implode(' | ', array_unique($falhas)), 300) : '.');
        $this->registrar($c, $resumo, true);

        return ['enviado' => $email + $teams > 0, 'motivo' => $resumo];
    }

    /**
     * Pedido de livro concluído (15/12/2026, pedido do usuário): e-mail pelo SMTP do portal para todos da Gestão de RH com o
     * resumo (livro, onde está, quem pediu e quando); responder vai para quem pediu. Respeita o liga/desliga das
     * notificações da biblioteca. Falha só é registrada: o pedido já está gravado.
     *
     * @return int quantos destinatários receberam (0 = nada enviado)
     */
    public function avisarPedido(int $reservaId): int
    {
        try {
            $r = Reserva::query()->with(['livro.autor', 'livro.editora', 'livro.categoria', 'livro.localizacao', 'usuario'])->find($reservaId);
            if (! $r || ! $r->livro || ! $this->ligados() || ! $this->smtp->pronto()) {
                return 0;
            }
            $para = $this->gestao()->map(fn (Usuario $u) => $u->email_contato ?: $u->email)->filter()->unique()->values()->all();
            if ($para === []) {
                return 0;
            }
            $leitor = $r->usuario;
            $this->smtp->enviar($para, 'Biblioteca: pedido do livro "'.Str::limit($r->livro->titulo, 80).'" — '.($leitor?->nome ?? 'colaborador'),
                'emails.biblioteca-pedido', ['reserva' => $r, 'livro' => $r->livro, 'leitor' => $leitor,
                    'fila' => Reserva::query()->aguardando()->where('livro_id', $r->livro_id)->count()],
                $leitor ? ($leitor->email_contato ?: $leitor->email) : null);

            return count($para);
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }

    /** @return array{0: int, 1: int, 2: list<string>} e-mails, mensagens do Teams, falhas */
    private function entregar(Usuario $u, string $assunto, string $view, array $dados, string $textoTeams): array
    {
        $email = 0;
        $teams = 0;
        $falhas = [];
        $endereco = $u->email_contato ?: $u->email;
        if ($endereco && $this->smtp->pronto()) {
            try {
                $this->smtp->enviar($endereco, $assunto, $view, $dados + ['link' => route('biblioteca.index')]);
                $email++;
            } catch (Throwable $e) {
                $falhas[] = 'e-mail: '.Str::limit($e->getMessage(), 120);
            }
        }
        if ($u->entra_oid && $u->ultimo_login_em) {
            try {
                $this->teams->paraUsuario($u, $textoTeams, null);
                $teams++;
            } catch (Throwable $e) {
                $falhas[] = 'Teams: '.Str::limit($e->getMessage(), 120);
            }
        }

        return [$email, $teams, $falhas];
    }

    private function textoGestao(Collection $atrasados): string
    {
        $linhas = $atrasados->take(30)->map(fn (Emprestimo $e) => '• '.Str::limit($e->livro->titulo, 60).' (nº '.$e->livro->codigoFormatado().') — '
            .$e->nomeLeitor().' — devia voltar em '.$e->devolucao_prevista->format('d/m/Y').' ('.$e->diasDeAtraso().' dias)')->implode("\n");

        return '**Biblioteca: livros com devolução atrasada**'."\n".$linhas
            .($atrasados->count() > 30 ? "\n… e mais ".($atrasados->count() - 30) : '')
            ."\n".'**Mais informações:** '.route('biblioteca.gestao.painel');
    }

    private function textoLeitor(Collection $emprestimos): string
    {
        $linhas = $emprestimos->map(fn (Emprestimo $e) => '• '.Str::limit($e->livro->titulo, 60).' — devia voltar em '
            .$e->devolucao_prevista->format('d/m/Y').' ('.$e->diasDeAtraso().' dias de atraso)')->implode("\n");

        return '**Biblioteca: devolução atrasada**'."\n".$linhas."\nDevolva à Gestão de RH, por favor.\n"
            .'**Mais informações:** '.route('biblioteca.index');
    }

    private function registrar(Configuracao $c, string $resultado, bool $enviado = false): void
    {
        $c->forceFill(['aviso_atrasos_resultado' => Str::limit($resultado, 500, ''), 'aviso_atrasos_enviado_em' => $enviado ? now() : $c->aviso_atrasos_enviado_em])->save();
    }
}
