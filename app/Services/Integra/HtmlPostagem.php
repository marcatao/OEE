<?php

namespace App\Services\Integra;

use App\Models\Integra\ImagemIntegra;
use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Support\Str;

/**
 * HTML das postagens do Integra: a ÚNICA forma de mostrar o texto de uma postagem (o da Intranet era exibido sem
 * nenhuma limpeza). Lista de tags e atributos permitidos; o resto sai (script, estilos, eventos `on*`, `javascript:`).
 * As imagens da Intranet 4 (…/intranet4/images/arquivo) passam a vir do portal quando já foram copiadas.
 */
class HtmlPostagem
{
    /** Tags mantidas (com os atributos permitidos de cada uma). */
    private const TAGS = [
        'p' => [], 'br' => [], 'b' => [], 'strong' => [], 'i' => [], 'em' => [], 'u' => [], 's' => [], 'strike' => [],
        'sub' => [], 'sup' => [], 'ul' => [], 'ol' => [], 'li' => [], 'blockquote' => [], 'hr' => [], 'pre' => [],
        'code' => [], 'span' => [], 'div' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'figure' => [], 'figcaption' => [],
        'a' => ['href'], 'img' => ['src', 'alt', 'width', 'height'],
        'table' => [], 'thead' => [], 'tbody' => [], 'tfoot' => [], 'tr' => [], 'th' => ['colspan', 'rowspan'], 'td' => ['colspan', 'rowspan'],
    ];

    /** Títulos trocados para caber no cartão (o h1 é o título da página). */
    private const TROCAS = ['h1' => 'h2', 'h5' => 'h4', 'h6' => 'h4'];

    /** Tags removidas COM o conteúdo. */
    private const REMOVER = ['script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'form', 'input',
        'button', 'textarea', 'select', 'option', 'noscript', 'template', 'svg', 'math', 'link', 'meta', 'head', 'title', 'base'];

    /**
     * Nome do arquivo de uma imagem da Intranet 4 (…/intranet4/images/arquivo.jpeg ou images/arquivo.jpeg), sem pastas
     * nem "..". null = não é uma imagem da Intranet.
     */
    public static function nomeImagemIntranet(string $url): ?string
    {
        // .../intranet4/images/x (Intranet 4), .../INTRANET/INTEGRA/VIEWS/images/x ou images/x (Integra antigo, 2015–2019).
        if (! preg_match('~(?:^|/intranet4/|/integra/views/|^\.?/?)images/([^/?#"\']+\.(?:jpe?g|png|gif|webp|bmp))(?:[?#].*)?$~i', trim($url), $a)) {
            return null;
        }
        $nome = basename(rawurldecode($a[1]));

        return $nome !== '' && ! str_contains($nome, '..') ? $nome : null;
    }

    /** HTML limpo para exibir (ou, com $paraGravar, para guardar na REP001 sem trocar as imagens da Intranet). */
    public function limpar(?string $html, bool $paraGravar = false): string
    {
        $html = (string) $html;
        if (trim($html) === '') {
            return '';
        }
        $doc = new DOMDocument('1.0', 'UTF-8');
        $anterior = libxml_use_internal_errors(true);
        $doc->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body><div id="integra-raiz">'.$html.'</div></body></html>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);
        $raiz = $doc->getElementById('integra-raiz');
        if (! $raiz) {
            return e(strip_tags($html));
        }
        $imagens = $paraGravar ? null : $this->imagensCopiadas($raiz); // ao gravar, as imagens da Intranet ficam como estão
        $this->limparFilhos($raiz, $imagens);

        $saida = '';
        foreach (iterator_to_array($raiz->childNodes) as $filho) {
            $saida .= $doc->saveHTML($filho);
        }

