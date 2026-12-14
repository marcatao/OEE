<?php

namespace App\Services\Biblioteca;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\UriInterface;
use RuntimeException;
use Throwable;

/**
 * Capa e dados de um livro na web (pedido do usuário em 14/12/2026: "os que não tiverem foto, busque e preencha"):
 * Google Books e, se não achar, Open Library. Só o título, o autor e o ISBN saem do portal. A capa só é baixada dos
 * endereços de `biblioteca.hosts_capas` (também depois de redirecionar), até `capa_max_kb`, e precisa ser imagem de
 * verdade.
 */
class CapaLivroWeb
{
    public function ligada(): bool
    {
        return (bool) config('biblioteca.busca_web', true);
    }

    /**
     * Livros parecidos na web, o mais provável primeiro.
     *
     * @return list<array{titulo: string, autores: string, editora: string, ano: ?int, paginas: ?int, isbn: string, sinopse: string, capa_url: string, fonte: string, nota: float}>
     */
    public function candidatos(string $titulo, ?string $autor = null, ?string $isbn = null, int $limite = 6): array
    {
        if (! $this->ligada() || (trim($titulo) === '' && trim((string) $isbn) === '')) {
            return [];
        }
        $lista = array_merge($this->googleBooks($titulo, $autor, $isbn), $this->openLibrary($titulo, $autor, $isbn));
        foreach ($lista as &$c) {
            $c['nota'] = $this->nota($c, $titulo, $autor, $isbn);
        }
        unset($c);
        usort($lista, fn ($a, $b) => [$b['capa_url'] !== '', $b['nota']] <=> [$a['capa_url'] !== '', $a['nota']]);

        // Sem repetir a mesma capa.
        $vistos = [];
        $saida = [];
        foreach ($lista as $c) {
            $chave = $c['capa_url'] ?: Str::lower($c['titulo'].'|'.$c['autores']);
            if (isset($vistos[$chave])) {
                continue;
            }
            $vistos[$chave] = true;
            $saida[] = $c;
        }

        return array_slice($saida, 0, $limite);
    }

    /** O melhor candidato COM capa que parece mesmo ser o livro (para preencher sozinho), ou null. */
    public function melhor(string $titulo, ?string $autor = null, ?string $isbn = null): ?array
    {
        foreach ($this->candidatos($titulo, $autor, $isbn, 10) as $c) {
            if ($c['capa_url'] !== '' && $c['nota'] >= 0.72) {
                return $c;
            }
        }

        return null;
    }

    /** Baixa a imagem da capa (só dos endereços permitidos). @return string bytes da imagem */
    public function baixar(string $url): string
    {
        $this->exigirHost($url);
        $maxBytes = (int) config('biblioteca.capa_max_kb', 5120) * 1024;
        $resposta = Http::timeout((int) config('biblioteca.busca_web_timeout', 6))
            ->withOptions(['allow_redirects' => ['max' => 3, 'protocols' => ['https', 'http'],
                'on_redirect' => function (RequestInterface $req, $res, UriInterface $uri) {
                    $this->exigirHost((string) $uri);
                }]])
            ->get($url);
        if (! $resposta->successful()) {
            throw new RuntimeException('A capa não pôde ser baixada (HTTP '.$resposta->status().').');
        }
        $bytes = $resposta->body();
        if ($bytes === '' || strlen($bytes) > $maxBytes) {
            throw new RuntimeException('A capa baixada está vazia ou grande demais.');
        }
        $info = @getimagesizefromstring($bytes);
        if (! $info || $info[0] < 40 || $info[1] < 40) {
            throw new RuntimeException('O endereço não devolveu uma imagem de capa.');
        }

        return $bytes;
    }

    public function hostPermitido(string $url): bool
    {
        $host = Str::lower((string) parse_url($url, PHP_URL_HOST));
        $esquema = Str::lower((string) parse_url($url, PHP_URL_SCHEME));
        if ($host === '' || ! in_array($esquema, ['http', 'https'], true)) {
            return false;
        }
        foreach ((array) config('biblioteca.hosts_capas', []) as $permitido) {
            if ($host === $permitido || str_ends_with($host, '.'.$permitido)) {
                return true;
            }
        }

        return false;
    }

    // ------------------------------------------------------------------------------------------------------------------

    private function exigirHost(string $url): void
    {
        if (! $this->hostPermitido($url)) {
            throw new RuntimeException('Endereço de capa não permitido.');
        }
    }

