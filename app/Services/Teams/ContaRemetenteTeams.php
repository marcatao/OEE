<?php

namespace App\Services\Teams;

use App\Models\Teams\ContaTeams;
use App\Models\Usuario;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Conta Microsoft 365 REMETENTE das mensagens do portal no Teams (Segurança › Parâmetros do Teams, pedido do usuário em
 * 09/12/2026, opção escolhida: "conta remetente"). A Microsoft não deixa um aplicativo mandar chat sozinho (só com
 * permissão de migração), então uma conta com Teams é conectada UMA vez pelo administrador (OAuth "authorization code",
 * o MESMO registro do Entra ID do login, com as permissões DELEGADAS de `ESCOPOS`); o portal guarda o refresh token
 * criptografado e renova o acesso sozinho. Tudo sai em nome dessa conta.
 *
 * O endereço de retorno (`admin.teams.retorno`) precisa estar nos "URIs de redirecionamento" (Web) do registro do app.
 */
class ContaRemetenteTeams
{
    /** Permissões delegadas pedidas à conta remetente (com consentimento do administrador no Entra ID). */
    public const ESCOPOS = ['openid', 'profile', 'email', 'offline_access', 'User.Read', 'Chat.Create', 'ChatMessage.Send',
        'ChannelMessage.Send', 'Team.ReadBasic.All', 'Channel.ReadBasic.All', 'Chat.ReadBasic'];

    public const GRAPH = 'https://graph.microsoft.com/v1.0';

    /** A conta salva (ou null: nunca conectada). */
    public function conta(): ?ContaTeams
    {
        return ContaTeams::query()->orderByDesc('id')->first();
    }

    public function conectada(): bool
    {
        return (bool) $this->conta()?->conectada();
    }

    /** Endereço de login da Microsoft para conectar a conta remetente (o `state` volta no retorno). */
    public function urlConectar(string $state): string
    {
        $this->exigirEntra();

        return 'https://login.microsoftonline.com/'.config('services.azure.tenant').'/oauth2/v2.0/authorize?'.http_build_query([
            'client_id' => config('services.azure.client_id'),
            'response_type' => 'code',
            'redirect_uri' => $this->retorno(),
            'response_mode' => 'query',
            'scope' => implode(' ', self::ESCOPOS),
            'state' => $state,
            'prompt' => 'select_account',
        ]);
    }

    /** Troca o código do retorno pelos tokens, lê quem é a conta (/me) e grava (substitui a conta anterior). */
    public function concluir(string $codigo, Usuario $quem): ContaTeams
    {
        $this->exigirEntra();
        $tokens = $this->pedirToken(['grant_type' => 'authorization_code', 'code' => $codigo, 'redirect_uri' => $this->retorno()]);
        $me = $this->http($tokens['access_token'])->get(self::GRAPH.'/me', ['$select' => 'id,displayName,mail,userPrincipalName']);
        if (! $me->successful()) {
            throw new RuntimeException('A Microsoft não devolveu os dados da conta: '.$this->erroDe($me->json(), $me->status()));
        }
        $conta = $this->conta() ?? new ContaTeams;
        $conta->fill([
            'conta_oid' => (string) $me->json('id'),
            'conta_email' => (string) ($me->json('mail') ?: $me->json('userPrincipalName')),
            'conta_nome' => (string) $me->json('displayName'),
            'refresh_token' => $tokens['refresh_token'] ?? null,
            'access_token' => $tokens['access_token'],
            'token_expira_em' => now()->addSeconds(max(60, (int) ($tokens['expires_in'] ?? 3600) - 60)),
            'escopos' => Str::limit((string) ($tokens['scope'] ?? ''), 990, ''),
            'conectado_em' => now(),
            'conectado_por_id' => $quem->id,
            'ultimo_erro' => null,
        ])->save();
        if (! $conta->conectada()) {
            throw new RuntimeException('A Microsoft não devolveu o acesso permanente (offline_access). Confira as permissões do registro do app.');
        }

        return $conta;
    }

    /** Apaga os tokens (a linha fica, com a conta e quem conectou, como histórico). */
    public function desconectar(): void
    {
        $this->conta()?->forceFill(['refresh_token' => null, 'access_token' => null, 'token_expira_em' => null])->save();
    }

    /** Cliente do Graph com o token da conta remetente (renova pelo refresh token quando vai vencer). */
    public function graph(): PendingRequest
    {
        $conta = $this->conta();
        if (! $conta?->conectada()) {
            throw new RuntimeException('Nenhuma conta remetente conectada. Conecte a conta em Segurança › Parâmetros do Teams.');
        }
        if (! $conta->access_token || ! $conta->token_expira_em || $conta->token_expira_em->isBefore(now()->addMinutes(2))) {
            try {
                $tokens = $this->pedirToken(['grant_type' => 'refresh_token', 'refresh_token' => $conta->refresh_token,
                    'scope' => implode(' ', self::ESCOPOS)]);
            } catch (RuntimeException $e) {
                $conta->forceFill(['ultimo_erro' => Str::limit($e->getMessage(), 990)])->save();
                throw new RuntimeException('O acesso da conta remetente expirou ou foi revogado: conecte a conta de novo. ('.$e->getMessage().')');
            }
            $conta->forceFill([
                'access_token' => $tokens['access_token'],
                'refresh_token' => $tokens['refresh_token'] ?? $conta->refresh_token, // a Microsoft gira o refresh token
                'token_expira_em' => now()->addSeconds(max(60, (int) ($tokens['expires_in'] ?? 3600) - 60)),
            ])->save();
        }
        $conta->forceFill(['ultimo_uso_em' => now()])->save();

        return $this->http($conta->access_token);
    }

    public function retorno(): string
    {
        return route('admin.teams.retorno');
    }

    /** Mensagem de erro do Graph/Entra em português simples. */
    public function erroDe(mixed $json, int $status): string
    {
        $msg = is_array($json) ? ($json['error']['message'] ?? $json['error_description'] ?? null) : null;

        return Str::limit(trim(($msg ?: 'erro '.$status).($status ? " (HTTP {$status})" : '')), 400);
    }

    /** @return array<string, mixed> */
    private function pedirToken(array $campos): array
    {
        $r = $this->http()->asForm()->post('https://login.microsoftonline.com/'.config('services.azure.tenant').'/oauth2/v2.0/token', $campos + [
            'client_id' => config('services.azure.client_id'),
            'client_secret' => config('services.azure.client_secret'),
            'scope' => implode(' ', self::ESCOPOS),
        ]);
        if (! $r->successful() || ! is_string($r->json('access_token'))) {
            throw new RuntimeException('A Microsoft recusou o acesso: '.$this->erroDe($r->json(), $r->status()));
        }

        return $r->json();
    }

    private function exigirEntra(): void
    {
        if (! config('services.azure.tenant') || ! config('services.azure.client_id') || ! config('services.azure.client_secret')) {
            throw new RuntimeException('Entra ID não configurado (ENTRA_TENANT_ID, ENTRA_CLIENT_ID e ENTRA_CLIENT_SECRET no .env).');
        }
    }

    private function http(?string $token = null): PendingRequest
    {
        $http = Http::acceptJson()->timeout(30);
        if ($token) {
            $http = $http->withToken($token);
        }
        if ($proxy = config('services.azure.proxy')) {
            $http = $http->withOptions(['proxy' => $proxy]);
        }

        return $http;
    }
}
