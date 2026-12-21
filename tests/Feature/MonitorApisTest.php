<?php

namespace Tests\Feature;

use App\Models\MonitorApis\ApiMonitorada;
use App\Models\MonitorApis\ChaveApi;
use App\Models\MonitorApis\EndpointMonitorado;
use App\Models\MonitorApis\IncidenteApi;
use App\Models\Teams\AvisoGatilhoTeams;
use App\Models\Teams\GatilhoTeams;
use App\Models\Usuario;
use App\Services\Seguranca\ChavesApis;
use App\Services\Seguranca\MonitorApis;
use App\Services\Teams\GatilhosTeams;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Segurança › Monitoramento de APIs: cadastro, verificação, incidentes, chaves, telemetria, governança e retenção. */
class MonitorApisTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(array $perfis, string $email): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$email}", 'nome' => ucfirst(strtok($email, '@')), 'email' => $email]);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    private function ti(): Usuario
    {
        return $this->usuario(['admin_tecnologia'], 'ti@empresa.com');
    }

    private function api(array $dados = []): ApiMonitorada
    {
        $api = ApiMonitorada::create($dados + ['codigo' => 'protheus-rest', 'nome' => 'Protheus REST', 'sistema_origem' => 'protheus',
            'ambiente' => 'producao', 'base_url' => 'https://protheus.exemplo.test/rest', 'situacao' => 'ativa', 'criticidade' => 'alta',
            'auth_tipo' => 'bearer', 'validar_tls' => true, 'falhas_para_incidente' => 3]);
        $api->endpoints()->create(['metodo' => 'GET', 'caminho' => '/health', 'status_esperado' => 200, 'timeout_s' => 5, 'intervalo_min' => 5, 'monitorar' => true]);

        return $api->fresh();
    }

    public function test_tela_abre_so_com_a_permissao_restrita(): void
    {
        $this->api();
        $this->actingAs($this->ti())->get('/oee/admin/monitor-apis')->assertOk()
            ->assertSee('Monitoramento de APIs')->assertSee('Protheus REST')->assertSee('/oee/api/monitor/v1/telemetria');
        $this->actingAs($this->usuario(['admin_producao'], 'prod@empresa.com'))->get('/oee/admin/monitor-apis')->assertForbidden();
    }

    public function test_cadastra_api_com_credencial_cifrada_e_recusa_endereco_perigoso(): void
    {
        $ti = $this->ti();
        $this->actingAs($ti)->post('/oee/admin/monitor-apis', [
            'codigo' => 'mercanet', 'nome' => 'Mercanet', 'sistema_origem' => 'mercanet', 'ambiente' => 'producao',
            'base_url' => 'http://169.254.169.254/latest', 'situacao' => 'ativa', 'criticidade' => 'media', 'auth_tipo' => 'bearer',
            'falhas_para_incidente' => 3,
        ])->assertSessionHasErrors('base_url');

        $this->actingAs($ti)->post('/oee/admin/monitor-apis', [
            'codigo' => 'mercanet', 'nome' => 'Mercanet', 'sistema_origem' => 'mercanet', 'ambiente' => 'producao',
            'base_url' => 'https://mercanet.exemplo.test/api', 'situacao' => 'ativa', 'criticidade' => 'media', 'auth_tipo' => 'bearer',
            'auth_valor' => 'segredo-super', 'falhas_para_incidente' => 3, 'caminho_saude' => 'health', 'validar_tls' => '1',
        ])->assertRedirect();

        $api = ApiMonitorada::where('codigo', 'mercanet')->firstOrFail();
        $this->assertNotSame('segredo-super', $api->auth_valor_cifrado);
        $this->assertSame('segredo-super', $api->segredo());
        $this->assertSame(['/health'], $api->endpoints()->pluck('caminho')->all());
        $evento = DB::table('monitor_apis_eventos')->where('entidade', 'api')->first();
        $this->assertStringNotContainsString('auth_valor_cifrado', (string) $evento->depois);
        $this->actingAs($ti)->get("/oee/admin/monitor-apis/{$api->id}")->assertOk()->assertDontSee('segredo-super');
    }

    public function test_tres_falhas_abrem_incidente_com_alerta_e_a_recuperacao_fecha(): void
    {
        $api = $this->api();
        $monitor = app(MonitorApis::class);
        $e = EndpointMonitorado::firstOrFail();

        Http::fake(['*' => Http::sequence()->push('erro', 500)->push('erro', 500)->push('erro', 500)->push('erro', 500)->push('ok', 200)]);
        $monitor->verificar($e->fresh());
        $monitor->verificar($e->fresh());
        $this->assertSame(0, IncidenteApi::count());
        $monitor->verificar($e->fresh());
        $this->assertSame(1, IncidenteApi::abertos()->count());
        $monitor->verificar($e->fresh()); // quarta falha não abre outro
        $this->assertSame(1, IncidenteApi::count());

        $v = $monitor->verificar($e->fresh());
        $this->assertTrue($v->ok);
        $this->assertSame(0, IncidenteApi::abertos()->count());
        $this->assertSame('automatico', IncidenteApi::first()->fechamento);
        $this->assertSame(['aberto', 'restabelecido'], DB::table('monitor_apis_alertas')->orderBy('id')->pluck('tipo')->all());
        $this->assertSame(0, (int) $e->fresh()->falhas_seguidas);
        $this->assertSame(5, DB::table('monitor_apis_verificacoes')->where('api_id', $api->id)->count());

        Http::assertSent(fn ($r) => $r->url() === 'https://protheus.exemplo.test/rest/health');
    }

    public function test_credencial_vai_no_cabecalho_e_a_verificacao_respeita_o_intervalo(): void
    {
        $api = $this->api();
        $api->definirSegredo('tk-123');
        $api->save();
        Http::fake(['*' => Http::response('ok', 200)]);
        $monitor = app(MonitorApis::class);

        $r = $monitor->verificarVencidos(orcamento: 30);
        $this->assertSame(1, $r['verificados']);
        Http::assertSent(fn ($req) => $req->hasHeader('Authorization', 'Bearer tk-123'));
        // Logo depois, o intervalo de 5 min ainda não passou.
        $this->assertSame(0, $monitor->verificarVencidos(orcamento: 30)['verificados']);
        $this->assertSame(1, $monitor->verificarVencidos(todos: true, orcamento: 30)['verificados']);
    }

    public function test_gatilho_do_teams_vira_aviso_para_cada_alerta_depois_de_ligar(): void
    {
        $api = $this->api();
        $gatilhos = app(GatilhosTeams::class);
        $gatilhos->todos();
        $g = GatilhoTeams::where('chave', 'api_incidente')->firstOrFail();
        $gatilhos->salvar($g, true, [], [], $this->ti());

        app(MonitorApis::class)->abrir($api, null, 'disponibilidade', 'Fora do ar: teste');
        $gatilhos->detectar($g->fresh());

        $aviso = AvisoGatilhoTeams::where('gatilho_id', $g->id)->firstOrFail();
        $this->assertStringContainsString('Incidente na API Protheus REST', $aviso->texto);
        $this->assertStringContainsString('Fora do ar: teste', $aviso->texto);
    }

    public function test_chaves_so_o_hash_validacao_revogacao_e_telemetria(): void
    {
        $api = $this->api();
        $ti = $this->ti();
        $chaves = app(ChavesApis::class);
        [$telemetria, $tk] = $chaves->emitir($api, ['tipo' => 'telemetria'], $ti);
        [$consumo, $valor] = $chaves->emitir($api, ['tipo' => 'consumo', 'escopos' => 'pedidos:ler'], $ti);

        $this->assertNotSame($valor, $consumo->hash);
        $this->assertSame(hash('sha256', $valor), $consumo->fresh()->hash);
        $this->assertNotNull($consumo->expira_em); // consumo nunca nasce sem validade
        $this->assertNull($telemetria->expira_em);

        // Telemetria: query string descartada.
        $this->postJson('/oee/api/monitor/v1/telemetria', ['eventos' => [
            ['metodo' => 'get', 'caminho' => '/pedidos/1?token=abc', 'status' => 200, 'latencia_ms' => 40, 'consumidor' => 'mercanet'],
            ['metodo' => 'POST', 'caminho' => '/pedidos', 'status' => 500],
        ]], ['Authorization' => "Bearer {$tk}"])->assertStatus(202)->assertJson(['aceitos' => 2]);
        $this->assertSame(['/pedidos/1', '/pedidos'], DB::table('monitor_apis_requisicoes')->orderBy('id')->pluck('caminho')->all());
        $this->postJson('/oee/api/monitor/v1/telemetria', ['eventos' => []], ['Authorization' => "Bearer {$valor}"])->assertStatus(401);

        // Validação central da chave de consumo, com escopo.
        $validar = fn (string $escopo) => $this->postJson('/oee/api/monitor/v1/chaves/validar', ['chave' => $valor, 'escopo' => $escopo],
            ['Authorization' => "Bearer {$tk}"]);
        $validar('pedidos:ler')->assertOk()->assertJson(['valida' => true]);
        $validar('pedidos:gravar')->assertOk()->assertJson(['valida' => false]);

        // Revogar pela tela: só o Administrador de Tecnologia.
        $u = $this->usuario(['operador'], 'outro@empresa.com');
        $u->definirPermissoesDiretas(['seguranca_apis']);
        $this->actingAs($u->fresh())->post("/oee/admin/monitor-apis/chaves/{$consumo->id}/revogar")->assertForbidden();
        $this->actingAs($ti)->post("/oee/admin/monitor-apis/chaves/{$consumo->id}/revogar")->assertRedirect();
        $this->assertNotNull($consumo->fresh()->revogada_em);
        $validar('pedidos:ler')->assertJson(['valida' => false]);
    }

    public function test_emitir_pela_tela_mostra_a_chave_uma_vez_sem_cache(): void
    {
        $api = $this->api();
        $resposta = $this->actingAs($this->ti())->post('/oee/admin/monitor-apis/chaves', ['api_id' => $api->id, 'tipo' => 'consumo'])
            ->assertOk()->assertSee('Chave emitida');
        $this->assertStringContainsString('no-store', (string) $resposta->headers->get('Cache-Control'));
        $chave = ChaveApi::firstOrFail();
        $this->assertMatchesRegularExpression('/'.$chave->prefixo.'_[A-Za-z0-9]{40}/', $resposta->getContent());
    }

    public function test_pontos_de_atencao_e_retencao(): void
    {
        $api = $this->api(['auth_tipo' => 'nenhuma', 'base_url' => 'http://interno.exemplo.test', 'dados_pessoais' => true]);
        $textos = collect(app(MonitorApis::class)->pontosDeAtencao())->pluck('texto')->implode(' | ');
        $this->assertStringContainsString('Produção sem autenticação', $textos);
        $this->assertStringContainsString('Produção sem HTTPS', $textos);
        $this->assertStringContainsString('Sem responsável', $textos);
        $this->assertStringContainsString('LGPD', $textos);

        $e = EndpointMonitorado::firstOrFail();
        DB::table('monitor_apis_verificacoes')->insert([
            ['endpoint_id' => $e->id, 'api_id' => $api->id, 'executado_em' => now()->subDays(200), 'ok' => true],
            ['endpoint_id' => $e->id, 'api_id' => $api->id, 'executado_em' => now(), 'ok' => true],
        ]);
        DB::table('monitor_apis_eventos')->insert(['acao' => 'criar', 'entidade' => 'api', 'data_hora' => now()->subYears(5)]);
        $r = app(MonitorApis::class)->limpar();
        $this->assertSame(1, $r['verificacoes']);
        $this->assertSame(1, DB::table('monitor_apis_verificacoes')->count());
        $this->assertSame(1, DB::table('monitor_apis_eventos')->count()); // trilha nunca apagada
    }

    public function test_endpoint_removido_nao_e_apagado_e_sai_do_monitor(): void
    {
        $api = $this->api();
        $e = EndpointMonitorado::firstOrFail();
        $this->actingAs($this->ti())->post("/oee/admin/monitor-apis/{$api->id}/endpoints/{$e->id}/remover")->assertRedirect();
        $this->assertNotNull($e->fresh()->excluido_em);
        $this->assertSame(0, $api->endpoints()->count());
        Http::fake();
        $this->assertSame(0, app(MonitorApis::class)->verificarVencidos(orcamento: 30)['verificados']);
    }
}
