<?php

namespace Tests\Feature;

use App\Models\Cardapio\Cardapio;
use App\Models\Cardapio\OpcaoLight;
use App\Models\Cardapio\PedidoLight;
use App\Models\Integra\Postagem;
use App\Models\Integra\PostagemPortal;
use App\Models\Integra\PublicoPostagem;
use App\Models\Usuario;
use App\Services\Aplicativo\LoginAplicativo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as RequisicaoHttp;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Início do aplicativo (painéis conforme o acesso) e perfil com a troca da foto (portal + Entra ID), app 0.27.0+. */
class InicioAplicativoTest extends TestCase
{
    use RefreshDatabase;

    private const VERIFICADOR = 'segredo-do-celular-com-mais-de-quarenta-e-tres-caracteres-123';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-14 11:00:00', 'UTC')); // segunda, 08:00 em Brasília (prato light até 08:30)
        Storage::fake('local');
        Storage::fake(config('integra.disco', 'local'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function usuario(string $nome, array $perfis = [], array $permissoes = []): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$nome}", 'nome' => ucfirst($nome).' Silva', 'email' => "{$nome}@alumbra.com.br"]);
        $u->definirPerfis($perfis);
        $u->definirPermissoesDiretas($permissoes);

        return $u->fresh();
    }

    private function token(Usuario $u): string
    {
        $login = app(LoginAplicativo::class);

        return $login->trocarCodigo($login->criarCodigo(tap($u, fn ($u) => $u->forceFill(['permite_app' => true])->save()), LoginAplicativo::desafioDe(self::VERIFICADOR)), self::VERIFICADOR, null, null)['token'];
    }

    private function api(string $token, string $metodo, string $url, array $dados = [])
    {
        return $this->json($metodo, '/oee/api/app/'.$url, $dados, ['Authorization' => 'Bearer '.$token]);
    }

    public function test_inicio_traz_os_paineis_conforme_o_acesso(): void
    {
        $autor = $this->usuario('autor', ['operador'], ['integra_publicar']);
        $p = Postagem::create(['AUTOR' => $autor->id, 'MENSAGEM' => '<p>Confraternização na sexta às <b>17h</b>.</p>',
            'STATUS' => Postagem::PUBLICADA, 'DT_POST' => now()->subHour(), 'DT_DESTAQUE' => now()->subHour()]);
        PostagemPortal::create(['id_post' => $p->ID_POST, 'origem' => 'portal', 'titulo' => 'Festa de fim de ano']);
        PublicoPostagem::create(['id_post' => $p->ID_POST, 'grupo_id' => null]);
        Cardapio::create(['semana_inicio' => '2026-12-14', 'semana_fim' => '2026-12-18', 'arquivo' => 'cardapio/c.jpg',
            'tipo' => 'image/jpeg', 'tamanho' => 10, 'observacao' => 'Sexta tem feijoada']);

        $operador = $this->usuario('ana', ['operador']);
        $r = $this->api($this->token($operador), 'GET', 'inicio')->assertOk();
        $this->assertNotNull($r->json('oee'));
        $this->assertNull($r->json('os')); // sem perfil de mantenedor nem permissão de OS
        $this->assertSame('Festa de fim de ano', $r->json('integra.postagens.0.titulo'));
        $this->assertStringContainsString('Confraternização na sexta às 17h', $r->json('integra.postagens.0.texto'));
        $this->assertSame('14/12 a 18/12/2026', $r->json('cardapio.atual.periodo'));
        $this->assertTrue($r->json('cardapio.light.prazo_aberto'));

        // Sem perfil: Integra e cardápio continuam (são de todo usuário ativo); OEE não.
        $semPerfil = $this->usuario('bia');
        $semPerfil->definirPerfis(['solicitante_manutencao']);
        $r = $this->api($this->token($semPerfil->fresh()), 'GET', 'inicio')->assertOk();
        $this->assertNull($r->json('oee'));
        $this->assertSame((int) $p->ID_POST, $r->json('integra.postagens.0.id'));

        // Detalhe da postagem e pedido do prato light pelo app.
        $token = $this->token($operador);
        $this->api($token, 'GET', 'integra/'.$p->ID_POST)->assertOk()->assertJsonPath('postagem.autor', 'Autor Silva');
        $opcao = OpcaoLight::query()->ativas()->firstOrFail();
        $this->api($token, 'POST', 'cardapio/light', ['opcao_id' => $opcao->id])->assertOk()
            ->assertJsonPath('cardapio.light.pedido.nome', $opcao->nome);
        $this->api($token, 'POST', 'cardapio/light/cancelar')->assertOk()->assertJsonPath('cardapio.light.pedido', null);
        // Outro dia da semana (campo `dia`): não mexe no pedido de hoje.
        $this->api($token, 'POST', 'cardapio/light', ['opcao_id' => $opcao->id, 'dia' => '2026-12-16'])->assertOk()
            ->assertJsonPath('cardapio.light.pedido', null);
        $this->assertSame(1, PedidoLight::where('dia', '2026-12-16')->whereNull('cancelado_em')->count());
        $this->api($token, 'POST', 'cardapio/light', ['opcao_id' => $opcao->id, 'dia' => '2026-12-28'])->assertUnprocessable();
    }

    public function test_trocar_a_foto_pelo_app_atualiza_o_portal_e_o_entra_id(): void
    {
        config(['services.azure.tenant' => '00000000-0000-0000-0000-000000000001', 'services.azure.client_id' => 'cli',
            'services.azure.client_secret' => 'seg']);
        $permitido = true;
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok-app']),
            'graph.microsoft.com/*' => function () use (&$permitido) {
                return $permitido ? Http::response('', 200) : Http::response(['error' => ['code' => 'Authorization_RequestDenied']], 403);
            },
        ]);
        $ana = $this->usuario('ana', ['operador']);
        $token = $this->token($ana);

        $r = $this->post('/oee/api/app/perfil/foto', ['foto' => UploadedFile::fake()->image('eu.jpg', 1200, 900)],
            ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'])->assertOk();
        $this->assertTrue($r->json('entra'));
        $ana->refresh();
        Storage::disk('local')->assertExists($ana->foto);
        [$l, $a] = getimagesizefromstring(Storage::disk('local')->get($ana->foto));
        $this->assertSame([648, 648], [$l, $a]); // quadrada, no tamanho do Microsoft 365
        Http::assertSent(fn (RequisicaoHttp $req) => $req->method() === 'PUT'
            && $req->url() === 'https://graph.microsoft.com/v1.0/users/oid-ana/photo/$value'
            && $req->hasHeader('Content-Type', 'image/jpeg'));

        // Entra ID sem permissão: a foto fica no portal e o app recebe o aviso.
        $permitido = false;
        $r = $this->post('/oee/api/app/perfil/foto', ['foto' => UploadedFile::fake()->image('eu.png', 300, 300)],
            ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'])->assertOk();
        $this->assertFalse($r->json('entra'));
        $this->assertStringContainsString('ProfilePhoto.ReadWrite.All', $r->json('mensagem'));

        $this->api($token, 'POST', 'perfil', ['celular' => '(11) 98888-7777', 'cargo' => 'Operadora'])->assertOk();
        $this->assertSame('(11) 98888-7777', $ana->fresh()->celular);
        $this->api($token, 'GET', 'eu')->assertJsonPath('usuario.tem_foto', true)->assertJsonPath('usuario.cargo', 'Operadora');
        $this->get('/oee/api/app/usuarios/'.$ana->id.'/foto', ['Authorization' => 'Bearer '.$token])->assertOk();
    }
}
