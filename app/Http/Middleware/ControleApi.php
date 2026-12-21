<?php

namespace App\Http\Middleware;

use App\Services\Seguranca\ControleApis;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Controle de APIs (Segurança): nas rotas das APIs do catálogo (config/apis.php) recusa com 503 a API ou o endpoint
 * suspenso pelo administrador (antes do token e dos limites) e conta cada chamada (uso por hora; erros 4xx/5xx com
 * detalhe). Fica no grupo `api` e, nas rotas de API fora dele (site), como `controle-api`. Uma falha ao contar nunca
 * derruba a chamada (só vai para o log).
 */
class ControleApi
{
    public function __construct(private ControleApis $controle) {}

    public function handle(Request $request, Closure $next): Response
    {
        $api = ControleApis::apiDaRota($request->route()?->getName());
        if ($api === null) {
            return $next($request);
        }

        $inicio = hrtime(true);
        $motivo = $this->controle->suspensa($api, $request->route()?->getName());
        $resposta = $motivo !== null
            ? response()->json(['erro' => 'api_suspensa', 'mensagem' => 'API suspensa no portal: '.$motivo], 503)
            : $next($request);

        try {
            $this->controle->registrar($request, $resposta, $api, (int) round((hrtime(true) - $inicio) / 1e6));
        } catch (Throwable $e) {
            Log::warning('Controle de APIs: não foi possível contar a chamada', ['erro' => $e->getMessage()]);
        }

        return $resposta;
    }
}
