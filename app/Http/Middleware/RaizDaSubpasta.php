<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * O portal fica em www.alumbra.com.br/oee (a raiz é o site público). O IIS aceita "/OEE", "/Oee"..., mas as rotas e o
 * cookie de sessão (caminho "/oee") diferenciam maiúsculas: qualquer outra grafia é levada para "/oee/..." (301), senão
 * a página não é achada ou o login entra em ciclo.
 */
class RaizDaSubpasta
{
    public const PREFIXO = 'oee';

    public function handle(Request $request, Closure $next): Response
    {
        $caminho = $request->getPathInfo();
        $tamanho = strlen(self::PREFIXO) + 1;
        if (strncasecmp($caminho, '/'.self::PREFIXO, $tamanho) === 0
            && strncmp($caminho, '/'.self::PREFIXO, $tamanho) !== 0
            && in_array(substr($caminho, $tamanho, 1), ['', '/'], true)) {
            $consulta = $request->getQueryString();

            return redirect()->to(url('/'.self::PREFIXO.substr($caminho, $tamanho)).($consulta ? '?'.$consulta : ''), 301);
        }

        return $next($request);
    }
}
