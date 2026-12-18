<?php

namespace App\Services\Teams;

use App\Models\Teams\ConversaBotTeams;
use App\Models\Teams\GatilhoTeams;
use App\Models\Teams\MensagemTeams;
use App\Models\Usuario;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

/**
 * Bot do Teams (pedido do usuário em 18/12/2026: avaliar a SS com botões dentro do Teams). Regra ÚNICA da conversa com
 * o Bot Framework; o que o bot faz com cada clique fica em `AvaliacaoPeloTeams`.
 *
 * - Registro de aplicativo PRÓPRIO (locatário único, `services.teams_bot`) + recurso "Azure Bot" (F0, canal Teams).
 * - Entrada (`POST /oee/api/teams/bot`): todo pedido traz um token da Microsoft, conferido aqui (`validar`): assinatura
 *   pelas chaves publicadas (cache de 24 h, relidas uma vez se a chave não estiver lá), emissor, público = o app do bot,
 *   serviceUrl, endosso do canal e o locatário da empresa.
 * - Saída: token do bot (client credentials, escopo do Bot Framework) e envio para a conversa pessoal do usuário. Sem
 *   conversa guardada, o bot se instala no Teams da pessoa pelo Graph (permissão de APLICATIVO
 *   `TeamsAppInstallation.ReadWriteSelfForUser.All`) e usa o chat dessa instalação.
 */
class BotTeams
{
    public const GRAPH = 'https://graph.microsoft.com/v1.0';

    public const OPENID_BOT = 'https://login.botframework.com/v1/.well-known/openidconfiguration';

    public const EMISSOR_BOT = 'https://api.botframework.com';

    public const ESCOPO_BOT = 'https://api.botframework.com/.default';

    public const CARTAO = 'application/vnd.microsoft.card.adaptive';

    /** Nome do app no Teams (pedido do usuário em 18/12/2026: UM bot para todos os serviços da Intranet). */
    public const NOME = 'Bot Intranet Alumbra';

    /** Remetente gravado em `teams_mensagens` antes do nome atual (só leitura, para contar o que já saiu pelo bot). */
    public const REMETENTES_ANTIGOS = ['Bot do Teams'];

    /**
     * Serviços do bot, na ordem da tela (cada um implementa `ServicoBotTeams`). Serviço novo = acrescente aqui.
     *
     * @var list<class-string<ServicoBotTeams>>
     */
    public const SERVICOS = [AvaliacaoPeloTeams::class];

    /** @return list<ServicoBotTeams> */
    public static function servicos(): array
    {
        return array_map(fn (string $c) => app($c), self::SERVICOS);
    }

    public static function servicoDoVerbo(string $verbo): ?ServicoBotTeams
    {
        return collect(self::servicos())->first(fn (ServicoBotTeams $s) => in_array($verbo, $s->verbos(), true));
    }

    public static function servicoDoGatilho(string $chave): ?ServicoBotTeams
    {
        return collect(self::servicos())->first(fn (ServicoBotTeams $s) => in_array($chave, $s->gatilhos(), true));
    }

    /**
     * Situação de cada serviço para a tela Parâmetros do Teams: gatilhos (ligados ou não), cartões que o bot entregou e
     * falhas nos últimos `$dias` dias e os números próprios do serviço.
     *
     * @param  Collection<int, GatilhoTeams>  $gatilhos
     */
    public static function panorama($gatilhos, int $dias = 30): array
    {
        $desde = now()->subDays($dias);
        $remetentes = array_merge([self::NOME], self::REMETENTES_ANTIGOS);

        return array_map(function (ServicoBotTeams $s) use ($gatilhos, $desde, $remetentes) {
            $seus = $gatilhos->whereIn('chave', $s->gatilhos())->values();
            $ids = $seus->pluck('id')->all();
            $msgs = fn () => MensagemTeams::whereIn('gatilho_id', $ids)->where('criado_em', '>=', $desde);
            $ligados = $seus->where('ativo', true)->count();

            return [
                'servico' => $s,
                'gatilhos' => $seus,
                'situacao' => ! self::configurado() ? 'bot_desligado' : ($ligados > 0 ? 'ativo' : 'gatilhos_desligados'),
                'indicadores' => ['Cartões entregues' => $msgs()->whereIn('remetente_email', $remetentes)->where('status', 'enviada')->count()]
                    + $s->indicadores($desde)
                    + ['Falhas do bot (seguiram com link)' => $msgs()->where('status', 'erro')
                        ->where(fn ($q) => collect($remetentes)->each(fn ($r) => $q->orWhere('erro', 'like', $r.':%')))->count()],
            ];
        }, self::servicos());
    }

    public static function configurado(): bool
    {
        return filled(config('services.teams_bot.app_id')) && filled(config('services.teams_bot.segredo'))
            && filled(config('services.teams_bot.tenant'));
    }

    public static function appId(): string
    {
        return (string) config('services.teams_bot.app_id');
    }

    private static function tenant(): string
    {
        return strtolower((string) config('services.teams_bot.tenant'));
    }