    private function googleBooks(string $titulo, ?string $autor, ?string $isbn): array
    {
        $isbn = preg_replace('/[^0-9Xx]/', '', (string) $isbn);
        $q = $isbn !== '' ? 'isbn:'.$isbn : 'intitle:'.$this->limpo($titulo).($autor ? ' inauthor:'.$this->limpo($autor) : '');
        $params = ['q' => $q, 'maxResults' => 8, 'printType' => 'books'];
        if ($chave = config('biblioteca.google_books_chave')) {
            $params['key'] = $chave;
        }
        try {
            $r = Http::timeout((int) config('biblioteca.busca_web_timeout', 6))->acceptJson()
                ->get('https://www.googleapis.com/books/v1/volumes', $params);
            if (! $r->successful()) {
                return [];
            }
        } catch (Throwable) {
            return [];
        }
        $saida = [];
        foreach ((array) $r->json('items', []) as $item) {
            $v = (array) ($item['volumeInfo'] ?? []);
            $capa = (string) ($v['imageLinks']['thumbnail'] ?? $v['imageLinks']['smallThumbnail'] ?? '');
            if ($capa !== '') {
                // Capa maior e sem a "dobra" de página que o Google desenha.
                $capa = str_replace(['http://', '&edge=curl', 'zoom=5', 'zoom=1'], ['https://', '', 'zoom=1', 'zoom=1'], $capa);
            }
            $isbns = collect((array) ($v['industryIdentifiers'] ?? []))->pluck('identifier', 'type');
            $saida[] = [
                'titulo' => trim((string) ($v['title'] ?? '').(! empty($v['subtitle']) ? ': '.$v['subtitle'] : '')),
                'autores' => implode(', ', (array) ($v['authors'] ?? [])),
                'editora' => (string) ($v['publisher'] ?? ''),
                'ano' => preg_match('/^(\d{4})/', (string) ($v['publishedDate'] ?? ''), $m) ? (int) $m[1] : null,
                'paginas' => isset($v['pageCount']) ? (int) $v['pageCount'] : null,
                'isbn' => (string) ($isbns['ISBN_13'] ?? $isbns['ISBN_10'] ?? ''),
                'sinopse' => Str::limit(trim(strip_tags((string) ($v['description'] ?? ''))), 3000, '…'),
                'capa_url' => $this->hostPermitido($capa) ? $capa : '',
                'fonte' => 'Google Books',
            ];
        }

        return $saida;
    }

    private function openLibrary(string $titulo, ?string $autor, ?string $isbn): array
    {
        $isbn = preg_replace('/[^0-9Xx]/', '', (string) $isbn);
        $params = $isbn !== '' ? ['isbn' => $isbn] : array_filter(['title' => $this->limpo($titulo), 'author' => $autor ? $this->limpo($autor) : null]);
        $params += ['limit' => 6, 'fields' => 'title,subtitle,author_name,publisher,first_publish_year,number_of_pages_median,isbn,cover_i'];
        try {
            $r = Http::timeout((int) config('biblioteca.busca_web_timeout', 6))->acceptJson()->get('https://openlibrary.org/search.json', $params);
            if (! $r->successful()) {
                return [];
            }
        } catch (Throwable) {
            return [];
        }
        $saida = [];
        foreach ((array) $r->json('docs', []) as $d) {
            $saida[] = [
                'titulo' => trim((string) ($d['title'] ?? '').(! empty($d['subtitle']) ? ': '.$d['subtitle'] : '')),
                'autores' => implode(', ', array_slice((array) ($d['author_name'] ?? []), 0, 3)),
                'editora' => (string) (((array) ($d['publisher'] ?? []))[0] ?? ''),
                'ano' => isset($d['first_publish_year']) ? (int) $d['first_publish_year'] : null,
                'paginas' => isset($d['number_of_pages_median']) ? (int) $d['number_of_pages_median'] : null,
                'isbn' => (string) (((array) ($d['isbn'] ?? []))[0] ?? ''),
                'sinopse' => '',
                'capa_url' => ! empty($d['cover_i']) ? 'https://covers.openlibrary.org/b/id/'.(int) $d['cover_i'].'-L.jpg?default=false' : '',
                'fonte' => 'Open Library',
            ];
        }

        return $saida;
    }

    /** 0 a 1: quanto o candidato parece o livro procurado (título e autor). */
    private function nota(array $c, string $titulo, ?string $autor, ?string $isbn): float
    {
        $isbn = preg_replace('/\D+/', '', (string) $isbn);
        if ($isbn !== '' && preg_replace('/\D+/', '', $c['isbn']) === $isbn) {
            return 1.0;
        }
        $a = $this->comparavel($titulo);
        $b = $this->comparavel(Str::before($c['titulo'], ':'));
        $bInteiro = $this->comparavel($c['titulo']);
        similar_text($a, $b, $p1);
        similar_text($a, $bInteiro, $p2);
        $notaTitulo = max($p1, $p2) / 100;
        if ($a !== '' && ($a === $b || $a === $bInteiro)) {
            $notaTitulo = 1.0;
        }
        if (! $autor || trim($autor) === '' || $c['autores'] === '') {
            return $notaTitulo * 0.9;
        }
        $sobrenome = Str::afterLast($this->comparavel($autor), ' ');
        $notaAutor = $sobrenome !== '' && str_contains($this->comparavel($c['autores']), $sobrenome) ? 1.0 : 0.4;

        return $notaTitulo * 0.75 + $notaAutor * 0.25;
    }

    private function comparavel(string $texto): string
    {
        return trim((string) preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9 ]/', ' ', Str::lower(Str::ascii($texto)))));
    }

    private function limpo(string $texto): string
    {
        return trim((string) preg_replace('/[":]+/', ' ', $texto));
    }
}
