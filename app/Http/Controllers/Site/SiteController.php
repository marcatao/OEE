<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RaizDaSubpasta;
use App\Services\Site\SiteDinamico;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Site público da Alumbra na raiz de www.alumbra.com.br (sem login). As páginas são os index.html do site estático
 * (resources/site/<endereço>/index.html); css, js e imagens ficam em public/ e o IIS entrega direto.
 */
class SiteController extends Controller
{
    public function pagina(Request $request): Response
    {
        $caminho = trim($request->path(), '/');
        $caminho = $caminho === '/' ? '' : $caminho;
        // Só letras minúsculas, números, hífen e barra (nunca ".." nem outra pasta).
        abort_unless($caminho === '' || preg_match('~^[a-z0-9-]+(/[a-z0-9-]+)*$~', $caminho), 404);

        $arquivo = $this->arquivo($caminho === '' ? 'index.html' : $caminho.'/index.html');

        // Endereço único para o Google: sem a barra no final vai com 301 para o endereço com barra (o da canônica).
        if ($arquivo !== null && $caminho !== '' && ! str_ends_with($request->getPathInfo(), '/')) {
            $consulta = (string) $request->server('QUERY_STRING', '');

            // url() tira a barra do fim: monta a partir da raiz.
            return redirect()->to(rtrim(url('/'), '/').'/'.$caminho.'/'.($consulta !== '' ? '?'.$consulta : ''), 301);
        }

        if ($arquivo === null) {
            return $this->naoEncontrada();
        }

        return $this->html($arquivo, 200);
    }

    public function robots(): Response
    {
        $texto = config('site.indexavel')
            ? "User-agent: *\nDisallow: /oee/\nDisallow: /site-api/\n\nSitemap: ".config('site.url')."/sitemap.xml\n"
            : "# Cópia de teste: não indexar.\nUser-agent: *\nDisallow: /\n";

        return response($texto, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /**
     * Endereço que não é página: os do portal (/oee/...) dão a página de erro do portal; os antigos do site
     * (rewritemaps.config, gerado pelo gerenciador do site) vão com 301 para o endereço novo; o resto, 404 do site.
     */
    public function naoEncontrada(?Request $request = null): Response
    {
        $request ??= request();
        if ($request->is(RaizDaSubpasta::PREFIXO) || $request->is(RaizDaSubpasta::PREFIXO.'/*')) {
            abort(404);
        }

        if ($destino = $this->redirecionamento($request)) {
            return redirect()->to($destino, 301);
        }

        $arquivo = $this->arquivo('404.html');

        return $arquivo ? $this->html($arquivo, 404) : response('Página não encontrada.', 404);
    }

    private function redirecionamento(Request $request): ?string
    {
        $mapa = self::redirecionamentos();
        $uri = '/'.ltrim($request->getPathInfo(), '/');
        $consulta = $request->server('QUERY_STRING');
        $candidatos = [];
        if ($consulta !== null && $consulta !== '') {
            $candidatos[] = $uri.'?'.$consulta;
            $candidatos[] = rawurldecode($uri).'?'.$consulta;
        }
        $candidatos[] = $uri;
        $candidatos[] = rawurldecode($uri);
        $candidatos[] = str_replace('%2F', '/', rawurlencode(rawurldecode($uri)));

        foreach ($candidatos as $c) {
            if (isset($mapa[$c])) {
                return $mapa[$c];
            }
            // O IIS compara sem diferenciar maiúsculas.
            foreach ($mapa as $de => $para) {
                if (strcasecmp($de, $c) === 0) {
                    return $para;
                }
            }
        }

        return null;
    }

    /** @return array<string, string> endereço antigo => novo (rewritemaps.config do site, mesmo formato do IIS) */
    public static function redirecionamentos(): array
    {
        static $cache = [];
        $arquivo = rtrim((string) config('site.pasta'), '/\\').DIRECTORY_SEPARATOR.'rewritemaps.config';
        if (! is_file($arquivo)) {
            return [];
        }
        $chave = $arquivo.'|'.filemtime($arquivo);
        if (isset($cache[$chave])) {
            return $cache[$chave];
        }

        $mapa = [];
        $xml = @simplexml_load_file($arquivo);
        foreach ($xml ? $xml->xpath('//rewriteMap/add') : [] as $item) {
            $mapa[(string) $item['key']] = (string) $item['value'];
        }

        return $cache[$chave] = $mapa;
    }

    private function arquivo(string $relativo): ?string
    {
        $pasta = rtrim((string) config('site.pasta'), '/\\');
        $arquivo = $pasta.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativo);

        return is_file($arquivo) ? $arquivo : null;
    }

    /**
     * Põe "?v=" (data e tamanho do arquivo) nos css e js do site: o navegador guarda esses arquivos por 7 dias
     * (web.config) e, quando um deles muda, o endereço muda junto, então ninguém fica com a versão velha.
     */
    public static function comVersao(string $html): string
    {
        return (string) preg_replace_callback('~((?:href|src)=")/((?:css|js)/[A-Za-z0-9._-]+\.(?:css|js))(")~',
            function (array $m): string {
                $arquivo = public_path($m[2]);
                if (! is_file($arquivo)) {
                    return $m[0];
                }

                return $m[1].'/'.$m[2].'?v='.base_convert((string) (filemtime($arquivo) + filesize($arquivo)), 10, 36).$m[3];
            }, $html);
    }

    private function html(string $arquivo, int $status): Response
    {
        $html = (string) file_get_contents($arquivo);
        if (config('site.indexavel')) {
            // As páginas vieram da cópia de teste (fechada para o Google): no ar, o "noindex" sai.
            $html = preg_replace('~<meta name="robots" content="noindex[^"]*">\s*~i', '', $html);
        }
        $html = self::comVersao($html);
        // O que o Webmaster do portal muda no site: assuntos do contato, Trabalhe conosco (vagas + currículo), rodapé.
        $html = app(SiteDinamico::class)->aplicar($html);

        return response($html, $status, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'public, max-age='.(int) config('site.cache_segundos'),
        ]);
    }
}
