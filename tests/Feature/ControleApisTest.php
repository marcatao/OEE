<?php

namespace Tests\Feature;

use App\Models\Aplicativo\TokenAplicativo;
use App\Models\Grupo;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Segurança › Controle de APIs: catálogo pelas rotas, contagem de uso e erros, suspender/reativar com histórico. */
class ControleApisTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(array $perfis, string $email): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$email}", 'nome' => ucfirst(strtok($email, '@')), 'email' => $email]);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    /** Token do app de um operador. */
    private function tokenApp(): string
    {
        $u = $this->usuario(['operador'], 'op@empresa.com');
        $u->forceFill(['permite_app' => true])->save();
        $token = Str::random(64);
        TokenAplicativo::create(['usuario_id' => $u->id, 'token_hash' => hash('sha256', $token), 'ultimo_uso_em' => now()]);

        return $token;
    }

    private function eu(string $token)
    {
        return $this->json('GET', '/oee/api/app/eu', [], ['Authorization' => "Bearer {$token}"]);
    }

    public function test_tela_lista_as_apis_e_os_endpoints_so_para_quem_tem_a_permissao(): void
    {
        $this->actingAs($this->usuario(['admin_tecnologia'], 'ti@empresa.com'))->get('/oee/admin/apis')->assertOk()
            ->assertSee('Controle de APIs')->assertSee('Aplicativo Android')->assertSee('Integrador IoT (MQTT)')
            ->assertSee('Bot do Teams')->assertSee('Formulários do site')
            ->assertSee('/oee/api/app/eu')->assertSee('/oee/api/iot/apontamentos/processar')->assertSee('/site-api/curriculo');

        // O "*" do administrador de área não abre (permissão restrita)...
        $this->actingAs($this->usuario(['admin_producao'], 'prod@empresa.com'))->get('/oee/admin/apis')->assertForbidden();
        // ... um grupo com a permissão abre.
        $u = $this->usuario(['operador'], 'grupo@empresa.com');
        $g = Grupo::create(['nome' => 'Integrações']);
        $g->definirPermissoes(['seguranca_apis']);
        $g->usuarios()->attach($u);
        $this->actingAs($u->fresh())->get('/oee/admin/apis')->assertOk();
    }

    public function test_cada_chamada_conta_por_hora_e_os_erros_ficam_com_o_detalhe(): void
    {
        $token = $this->tokenApp();
        $this->eu($token)->assertOk();
        $this->eu($token)->assertOk();
        $this->eu('token-errado')->assertStatus(401);

        $ok = DB::table('uso_apis')->where('rota', 'api.app.eu')->where('faixa', 2)->sole();
        $this->assertSame([2, 'app', 'GET'], [(int) $ok->chamadas, $ok->api, $ok->metodo]);
        $this->assertSame(1, (int) DB::table('uso_apis')->where('rota', 'api.app.eu')->where('faixa', 4)->value('chamadas'));

        $erro = DB::table('erros_apis')->sole();
        $this->assertSame([401, '/oee/api/app/eu', 'Entre de novo no aplicativo.'], [(int) $erro->status, $erro->caminho, $erro->mensagem]);

        $admin = $this->usuario(['admin_tecnologia'], 'ti@empresa.com');
        $r = $this->actingAs($admin)->get('/oee/admin/apis?dias=1')->assertOk()->assertSee('Entre de novo no aplicativo.');
        $this->assertSame(3, $r->viewData('porApi')['app']['chamadas']);
        $this->assertSame(1, $r->viewData('porApi')['app']['erros']);
    }

    public function test_suspender_a_api_inteira_recusa_com_503_e_reativar_volta(): void
    {
        $token = $this->tokenApp();
        $admin = $this->usuario(['admin_tecnologia'], 'ti@empresa.com');

        // Suspender exige motivo.
        $this->actingAs($admin)->post('/oee/admin/apis/situacao', ['chave' => 'api:app', 'ativo' => 0])->assertSessionHasErrors('motivo');
        $this->post('/oee/admin/apis/situacao', ['chave' => 'api:app', 'ativo' => 0, 'motivo' => 'manutenção'])->assertSessionHas('ok');

        $this->eu($token)->assertStatus(503)->assertJson(['erro' => 'api_suspensa'])->assertJsonFragment(['mensagem' => 'API suspensa no portal: manutenção']);
        $this->json('POST', '/oee/api/app/token', [])->assertStatus(503); // até o login do app, antes do token e do limite

        $this->actingAs($admin)->post('/oee/admin/apis/situacao', ['chave' => 'api:app', 'ativo' => 1])->assertSessionHas('ok');
        $this->eu($token)->assertOk();

        $this->assertSame([0, 1], DB::table('controle_apis_historico')->orderBy('id')->pluck('ativo')->map(fn ($a) => (int) $a)->all());
        $this->actingAs($admin)->get('/oee/admin/apis?aba=historico')->assertSee('Suspendeu')->assertSee('Reativou')->assertSee('manutenção');
    }

    public function test_suspender_so_um_endpoint(): void
    {
        $token = $this->tokenApp();
        $admin = $this->usuario(['admin_tecnologia'], 'ti@empresa.com');
        $this->actingAs($admin)->post('/oee/admin/apis/situacao', ['chave' => 'rota:api.app.eu', 'ativo' => 0, 'motivo' => 'teste']);

        $this->eu($token)->assertStatus(503);
        $this->json('GET', '/oee/api/app/versao', [], ['Authorization' => "Bearer {$token}"])->assertOk();

        // Chave que não é API nem endpoint do catálogo: recusada.
        $this->actingAs($admin)->post('/oee/admin/apis/situacao', ['chave' => 'rota:cadastros.usuarios.index', 'ativo' => 0, 'motivo' => 'x'])
            ->assertSessionHasErrors('chave');
        $this->assertSame(1, DB::table('controle_apis')->count());
    }

    public function test_api_do_site_tambem_e_controlada(): void
    {
        $this->get('/site-api/formulario');
        $this->assertSame('site', DB::table('uso_apis')->where('rota', 'site.api.token')->value('api'));
    }

    public function test_retencao_apaga_so_erros_e_contadores_antigos(): void
    {
        $linha = ['api' => 'app', 'rota' => 'api.app.eu', 'metodo' => 'GET', 'caminho' => '/oee/api/app/eu', 'status' => 401];
        DB::table('erros_apis')->insert([$linha + ['data_hora' => now()->subDays(40)], $linha + ['data_hora' => now()]]);
        DB::table('uso_apis')->insert([
            ['hora' => now()->subDays(500)->startOfHour(), 'api' => 'app', 'rota' => 'api.app.eu', 'metodo' => 'GET', 'faixa' => 2, 'chamadas' => 5],
            ['hora' => now()->startOfHour(), 'api' => 'app', 'rota' => 'api.app.eu', 'metodo' => 'GET', 'faixa' => 2, 'chamadas' => 5],
        ]);

        Artisan::call('apis:limpar');
        $this->assertSame(1, DB::table('erros_apis')->count());
        $this->assertSame(1, DB::table('uso_apis')->count());
    }
}
