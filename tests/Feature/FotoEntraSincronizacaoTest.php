<?php

namespace Tests\Feature;

use App\Models\Usuario;
use App\Services\FotoPerfil;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as RequisicaoHttp;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Foto de perfil nos dois sentidos com o Entra ID (pedido do usuário em 16/12/2026). */
class FotoEntraSincronizacaoTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, string|null> versão da foto de cada oid no "Entra ID" (null = sem foto) */
    private array $etags = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['services.azure.tenant' => '00000000-0000-0000-0000-000000000001', 'services.azure.client_id' => 'cli',
            'services.azure.client_secret' => 'seg']);
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok-app']),
            'graph.microsoft.com/*' => function (RequisicaoHttp $req) {
                preg_match('#/users/([^/]+)/photo(/\$value)?$#', $req->url(), $m);
                $oid = urldecode($m[1] ?? '');
                if ($req->method() === 'PUT') {
                    $this->etags[$oid] = 'W/"enviada"';

                    return Http::response('', 200);
                }
                if (($this->etags[$oid] ?? null) === null) {
                    return Http::response(['error' => ['code' => 'ImageNotFound']], 404);
                }

                return ! empty($m[2])
                    ? Http::response($this->jpeg(), 200, ['Content-Type' => 'image/jpeg'])
                    : Http::response(['@odata.mediaEtag' => $this->etags[$oid], 'width' => 300, 'height' => 300]);
            },
        ]);
    }

    private function jpeg(): string
    {
        $img = imagecreatetruecolor(300, 200);
        ob_start();
        imagejpeg($img);

        return (string) ob_get_clean();
    }

    private function usuario(string $oid, bool $ativo = true): Usuario
    {
        return Usuario::create(['entra_oid' => $oid, 'nome' => 'Pessoa '.$oid, 'email' => $oid.'@empresa.com', 'perfil' => 'operador', 'ativo' => $ativo]);
    }

    public function test_foto_trocada_no_entra_id_chega_ao_portal(): void
    {
        $ana = $this->usuario('oid-ana');
        $this->etags['oid-ana'] = 'W/"v1"';

        $r = app(FotoPerfil::class)->sincronizarDoEntra();
        $this->assertSame(1, $r['trocadas']);
        $ana->refresh();
        Storage::disk('local')->assertExists($ana->foto);
        [$l, $a] = getimagesizefromstring(Storage::disk('local')->get($ana->foto));
        $this->assertSame([200, 200], [$l, $a]); // quadrada
        $this->assertSame('W/"v1"', $ana->foto_entra_etag);

        // Nada mudou no Entra ID: não baixa de novo.
        $foto = $ana->foto;
        $this->assertSame(0, app(FotoPerfil::class)->sincronizarDoEntra()['trocadas']);
        $this->assertSame($foto, $ana->fresh()->foto);

        // Trocou lá: troca aqui.
        $this->etags['oid-ana'] = 'W/"v2"';
        $this->assertSame(1, app(FotoPerfil::class)->sincronizarDoEntra()['trocadas']);
        $this->assertSame('W/"v2"', $ana->fresh()->foto_entra_etag);
    }

    public function test_primeira_vez_nao_troca_a_foto_que_ja_esta_no_portal_e_sem_foto_no_entra_nao_apaga(): void
    {
        $ana = $this->usuario('oid-ana');
        Storage::disk('local')->put('fotos/ana.jpg', $this->jpeg());
        $ana->forceFill(['foto' => 'fotos/ana.jpg'])->save();
        $this->etags['oid-ana'] = 'W/"v1"';
        $this->usuario('oid-bia'); // sem foto no Entra ID
        $this->usuario('oid-inativo', false);
        $this->etags['oid-inativo'] = 'W/"x"';

        $r = app(FotoPerfil::class)->sincronizarDoEntra();
        $this->assertSame(['lidos' => 2, 'trocadas' => 0, 'marcadas' => 1, 'sem_foto' => 1, 'erros' => 0], $r);
        $this->assertSame('fotos/ana.jpg', $ana->fresh()->foto);
        $this->assertSame('W/"v1"', $ana->fresh()->foto_entra_etag);
    }

    public function test_foto_enviada_pelo_portal_guarda_a_versao_e_nao_volta_na_sincronizacao(): void
    {
        $ana = $this->usuario('oid-ana');
        $this->etags['oid-ana'] = 'W/"antiga"';

        $this->actingAs($ana)->put('/oee/perfil', ['foto' => UploadedFile::fake()->image('eu.jpg', 800, 800)])
            ->assertRedirect('/oee/perfil');
        $ana->refresh();
        $this->assertSame('W/"enviada"', $ana->foto_entra_etag);
        $foto = $ana->foto;

        $this->assertSame(0, app(FotoPerfil::class)->sincronizarDoEntra()['trocadas']);
        $this->assertSame($foto, $ana->fresh()->foto);
    }

    public function test_tela_do_perfil_tem_o_quadro_de_recorte(): void
    {
        $this->actingAs($this->usuario('oid-ana'))->get('/oee/perfil')->assertOk()
            ->assertSee('data-recorte-dialogo', false)->assertSee('recorte-foto.js', false)->assertSee('Ajustar a foto');
    }

    public function test_comando_agendado(): void
    {
        $this->etags['oid-ana'] = 'W/"v1"';
        $this->usuario('oid-ana');
        $this->artisan('usuarios:sincronizar-fotos')->expectsOutputToContain('1 trocadas')->assertSuccessful();
    }
}
