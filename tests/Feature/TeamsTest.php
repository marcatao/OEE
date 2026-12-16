<?php

namespace Tests\Feature;

use App\Models\Teams\ContaTeams;
use App\Models\Teams\MensagemTeams;
use App\Models\Usuario;
use App\Services\Teams\MensageiroTeams;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Segurança › Parâmetros do Teams (pedido do usuário em 09/12/2026): conta remetente, envio e histórico. */
class TeamsTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.azure.tenant' => '11111111-1111-1111-1111-111111111111', 'services.azure.client_id' => 'cliente',
            'services.azure.client_secret' => 'segredo']);
        $this->admin = Usuario::create(['entra_oid' => 'oid-admin', 'nome' => 'Admin TI', 'email' => 'ti@empresa.com']);
        $this->admin->definirPerfis(['admin_tecnologia']);
        $this->admin = $this->admin->fresh();
    }

    private function conectar(): void
    {
        ContaTeams::create(['conta_oid' => 'oid-remetente', 'conta_email' => 'oee@empresa.com', 'conta_nome' => 'OEE Alumbra',
            'refresh_token' => 'rt-1', 'access_token' => 'at-1', 'token_expira_em' => now()->addHour(), 'conectado_em' => now()]);
    }

    public function test_so_o_administrador_de_tecnologia_abre_e_a_tela_explica_a_configuracao(): void
    {
        $outro = Usuario::create(['entra_oid' => 'oid-x', 'nome' => 'Ana', 'email' => 'ana@empresa.com']);
        $outro->definirPerfis(['admin_producao']);
        $this->actingAs($outro->fresh())->get(route('admin.teams'))->assertForbidden();

        $this->actingAs($this->admin)->get(route('admin.teams'))->assertOk()
            ->assertSee('Parâmetros do Teams')->assertSee('Nunca conectada')->assertSee(route('admin.teams.retorno'))
            ->assertSee('ChatMessage.Send')->assertSee('Conecte a conta remetente para enviar.');
    }

    public function test_conectar_a_conta_remetente_pelo_retorno_da_microsoft_e_tokens_criptografados(): void
    {
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'at-novo', 'refresh_token' => 'rt-novo', 'expires_in' => 3600, 'scope' => 'Chat.Create ChatMessage.Send']),
            'graph.microsoft.com/v1.0/me*' => Http::response(['id' => 'oid-remetente', 'displayName' => 'OEE Alumbra', 'mail' => 'oee@empresa.com']),
        ]);
        $r = $this->actingAs($this->admin)->post(route('admin.teams.conectar'));
        $this->assertStringStartsWith('https://login.microsoftonline.com/11111111-1111-1111-1111-111111111111/oauth2/v2.0/authorize', $r->headers->get('Location'));
        parse_str(parse_url($r->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->assertStringContainsString('ChatMessage.Send', $q['scope']);
        $this->assertSame(route('admin.teams.retorno'), $q['redirect_uri']);

        // state errado: recusa
        $this->get(route('admin.teams.retorno', ['state' => 'outro', 'code' => 'c']))->assertRedirect(route('admin.teams'))->assertSessionHas('erro');
        $r = $this->actingAs($this->admin)->post(route('admin.teams.conectar'));
        parse_str(parse_url($r->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->get(route('admin.teams.retorno', ['state' => $q['state'], 'code' => 'c']))->assertRedirect(route('admin.teams'))
            ->assertSessionHas('ok', 'Conta remetente conectada: OEE Alumbra (oee@empresa.com).');

        $c = ContaTeams::first();
        $this->assertSame('rt-novo', $c->refresh_token);
        $this->assertNotSame('rt-novo', \DB::table('teams_conta')->value('refresh_token')); // gravado criptografado
        $this->assertSame((int) $this->admin->id, (int) $c->conectado_por_id);

        $this->post(route('admin.teams.desconectar'))->assertRedirect();
        $this->assertFalse(ContaTeams::first()->conectada());
    }

    public function test_enviar_para_usuario_abre_o_chat_individual_e_registra_no_historico(): void
    {
        $this->conectar();
        $destino = Usuario::create(['entra_oid' => 'oid-bia', 'nome' => 'Bia', 'email' => 'bia@empresa.com', 'ultimo_login_em' => now()]);
        Usuario::create(['entra_oid' => 'oid-nunca', 'nome' => 'Nunca Entrou', 'email' => 'nunca@empresa.com']);
        Http::fake([
            'graph.microsoft.com/v1.0/chats' => Http::response(['id' => '19:chat-bia'], 201),
            'graph.microsoft.com/v1.0/chats/*/messages' => Http::response(['id' => '1700000000'], 201),
        ]);
        $this->actingAs($this->admin)->get(route('admin.teams'))->assertSee('Bia — bia@empresa.com')->assertDontSee('Nunca Entrou');

        $this->post(route('admin.teams.enviar'), ['destino' => 'usuario', 'usuario_id' => $destino->id, 'texto' => "Olá <b>Bia</b>\nsegunda linha"])
            ->assertRedirect(route('admin.teams'))->assertSessionHas('ok', 'Mensagem enviada para Bia.');

        Http::assertSent(fn (Request $r) => $r->url() === 'https://graph.microsoft.com/v1.0/chats'
            && $r['chatType'] === 'oneOnOne' && $r->hasHeader('Authorization', 'Bearer at-1')
            && str_contains(json_encode($r['members']), "users('oid-bia')") && str_contains(json_encode($r['members']), "users('oid-remetente')"));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/chats/19%3Achat-bia/messages')
            && $r['body']['content'] === "Olá &lt;b&gt;Bia&lt;/b&gt;<br>\nsegunda linha");
        $this->assertSame('<strong>Atenção</strong>: &lt;script&gt;<br>
fim', MensageiroTeams::html("**Atenção**: <script>\nfim"));
        // endereço vira link; pontuação do fim da frase fica fora; aspas não escapam do atributo
        $this->assertSame('Veja <a href="https://www.alumbra.com.br/oee/producao/falta-de-produtos">https://www.alumbra.com.br/oee/producao/falta-de-produtos</a>.',
            MensageiroTeams::html('Veja https://www.alumbra.com.br/oee/producao/falta-de-produtos.'));
        $this->assertStringNotContainsString('onclick="', MensageiroTeams::html('https://x.com/a"onclick="alert(1)'));
        $m = MensagemTeams::first();
        $this->assertSame(['usuario', 'enviada', '19:chat-bia', '1700000000', 'oee@empresa.com'], [$m->destino_tipo, $m->status, $m->chat_id, $m->mensagem_id, $m->remetente_email]);

        // quem nunca entrou pelo Office 365 não pode ser escolhido
        $nunca = Usuario::where('email', 'nunca@empresa.com')->first();
        $this->post(route('admin.teams.enviar'), ['destino' => 'usuario', 'usuario_id' => $nunca->id, 'texto' => 'oi'])->assertSessionHasErrors('usuario_id');
    }

    public function test_erro_do_teams_fica_no_historico_e_token_vencido_e_renovado(): void
    {
        $this->conectar();
        ContaTeams::first()->update(['token_expira_em' => now()->subMinute()]);
        $destino = Usuario::create(['entra_oid' => 'oid-bia', 'nome' => 'Bia', 'email' => 'bia@empresa.com', 'ultimo_login_em' => now()]);
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'at-2', 'refresh_token' => 'rt-2', 'expires_in' => 3600]),
            'graph.microsoft.com/v1.0/chats' => Http::response(['error' => ['message' => 'Forbidden']], 403),
        ]);
        $this->actingAs($this->admin)->post(route('admin.teams.enviar'), ['destino' => 'usuario', 'usuario_id' => $destino->id, 'texto' => 'oi'])
            ->assertSessionHas('erro');
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'oauth2/v2.0/token') && $r['grant_type'] === 'refresh_token' && $r['refresh_token'] === 'rt-1');
        $this->assertSame('rt-2', ContaTeams::first()->refresh_token);
        $m = MensagemTeams::first();
        $this->assertSame('erro', $m->status);
        $this->assertStringContainsString('Forbidden', $m->erro);
        $this->get(route('admin.teams'))->assertSee('Forbidden');
    }

    public function test_grupos_do_teams_e_envio_para_canal(): void
    {
        $this->conectar();
        Http::fake([
            'graph.microsoft.com/v1.0/me/joinedTeams*' => Http::response(['value' => [['id' => 'eq1', 'displayName' => 'Manutenção']]]),
            'graph.microsoft.com/v1.0/teams/eq1/channels?*' => Http::response(['value' => [['id' => '19:geral', 'displayName' => 'Geral']]]),
            'graph.microsoft.com/v1.0/me/chats*' => Http::response(['value' => [['id' => '19:grupo', 'topic' => null, 'members' => [['displayName' => 'Ana'], ['displayName' => 'Bia']]]]]),
            'graph.microsoft.com/v1.0/teams/eq1/channels/*/messages' => Http::response(['id' => '99'], 201),
        ]);
        $this->actingAs($this->admin)->getJson(route('admin.teams.grupos'))->assertOk()->assertJson(['grupos' => [
            ['valor' => 'canal:eq1|19:geral', 'nome' => 'Manutenção › Geral', 'tipo' => 'canal'],
            ['valor' => 'chat:19:grupo', 'nome' => 'Chat em grupo: Ana, Bia', 'tipo' => 'chat'],
        ]]);
        $this->post(route('admin.teams.enviar'), ['destino' => 'grupo', 'grupo' => 'canal:eq1|19:geral', 'grupo_nome' => 'Manutenção › Geral', 'texto' => 'Aviso geral'])
            ->assertSessionHas('ok', 'Mensagem enviada para Manutenção › Geral.');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/teams/eq1/channels/19%3Ageral/messages') && $r['body']['content'] === 'Aviso geral');
        $this->assertSame('canal', MensagemTeams::first()->destino_tipo);
    }

    public function test_sem_conta_conectada_nao_envia_e_registra_o_motivo(): void
    {
        $destino = Usuario::create(['entra_oid' => 'oid-bia', 'nome' => 'Bia', 'email' => 'bia@empresa.com', 'ultimo_login_em' => now()]);
        Http::fake();
        $this->actingAs($this->admin)->post(route('admin.teams.enviar'), ['destino' => 'usuario', 'usuario_id' => $destino->id, 'texto' => 'oi'])
            ->assertSessionHas('erro');
        $this->assertStringContainsString('Nenhuma conta remetente conectada', MensagemTeams::first()->erro);
        Http::assertNothingSent();
    }

    /** Histórico com mais de uma página: a paginação é a do portal (a padrão do Laravel desenhava a seta gigante). */
    public function test_historico_paginado_com_a_paginacao_do_portal(): void
    {
        for ($i = 1; $i <= 35; $i++) {
            MensagemTeams::create(['destino_tipo' => 'usuario', 'destino_nome' => "Pessoa {$i}", 'texto' => "Mensagem {$i}", 'status' => 'enviada']);
        }
        $this->actingAs($this->admin)->get(route('admin.teams', ['mensagens' => 1]))->assertOk()
            ->assertSee('class="paginacao"', false)->assertDontSee('relative inline-flex', false);
        $this->get(route('admin.teams', ['mensagens' => 4]))->assertOk()->assertSee('Mensagem 1')->assertDontSee('Mensagem 35');
    }
}
