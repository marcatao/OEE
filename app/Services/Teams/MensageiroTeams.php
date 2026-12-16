<?php

namespace App\Services\Teams;

use App\Models\Teams\MensagemTeams;
use App\Models\Usuario;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Regra ÚNICA de envio de mensagens do portal pelo Microsoft Teams (pedido do usuário em 09/12/2026), em nome da conta
 * remetente (`ContaRemetenteTeams`). Destinos:
 * - USUÁRIO do portal (ativo, que já entrou pelo Office 365, `entra_oid`): chat individual da conta remetente com ele
 *   (`POST /chats` oneOnOne devolve o chat que já existe) + mensagem;
 * - GRUPO DO TEAMS (escolha do usuário): canal de uma equipe de que a conta remetente participa, ou chat em grupo dela.
 * Todo envio (certo ou com erro) fica em `teams_mensagens`. Base para os avisos e relatórios agendados que virão.
 */
class MensageiroTeams
{
    public const TEXTO_MAX = 4000;

    public function __construct(private readonly ContaRemetenteTeams $conta) {}

    /** Usuários que podem receber: ativos, com login do Office 365 já feito no portal. */
    public static function usuariosDestino()
    {
        return Usuario::where('ativo', true)->whereNotNull('entra_oid')->whereNotNull('ultimo_login_em')
            ->orderBy('nome')->get(['id', 'nome', 'email', 'entra_oid']);
    }

    public function paraUsuario(Usuario $destino, string $texto, ?Usuario $quem, ?int $gatilhoId = null): MensagemTeams
    {
        return $this->registrar('usuario', $texto, $quem, ['usuario_id' => $destino->id, 'destino_nome' => $destino->nome, 'gatilho_id' => $gatilhoId],
            function () use ($destino) {
                $conta = $this->conta->conta();
                if (! $destino->entra_oid) {
                    throw new RuntimeException('Este usuário nunca entrou pelo Office 365 (sem conta no Entra ID).');
                }
                if (strcasecmp((string) $destino->entra_oid, (string) $conta?->conta_oid) === 0) {
                    throw new RuntimeException('O destinatário é a própria conta remetente: escolha outra pessoa.');
                }
                $membro = fn (string $oid) => ['@odata.type' => '#microsoft.graph.aadUserConversationMember', 'roles' => ['owner'],
                    'user@odata.bind' => ContaRemetenteTeams::GRAPH."/users('{$oid}')"];
                $chat = $this->conta->graph()->post(ContaRemetenteTeams::GRAPH.'/chats', ['chatType' => 'oneOnOne',
                    'members' => [$membro((string) $conta->conta_oid), $membro((string) $destino->entra_oid)]]);
                if (! $chat->successful()) {
                    throw new RuntimeException('Não foi possível abrir o chat: '.$this->conta->erroDe($chat->json(), $chat->status()));
                }

                return $this->postar('/chats/'.rawurlencode((string) $chat->json('id')).'/messages', (string) $chat->json('id'));
            });
    }

    /** `$destino` = "canal:{equipe}|{canal}" ou "chat:{id}" (lista de `gruposDoTeams`). */
    public function paraGrupo(string $destino, string $nome, string $texto, ?Usuario $quem, ?int $gatilhoId = null): MensagemTeams
    {
        if (str_starts_with($destino, 'canal:') && str_contains($destino, '|')) {
            [$equipe, $canal] = explode('|', substr($destino, 6), 2);

            return $this->registrar('canal', $texto, $quem, ['destino_ref' => $destino, 'destino_nome' => $nome, 'gatilho_id' => $gatilhoId],
                fn () => $this->postar('/teams/'.rawurlencode($equipe).'/channels/'.rawurlencode($canal).'/messages', null));
        }
        if (str_starts_with($destino, 'chat:')) {
            $chat = substr($destino, 5);

            return $this->registrar('chat', $texto, $quem, ['destino_ref' => $destino, 'destino_nome' => $nome, 'gatilho_id' => $gatilhoId],
                fn () => $this->postar('/chats/'.rawurlencode($chat).'/messages', $chat));
        }
        throw new RuntimeException('Grupo do Teams inválido.');
    }

