<?php

namespace App\Services\Teams;

use RuntimeException;
use ZipArchive;

/**
 * Pacote do aplicativo do Teams do bot (manifest.json + ícones), baixado em Segurança › Parâmetros do Teams e enviado
 * pelo administrador no Centro de administração do Teams (Gerenciar aplicativos › Carregar novo aplicativo).
 * O id do app e o do bot = TEAMS_BOT_APP_ID; `webApplicationInfo` com o mesmo id deixa o bot se instalar sozinho no
 * Teams de quem vai receber o cartão (permissão TeamsAppInstallation.ReadWriteSelfForUser.All).
 */
class PacoteBotTeams
{
    /** Mudou o pacote (nome, ícone...)? Suba a versão: o Centro de administração do Teams só aceita versão maior. */
    public const VERSAO = '1.0.2';

    /** Nome do app no Teams (pedido do usuário em 18/12/2026; até 30 caracteres). */
    public const NOME = BotTeams::NOME;

    public function manifesto(): array
    {
        $id = BotTeams::appId();
        if ($id === '') {
            throw new RuntimeException('Informe TEAMS_BOT_APP_ID no .env antes de gerar o pacote.');
        }
        $url = rtrim((string) config('app.url'), '/').'/oee';
        $nome = (string) config('oee.nome', 'OEE Alumbra');

        return [
            '$schema' => 'https://developer.microsoft.com/json-schemas/teams/v1.17/MicrosoftTeams.schema.json',
            'manifestVersion' => '1.17',
            'version' => self::VERSAO,
            'id' => $id,
            'developer' => ['name' => 'Alumbra', 'websiteUrl' => $url, 'privacyUrl' => $url, 'termsOfUseUrl' => $url],
            'name' => ['short' => self::NOME, 'full' => self::NOME.' – avisos e avaliação dos chamados'],
            'description' => [
                'short' => 'Avisos do portal e avaliação dos chamados.',
                'full' => 'Avisa pelo Teams o andamento das solicitações de serviço do portal '.$nome
                    .' e permite avaliar o atendimento (Ótimo, Bom ou Ruim) sem sair do Teams.',
            ],
            'icons' => ['color' => 'color.png', 'outline' => 'outline.png'],
            'accentColor' => '#007A49',
            'bots' => [['botId' => $id, 'scopes' => ['personal'], 'isNotificationOnly' => false,
                'supportsFiles' => false, 'supportsCalling' => false, 'supportsVideo' => false]],
            'permissions' => ['identity', 'messageTeamMembers'],
            'validDomains' => array_values(array_filter([parse_url($url, PHP_URL_HOST)])),
            'webApplicationInfo' => ['id' => $id],
        ];
    }

    /** Caminho de um .zip temporário com o pacote (quem chama apaga depois de enviar). */
    public function zip(): string
    {
        $arquivo = tempnam(sys_get_temp_dir(), 'teams-bot-').'.zip';
        $zip = new ZipArchive;
        if ($zip->open($arquivo, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Não foi possível montar o pacote.');
        }
        $zip->addFromString('manifest.json', json_encode($this->manifesto(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $zip->addFromString('color.png', $this->icone('color.png'));
        $zip->addFromString('outline.png', $this->icone('outline.png'));
        $zip->close();

        return $arquivo;
    }

    /**
     * Ícones do app (pedido do usuário em 18/12/2026): o "A" da Alumbra (public/oee/img/alumbra-icone.svg) convertido em
     * PNG — color.png 192×192 (fundo verde inteiro, o Teams arredonda) e outline.png 32×32 (só o "A" branco, fundo
     * transparente), como o Teams exige. Trocou a arte? Gere os dois de novo e suba a VERSAO.
     */
    private function icone(string $nome): string
    {
        $caminho = resource_path('teams-bot/'.$nome);
        if (! is_file($caminho)) {
            throw new RuntimeException("Ícone do app não encontrado: resources/teams-bot/{$nome}.");
        }

        return (string) file_get_contents($caminho);
    }
}
