<?php

namespace App\Services\Site;

use Illuminate\Http\Request;

/**
 * Proteção dos formulários do site público (sem sessão e sem cookie, então sem CSRF): o navegador pede um token
 * assinado com a APP_KEY (hora em que a pessoa começou a preencher) e o devolve no envio. Robô que posta direto não tem
 * token; envio em menos de MIN_SEGUNDOS = robô (o JS do site espera e reenvia); token com mais de MAX_SEGUNDOS = página
 * aberta há muito tempo (o JS pede outro). O campo escondido "website" (armadilha) preenchido também é robô. Limite por
 * IP fica nas rotas.
 */
class ProtecaoFormulario
{
    public const MIN_SEGUNDOS = 3;

    public const MAX_SEGUNDOS = 12 * 3600;

    public function token(?int $agora = null): string
    {
        $t = (string) ($agora ?? time());

        return $t.'.'.$this->assinatura($t);
    }

    public function ehRobo(Request $request): bool
    {
        return trim((string) $request->input('website', '')) !== '';
    }

    /**
     * null = token válido; senão o motivo (invalido | rapido | velho) e a mensagem para a pessoa.
     *
     * @return array{motivo: string, mensagem: string}|null
     */
    public function conferirToken(?string $token, ?int $agora = null): ?array
    {
        $agora ??= time();
        $partes = explode('.', (string) $token, 2);
        if (count($partes) !== 2 || ! ctype_digit($partes[0]) || ! hash_equals($this->assinatura($partes[0]), $partes[1])) {
            return ['motivo' => 'invalido', 'mensagem' => 'Não foi possível conferir o envio. Atualize a página e tente de novo.'];
        }
        $idade = $agora - (int) $partes[0];
        if ($idade < self::MIN_SEGUNDOS) {
            return ['motivo' => 'rapido', 'mensagem' => 'Envio rápido demais. Confira os dados e envie de novo.'];
        }
        if ($idade > self::MAX_SEGUNDOS) {
            return ['motivo' => 'velho', 'mensagem' => 'A página ficou aberta por muito tempo. Atualize a página e envie de novo.'];
        }

        return null;
    }

    private function assinatura(string $t): string
    {
        return hash_hmac('sha256', 'site-formulario|'.$t, (string) config('app.key'));
    }
}
