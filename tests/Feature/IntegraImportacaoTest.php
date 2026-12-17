<?php

namespace Tests\Feature;

use App\Models\Grupo;
use App\Models\Integra\DeParaGrupoIntegra;
use App\Models\Integra\ImagemIntegra;
use App\Models\Integra\ImportacaoIntegra;
use App\Models\Integra\Postagem;
use App\Models\Integra\PostagemPortal;
use App\Models\Integra\PublicoPostagem;
use App\Models\Portaria\DeParaUsuarioPortaria;
use App\Models\Usuario;
use App\Services\Integra\AcessoIntegra;
use App\Services\Integra\HtmlPostagem;
use App\Services\Integra\ImportadorIntegra;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Integra (fase 2): importação do histórico da Intranet 4 (REP001, REP002, REP001_) para as tabelas de mesmo nome, com
 * o De-Para das pessoas (o da Portaria), o De-Para dos grupos (público), as imagens compactadas e sem duplicar. Curtidas,
 * comentários e visualizações da Intranet (REP003–REP005) não vêm (pedido do usuário em 11/12/2026).
 */
class IntegraImportacaoTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;

    private Usuario $ana;

    private Grupo $producao;

    private string $pastaImagens;

    private string $pastaAntiga;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-04 15:00:00', 'UTC'));
        Storage::fake('local');
        config(['database.connections.intranet' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('intranet');
        foreach (config('integra.tabelas') as $tabela => $cfg) {
            Schema::connection('intranet')->create($tabela, function (Blueprint $t) use ($cfg) {
                foreach ($cfg['colunas'] as $coluna) {
                    $coluna === $cfg['chave'] ? $t->integer($coluna)->primary() : $t->text($coluna)->nullable();
                }
            });
        }
        // Existem na Intranet, mas a importação não as lê.
        foreach (['REP003' => ['ID_CURTIDA', 'ID_POST', 'ID_FUNC', 'DT_CURTIU'],
            'REP004' => ['ID_COMENTARIO', 'ID_POST', 'ID_FUNC', 'DN_COMENTARIO', 'DT_COMENTARIO'],
            'REP005' => ['ID_VISUALIZACAO', 'ID_POST', 'ID_FUNC', 'DT_VISUALIZACAO']] as $tabela => $colunas) {
            Schema::connection('intranet')->create($tabela, function (Blueprint $t) use ($colunas) {
                foreach ($colunas as $coluna) {
                    $t->text($coluna)->nullable();
                }
            });
        }
        Schema::connection('intranet')->create('PRT016', function (Blueprint $t) {
            $t->integer('ID_GRUPO')->primary();
            $t->text('DN_GRUPO')->nullable();
        });

        $this->pastaImagens = sys_get_temp_dir().DIRECTORY_SEPARATOR.'integra-teste-'.uniqid();
        mkdir($this->pastaImagens);
        // Imagem de verdade (PNG 1×1) na pasta da Intranet 4 e outra na pasta do Integra antigo (2015–2019).
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
        file_put_contents($this->pastaImagens.DIRECTORY_SEPARATOR.'abc123.jpeg', $png);
        $this->pastaAntiga = $this->pastaImagens.'-antiga';
        mkdir($this->pastaAntiga);
        file_put_contents($this->pastaAntiga.DIRECTORY_SEPARATOR.'1074_-402114058.png', $png);
        file_put_contents($this->pastaAntiga.DIRECTORY_SEPARATOR.'falsa.png', 'não é imagem');
        config(['integra.pastas_imagens_origem' => [$this->pastaImagens, $this->pastaAntiga]]);

        $this->admin = Usuario::create(['entra_oid' => 'oid-adm', 'nome' => 'Admin TI', 'email' => 'adm@alumbra.com.br']);
        $this->admin->definirPerfis(['admin_tecnologia']);
        $this->ana = Usuario::create(['entra_oid' => 'oid-ana', 'nome' => 'Ana', 'email' => 'ana@alumbra.com.br']);
        $this->producao = Grupo::create(['entra_id' => (string) Str::uuid(), 'nome' => 'Produção', 'ativo' => true]);
        $this->producao->usuarios()->attach($this->ana->id);
        DeParaUsuarioPortaria::create(['cd_func' => 2812, 'usuario_id' => $this->admin->id, 'origem' => 'planilha']);
        DeParaUsuarioPortaria::create(['cd_func' => 1500, 'usuario_id' => $this->ana->id, 'origem' => 'planilha']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        foreach ([$this->pastaImagens, $this->pastaAntiga] as $pasta) {
            foreach (glob($pasta.DIRECTORY_SEPARATOR.'*') ?: [] as $arquivo) {
                @unlink($arquivo);
            }
            @rmdir($pasta);
        }
        parent::tearDown();
    }

    private function intranet(string $tabela, array $linhas): void
    {
        DB::connection('intranet')->table($tabela)->insert($linhas);
    }

    private function historico(): void
    {
        $this->intranet('PRT016', [['ID_GRUPO' => 33, 'DN_GRUPO' => 'TODOS'], ['ID_GRUPO' => 12, 'DN_GRUPO' => 'produção'],
            ['ID_GRUPO' => 40, 'DN_GRUPO' => 'DIRETORIA']]);
        $this->intranet('REP002', [['ID_TAG' => 3, 'NOME_TAG' => 'Comunicado', 'DN_USUARIO' => 2812]]);
        $this->intranet('REP001', [
            // Para todos (33), com imagem da Intranet 4 (uma existe na pasta, a outra não).
            ['ID_POST' => 100, 'AUTOR' => 2812, 'TAG' => 3, 'ID_GRUPO' => '33', 'STATUS' => 1,
                'MENSAGEM' => '<p>Festa</p><a href="https://www.alumbra.com.br/intranet4/images/abc123.jpeg"><img src="https://www.alumbra.com.br/intranet4/images/abc123.jpeg"></a><img src="images/sumiu.png">',
                'DT_POST' => '2024-12-10 09:00:00.000', 'DT_DESTAQUE' => '2024-12-10 09:00:00.000'],
            // Só para o grupo 12 (ligado à Produção pelo nome) e o 40 (sem grupo no portal).
            // Com imagens do Integra antigo (2015–2019): uma relativa que existe e outra que não é imagem de verdade.
            ['ID_POST' => 101, 'AUTOR' => 9999, 'TAG' => 3, 'ID_GRUPO' => '12, 40', 'STATUS' => 1,
                'MENSAGEM' => '<p>Produção</p><img src="images/1074_-402114058.png"><img src="https://www.alumbra.com.br/INTRANET/INTEGRA/VIEWS/images/falsa.png">',
                'DT_POST' => '2025-01-05 14:30:00.000', 'DT_DESTAQUE' => '2025-01-05 14:30:00.000'],
            // Rascunho de quem tem De-Para.
            ['ID_POST' => 102, 'AUTOR' => 1500, 'TAG' => null, 'ID_GRUPO' => null, 'STATUS' => 0, 'MENSAGEM' => '<p>Rascunho</p>',
                'DT_POST' => '2025-02-01 08:00:00.000', 'DT_DESTAQUE' => '2025-02-01 08:00:00.000'],
        ]);
        $this->intranet('REP001_', [['ID_POST' => 100, 'ID_GRUPO' => 33], ['ID_POST' => 101, 'ID_GRUPO' => 12], ['ID_POST' => 101, 'ID_GRUPO' => 40]]);
        $this->intranet('REP003', [['ID_CURTIDA' => 7, 'ID_POST' => 100, 'ID_FUNC' => 1500, 'DT_CURTIU' => '2024-12-10 10:00:00.000']]);
        $this->intranet('REP004', [['ID_COMENTARIO' => 8, 'ID_POST' => 100, 'ID_FUNC' => 1500, 'DN_COMENTARIO' => 'Oba!', 'DT_COMENTARIO' => '2024-12-10 10:05:00.000'],
            ['ID_COMENTARIO' => 9, 'ID_POST' => 100, 'ID_FUNC' => 7777, 'DN_COMENTARIO' => 'Legal', 'DT_COMENTARIO' => '2024-12-10 10:06:00.000']]);
        $this->intranet('REP005', [['ID_VISUALIZACAO' => 11, 'ID_POST' => 100, 'ID_FUNC' => 1500, 'DT_VISUALIZACAO' => '2024-12-10 09:30:00.000']]);
    }

    private function importar(): ImportacaoIntegra
    {
        $importador = app(ImportadorIntegra::class);
        $registro = $importador->iniciar($this->admin);
        for ($i = 0; $i < 50 && $registro->situacao === 'executando'; $i++) {
            $registro = $importador->continuar($registro, 5);
        }

        return $registro;
    }

    public function test_importa_o_historico_com_pessoas_grupos_e_imagens(): void
    {
        $this->historico();
        $r = $this->importar();
        $this->assertSame('sucesso', $r->situacao, (string) $r->mensagem);

        // Mesmo ID; autor pelo De-Para; sem De-Para (9999) fica vazio; datas em UTC; HTML como veio.
        $festa = Postagem::find(100);
        $this->assertSame($this->admin->id, $festa->AUTOR);
        $this->assertSame('2024-12-10 12:00:00', $festa->DT_POST->format('Y-m-d H:i:s'));
        $this->assertStringContainsString('intranet4/images/abc123.jpeg', $festa->MENSAGEM);
        $this->assertNull(Postagem::find(101)->AUTOR);
        $this->assertSame(Postagem::RASCUNHO, Postagem::find(102)->STATUS);
        $this->assertSame('Comunicado', $festa->tag->NOME_TAG);
        $this->assertSame($this->admin->id, (int) DB::table('REP002')->where('ID_TAG', 3)->value('DN_USUARIO'));

        // Dados do portal: origem intranet, publicada com a data da postagem.
        $this->assertSame('intranet', PostagemPortal::find(100)->origem);
        $this->assertNotNull(PostagemPortal::find(100)->publicado_em);
        $this->assertNull(PostagemPortal::find(102)->publicado_em);

        // REP001_ copiada; público: 33 = Todos, 12 = Produção (mesmo nome); 40 sem De-Para não dá público.
        $this->assertSame(3, DB::table('REP001_')->count());
        $this->assertTrue(DeParaGrupoIntegra::where('id_grupo_intranet', 33)->value('todos'));
        $this->assertSame($this->producao->id, (int) DeParaGrupoIntegra::where('id_grupo_intranet', 12)->value('grupo_id'));
        $this->assertNull(DeParaGrupoIntegra::where('id_grupo_intranet', 40)->value('grupo_id'));
        $this->assertSame([null], PublicoPostagem::where('id_post', 100)->pluck('grupo_id')->all());
        $this->assertSame([$this->producao->id], PublicoPostagem::where('id_post', 101)->pluck('grupo_id')->map(fn ($g) => (int) $g)->all());

        // Curtidas, comentários e visualizações da Intranet NÃO vêm.
        $this->assertSame(0, DB::table('REP003')->count());
        $this->assertSame(0, DB::table('REP004')->count());
        $this->assertSame(0, DB::table('REP005')->count());

        // Imagens citadas copiadas das DUAS pastas (Intranet 4 e Integra antigo); a que não existe ou não é imagem só conta.
        $imagens = ImagemIntegra::orderBy('nome_original')->get()->keyBy('nome_original');
        $this->assertSame(['1074_-402114058.png', 'abc123.jpeg'], $imagens->keys()->all());
        $this->assertSame(100, $imagens['abc123.jpeg']->id_post);
        $this->assertSame(101, $imagens['1074_-402114058.png']->id_post);
        Storage::disk('local')->assertExists($imagens['abc123.jpeg']->arquivo);
        $this->assertSame(2, (int) $r->progresso['imagens']['faltando'], 'sumiu.png (não existe) e falsa.png (não é imagem).');
        $this->assertStringContainsString(route('integra.imagem', $imagens['1074_-402114058.png']->id),
            app(HtmlPostagem::class)->limpar(Postagem::find(101)->MENSAGEM), 'Imagem antiga aparece pelo portal.');

        $this->assertStringContainsString('ATENÇÃO', $r->mensagem);

        // O mural do portal já respeita o público importado.
        $visiveis = app(AcessoIntegra::class)->visiveis($this->ana->fresh())->pluck('ID_POST')->map(fn ($i) => (int) $i)->sort()->values()->all();
        $this->assertSame([100, 101, 102], $visiveis, 'Ana vê a de todos, a da Produção e o rascunho dela.');
    }

    public function test_importar_de_novo_nao_duplica_e_completa_pessoas_e_publico(): void
    {
        $this->historico();
        $this->importar();

        // Depois da 1ª importação: o código 9999 ganha De-Para e o grupo 40 é ligado a um grupo do portal.
        DeParaUsuarioPortaria::create(['cd_func' => 9999, 'usuario_id' => $this->ana->id, 'origem' => 'manual']);
        $diretoria = Grupo::create(['entra_id' => (string) Str::uuid(), 'nome' => 'Diretoria', 'ativo' => true]);
        app(ImportadorIntegra::class)->definirDeParaGrupo(40, $diretoria->id, false, $this->admin);

        $r = $this->importar();
        $this->assertSame('sucesso', $r->situacao, (string) $r->mensagem);
        $this->assertSame(3, Postagem::count());
        $this->assertSame(3, DB::table('REP001_')->count());
        $this->assertSame(2, ImagemIntegra::count());
        $this->assertSame($this->ana->id, Postagem::find(101)->AUTOR, 'O autor que faltava foi completado.');
        $this->assertEqualsCanonicalizing([$this->producao->id, $diretoria->id],
            PublicoPostagem::where('id_post', 101)->pluck('grupo_id')->map(fn ($g) => (int) $g)->all());
        $this->assertSame(3, (int) $r->progresso['REP001']['ja_existiam']);
    }

    public function test_postagem_sem_grupo_com_de_para_fica_so_para_os_moderadores(): void
    {
        $this->historico();
        // Da Ana, só para o grupo 40 (sem De-Para).
        $this->intranet('REP001', [['ID_POST' => 103, 'AUTOR' => 1500, 'TAG' => 3, 'ID_GRUPO' => '40', 'STATUS' => 1,
            'MENSAGEM' => '<p>Diretoria</p>', 'DT_POST' => '2025-03-01 08:00:00.000', 'DT_DESTAQUE' => '2025-03-01 08:00:00.000']]);
        $this->intranet('REP001_', [['ID_POST' => 103, 'ID_GRUPO' => 40]]);
        $this->assertSame('sucesso', $this->importar()->situacao);

        $this->assertSame(0, PublicoPostagem::where('id_post', 103)->count());
        $acesso = app(AcessoIntegra::class);
        $this->assertFalse($acesso->visiveis($this->ana->fresh())->whereKey(103)->exists(), 'Nem a autora vê.');
        $moderador = Usuario::create(['entra_oid' => 'oid-mod', 'nome' => 'Mod', 'email' => 'mod@alumbra.com.br']);
        $moderador->definirPerfis(['admin_producao', 'rh_integra']);
        $moderador->definirPermissoesDiretas(['integra_moderar']);
        $this->assertTrue($acesso->noMural($moderador->fresh())->whereKey(103)->exists());

        // Ligado o grupo e aplicado o De-Para, volta para quem é do grupo (e para a autora).
        app(ImportadorIntegra::class)->definirDeParaGrupo(40, $this->producao->id, false, $this->admin);
        $this->assertSame('sucesso', $this->importar()->situacao);
        $this->assertTrue($acesso->visiveis($this->ana->fresh())->whereKey(103)->exists());
    }

    public function test_imagens_sao_compactadas_e_as_coladas_no_texto_viram_arquivo(): void
    {
        // Foto grande (ruído) em PNG na pasta da Intranet e a mesma colada no texto (base64).
        $img = imagecreatetruecolor(2400, 1200);
        for ($y = 0; $y < 1200; $y += 4) {
            for ($x = 0; $x < 2400; $x += 4) {
                imagefilledrectangle($img, $x, $y, $x + 3, $y + 3, imagecolorallocate($img, ($x * 7) % 256, ($y * 3) % 256, ($x + $y) % 256));
            }
        }
        ob_start();
        imagepng($img);
        $png = (string) ob_get_clean();
        imagedestroy($img);
        file_put_contents($this->pastaImagens.DIRECTORY_SEPARATOR.'grande.png', $png);
        $this->intranet('REP002', [['ID_TAG' => 3, 'NOME_TAG' => 'Comunicado', 'DN_USUARIO' => 2812]]);
        $this->intranet('REP001', [['ID_POST' => 200, 'AUTOR' => 2812, 'TAG' => 3, 'ID_GRUPO' => '33', 'STATUS' => 1,
            'MENSAGEM' => '<p>Antes</p><img src="images/grande.png"><img style="width:50%" src="data:image/png;base64,'.base64_encode($png).'"><p>Depois</p>',
            'DT_POST' => '2025-03-01 08:00:00.000', 'DT_DESTAQUE' => '2025-03-01 08:00:00.000']]);
        $r = $this->importar();
        $this->assertSame('sucesso', $r->situacao, (string) $r->mensagem);

        $copiada = ImagemIntegra::where('nome_original', 'grande.png')->firstOrFail();
        $this->assertSame('image/webp', $copiada->tipo);
        $this->assertStringEndsWith('.webp', $copiada->arquivo);
        $this->assertLessThan(strlen($png), $copiada->tamanho);
        [$largura, $altura] = getimagesizefromstring(Storage::disk('local')->get($copiada->arquivo));
        $this->assertSame([1920, 960], [$largura, $altura], 'Lado maior até 1920 px, proporção mantida.');

        // A colada vira arquivo; o texto cita images/embutida-…, que a tela troca pelo endereço no portal.
        $mensagem = Postagem::find(200)->MENSAGEM;
        $this->assertStringNotContainsString('base64', $mensagem);
        $this->assertMatchesRegularExpression('~src="images/embutida-[0-9a-f]{24}\.webp"~', $mensagem);
        $this->assertStringContainsString('<p>Depois</p>', $mensagem);
        $colada = ImagemIntegra::where('nome_original', 'like', 'embutida-%')->firstOrFail();
        $this->assertSame(200, (int) $colada->id_post);
        Storage::disk('local')->assertExists($colada->arquivo);
        $this->assertStringContainsString(route('integra.imagem', $colada->id), app(HtmlPostagem::class)->limpar($mensagem));
        $this->assertStringContainsString('menores', $r->mensagem);
    }

    public function test_sem_de_para_das_pessoas_nao_comeca(): void
    {
        DeParaUsuarioPortaria::query()->delete();
        $this->expectExceptionMessage('De-Para das pessoas está vazio');
        app(ImportadorIntegra::class)->iniciar($this->admin);
    }

    public function test_so_pega_imagens_da_pasta_images_sem_caminho(): void
    {
        $nomes = app(ImportadorIntegra::class)->imagensDoHtml(
            '<img src="https://www.alumbra.com.br/intranet4/images/a.jpeg"><img src="images/b.PNG?x=1">'
            .'<img src="https://outro.site/c.jpg"><img src="images/../../web.config"><a href="images/d.pdf">x</a>');
        $this->assertSame(['a.jpeg', 'b.PNG'], $nomes);
    }

    public function test_tela_e_etapas_so_para_o_administrador_de_tecnologia(): void
    {
        $this->historico();
        $moderador = Usuario::create(['entra_oid' => 'oid-mod', 'nome' => 'Mod', 'email' => 'mod@alumbra.com.br']);
        $moderador->definirPerfis(['admin_producao']);
        $moderador->definirPermissoesDiretas(['integra_moderar']);

        $this->actingAs($moderador->fresh())->get(route('admin.integra.importar'))->assertForbidden();
        $this->actingAs($moderador->fresh())->postJson(route('admin.integra.importar.etapa'))->assertForbidden();

        $this->actingAs($this->admin->fresh())->get(route('admin.integra.importar'))
            ->assertOk()->assertSee('Importar histórico do Integra')->assertSee('DIRETORIA');

        $r = $this->actingAs($this->admin->fresh())->postJson(route('admin.integra.importar.etapa'))->assertOk()->json();
        while (! $r['terminou']) {
            $r = $this->postJson(route('admin.integra.importar.etapa'), ['id' => $r['id']])->assertOk()->json();
        }
        $this->assertSame('sucesso', $r['situacao']);

        $this->post(route('admin.integra.de-para-grupos.salvar'), ['id_grupo_intranet' => 40, 'destino' => 'todos'])
            ->assertRedirect()->assertSessionHas('ok');
        $this->assertTrue(DeParaGrupoIntegra::where('id_grupo_intranet', 40)->value('todos'));
    }
}
