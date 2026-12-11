<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Site público (sem login, sem sessão, sem cookies): recusa com 410 os endereços de spam de apostas que o Google
 * guardou (regra do web.config do site original) e põe os cabeçalhos do site (CSP própria, câmera bloqueada, cache
 * curto). Não vale para o portal (/oee), que tem os dele.
 */
class SitePublico
{
    public function handle(Request $request, Closure $next): Response
    {
        $portal = $request->is(RaizDaSubpasta::PREFIXO) || $request->is(RaizDaSubpasta::PREFIXO.'/*');
        if (! $portal && self::ehSpam($request)) {
            return response('Este endereço não existe.', 410, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        $resposta = $next($request);
        if ($portal) {
            return $resposta;
        }

        $h = $resposta->headers;
        $h->set('Content-Security-Policy', (string) config('site.csp'));
        $h->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        if (! config('site.indexavel')) {
            $h->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $resposta;
    }

    /** Endereços de spam (apostas, jogos) apontados para o domínio: respondem 410 para o Google esquecê-los. */
    public static function ehSpam(Request $request): bool
    {
        $consulta = rawurldecode((string) $request->server('QUERY_STRING', ''));

        return (bool) preg_match('~(^|[?&/=])www\.alumbra\.com\.br~i', $consulta)
            || (bool) preg_match('~(android|ios|game|play)\?(edu|gov|play)=~i', $consulta)
            || (bool) preg_match('~(^|[-=&/_])(bet|bets|casino|cassino|slot|slots|jackpot|aposta|apostas)([-=&/_]|$)~i', $consulta)
            || (bool) preg_match('~^/(android|ios|game)(/|$)~i', $request->getPathInfo());
    }
}
