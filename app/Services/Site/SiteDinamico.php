<?php

namespace App\Services\Site;

use App\Models\Site\Oportunidade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * O que o portal (Webmaster) muda no site público na hora de servir a página (SiteController::html). As páginas do site
 * continuam iguais às do repositório Site-Novo (a cópia pelo copiar-site-novo.ps1 não apaga nada daqui):
 * - assuntos do contato (JSON lido pelo public/js/portal-formularios.js, que troca a lista do campo "objetivo" e envia o
 *   formulário para o portal);
 * - página Trabalhe conosco: oportunidades no ar + formulário de currículo (resources/views/site/trabalhe-conosco);
 * - chamada "Trabalhe conosco" no rodapé;
 * - css/js do portal no site.
 * Pedaços em cache por CACHE_SEGUNDOS (apagado a cada mudança no Webmaster). Erro (ex.: banco fora) = página original.
 */
class SiteDinamico
{
    public const CHAVE = 'site.dinamico.v1';

    public const CACHE_SEGUNDOS = 300;

    public function __construct(private readonly ContatosSite $contatos, private readonly TrabalheConosco $trabalhe) {}

    public static function esquecer(): void
    {
        Cache::forget(self::CHAVE);
    }

    public function aplicar(string $html): string
    {
        try {
            $p = Cache::remember(self::CHAVE, self::CACHE_SEGUNDOS, fn () => $this->pedacos());
        } catch (Throwable $e) {
            Log::warning('Site: conteúdo do portal fora do ar ('.$e->getMessage().')');

            return $html;
        }

        $versaoJs = self::versao('js/portal-formularios.js');
        $versaoCss = self::versao('css/portal-site.css');

        // css do portal antes do fim do <head>
        $html = self::trocarUmaVez('~</head>~i', '<link rel="stylesheet" href="/css/portal-site.css?v='.$versaoCss.'">'."\n</head>", $html);

        // Lista do campo "objetivo" já com os assuntos do portal (o JS do site refaz a lista ao abrir; o nosso, depois dele).
        $html = preg_replace_callback('~(<select name="objetivo" id="objetivo"[^>]*>)(.*?)(</select>)~s',
            fn ($m) => $m[1].$p['opcoes'].$m[3], $html, 1) ?? $html;

        // Página Trabalhe conosco: o miolo do bloco vira o do portal (até o comentário do bloco seguinte).
        $html = preg_replace_callback('~(<div data-page="trabalhe"(?: hidden)?>)(.*?)(\n<!-- ========== CONTATO)~s',
            fn ($m) => $m[1]."\n".$p['trabalhe']."\n</div>\n".$m[3], $html, 1) ?? $html;

        // Rodapé: chamada para o Trabalhe conosco antes da linha legal.
        $html = self::trocarUmaVez('~(<div class="legal">)~', $p['rodape']."\n    $1", $html);

        // Dados + script do portal logo depois do último script do site (roda depois dele).
        $scripts = '<script type="application/json" id="portal-site-dados">'.$p['dados'].'</script>'."\n"
            .'<script src="/js/portal-formularios.js?v='.$versaoJs.'"></script>';
        if (str_contains($html, '<script src="/js/04-extras.js"></script>')) {
            $html = str_replace('<script src="/js/04-extras.js"></script>', '<script src="/js/04-extras.js"></script>'."\n".$scripts, $html);
        } else {
            $html = self::trocarUmaVez('~</body>~i', $scripts."\n</body>", $html);
        }

        return $html;
    }

    /** @return array{dados: string, opcoes: string, trabalhe: string, rodape: string} */
    private function pedacos(): array
    {
        $assuntos = $this->contatos->assuntosDoSite();
        $vagas = $this->trabalhe->oportunidadesDoSite();
        $dados = [
            'assuntos' => $assuntos,
            'enderecos' => ['token' => '/site-api/formulario', 'contato' => '/contato/enviar', 'curriculo' => '/site-api/curriculo'],
            'arquivo_max_mb' => (int) (TrabalheConosco::ARQUIVO_MAX_KB / 1024),
            'vagas' => $vagas->count(),
        ];
        $opcoes = '<option value="">Selecione</option>'.collect($assuntos)
            ->map(fn ($a) => '<option data-id="'.$a['id'].'">'.e($a['label']).'</option>')->join('');

        return [
            // JSON dentro de <script>: sem "</" que feche a tag.
            'dados' => json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
            'opcoes' => $opcoes,
            'trabalhe' => view('site.trabalhe-conosco', ['vagas' => $vagas, 'areas' => TrabalheConosco::AREAS,
                'maxMb' => $dados['arquivo_max_mb']])->render(),
            'rodape' => view('site.rodape-trabalhe', ['vagas' => $vagas->count()])->render(),
        ];
    }

    /** Troca a 1ª ocorrência por um texto LITERAL ("$1" no texto = o que o padrão achou). */
    private static function trocarUmaVez(string $padrao, string $troca, string $html): string
    {
        return preg_replace_callback($padrao, fn ($m) => str_replace('$1', $m[1] ?? '', $troca), $html, 1) ?? $html;
    }

    private static function versao(string $arquivo): string
    {
        $caminho = public_path($arquivo);

        return is_file($caminho) ? (string) filemtime($caminho) : '1';
    }

    /** Para os testes e a tela: as vagas que o site mostra agora. */
    public static function vagasNoSite(): int
    {
        return Oportunidade::query()->noSite()->count();
    }
}
