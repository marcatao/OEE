<?php

namespace App\Http\Middleware;

use App\Services\Aplicativo\HorarioAcessoApp;
use App\Services\Aplicativo\LoginAplicativo;
use App\Services\Seguranca\LogoffAutomatico;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * API do aplicativo Android: o token vem no cabeçalho Authorization (Bearer) ou em X-Token-App (caso o IIS não
 * repasse o Authorization). O usuário do token vira o usuário da requisição, então os escopos de unidade e as
 * permissões são os mesmos das telas do portal.
 */
class AutenticaAplicativo
{
    public function __construct(private LoginAplicativo $login, private HorarioAcessoApp $horario) {}

    public function handle(Request $request, Closure $next): Response
    {
        $registro = $this->login->validar($request->bearerToken() ?: $request->header('X-Token-App'));
        if (! $registro) {
            return response()->json(['erro' => 'sessao_expirada', 'mensagem' => 'Entre de novo no aplicativo.'], 401);
        }
        // "Permite mobile" desmarcado ou horário de acesso (12/12/2026): operador ou mantenedor fora do turno (com a
        // tolerância) tem a sessão encerrada.
        $horario = $this->horario->avaliar($registro->usuario);
        if (! $horario['permitido']) {
            $registro->forceFill(['revogado_em' => now()])->save();

            return response()->json(['erro' => $horario['erro'] ?? 'fora_do_horario', 'mensagem' => $horario['mensagem'],
                'libera_em' => $horario['libera_em']?->toIso8601String()], 401);
        }
        // Logoff automático (21/12/2026, LogoffAutomatico): token criado antes do horário que já passou = revogado; o app
        // volta para o login e a pessoa pode entrar de novo.
        if (LogoffAutomatico::venceu($registro->usuario, $registro->criado_em)) {
            $registro->forceFill(['revogado_em' => now()])->save();
            LogoffAutomatico::registrar($registro->usuario, 'aplicativo', $request);

            return response()->json(['erro' => 'logoff_automatico', 'mensagem' => 'Sessão encerrada pelo logoff automático ('
                .$registro->usuario->logoff_automatico.'). Entre de novo.'], 401);
        }
        Auth::setUser($registro->usuario);
        $request->attributes->set('token_aplicativo', $registro);

        return $next($request);
    }
}
