<?php

namespace Tests\Feature;

use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\HistoricoOs;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Teams\AvisoGatilhoTeams;
use App\Models\Teams\ContaTeams;
use App\Models\Teams\ConversaBotTeams;
use App\Models\Teams\MensagemTeams;
use App\Models\Usuario;
use App\Services\Manutencao\FluxoOrdemServico;
use App\Services\Teams\GatilhosTeams;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Bot do Teams: avaliação da OS com os botões Ótimo · Bom · Ruim (pedido do usuário em 18/12/2026). */
class TeamsBotTest extends TestCase
{
    use RefreshDatabase;

    private const TENANT = '11111111-2222-3333-4444-555555555555';

    private const APP = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';

    private const SERVICO = 'https://smba.trafficmanager.net/amer/';

    private ?string $chavePrivada = null;

    private Usuario $solicitante;

    private Usuario $outro;

    private AreaExecutante $area;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.teams_bot' => ['app_id' => self::APP, 'segredo' => 'segredo', 'tenant' => self::TENANT,
            'catalogo_id' => 'catalogo-1', 'service_url' => 'https://smba.trafficmanager.net/teams/']]);
        // Chave RSA SÓ de teste (o Windows não gera sem o openssl.cnf): assina o token "da Microsoft" do teste.
        $this->chavePrivada = (string) file_get_contents(base_path('tests/fixtures/chave-teste-bot-teams.pem'));
        $chave = openssl_pkey_get_private($this->chavePrivada);
        $rsa = openssl_pkey_get_details($chave)['rsa'];
        $b64 = fn (string $v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        Http::fake([
            'login.botframework.com/v1/.well-known/openidconfiguration' => Http::response(['jwks_uri' => 'https://login.botframework.com/v1/.well-known/keys']),
            'login.botframework.com/v1/.well-known/keys' => Http::response(['keys' => [['kty' => 'RSA', 'use' => 'sig', 'kid' => 'k1',
                'n' => $b64($rsa['n']), 'e' => $b64($rsa['e']), 'endorsements' => ['msteams']]]]),
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'token-bot', 'expires_in' => 3600]),
            'graph.microsoft.com/v1.0/users/*/teamwork/installedApps/*/chat' => Http::response(['id' => '19:bot-sara']),
            'graph.microsoft.com/v1.0/users/*/teamwork/installedApps*' => fn (Request $r) => $r->method() === 'POST'
                ? Http::response([], 201) : Http::response(['value' => [['id' => 'inst-1']]]),
            'smba.trafficmanager.net/*' => Http::response(['id' => 'atividade-1'], 201),
            'graph.microsoft.com/v1.0/chats' => Http::response(['id' => '19:chat-sara'], 201),
            'graph.microsoft.com/v1.0/chats/*/messages' => Http::response(['id' => '1'], 201),
        ]);
        $this->solicitante = Usuario::create(['entra_oid' => 'oid-sol', 'nome' => 'Sara Solicitante', 'email' => 'sara@empresa.com', 'ultimo_login_em' => now()]);
        $this->solicitante->definirPerfis(['solicitante_manutencao']);
        $this->outro = Usuario::create(['entra_oid' => 'oid-outro', 'nome' => 'Otto', 'email' => 'otto@empresa.com', 'ultimo_login_em' => now()]);
        $this->area = AreaExecutante::create(['codigo' => 'MEC', 'nome' => 'Mecânica', 'unidade' => 'manutencao']);
    }

    private function os(string $status = 'concluida'): OrdemServico
    {
        $ss = SolicitacaoServico::create(['titulo' => 'Vazamento de óleo', 'unidade' => 'manutencao', 'solicitante_id' => $this->solicitante->id,
            'tipo' => 'corretiva', 'area_executante_id' => $this->area->id, 'centro_custo' => '1001', 'prioridade' => 'alta',
            'descricao' => 'Vazamento no cilindro', 'status' => 'aprovada']);

        return OrdemServico::create(['unidade' => 'manutencao', 'tipo' => 'corretiva', 'titulo' => 'Vazamento de óleo', 'solicitacao_id' => $ss->id,
            'solicitante_id' => $this->solicitante->id, 'area_executante_id' => $this->area->id, 'prioridade' => 'alta',
            'descricao' => 'Vazamento no cilindro', 'status' => $status, 'solucao' => 'Troca da vedação']);
    }

    private function token(array $mudar = []): string
    {
        return JWT::encode($mudar + ['iss' => 'https://api.botframework.com', 'aud' => self::APP, 'serviceUrl' => self::SERVICO,
            'iat' => time(), 'nbf' => time() - 10, 'exp' => time() + 3600], $this->chavePrivada, 'RS256', 'k1');
    }

    private function clique(OrdemServico $os, string $nota, string $oid = 'oid-sol', ?string $justificativa = null, ?string $token = null, string $tenant = self::TENANT, string $canal = 'msteams')
    {
        $data = ['os' => $os->id, 'nota' => $nota] + ($justificativa !== null ? ['justificativa' => $justificativa] : []);

        return $this->postJson('/oee/api/teams/bot', [
            'type' => 'invoke', 'name' => 'adaptiveCard/action', 'channelId' => $canal, 'serviceUrl' => self::SERVICO,
            'from' => ['id' => '29:x', 'aadObjectId' => $oid],
            'conversation' => ['id' => 'a:conversa', 'conversationType' => 'personal', 'tenantId' => $tenant],
            'channelData' => ['tenant' => ['id' => $tenant]],
            'value' => ['action' => ['type' => 'Action.Execute', 'verb' => 'avaliar', 'data' => $data]],
        ], ['Authorization' => 'Bearer '.($token ?? $this->token())]);
    }

    public function test_otimo_e_bom_encerram_a_os_e_o_cartao_vira_o_resultado(): void
    {
        $os = $this->os();
        $this->clique($os, 'excelente')->assertOk()->assertJsonPath('statusCode', 200)
            ->assertJsonPath('type', 'application/vnd.microsoft.card.adaptive')
            ->assertJsonPath('value.body.0.text', 'Obrigado! Avaliação registrada: Ótimo — '.$os->numeroFormatado());
        $this->assertSame(['encerrada', 'excelente'], [$os->fresh()->status, $os->fresh()->avaliacao]);
        $this->assertSame('Avaliação: Excelente (pelo Teams).', HistoricoOs::where('ordem_servico_id', $os->id)->where('acao', 'avaliada')->value('observacao'));
        $this->assertSame('a:conversa', ConversaBotTeams::where('usuario_id', $this->solicitante->id)->value('conversa_id'));

        // Clicar de novo (ou em outro botão) não avalia outra vez.
        $this->clique($os, 'boa')->assertOk()->assertJsonPath('value.body.1.text', 'Esta OS já foi avaliada: Ótimo.');
        $this->assertSame('excelente', $os->fresh()->avaliacao);

        $bom = $this->os();
        $this->clique($bom, 'boa')->assertOk();
        $this->assertSame(['encerrada', 'boa'], [$bom->fresh()->status, $bom->fresh()->avaliacao]);
    }

    public function test_ruim_exige_a_justificativa_e_devolve_a_os_para_a_manutencao(): void
    {
        $os = $this->os();
        $this->clique($os, 'ruim', justificativa: '  ')->assertOk()->assertJsonPath('value.actions.2.title', 'Ruim');
        $this->clique($os, 'ruim', justificativa: 'ruim demais')->assertOk()   // curta demais (mínimo 15)
            ->assertJsonPath('value.body.2.text', 'Na avaliação Ruim, escreva a justificativa com pelo menos 15 caracteres: a OS volta para a manutenção.');
        $this->assertSame('concluida', $os->fresh()->status);

        $this->clique($os, 'ruim', justificativa: 'Continua vazando')->assertOk()
            ->assertJsonPath('value.body.2.text', '**Justificativa:** Continua vazando');
        $this->assertSame(['em_execucao', 'ruim', 'Continua vazando'], [$os->fresh()->status, $os->fresh()->avaliacao, $os->fresh()->aceite_observacao]);
        $this->assertSame('Avaliação: Ruim (pelo Teams). Motivo: Continua vazando',
            HistoricoOs::where('ordem_servico_id', $os->id)->where('acao', 'avaliada_ruim')->value('observacao'));
    }

    public function test_so_o_solicitante_avalia(): void
    {
        $os = $this->os();
        $this->clique($os, 'excelente', 'oid-outro')->assertOk()->assertJsonPath('value.body.1.text', 'Só quem solicitou o serviço pode avaliar a OS.');
        $this->clique($os, 'excelente', 'oid-desconhecido')->assertOk();
        $this->assertSame('concluida', $os->fresh()->status);
    }

    public function test_pedido_sem_token_valido_ou_de_outro_locatario_e_recusado(): void
    {
        $os = $this->os();
        $this->clique($os, 'excelente', token: 'abc.def.ghi')->assertStatus(401);
        $this->clique($os, 'excelente', token: $this->token(['aud' => 'outro-app']))->assertStatus(401);
        $this->clique($os, 'excelente', token: $this->token(['iss' => 'https://malicioso.example']))->assertStatus(401);
        $this->clique($os, 'excelente', tenant: '99999999-0000-0000-0000-000000000000')->assertStatus(401);
        // Direct Line / Web Chat: o token é válido, mas o "from" é montado por quem chama → recusado.
        $this->clique($os, 'excelente', canal: 'directline')->assertStatus(401);
        $this->clique($os, 'excelente', canal: 'webchat')->assertStatus(401)->assertContent('');
        // O motivo fica só na aba Erros do Controle de APIs (quem chamou recebe a resposta vazia).
        $this->assertSame('Recusado: Canal não aceito: webchat',
            DB::table('erros_apis')->orderByDesc('id')->value('mensagem'));
        $this->postJson('/oee/api/teams/bot', ['type' => 'message'])->assertStatus(401);
        config(['services.teams_bot.app_id' => null]);
        $this->clique($os, 'excelente')->assertStatus(401);
        $this->assertSame('concluida', $os->fresh()->status);
    }

    public function test_conclusao_vai_pelo_bot_com_os_botoes_e_sem_bot_segue_com_os_links(): void
    {
        ContaTeams::create(['conta_oid' => 'oid-remetente', 'conta_email' => 'oee@empresa.com', 'conta_nome' => 'OEE Alumbra',
            'refresh_token' => 'rt', 'access_token' => 'at', 'token_expira_em' => now()->addHour(), 'conectado_em' => now()]);
        $gatilhos = app(GatilhosTeams::class);
        $g = $gatilhos->todos()->firstWhere('chave', 'ss_os_concluida');
        $g->forceFill(['ativo' => true, 'ultimo_id' => 0, 'ativado_em' => now()])->save();
        $mantenedor = Usuario::create(['entra_oid' => 'oid-man', 'nome' => 'Mário', 'email' => 'mario@empresa.com']);
        $os = $this->os();
        app(FluxoOrdemServico::class)->registrar($os, null, 'concluir', 'em_execucao', 'concluida', null, $mantenedor);

        $gatilhos->verificar();

        $this->assertSame('enviado', AvisoGatilhoTeams::where('gatilho_id', $g->id)->value('situacao'));
        $this->assertSame('Bot Intranet Alumbra', MensagemTeams::latest('id')->value('remetente_email'));
        Http::assertSent(function (Request $r) {
            $cartao = $r['attachments'][0]['content'] ?? null;

            return str_starts_with($r->url(), 'https://smba.trafficmanager.net/teams/v3/conversations/')
                && $cartao && collect($cartao['actions'])->pluck('title')->all() === ['Ótimo', 'Bom', 'Ruim', 'Abrir a OS']
                && ! str_contains(json_encode($cartao), 'Como foi o atendimento?** [');
        });
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/chats/'));

        // Sem o bot: a mesma conclusão vai com os links pela conta remetente.
        config(['services.teams_bot.app_id' => null]);
        $os2 = $this->os();
        app(FluxoOrdemServico::class)->registrar($os2, null, 'concluir', 'em_execucao', 'concluida', null, $mantenedor);
        $gatilhos->verificar();
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/chats/') && str_contains((string) $r['body']['content'], 'avaliacao=boa'));
    }

    public function test_pacote_do_app_tem_o_manifesto_com_o_bot(): void
    {
        $admin = Usuario::create(['entra_oid' => 'oid-admin', 'nome' => 'Admin TI', 'email' => 'ti@empresa.com']);
        $admin->definirPerfis(['admin_tecnologia']);
        $this->actingAs($admin->fresh())->get(route('admin.teams'))->assertOk()->assertSee('Serviços do bot')->assertSee('Avaliação da OS')->assertSee('Bot · Avaliação da OS')->assertSee('Usuários que recebem')->assertSee('data-teams-dest-dialogo', false)
            ->assertSee('/oee/api/teams/bot');
        $r = $this->get(route('admin.teams.bot.pacote'))->assertOk();
        $zip = new \ZipArchive;
        $zip->open($r->getFile()->getPathname());
        $manifesto = json_decode($zip->getFromName('manifest.json'), true);
        $this->assertSame(self::APP, $manifesto['bots'][0]['botId']);
        $this->assertSame(self::APP, $manifesto['webApplicationInfo']['id']);
        $this->assertSame('Bot Intranet Alumbra', $manifesto['name']['short']);
        $this->assertSame([192, 192], array_slice(getimagesizefromstring($zip->getFromName('color.png')), 0, 2));
        $this->assertSame([32, 32], array_slice(getimagesizefromstring($zip->getFromName('outline.png')), 0, 2));
        $this->assertSame('1.0.2', $manifesto['version']);
        $zip->close();
    }
}
