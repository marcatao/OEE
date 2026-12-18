<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Site público da Alumbra na raiz (routes/site.php): livre, sem login; o portal fica em /oee.
 */
class SitePublicoTest extends TestCase
{
    use RefreshDatabase;

    /** O cliente de teste do Laravel tira a barra do fim; o site depende dela (como o navegador manda): mantém. */
    protected function prepareUrlForRequest($uri)
    {
        $url = parent::prepareUrlForRequest($uri);
        $caminho = (string) parse_url((string) $uri, PHP_URL_PATH);
        if (strlen($caminho) > 1 && str_ends_with($caminho, '/')) {
            [$endereco, $consulta] = array_pad(explode('?', $url, 2), 2, null);
            $url = rtrim($endereco, '/').'/'.($consulta !== null ? '?'.$consulta : '');
        }

        return $url;
    }

    public function test_todas_as_paginas_do_site_abrem_sem_login(): void
    {
        $paginas = json_decode((string) file_get_contents(resource_path('site/_paginas.json')), true);
        $this->assertNotEmpty($paginas);

        foreach ($paginas as $pagina) {
            $url = '/'.($pagina === '' ? '' : $pagina.'/');
            $this->get($url)->assertOk()->assertHeader('Content-Type', 'text/html; charset=UTF-8')
                ->assertDontSee('/sitealumbra/sitenovo/', false);
        }
    }

    public function test_pagina_inicial_e_produto(): void
    {
        $this->get('/')->assertOk()->assertSee('Alumbra')->assertSee('/css/site.css', false)
            ->assertSee('<link rel="canonical" href="https://www.alumbra.com.br/">', false);
        $this->get('/produtos/bliss-pro/')->assertOk()->assertSee('Bliss');
        // Sem a barra no final: 301 para o endereço da canônica (um endereço só para o Google), mantendo a consulta.
        $this->get('/produtos/bliss-pro')->assertStatus(301)->assertRedirect(url('/').'/produtos/bliss-pro/');
        $this->get('/empresa?utm_source=x')->assertStatus(301)->assertRedirect(url('/').'/empresa/?utm_source=x');
        $this->get('/produtos/nao-existe')->assertNotFound();
        $this->get('/representantes/sp/')->assertOk();
        $this->assertFileExists(public_path('css/site.css'));
        $this->assertFileExists(public_path('js/04-extras.js'));
    }

    public function test_indexavel_tira_o_noindex_e_abre_o_robots(): void
    {
        config(['site.indexavel' => true]);
        $this->get('/')->assertDontSee('noindex', false)->assertHeaderMissing('X-Robots-Tag');
        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /oee/')->assertSee('sitemap.xml');

        config(['site.indexavel' => false]);
        $this->get('/')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/robots.txt')->assertSee("Disallow: /\n", false);
    }

    public function test_pagina_que_nao_existe_e_404_do_site(): void
    {
        $this->get('/nao-existe/')->assertNotFound()->assertSee('/produtos/', false);
        $this->get('/produtos/../.env')->assertNotFound();
    }

    public function test_enderecos_antigos_redirecionam_com_301(): void
    {
        $this->get('/sitealumbra/produtos.php?ID=99')->assertStatus(301)->assertRedirect(url('/produtos/bliss-pro/'));
        $this->get('/sitealumbra/trabalheConosco.php')->assertStatus(301)->assertRedirect(url('/trabalhe-conosco/'));
        $this->get('/web2/docs/CATALOGOGERAL/CAT%202023.pdf')->assertStatus(301)
            ->assertRedirect(url('/arquivos/catalogos/catalogo-geral.pdf'));
    }

    public function test_spam_de_apostas_responde_410(): void
    {
        $this->get('/?www.alumbra.com.br/Android?edu=bet-09')->assertStatus(410);
        $this->get('/android/qualquer')->assertStatus(410);
        $this->get('/produtos/?q=cassino-online')->assertStatus(410);
    }

    public function test_cabecalhos_do_site(): void
    {
        $r = $this->get('/');
        $this->assertStringContainsString('challenges.cloudflare.com', (string) $r->headers->get('Content-Security-Policy'));
        $this->assertSame('camera=(), microphone=(), geolocation=()', $r->headers->get('Permissions-Policy'));
        $r->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }

