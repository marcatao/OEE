<?php

namespace App\Services\Seguranca;

use App\Models\RegistroLogin;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Logoff automático — regra ÚNICA (pedido do usuário em 21/12/2026). Com `usuarios.logoff_automatico` ("HH:MM", hora
 * LOCAL) preenchido, toda sessão do portal e todo token do aplicativo abertos ANTES do horário mais recente que já passou
 * (hoje, ou ontem se ainda não chegou hoje) são encerrados na próxima requisição: o portal volta para a entrada e o app
 * para o login. A pessoa pode entrar de novo (a sessão nova vale até o mesmo horário do dia seguinte). Cada logoff vira
 * uma linha em `registros_login` com `evento` = "logoff_automatico" (não conta como entrada nem como recusa).
 * Portal: middleware UsuarioAtivo (+ o layout recarrega a página no horário); app: middleware AutenticaAplicativo.
 */
final class LogoffAutomatico
{
    public const EVENTO = 'logoff_automatico';

    /** Chave da sessão com o instante (timestamp) em que ela começou. */
    public const SESSAO_DESDE = 'sessao_desde';

    /** "HH:MM" válido ou null. */
    public static function normalizar(?string $hora): ?string
    {
        $hora = trim((string) $hora);

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora) ? $hora : null;
    }

    /** O horário de logoff mais recente que já passou (UTC), ou null sem logoff automático. */
    public static function ultimoHorario(Usuario $u, ?CarbonInterface $agora = null): ?CarbonImmutable
    {
        $hora = self::normalizar($u->logoff_automatico);
        if ($hora === null) {
            return null;
        }
        $fuso = config('oee.fuso_exibicao');
        $agora = CarbonImmutable::instance($agora ?? now())->setTimezone($fuso);
        $hoje = $agora->setTimeFromTimeString($hora.':00');

        return ($hoje->greaterThan($agora) ? $hoje->subDay() : $hoje)->utc();
    }

    /** Próximo horário de logoff (UTC), para a página recarregar sozinha. */
    public static function proximoHorario(Usuario $u, ?CarbonInterface $agora = null): ?CarbonImmutable
    {
        $ultimo = self::ultimoHorario($u, $agora);

        return $ultimo?->setTimezone(config('oee.fuso_exibicao'))->addDay()->utc();
    }

    /** A sessão (ou token) que começou em `$desde` já devia ter saído? */
    public static function venceu(Usuario $u, ?CarbonInterface $desde, ?CarbonInterface $agora = null): bool
    {
        $limite = self::ultimoHorario($u, $agora);

        return $limite !== null && $desde !== null && $desde->getTimestamp() < $limite->getTimestamp();
    }

    public static function registrar(Usuario $u, string $onde, ?Request $request = null): void
    {
        RegistroLogin::create([
            'usuario_id' => $u->id,
            'email' => $u->email,
            'data_hora' => now(),
            'sucesso' => false,
            'evento' => self::EVENTO,
            'motivo' => 'Logoff automático ('.$onde.', horário '.self::normalizar($u->logoff_automatico).')',
            'ip' => $request?->ip(),
            'navegador' => Str::limit((string) $request?->userAgent(), 397),
        ]);
    }
}
