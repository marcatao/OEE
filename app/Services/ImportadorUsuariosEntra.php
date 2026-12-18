<?php

namespace App\Services;

use App\Models\Aplicativo\TokenAplicativo;
use App\Models\Entra\AgendaSincronizacaoEntra;
use App\Models\Entra\MudancaSituacaoEntra;
use App\Models\Usuario;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Cadastra no portal todas as contas do Entra ID que ainda não existem, já BLOQUEADAS (inativas e sem perfil): quem
 * tentar entrar recebe "acesso desativado" até um Administrador de Tecnologia ativar e dar os perfis.
 *
 * Lê o Microsoft Graph com o token do PRÓPRIO aplicativo (client credentials), que precisa da permissão de APLICATIVO
 * "User.Read.All" com consentimento do administrador no registro do aplicativo (veja o README).
 * Usuário que já existe no portal só muda de SITUAÇÃO (ativo) quando "Espelhar a situação" está ligado na agenda
 * (Segurança › Sincronização Entra ID, 18/12/2026); nome, perfis etc. nunca. Só entram membros da organização com conta habilitada (sem
 * convidados #EXT#), e os e-mails de config('oee.admins') ficam de fora (nascem administradores no primeiro login).
 */
class ImportadorUsuariosEntra
{
    private const GRAPH = 'https://graph.microsoft.com/v1.0';

    /** Trava das desativações em massa: no máximo max(10, 20% dos ativos) numa execução. */
    private const TRAVA_MINIMA = 10;

    private const TRAVA_PERCENTUAL = 20;

    private const CAMPOS = 'id,displayName,mail,userPrincipalName,accountEnabled,userType,department,jobTitle,officeLocation,mobilePhone,employeeId';

    /**
     * Cadastra as contas novas e, com "Espelhar a situação" ligado na agenda (Segurança › Sincronização Entra ID),
     * deixa a situação do portal igual à do Entra ID: conta habilitada = ativo; desabilitada ou apagada no Entra =
     * desativado. Quem foi desativado à mão no portal sem chegar ao Entra (`bloqueado_no_portal_em`) não é reativado.
     *
     * @return array{lidos: int, criados: int, existentes: int, ignorados: int, ativados: int, desativados: int, suspensos: int}
     */
    public function importar(?bool $espelhar = null): array
    {
        $espelhar ??= (bool) (AgendaSincronizacaoEntra::first()?->espelhar_situacao ?? false);
        $http = $this->http($this->tokenDoAplicativo());
        $existentes = Usuario::pluck('entra_oid')->map(fn ($oid) => Str::lower((string) $oid))->flip();
        $admins = array_flip(config('oee.admins'));
        $resumo = ['lidos' => 0, 'criados' => 0, 'existentes' => 0, 'ignorados' => 0, 'ativados' => 0, 'desativados' => 0, 'suspensos' => 0];
        $situacao = []; // oid => [habilitada, membro]

        $url = self::GRAPH.'/users?'.http_build_query(['$select' => self::CAMPOS, '$top' => 999]);
        $paginas = 0;
        while ($url && $paginas++ < 200) {
            $resposta = $http->get($url);
            if ($resposta->status() === 403) {
                throw new RuntimeException('O aplicativo não tem a permissão "User.Read.All" (de aplicativo, com consentimento do administrador) no Entra ID.');
            }
            $dados = $resposta->throw()->json();

            foreach ($dados['value'] ?? [] as $conta) {
                $resumo['lidos']++;
                $oid = Str::lower((string) ($conta['id'] ?? ''));
                $upn = (string) ($conta['userPrincipalName'] ?? '');
                $email = Str::lower(trim((string) ($conta['mail'] ?? '') ?: $upn));
                $membro = ($conta['userType'] ?? 'Member') === 'Member' && ! str_contains($upn, '#EXT#');
                if ($oid !== '') {
                    $situacao[$oid] = [($conta['accountEnabled'] ?? true) !== false, $membro];
                }
                if (isset($existentes[$oid])) {
                    $resumo['existentes']++;

                    continue;
                }
                if ($oid === '' || $email === '' || ($conta['accountEnabled'] ?? true) === false || ! $membro || isset($admins[$email])) {
                    $resumo['ignorados']++;

                    continue;
                }

                $texto = fn (string $campo, int $max = 120) => mb_substr(trim((string) ($conta[$campo] ?? '')), 0, $max) ?: null;
                $usuario = new Usuario([
                    'entra_oid' => $oid,
                    'entra_tenant_id' => config('services.azure.tenant'),
                    'nome' => mb_substr(trim((string) ($conta['displayName'] ?? '')) ?: $email, 0, 255),
                    'email' => mb_substr($email, 0, 255),
                    'perfil' => 'sem_acesso',
                    // Sem espelhar: bloqueado até a liberação. Espelhando: habilitada no Entra = ativo (sem perfil).
                    'ativo' => $espelhar,
                    'setor' => $texto('department'),
                    'cargo' => $texto('jobTitle'),
                    'departamento' => $texto('department'),
                    'local_escritorio' => $texto('officeLocation'),
                    'celular' => $texto('mobilePhone'),
                ]);
                $usuario->matricula = $texto('employeeId', 60);
                $usuario->entra_conta_habilitada = true;
                $usuario->entra_situacao_em = now();
                $usuario->save();
                $existentes[$oid] = true;
                $resumo['criados']++;
            }
            $url = $dados['@odata.nextLink'] ?? null;
        }

        $this->compararSituacao($situacao, $url === null && $situacao !== [], $espelhar, $resumo);

        return $resumo;
    }

    /**
     * Guarda a situação de cada conta no Entra (`entra_conta_habilitada`) e, espelhando, ativa/desativa no portal.
     * Conta que NÃO veio do Entra só conta como apagada se a leitura foi inteira e o id é um GUID (usuários técnicos
     * como o do IoT ficam de fora). Trava: desativar mais que max(10, 20% dos ativos) de uma vez = nada é desativado
     * (leitura incompleta ou erro no Entra) e a execução avisa.
     */
    private function compararSituacao(array $situacao, bool $leituraInteira, bool $espelhar, array &$resumo): void
    {
        $ativar = [];
        $desativar = [];
        $ativosComOid = 0;
        foreach (Usuario::get(['id', 'entra_oid', 'ativo', 'entra_conta_habilitada', 'bloqueado_no_portal_em']) as $u) {
            $oid = Str::lower((string) $u->entra_oid);
            $guid = (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $oid);
            if ($u->ativo && $guid) {
                $ativosComOid++;
            }
            if (isset($situacao[$oid])) {
                [$habilitada, $membro] = $situacao[$oid];
                if ($u->entra_conta_habilitada !== $habilitada) {
                    Usuario::whereKey($u->id)->update(['entra_conta_habilitada' => $habilitada, 'entra_situacao_em' => now()]);
                }
                if (! $espelhar) {
                    continue;
                }
                if ($habilitada && $membro && ! $u->ativo && $u->bloqueado_no_portal_em === null) {
                    $ativar[] = (int) $u->id;
                } elseif (! $habilitada && $u->ativo) {
                    $desativar[(int) $u->id] = 'Conta desabilitada no Entra ID.';
                }
            } elseif ($leituraInteira && $guid) {
                if ($u->entra_conta_habilitada !== false) {
                    Usuario::whereKey($u->id)->update(['entra_conta_habilitada' => false, 'entra_situacao_em' => now()]);
                }
                if ($espelhar && $u->ativo) {
                    $desativar[(int) $u->id] = 'Conta não existe mais no Entra ID.';
                }
            }
        }

        foreach ($ativar as $id) {
            Usuario::whereKey($id)->update(['ativo' => true, 'atualizado_em' => now()]);
            MudancaSituacaoEntra::registrar(['tipo' => 'usuario', 'usuario_id' => $id, 'acao' => 'ativado', 'sentido' => 'entra_portal',
                'detalhe' => 'Conta habilitada no Entra ID.']);
            $resumo['ativados']++;
        }

        if (count($desativar) > max(self::TRAVA_MINIMA, (int) ceil($ativosComOid * self::TRAVA_PERCENTUAL / 100))) {
            $resumo['suspensos'] = count($desativar);
            Log::warning('Sincronização do Entra ID: desativações suspensas pela trava', ['quantidade' => count($desativar), 'ativos' => $ativosComOid]);

            return;
        }
        foreach ($desativar as $id => $motivo) {
            Usuario::whereKey($id)->update(['ativo' => false, 'atualizado_em' => now()]);
            // Desativado: os celulares conectados saem na hora.
            TokenAplicativo::where('usuario_id', $id)->whereNull('revogado_em')->update(['revogado_em' => now()]);
            MudancaSituacaoEntra::registrar(['tipo' => 'usuario', 'usuario_id' => $id, 'acao' => 'desativado', 'sentido' => 'entra_portal', 'detalhe' => $motivo]);
            $resumo['desativados']++;
        }
    }

    /**
     * Portal → Entra ID: habilita/desabilita a conta (`accountEnabled`). Precisa da permissão de APLICATIVO
     * "User.EnableDisableAccount.All" (ou "User.ReadWrite.All"); conta com função de administrador no Entra exige
     * também uma função privilegiada do aplicativo. Devolve null quando deu certo ou o motivo da recusa.
     */
    public function definirContaHabilitada(string $oid, bool $habilitada): ?string
    {
        $resposta = $this->clienteGraph()->patch(self::GRAPH.'/users/'.rawurlencode($oid), ['accountEnabled' => $habilitada]);
        if ($resposta->successful()) {
            return null;
        }

        return match ($resposta->status()) {
            403 => 'o aplicativo não tem a permissão "User.EnableDisableAccount.All" (de aplicativo, com consentimento do administrador) ou a conta tem função de administrador no Entra ID.',
            404 => 'a conta não existe no Entra ID.',
            default => 'o Entra ID recusou a alteração ('.$resposta->status().').',
        };
    }

    /** Cliente do Microsoft Graph com o token do próprio aplicativo (também usado pela importação dos grupos). */
    public function clienteGraph()
    {
        return $this->http($this->tokenDoAplicativo());
    }

    private function tokenDoAplicativo(): string
    {
        $tenant = (string) config('services.azure.tenant');
        if ($tenant === '' || ! config('services.azure.client_id') || ! config('services.azure.client_secret')) {
            throw new RuntimeException('Entra ID não configurado (ENTRA_TENANT_ID, ENTRA_CLIENT_ID e ENTRA_CLIENT_SECRET no .env).');
        }
        $resposta = $this->http()->asForm()->post("https://login.microsoftonline.com/{$tenant}/oauth2/v2.0/token", [
            'grant_type' => 'client_credentials',
            'client_id' => config('services.azure.client_id'),
            'client_secret' => config('services.azure.client_secret'),
            'scope' => 'https://graph.microsoft.com/.default',
        ]);
        $token = $resposta->json('access_token');
        if (! $resposta->successful() || ! is_string($token)) {
            throw new RuntimeException('O Entra ID recusou o token do aplicativo: '.Str::limit((string) ($resposta->json('error_description') ?? $resposta->status()), 200));
        }

        return $token;
    }

    private function http(?string $token = null)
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