    /** Confere o "Authorization: Bearer …" de um pedido do Teams. Qualquer falha = RuntimeException (a rota devolve 401). */
    public function validar(?string $autorizacao, array $atividade): void
    {
        if (! self::configurado()) {
            throw new RuntimeException('Bot do Teams não configurado.');
        }
        if (! preg_match('/^Bearer\s+(\S+)$/i', trim((string) $autorizacao), $m)) {
            throw new RuntimeException('Pedido sem token.');
        }
        $token = $m[1];
        $partes = explode('.', $token);
        if (count($partes) !== 3) {
            throw new RuntimeException('Token inválido.');
        }
        $cabecalho = json_decode((string) JWT::urlsafeB64Decode($partes[0]), true) ?: [];
        $corpo = json_decode((string) JWT::urlsafeB64Decode($partes[1]), true) ?: [];
        $emissor = (string) ($corpo['iss'] ?? '');
        $tenant = self::tenant();
        $doBot = $emissor === self::EMISSOR_BOT;
        $doEntra = in_array(strtolower($emissor), ["https://login.microsoftonline.com/{$tenant}/v2.0", "https://sts.windows.net/{$tenant}/"], true);
        if (! $doBot && ! $doEntra) {
            throw new RuntimeException('Emissor do token não aceito.');
        }
        $metadados = $doBot ? self::OPENID_BOT : "https://login.microsoftonline.com/{$tenant}/v2.0/.well-known/openid-configuration";

        $chaves = $this->chaves($metadados);
        $kid = (string) ($cabecalho['kid'] ?? '');
        if (! collect($chaves)->contains(fn ($c) => ($c['kid'] ?? null) === $kid)) {
            $chaves = $this->chaves($metadados, true); // chave nova (a Microsoft troca de tempos em tempos)
        }
        try {
            JWT::$leeway = 300;
            $dados = (array) JWT::decode($token, JWK::parseKeySet(['keys' => array_values($chaves)], 'RS256'));
        } catch (Throwable $e) {
            throw new RuntimeException('Token recusado: '.$e->getMessage());
        }

        $publico = (array) ($dados['aud'] ?? []);
        if (! in_array(self::appId(), array_map('strval', $publico), true)) {
            throw new RuntimeException('O token não é para este bot.');
        }
        $servico = (string) ($atividade['serviceUrl'] ?? '');
        if ($doBot && isset($dados['serviceUrl']) && rtrim((string) $dados['serviceUrl'], '/') !== rtrim($servico, '/')) {
            throw new RuntimeException('serviceUrl diferente do token.');
        }
        $chave = collect($chaves)->first(fn ($c) => ($c['kid'] ?? null) === $kid) ?? [];
        $canal = (string) ($atividade['channelId'] ?? '');
        // Só o Teams: em Direct Line/Web Chat quem chama monta o "from" e o channelData (dá para fingir outra pessoa).
        if ($canal !== 'msteams') {
            throw new RuntimeException('Canal não aceito: '.$canal);
        }
        if ($doBot && isset($chave['endorsements']) && ! in_array($canal, (array) $chave['endorsements'], true)) {
            throw new RuntimeException('Canal não endossado.');
        }
        $tenantAtividade = strtolower((string) ($atividade['channelData']['tenant']['id'] ?? $atividade['conversation']['tenantId'] ?? ''));
        if ($tenantAtividade !== $tenant) {
            throw new RuntimeException('Pedido de outro locatário.');
        }
        if ($servico !== '' && ! preg_match('~^https://[a-z0-9.-]+\.(trafficmanager\.net|botframework\.com|teams\.microsoft\.com)(/|$)~i', $servico)) {
            throw new RuntimeException('serviceUrl não aceita.');
        }
    }

    /** @return list<array<string, mixed>> chaves públicas (JWK) do emissor */
    private function chaves(string $metadados, bool $renovar = false): array
    {
        $cache = 'teams-bot-chaves:'.md5($metadados);
        if ($renovar) {
            Cache::forget($cache);
        }

        return Cache::remember($cache, 86400, function () use ($metadados) {
            $uri = (string) Http::timeout(15)->get($metadados)->throw()->json('jwks_uri');
            if (! str_starts_with($uri, 'https://login.')) {
                throw new UnexpectedValueException('jwks_uri inesperada.');
            }

            return array_values((array) Http::timeout(15)->get($uri)->throw()->json('keys'));
        });
    }

    /** Guarda a conversa pessoal de quem falou com o bot (instalou, escreveu ou clicou). */
    public function guardarConversa(array $atividade): ?ConversaBotTeams
    {
        $oid = (string) ($atividade['from']['aadObjectId'] ?? '');
        $conversa = (string) ($atividade['conversation']['id'] ?? '');
        $servico = (string) ($atividade['serviceUrl'] ?? '');
        if ($oid === '' || $conversa === '' || $servico === '' || ($atividade['conversation']['conversationType'] ?? 'personal') !== 'personal') {
            return null;
        }
        $u = self::usuarioDoOid($oid);

        return $u ? ConversaBotTeams::updateOrCreate(['usuario_id' => $u->id], ['conversa_id' => $conversa, 'service_url' => $servico]) : null;
    }