    public function test_portal_continua_em_oee_e_pede_login(): void
    {
        $this->get('/oee/perfil')->assertRedirect(route('login'));
        $this->getJson('/oee/api/app/eu')->assertUnauthorized();
        $this->get('/perfil')->assertNotFound(); // fora do /oee não existe mais
    }

    public function test_css_e_js_do_site_saem_com_a_versao_do_arquivo(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('~href="/css/site\.css\?v=[a-z0-9]+"~', $html);
        $this->assertMatchesRegularExpression('~src="/js/04-extras\.js\?v=[a-z0-9]+"~', $html);
    }

    public function test_ajustes_de_dezembro_lancamentos_linkedin_e_busca_por_codigo(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        foreach (['siena_matte', 'murano', 'evcharger', 'vivax'] as $linha) {
            $this->assertStringContainsString('class="lanc-card" href="/produtos/', $html);
            $this->assertStringContainsString('data-open="'.$linha.'"', $html);
        }
        $this->assertStringContainsString('https://www.linkedin.com/company/alumbra-br/', $html);
        $this->assertStringNotContainsString('aria-label="Site oficial da Alumbra"', $html);

        $codigos = json_decode((string) file_get_contents(public_path('dados/codigos-catalogo.json')), true);
        $this->assertNotEmpty($codigos['itens']);
        foreach (array_slice($codigos['itens'], 0, 20) as $item) {
            $this->assertMatchesRegularExpression('~^789\d{10}$~', $item['e']);
            $this->assertIsInt($item['p']);
        }
    }

    public function test_selos_oficiais_de_garantia_existem_e_estao_na_regra(): void
    {
        foreach (['garantia-1-ano', 'garantia-2-anos', 'garantia-2-anos-canaletas', 'garantia-5-anos',
            'garantia-5-anos-eletronicos-1-ano', 'protecao-uv', 'antichama', 'ip40'] as $selo) {
            $this->assertFileExists(public_path('img/selos/'.$selo.'.webp'));
        }
        $js = (string) file_get_contents(public_path('js/04-extras.js'));
        $this->assertStringContainsString('const SELOS_REGRA=', $js);
        $this->assertStringContainsString('r.evcharger={g:24', $js);
    }

    /**
     * SEO (revisão de 18/12/2026): toda página tem título, descrição e canônica; a imagem de compartilhamento, o
     * logotipo dos dados estruturados e os ícones apontam para arquivos que existem; o sitemap tem todas as páginas.
     */
    public function test_seo_imagens_e_icones_existem_e_sitemap_completo(): void
    {
        $raiz = 'https://www.alumbra.com.br';
        $sitemap = (string) file_get_contents(public_path('sitemap.xml'));
        $descricoes = [];
        $arquivos = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('site')));
        foreach ($arquivos as $f) {
            if ($f->getFilename() !== 'index.html') {
                continue;
            }
            $html = (string) file_get_contents($f->getPathname());
            $caminho = str_replace('\\', '/', substr($f->getPath(), strlen(resource_path('site'))));
            $endereco = $raiz.($caminho === '' ? '' : $caminho).'/';
            $this->assertMatchesRegularExpression('~<title>[^<]{10,}</title>~', $html, $endereco);
            $this->assertMatchesRegularExpression('~<link rel="canonical" href="'.preg_quote($endereco, '~').'">~', $html, $endereco);
            $this->assertStringContainsString('<loc>'.$endereco.'</loc>', $sitemap, "Falta no sitemap: {$endereco}");
            $this->assertStringNotContainsString('/cms/midia/', $html, $endereco);
            preg_match('~<meta name="description" content="([^"]{50,})"~', $html, $d);
            $this->assertNotEmpty($d, "Descrição curta ou ausente: {$endereco}");
            $descricoes[$d[1]][] = $endereco;
            preg_match_all('~(?:property="og:image" content="|"logo":"|<link rel="(?:icon|apple-touch-icon)"[^>]*? href=")(?:'.preg_quote($raiz, '~').')?(/[^"]+)"~', $html, $m);
            $this->assertGreaterThanOrEqual(4, count($m[1]), $endereco);
            foreach ($m[1] as $arquivo) {
                $this->assertFileExists(public_path(ltrim($arquivo, '/')), "{$endereco}: {$arquivo}");
            }
        }
        $repetidas = array_filter($descricoes, fn ($l) => count($l) > 1);
        $this->assertSame([], $repetidas, 'Descrições repetidas');
        $this->assertGreaterThan(1000, filesize(public_path('favicon.ico')));
    }
}
