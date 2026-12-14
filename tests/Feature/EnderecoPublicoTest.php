<?php

namespace Tests\Feature;

use App\Models\Usuario;
use App\Providers\AppServiceProvider;
use App\Services\EntraId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Portal em https://www.alumbra.com.br/oee/ (rotas com o prefixo /oee) e site público na raiz: o IIS tem UMA aplicação
 * na raiz; os endereços públicos do portal, da API e do retorno do Entra ID continuam os mesmos de antes.
 */
class EnderecoPublicoTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'https://www.alumbra.com.br';

    private const PORTAL = self::SITE.'/oee';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.url' => self::SITE,
            'services.azure.redirect' => self::PORTAL.'/auth/callback',
            'services.azure.tenant' => '11111111-1111-1111-1111-111111111111',
        ]);
        AppServiceProvider::aplicarEnderecoPublico();
    }

    protected function tearDown(): void
    {
        URL::forceRootUrl(null);
        URL::forceScheme(null);
        parent::tearDown();
    }

    public function test_links_do_portal_usam_oee_e_https(): void
    {
        $this->assertSame(self::PORTAL, route('inicio'));
        $this->assertSame(self::PORTAL.'/auth/login', route('login'));
        $this->assertSame(self::PORTAL.'/auth/callback', route('auth.callback'));
        $this->assertSame(self::PORTAL.'/admin/teams/retorno', route('admin.teams.retorno'));
        $this->assertSame(self::PORTAL.'/api/app/eu', route('api.app.eu'));
        $this->assertSame(self::PORTAL.'/api/iot/apontamentos/processar', url('/oee/api/iot/apontamentos/processar'));
        $this->assertSame(self::PORTAL.'/css/portal.css', asset('oee/css/portal.css'));
        $this->assertFileExists(public_path('oee/css/portal.css'));
        $this->assertFileExists(public_path('oee/js/componentes.js'));
    }

    public function test_app_url_antigo_com_oee_nao_duplica_o_oee(): void
    {
        config(['app.url' => self::PORTAL]);
        AppServiceProvider::aplicarEnderecoPublico();

        $this->assertSame(self::PORTAL.'/integra', route('integra.index'));
        $this->assertSame(self::PORTAL.'/css/portal.css', asset('oee/css/portal.css'));
    }

    public function test_em_desenvolvimento_nada_e_forcado(): void
    {
        URL::forceRootUrl(null);
        URL::forceScheme(null);
        config(['app.url' => 'http://localhost:8000', 'services.azure.redirect' => 'http://servidor-interno/oee/auth/callback']);
        AppServiceProvider::aplicarEnderecoPublico();
        $this->mock(EntraId::class, fn (MockInterface $m) => $m->shouldReceive('redirecionarParaLogin')
            ->andReturnUsing(fn () => redirect()->to(route('inicio'))));

        // Os links continuam seguindo o endereço da própria requisição.
        $this->get('http://servidor-interno/oee/auth/login')->assertRedirect('http://servidor-interno/oee');
    }

    public function test_pagina_interna_sem_login_vai_para_o_login_do_portal(): void
    {
        $this->get(self::PORTAL.'/perfil')->assertRedirect(self::PORTAL.'/auth/login');
    }

    public function test_login_por_outro_nome_segue_para_a_microsoft_com_retorno_no_endereco_publico(): void
    {
        // Ex.: proxy na frente do IIS entrega o nome interno do servidor.
        $destino = $this->get('https://servidor-interno/oee/auth/login')->assertRedirect()->headers->get('Location');

        $this->assertStringStartsWith('https://login.microsoftonline.com/', $destino);
        $this->assertStringContainsString('redirect_uri='.urlencode(self::PORTAL.'/auth/callback'), $destino);
    }

    public function test_retorno_do_login_antigo_sem_oee_explica_o_que_ajustar(): void
    {
        // .env antigo: ENTRA_REDIRECT_URI="${APP_URL}/auth/callback" com o APP_URL novo (raiz) cairia no site.
        config(['services.azure.redirect' => self::SITE.'/auth/callback']);

        $this->get(self::PORTAL.'/auth/login')->assertStatus(500)->assertSee('ENTRA_REDIRECT_URI')->assertSee('/oee/auth/callback');
    }

    public function test_logout_volta_para_o_inicio_do_portal_com_barra_no_final(): void
    {
        $usuario = Usuario::create(['entra_oid' => 'o', 'nome' => 'U', 'email' => 'u@alumbra.com.br', 'perfil' => 'operador']);

        $this->actingAs($usuario);
        $this->post(self::PORTAL.'/auth/logout')
            ->assertRedirectContains('post_logout_redirect_uri='.urlencode(self::PORTAL.'/'));
    }

    public function test_intranet_leva_ao_portal(): void
    {
        $this->get(self::SITE.'/intranet')->assertRedirect(self::PORTAL)->assertStatus(302);
        $this->get(self::SITE.'/intranet/')->assertRedirect(self::PORTAL);
        $this->get(self::SITE.'/INTRANET')->assertRedirect(self::PORTAL);
        $this->get(self::SITE.'/Intranet/integra?x=1')->assertRedirect(self::PORTAL.'/integra?x=1');
        // Endereço da Intranet antiga que não existe no portal: página inicial do portal.
        $this->get(self::SITE.'/intranet/public/index.php?pagina=2')->assertRedirect(self::PORTAL);
        // "/intranetx" não é o apelido.
        $this->get(self::SITE.'/intranetx')->assertStatus(404);
    }

    public function test_oee_com_maiusculas_vai_para_a_grafia_certa(): void
    {
        $this->get(self::SITE.'/OEE/integra?x=1')->assertRedirect(self::PORTAL.'/integra?x=1')->assertStatus(301);
        $this->get(self::SITE.'/OEE')->assertRedirect(self::PORTAL)->assertStatus(301);
        // "/oeefoo" não é o portal: fica para o site (404 do site).
        $this->get(self::SITE.'/oeefoo')->assertNotFound();
    }

    public function test_cookie_da_sessao_vale_so_para_o_portal(): void
    {
        $this->assertSame('/oee', config('session.path'));
        // O site público não abre sessão nem grava cookie.
        $this->get(self::SITE.'/')->assertOk()->assertCookieMissing(config('session.cookie'));
    }

    public function test_pagina_do_portal_que_nao_existe_mostra_o_erro_do_portal(): void
    {
        $this->get(self::PORTAL.'/nao-existe')->assertNotFound()->assertSee('Página não encontrada');
    }
}
