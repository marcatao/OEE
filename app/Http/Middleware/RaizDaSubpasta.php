<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * O portal fica em www.alumbra.com.br/oee (a raiz é o site público). O IIS aceita "/OEE", "/Oee"..., mas as rotas e o
 * cookie de sessão (caminho "/oee") diferenciam maiúsculas: qualquer outra grafia é levada para "/oee/..." (301), senão
 * a página não é achada ou o login entra em ciclo.
 *
 * "/intranet" (qualquer grafia; pedido do usuário em 14/12/2026: era o endereço que todos usavam antes) leva ao portal:
 * "/intranet/x" vai para "/oee/x" quando essa página existe no portal; senão, para "/oee" (os endereços da Intranet
 * antiga não existem aqui). Redirecionamento temporário (302), para o navegador não guardar para sempre.
 */
class RaizDaSubpasta
{
    public const PREFIXO = 'oee';

    /** Endereços antigos que abrem o portal. */
    public const APELIDOS = ['intranet'];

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

        foreach (self::APELIDOS as $apelido) {
            $tamanho = strlen($apelido) + 1;
            if (strncasecmp($caminho, '/'.$apelido, $tamanho) === 0 && in_array(substr($caminho, $tamanho, 1), ['', '/'], true)) {
                return redirect()->to(url($this->destinoDoApelido(rtrim(substr($caminho, $tamanho), '/'), $request)), 302);
            }
        }

        return $next($request);
    }

    /** "/oee" + o resto do caminho (com a consulta) se for uma página do portal; senão a página inicial do portal. */
    private function destinoDoApelido(string $resto, Request $request): string
    {
        $inicio = '/'.self::PREFIXO;
        if ($resto === '') {
            return $inicio;
        }
        try {
            app('router')->getRoutes()->match(Request::create($inicio.$resto, 'GET'));
        } catch (HttpExceptionInterface) {
            return $inicio;
        }
        $consulta = $request->getQueryString();

        return $inicio.$resto.($consulta ? '?'.$consulta : '');
    }
}
