<?php

namespace App\Http\Middleware;

use App\Services\Seguranca\LogoffAutomatico;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * O usuário é relido do banco a cada requisição: desativá-lo no portal derruba a sessão na hora.
 */
class UsuarioAtivo
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && ! $request->user()->ativo) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('inicio')->with('erro', 'Seu acesso ao portal está desativado.');
        }
        // Logoff automático (21/12/2026, LogoffAutomatico): sessão aberta antes do horário que já passou = sai e volta
        // para a entrada (pode entrar de novo). Sessão sem a marca de início (aberta antes desta regra) começa agora.
        if ($u = $request->user()) {
            $sessao = $request->session();
            if (! $sessao->has(LogoffAutomatico::SESSAO_DESDE)) {
                $sessao->put(LogoffAutomatico::SESSAO_DESDE, now()->getTimestamp());
            } elseif (LogoffAutomatico::venceu($u, Carbon::createFromTimestamp((int) $sessao->get(LogoffAutomatico::SESSAO_DESDE)))) {
                LogoffAutomatico::registrar($u, 'portal', $request);
                Auth::logout();
                $sessao->invalidate();
                $sessao->regenerateToken();
                if ($request->expectsJson()) {
                    return response()->json(['erro' => 'logoff_automatico', 'mensagem' => 'Sessão encerrada pelo logoff automático. Entre de novo.'], 401);
                }

                return redirect()->route('inicio')->with('ok', 'Sua sessão foi encerrada pelo logoff automático. Entre de novo quando quiser.');
            }
        }

        return $next($request);
    }
}