        return trim($saida);
    }

    /**
     * Cartão no estilo das redes sociais (12/12/2026): as imagens da postagem saem do texto e viram a galeria em cima
     * (carrossel com várias). Recebe o HTML já LIMPO (limpar()) e devolve as imagens (src, alt) e o texto sem elas, sem
     * os parágrafos que ficaram vazios.
     *
     * @return array{imagens: list<array{src: string, alt: string}>, html: string}
     */
    public function separarImagens(string $htmlLimpo): array
    {
        if (! str_contains($htmlLimpo, '<img')) {
            return ['imagens' => [], 'html' => $htmlLimpo];
        }
        $doc = new DOMDocument('1.0', 'UTF-8');
        $anterior = libxml_use_internal_errors(true);
        $doc->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body><div id="integra-raiz">'.$htmlLimpo.'</div></body></html>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);
        $raiz = $doc->getElementById('integra-raiz');
        if (! $raiz) {
            return ['imagens' => [], 'html' => $htmlLimpo];
        }
        $imagens = [];
        foreach (iterator_to_array($raiz->getElementsByTagName('img')) as $img) {
            $src = trim($img->getAttribute('src'));
            if ($src !== '') {
                $imagens[] = ['src' => $src, 'alt' => trim($img->getAttribute('alt'))];
            }
            $pai = $img->parentNode;
            $pai?->removeChild($img);
            // Sobe tirando os elementos que ficaram vazios (parágrafo, figura, link só com a imagem).
            while ($pai instanceof DOMElement && $pai !== $raiz && trim($pai->textContent) === ''
                && $pai->getElementsByTagName('img')->length === 0 && ! in_array(strtolower($pai->nodeName), ['td', 'th', 'li'], true)) {
                $acima = $pai->parentNode;
                $acima?->removeChild($pai);
                $pai = $acima;
            }
        }
        $saida = '';
        foreach (iterator_to_array($raiz->childNodes) as $filho) {
            $saida .= $doc->saveHTML($filho);
        }

        return ['imagens' => $imagens, 'html' => trim($saida)];
    }

    /** Texto puro (aviso do sino, resumo do cartão). */
    public function texto(?string $html, int $limite = 160): string
    {
        $texto = html_entity_decode(strip_tags(preg_replace('~<(br|/p|/div|/li|/h\d)[^>]*>~i', ' ', (string) $html) ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return Str::limit(trim(preg_replace('/\s+/u', ' ', $texto) ?? ''), $limite);
    }

    /** @param  array<string, string>|null  $imagens  nome do arquivo da Intranet => endereço no portal (null = gravar: não troca) */
    private function limparFilhos(DOMNode $no, ?array $imagens): void
    {
        foreach (iterator_to_array($no->childNodes) as $filho) {
            if ($filho->nodeType === XML_COMMENT_NODE || $filho->nodeType === XML_PI_NODE) {
                $no->removeChild($filho);

                continue;
            }
            if (! $filho instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($filho->nodeName);
            if (in_array($tag, self::REMOVER, true)) {
                $no->removeChild($filho);

                continue;
            }
            if (isset(self::TROCAS[$tag])) {
                $filho = $this->renomear($filho, self::TROCAS[$tag]);
                $tag = self::TROCAS[$tag];
            }
            if (! array_key_exists($tag, self::TAGS)) {
                // Tag não permitida (font, center…): fica só o conteúdo.
                $this->limparFilhos($filho, $imagens);
                while ($filho->firstChild) {
                    $no->insertBefore($filho->firstChild, $filho);
                }
                $no->removeChild($filho);

                continue;
            }
            foreach (iterator_to_array($filho->attributes) as $atributo) {
                if (! in_array(strtolower($atributo->nodeName), self::TAGS[$tag], true)) {
                    $filho->removeAttribute($atributo->nodeName);
                }
            }
            if ($tag === 'a' && ! $this->ajustarLink($filho)) {
                // Link recusado (javascript:, link para a imagem da Intranet…): fica só o conteúdo, sem o <a> vazio
                // (a imagem que estava dentro fica sem link).
                $this->limparFilhos($filho, $imagens);
                while ($filho->firstChild) {
                    $no->insertBefore($filho->firstChild, $filho);
                }
                $no->removeChild($filho);

                continue;
            }
            if ($tag === 'img' && ! $this->ajustarImagem($filho, $imagens)) {
                $no->removeChild($filho);

                continue;
            }
            $this->limparFilhos($filho, $imagens);
        }
    }

    private function ajustarLink(DOMElement $a): bool
    {
        $href = trim($a->getAttribute('href'));
        if ($href === '') {
            return false;
        }
        if (self::nomeImagemIntranet($href) !== null) {
            return false; // link para a imagem da Intranet (o Summernote envolvia cada imagem num link): a imagem basta
        }
        if (preg_match('~^(https?:|mailto:)~i', $href)) {
            $a->setAttribute('target', '_blank');
            $a->setAttribute('rel', 'noopener noreferrer');

            return true;
        }

        // Endereço relativo (sem esquema): fica; qualquer outro esquema (javascript:, data:, vbscript:…) sai.
        return ! preg_match('~^[a-z][a-z0-9+.\-]*:~i', $href) && ! str_starts_with($href, '//');
    }

    /** @param  array<string, string>|null  $imagens */
    private function ajustarImagem(DOMElement $img, ?array $imagens): bool
    {
        $src = trim($img->getAttribute('src'));
        if ($nome = self::nomeImagemIntranet($src)) {
            // Gravando ($imagens null): a imagem da Intranet fica com o endereço antigo (a exibição troca pela copiada).
            if ($imagens !== null) {
                if (! isset($imagens[$nome])) {
                    return false; // imagem da Intranet que não foi copiada: o endereço antigo exige o login da Intranet
                }
                $img->setAttribute('src', $imagens[$nome]);
            }
        } elseif (! preg_match('~^(https?://|data:image/(png|jpe?g|gif|webp);base64,)~i', $src) && ! str_starts_with($src, url('/oee'))) {
            return false;
        }
        foreach (['width', 'height'] as $medida) {
            if ($img->hasAttribute($medida) && ! ctype_digit($img->getAttribute($medida))) {
                $img->removeAttribute($medida);
            }
        }
        $img->setAttribute('loading', 'lazy');
        if (! $img->hasAttribute('alt')) {
            $img->setAttribute('alt', '');
        }

        return true;
    }

    /** @return array<string, string> nome do arquivo da Intranet => endereço da imagem no portal */
    private function imagensCopiadas(DOMElement $raiz): array
    {
        $nomes = [];
        foreach ($raiz->getElementsByTagName('img') as $img) {
            if ($nome = self::nomeImagemIntranet($img->getAttribute('src'))) {
                $nomes[$nome] = true;
            }
        }
        if ($nomes === []) {
            return [];
        }

        return ImagemIntegra::query()->where('origem', 'intranet')->whereIn('nome_original', array_keys($nomes))
            ->get(['id', 'nome_original'])
            ->mapWithKeys(fn ($i) => [$i->nome_original => route('integra.imagem', (int) $i->id)])->all();
    }

    private function renomear(DOMElement $el, string $tag): DOMElement
    {
        $novo = $el->ownerDocument->createElement($tag);
        while ($el->firstChild) {
            $novo->appendChild($el->firstChild);
        }
        $el->parentNode->replaceChild($novo, $el);

        return $novo;
    }
}