    /**
     * Equipes (com os canais) e chats em grupo da conta remetente, para escolher o destino. Guardado 10 minutos.
     *
     * @return list<array{valor: string, nome: string, tipo: string}>
     */
    public function gruposDoTeams(bool $atualizar = false): array
    {
        $conta = $this->conta->conta();
        $chave = 'teams.grupos.'.($conta?->conta_oid ?? '-');
        if ($atualizar) {
            Cache::forget($chave);
        }

        return Cache::remember($chave, 600, function () {
            $g = $this->conta->graph();
            $lista = [];
            $equipes = $g->get(ContaRemetenteTeams::GRAPH.'/me/joinedTeams', ['$select' => 'id,displayName']);
            if (! $equipes->successful()) {
                throw new RuntimeException('Não foi possível ler as equipes: '.$this->conta->erroDe($equipes->json(), $equipes->status()));
            }
            foreach ($equipes->json('value') ?? [] as $eq) {
                $canais = $g->get(ContaRemetenteTeams::GRAPH.'/teams/'.rawurlencode($eq['id']).'/channels', ['$select' => 'id,displayName']);
                foreach ($canais->successful() ? ($canais->json('value') ?? []) : [] as $c) {
                    $lista[] = ['valor' => 'canal:'.$eq['id'].'|'.$c['id'], 'nome' => $eq['displayName'].' › '.$c['displayName'], 'tipo' => 'canal'];
                }
            }
            $chats = $g->get(ContaRemetenteTeams::GRAPH.'/me/chats', ['$filter' => "chatType eq 'group'", '$expand' => 'members', '$top' => 50]);
            foreach ($chats->successful() ? ($chats->json('value') ?? []) : [] as $c) {
                $nomes = collect($c['members'] ?? [])->pluck('displayName')->filter()->take(4)->implode(', ');
                $lista[] = ['valor' => 'chat:'.$c['id'], 'nome' => trim((string) ($c['topic'] ?? '')) ?: ('Chat em grupo: '.($nomes ?: 'sem nome')), 'tipo' => 'chat'];
            }

            return $lista;
        });
    }

    /**
     * Texto simples → HTML do Teams (escapado; **negrito**; quebras de linha viram <br>). Links: endereço http(s) solto
     * vira link com o próprio endereço; `[texto](https://...)` vira link com o texto (16/12/2026: "Ruim · Bom · Ótimo"
     * da avaliação da OS, sem mostrar o endereço comprido).
     */
    public static function html(string $texto): string
    {
        // Escapa tudo e só depois aceita **negrito** e os links (numa passada só: o endereço do link com nome não é
        // transformado de novo); quebras = <br>.
        $html = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', e(trim($texto)));
        $html = preg_replace_callback('~\[([^\[\]\n]+)\]\((https?://[^\s<>"()]+)\)|https?://[^\s<>"]+~u', function (array $m) {
            if (($m[1] ?? '') !== '') {
                return '<a href="'.$m[2].'">'.$m[1].'</a>';
            }
            $url = rtrim($m[0], '.,;:!?)');            // pontuação no fim da frase não faz parte do endereço
            $resto = substr($m[0], strlen($url));

            return '<a href="'.$url.'">'.$url.'</a>'.$resto;
        }, (string) $html);

        return nl2br((string) $html, false);
    }

    /** O texto sem as marcas de negrito e com só o texto dos links com nome (listas e histórico da tela). */
    public static function semMarcas(string $texto): string
    {
        return str_replace('**', '', (string) preg_replace('~\[([^\[\]\n]+)\]\((https?://[^\s<>"()]+)\)~u', '$1', $texto));
    }

    /** A mensagem numa linha só (listas da tela): sem marcas, as linhas não vazias separadas por " · ". */
    public static function resumo(string $texto): string
    {
        $linhas = array_filter(array_map('trim', preg_split('/\R/u', self::semMarcas($texto)) ?: []), fn ($l) => $l !== '');

        return implode(' · ', $linhas);
    }

    /** @return array{chat_id: ?string, mensagem_id: ?string} */
    private function postar(string $caminho, ?string $chatId): array
    {
        $r = $this->conta->graph()->post(ContaRemetenteTeams::GRAPH.$caminho, ['body' => ['contentType' => 'html', 'content' => $this->textoAtual]]);
        if (! $r->successful()) {
            throw new RuntimeException('O Teams recusou a mensagem: '.$this->conta->erroDe($r->json(), $r->status()));
        }

        return ['chat_id' => $chatId, 'mensagem_id' => (string) $r->json('id')];
    }

    private string $textoAtual = '';

    private function registrar(string $tipo, string $texto, ?Usuario $quem, array $destino, callable $enviar): MensagemTeams
    {
        $texto = Str::limit(trim($texto), self::TEXTO_MAX, '');
        $this->textoAtual = self::html($texto);
        $msg = new MensagemTeams($destino + ['destino_tipo' => $tipo, 'texto' => $texto, 'enviado_por_id' => $quem?->id,
            'remetente_email' => $this->conta->conta()?->conta_email]);
        try {
            if ($texto === '') {
                throw new RuntimeException('Escreva a mensagem.');
            }
            $ids = $enviar();
            $msg->fill(['status' => 'enviada'] + $ids);
        } catch (Throwable $e) {
            $msg->fill(['status' => 'erro', 'erro' => Str::limit($e->getMessage(), 990)]);
        }
        $msg->save();

        return $msg;
    }
}