    public static function usuarioDoOid(string $oid): ?Usuario
    {
        return $oid === '' ? null : Usuario::where('entra_oid', strtolower($oid))->orWhere('entra_oid', $oid)->first();
    }

    /** Envia um cartão adaptável para a conversa pessoal do usuário; devolve o id da mensagem no Teams. */
    public function enviarCartao(Usuario $destino, array $cartao, string $resumo): string
    {
        if (! self::configurado()) {
            throw new RuntimeException('Bot do Teams não configurado.');
        }
        $atividade = ['type' => 'message', 'summary' => mb_substr($resumo, 0, 200),
            'attachments' => [['contentType' => self::CARTAO, 'content' => $cartao]]];
        $guardada = ConversaBotTeams::where('usuario_id', $destino->id)->first();
        $conversa = $guardada ?? $this->instalar($destino);
        $r = $this->postarAtividade($conversa, $atividade);
        if (! $r->successful() && $guardada && in_array($r->status(), [403, 404], true)) {
            // A pessoa tirou o app (ou a conversa mudou): instala de novo e tenta uma vez.
            $guardada->delete();
            $r = $this->postarAtividade($this->instalar($destino), $atividade);
        }
        if (! $r->successful()) {
            throw new RuntimeException('O Teams recusou o cartão do bot (HTTP '.$r->status().'): '.mb_substr((string) $r->body(), 0, 300));
        }

        return (string) $r->json('id');
    }

    private function postarAtividade(ConversaBotTeams $c, array $atividade)
    {
        return Http::withToken($this->tokenBot())->acceptJson()->timeout(20)
            ->post(rtrim($c->service_url, '/').'/v3/conversations/'.rawurlencode($c->conversa_id).'/activities', $atividade);
    }

    /** Instala o bot no Teams do usuário (se ainda não estiver) e guarda o chat da instalação. */
    private function instalar(Usuario $u): ConversaBotTeams
    {
        $oid = (string) $u->entra_oid;
        $catalogo = (string) config('services.teams_bot.catalogo_id');
        if ($oid === '') {
            throw new RuntimeException('Este usuário nunca entrou pelo Office 365 (sem conta no Entra ID).');
        }
        if ($catalogo === '') {
            throw new RuntimeException('Informe TEAMS_BOT_CATALOGO_ID (ID do app no catálogo do Teams) para o bot falar com quem ainda não o instalou.');
        }
        $graph = $this->graph();
        $base = self::GRAPH.'/users/'.rawurlencode($oid).'/teamwork/installedApps';
        $r = $graph->post($base, ['teamsApp@odata.bind' => self::GRAPH.'/appCatalogs/teamsApps/'.$catalogo]);
        if (! $r->successful() && $r->status() !== 409) {
            throw new RuntimeException('Não foi possível instalar o bot no Teams da pessoa (HTTP '.$r->status().'): '.($r->json('error.message') ?? ''));
        }
        $lista = $graph->get($base, ['$expand' => 'teamsApp', '$filter' => "teamsApp/id eq '{$catalogo}'"]);
        $instalacao = (string) $lista->json('value.0.id');
        if (! $lista->successful() || $instalacao === '') {
            throw new RuntimeException('O bot não aparece instalado no Teams da pessoa (HTTP '.$lista->status().').');
        }
        $chat = $graph->get($base.'/'.rawurlencode($instalacao).'/chat');
        if (! $chat->successful() || ! $chat->json('id')) {
            throw new RuntimeException('Não foi possível achar o chat do bot com a pessoa (HTTP '.$chat->status().').');
        }

        return ConversaBotTeams::updateOrCreate(['usuario_id' => $u->id],
            ['conversa_id' => (string) $chat->json('id'), 'service_url' => (string) config('services.teams_bot.service_url')]);
    }

    private function graph(): PendingRequest
    {
        return Http::withToken($this->token('https://graph.microsoft.com/.default'))->acceptJson()->timeout(20);
    }

    private function tokenBot(): string
    {
        return $this->token(self::ESCOPO_BOT);
    }

    /** Token do aplicativo do bot (client credentials), guardado até 5 min antes de vencer. */
    private function token(string $escopo): string
    {
        $chave = 'teams-bot-token:'.md5($escopo.'|'.self::appId());
        if ($t = Cache::get($chave)) {
            return $t;
        }
        $r = Http::asForm()->timeout(20)->post('https://login.microsoftonline.com/'.rawurlencode(self::tenant()).'/oauth2/v2.0/token', [
            'grant_type' => 'client_credentials', 'client_id' => self::appId(),
            'client_secret' => (string) config('services.teams_bot.segredo'), 'scope' => $escopo,
        ]);
        if (! $r->successful() || ! $r->json('access_token')) {
            throw new RuntimeException('O Entra ID recusou o acesso do bot ('.($r->json('error') ?? 'HTTP '.$r->status()).'). Confira TEAMS_BOT_APP_ID e TEAMS_BOT_SEGREDO.');
        }
        Cache::put($chave, (string) $r->json('access_token'), max(60, (int) $r->json('expires_in', 3600) - 300));

        return (string) $r->json('access_token');
    }
}
