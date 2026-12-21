<?php

namespace App\Services\Seguranca;

use App\Models\MonitorApis\ApiMonitorada;
use App\Models\MonitorApis\ChaveApi;
use App\Models\MonitorApis\EndpointMonitorado;
use App\Models\MonitorApis\IncidenteApi;
use App\Models\MonitorApis\VerificacaoApi;
use App\Models\Usuario;
use App\Services\Email\ServidorSmtp;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Segurança › Monitoramento de APIs (regra ÚNICA; projeto "Gerenciador de APIs da Intranet" trazido para o portal em
 * 21/12/2026): verificação ativa dos endpoints das APIs EXTERNAS, incidentes (abrem depois de N falhas seguidas ou com o
 * certificado TLS vencendo e fecham sozinhos na recuperação), alertas (gatilho do Teams `api_incidente` + e-mail ao
 * responsável pelo SMTP do portal, só no comando), métricas, pontos de atenção (governança), trilha de alterações e
 * retenção. O monitor só OBSERVA: não fica no meio do tráfego das APIs.
 */
class MonitorApis
{
    /** Recusa endereços perigosos para o monitor (SSRF): só http/https, sem usuário/senha, fora dos hosts bloqueados. */
    public static function regraUrl(): Closure
    {
        return function (string $atributo, mixed $valor, Closure $falha) {
            $erro = self::problemaNaUrl((string) $valor);
            if ($erro !== null) {
                $falha($erro);
            }
        };
    }

    public static function problemaNaUrl(string $url): ?string
    {
        $p = parse_url($url);
        if (! $p || empty($p['host']) || ! in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true)) {
            return 'Informe um endereço http ou https válido.';
        }
        if (isset($p['user']) || isset($p['pass'])) {
            return 'Não coloque usuário e senha no endereço; use o campo da credencial.';
        }
        $host = strtolower(trim($p['host'], '[]'));
        if (self::hostBloqueado($host)) {
            return 'Este endereço não pode ser monitorado (metadados de nuvem ou link-local).';
        }

        return null;
    }

    private static function hostBloqueado(string $host): bool
    {
        $bloqueados = array_map(fn ($h) => strtolower(trim($h, '[]')), (array) config('apis.monitor.hosts_bloqueados', []));

        return str_starts_with($host, '169.254.') || str_starts_with($host, 'fe80:') || in_array($host, $bloqueados, true);
    }

    /** Verifica um endpoint, grava a verificação e abre/fecha o incidente. */
    public function verificar(EndpointMonitorado $e): VerificacaoApi
    {
        $e->loadMissing('api');
        $api = $e->api;
        $inicio = hrtime(true);
        $status = null;
        $erro = null;

        try {
            $this->exigirDestinoSeguro($e->urlCompleta());
            $resposta = Http::withOptions(['verify' => (bool) $api->validar_tls, 'allow_redirects' => false])
                ->withHeaders(array_merge(['User-Agent' => (string) config('apis.monitor.user_agent')], $this->cabecalhosAuth($api)))
                ->timeout(max(1, min((int) $e->timeout_s, (int) config('apis.monitor.timeout_maximo_s', 30))))
                ->send($e->metodo, $e->urlCompleta());
            $status = $resposta->status();
            if ($status !== (int) $e->status_esperado) {
                $erro = "HTTP {$status} (esperado {$e->status_esperado})";
            }
        } catch (Throwable $ex) {
            $erro = self::semSegredos($ex->getMessage());
        }

        $ms = (int) round((hrtime(true) - $inicio) / 1e6);
        $ok = $erro === null;
        if ($ok && $e->latencia_alerta_ms && $ms > (int) $e->latencia_alerta_ms) {
            $erro = "Lento: {$ms} ms (limite {$e->latencia_alerta_ms} ms)"; // conta como OK, mas fica anotado
        }

        $v = VerificacaoApi::create([
            'endpoint_id' => $e->id, 'api_id' => $api->id, 'executado_em' => now(), 'status_http' => $status,
            'latencia_ms' => $ms, 'ok' => $ok, 'erro' => $erro ? Str::limit($erro, 397) : null,
        ]);
        $this->registrarResultado($e, $v);

        return $v;
    }

    /** @return array<string, string> */
    public function cabecalhosAuth(ApiMonitorada $api): array
    {
        $v = $api->segredo();
        if (! $v) {
            return [];
        }

        return match ($api->auth_tipo) {
            'basic' => ['Authorization' => 'Basic '.base64_encode($v)],
            'bearer', 'oauth2' => ['Authorization' => 'Bearer '.$v],
            'apikey' => [($api->auth_cabecalho ?: 'X-API-Key') => $v],
            default => [],
        };
    }

    /** Lê a validade do certificado TLS (a cada 12 h, ou já) e abre/fecha o incidente de certificado. */
    public function verificarCertificado(ApiMonitorada $api, bool $forcar = false): void
    {
        $p = parse_url((string) $api->base_url);
        if (($p['scheme'] ?? '') !== 'https' || empty($p['host'])) {
            return;
        }
        if (! $forcar && $api->cert_verificado_em && $api->cert_verificado_em->gt(now()->subHours(12))) {
            return;
        }
        if (self::hostBloqueado(strtolower($p['host']))) {
            return;
        }

        $porta = $p['port'] ?? 443;
        $ctx = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => false,
            'verify_peer_name' => false, 'SNI_enabled' => true, 'peer_name' => $p['host']]]);
        $fp = @stream_socket_client("ssl://{$p['host']}:{$porta}", $en, $es, 6, STREAM_CLIENT_CONNECT, $ctx);

        $api->cert_verificado_em = now();
        if ($fp) {
            $cert = stream_context_get_params($fp)['options']['ssl']['peer_certificate'] ?? null;
            $info = $cert ? openssl_x509_parse($cert) : null;
            if ($info && isset($info['validTo_time_t'])) {
                $api->cert_expira_em = Carbon::createFromTimestamp($info['validTo_time_t']);
            }
            fclose($fp);
        }
        $api->saveQuietly();
        $this->avaliarCertificado($api);
    }

    /**
     * O que o agendador roda a cada minuto: endpoints vencidos (mais antigos primeiro) dentro do orçamento de tempo,
     * os certificados e os e-mails de alerta pendentes.
     *
     * @return array{verificados: int, falhas: int, emails: int}
     */
    public function verificarVencidos(?string $codigo = null, bool $todos = false, ?int $orcamento = null): array
    {
        $orcamento ??= (int) config('apis.monitor.orcamento_s', 50);
        $inicio = microtime(true);
        $feitos = 0;
        $falhas = 0;
        $endpoints = EndpointMonitorado::with('api')->whereNull('excluido_em')->where('monitorar', true)
            ->whereHas('api', fn ($a) => $a->whereIn('situacao', ApiMonitorada::MONITORADAS)->when($codigo, fn ($q) => $q->where('codigo', $codigo)))
            ->orderByRaw('CASE WHEN ultima_verificacao_em IS NULL THEN 0 ELSE 1 END')->orderBy('ultima_verificacao_em')->get();

        foreach ($endpoints as $e) {
            if (microtime(true) - $inicio > $orcamento) {
                break;
            }
            if (! $todos && ! $e->vencido()) {
                continue;
            }
            $feitos++;
            $falhas += $this->verificar($e)->ok ? 0 : 1;
        }

        ApiMonitorada::whereIn('situacao', ApiMonitorada::MONITORADAS)->where('base_url', 'like', 'https://%')
            ->when($codigo, fn ($q) => $q->where('codigo', $codigo))->get()
            ->each(fn (ApiMonitorada $a) => microtime(true) - $inicio > $orcamento ? null : $this->verificarCertificado($a));

        return ['verificados' => $feitos, 'falhas' => $falhas, 'emails' => $this->enviarEmailsPendentes()];
    }

    /** "Verificar agora" da tela: todos os endpoints monitorados da API e o certificado. */
    public function verificarApi(ApiMonitorada $api, Usuario $quem): array
    {
        $n = 0;
        $falhas = 0;
        foreach ($api->endpoints()->where('monitorar', true)->limit(25)->get() as $e) {
            $n++;
            $falhas += $this->verificar($e)->ok ? 0 : 1;
        }
        $this->verificarCertificado($api->refresh(), true);
        $this->evento('verificar', 'api', $api->id, "Verificação manual de {$api->codigo}: {$n} endpoint(s), {$falhas} com falha", $quem);

        return ['verificados' => $n, 'falhas' => $falhas];
    }

    /** Atualiza o estado do endpoint e abre/fecha o incidente de disponibilidade. */
    private function registrarResultado(EndpointMonitorado $e, VerificacaoApi $v): void
    {
        $falhasAntes = (int) $e->falhas_seguidas;
        $e->forceFill([
            'ultima_verificacao_em' => $v->executado_em,
            'ultimo_ok' => $v->ok,
            'falhas_seguidas' => $v->ok ? 0 : min(65000, $falhasAntes + 1),
        ])->saveQuietly();

        if (! $v->ok && (int) $e->falhas_seguidas >= max(1, (int) $e->api->falhas_para_incidente)) {
            $this->abrir($e->api, $e, 'disponibilidade', "{$e->metodo} {$e->caminho} fora do ar: ".($v->erro ?: 'HTTP '.$v->status_http));
        }
        if ($v->ok && $falhasAntes > 0) {
            foreach (IncidenteApi::abertos()->where('endpoint_id', $e->id)->where('tipo', 'disponibilidade')->get() as $inc) {
                $inc->update(['fechado_em' => now(), 'fechamento' => 'automatico']);
                $min = (int) $inc->aberto_em->diffInMinutes(now());
                $this->alertar($inc, 'restabelecido', "API restabelecida: {$e->api->nome}", [
                    "**Endpoint:** {$e->metodo} {$e->caminho}",
                    "**Fora do ar por:** {$min} min",
                ]);
            }
        }
    }

    private function avaliarCertificado(ApiMonitorada $api): void
    {
        if (! $api->cert_expira_em) {
            return;
        }
        $limite = (int) config('apis.monitor.cert_alerta_dias', 21);
        $dias = (int) floor(now()->diffInDays($api->cert_expira_em, false));
        $aberto = IncidenteApi::abertos()->where('api_id', $api->id)->where('tipo', 'certificado')->first();

        if ($dias <= $limite && ! $aberto) {
            $this->abrir($api, null, 'certificado', $dias < 0 ? 'Certificado TLS vencido' : "Certificado TLS vence em {$dias} dia(s)", $dias < 0 ? 'alta' : null);
        } elseif ($dias > $limite && $aberto) {
            $aberto->update(['fechado_em' => now(), 'fechamento' => 'automatico']);
            $this->alertar($aberto, 'restabelecido', "Certificado renovado: {$api->nome}", ['**Vence em:** '.$this->quando($api->cert_expira_em)]);
        }
    }

    /** Abre o incidente (um aberto por API + tipo + endpoint) e gera o alerta. */
    public function abrir(ApiMonitorada $api, ?EndpointMonitorado $e, string $tipo, string $resumo, ?string $severidade = null): ?IncidenteApi
    {
        $existe = IncidenteApi::abertos()->where('api_id', $api->id)->where('tipo', $tipo)
            ->when($e, fn ($q) => $q->where('endpoint_id', $e->id), fn ($q) => $q->whereNull('endpoint_id'))->exists();
        if ($existe) {
            return null;
        }
        $inc = IncidenteApi::create([
            'api_id' => $api->id, 'endpoint_id' => $e?->id, 'tipo' => $tipo, 'severidade' => $severidade ?? $api->criticidade,
            'resumo' => Str::limit($resumo, 297), 'aberto_em' => now(),
        ]);
        $this->alertar($inc, 'aberto', "Incidente na API {$api->nome}", ['**Problema:** '.$resumo]);

        return $inc;
    }

    public function reconhecer(IncidenteApi $inc, Usuario $quem): void
    {
        if (! $inc->reconhecido_em && $inc->aberto()) {
            $inc->update(['reconhecido_em' => now(), 'reconhecido_por_id' => $quem->id]);
            $this->evento('reconhecer', 'incidente', $inc->id, $inc->resumo, $quem);
        }
    }

    public function resolver(IncidenteApi $inc, ?string $nota, Usuario $quem): void
    {
        if ($inc->aberto()) {
            $inc->update(['fechado_em' => now(), 'fechamento' => 'manual', 'fechado_por_id' => $quem->id, 'nota' => $nota]);
            $this->evento('encerrar', 'incidente', $inc->id, $inc->resumo.($nota ? " — {$nota}" : ''), $quem);
        }
    }

    /** Linha em monitor_apis_alertas: vira aviso do gatilho do Teams `api_incidente` e e-mail no comando. */
    private function alertar(IncidenteApi $inc, string $tipo, string $titulo, array $linhas): void
    {
        $api = $inc->api ?? ApiMonitorada::find($inc->api_id);
        $linhas = array_merge($linhas, [
            "**API:** {$api->nome} ({$api->codigo})",
            '**Ambiente:** '.(ApiMonitorada::AMBIENTES[$api->ambiente] ?? $api->ambiente).' · **Criticidade:** '.(ApiMonitorada::CRITICIDADES[$api->criticidade] ?? $api->criticidade),
            '**Quando:** '.$this->quando(now()),
        ]);
        DB::table('monitor_apis_alertas')->insert([
            'incidente_id' => $inc->id, 'api_id' => $api->id, 'tipo' => $tipo, 'titulo' => Str::limit($titulo, 197),
            'texto' => implode("\n", $linhas), 'criado_em' => now(),
        ]);
    }

    /** E-mail dos alertas ainda não enviados (responsável da API + `apis.monitor.alerta_emails`), pelo SMTP do portal. */
    public function enviarEmailsPendentes(): int
    {
        $smtp = app(ServidorSmtp::class);
        if (! $smtp->pronto()) {
            return 0; // sem SMTP o alerta fica só no Teams; não gasta tentativa
        }
        $enviados = 0;
        $pendentes = DB::table('monitor_apis_alertas')->whereNull('email_enviado_em')->where('email_tentativas', '<', 3)
            ->orderBy('id')->limit(50)->get();
        $apis = ApiMonitorada::with('responsavel')->whereIntegerInRaw('id', $pendentes->pluck('api_id')->map(fn ($id) => (int) $id)->unique()->all())
            ->get()->keyBy(fn ($a) => (int) $a->id);
        foreach ($pendentes as $a) {
            $api = $apis[(int) $a->api_id] ?? null;
            $para = array_values(array_unique(array_filter(array_merge([$api?->emailResponsavel()], (array) config('apis.monitor.alerta_emails', [])))));
            if ($para === []) {
                DB::table('monitor_apis_alertas')->where('id', $a->id)->update(['email_enviado_em' => now(), 'email_erro' => 'Sem destinatário de e-mail']);

                continue;
            }
            try {
                $smtp->enviar($para, '[APIs] '.$a->titulo, 'emails.monitor-api', [
                    'titulo' => $a->titulo, 'linhas' => explode("\n", (string) $a->texto),
                    'link' => $api ? rescue(fn () => route('admin.monitor-apis.ver', $api), null, false) : null,
                ]);
                DB::table('monitor_apis_alertas')->where('id', $a->id)->update(['email_enviado_em' => now(), 'email_erro' => null]);
                $enviados++;
            } catch (Throwable $e) {
                DB::table('monitor_apis_alertas')->where('id', $a->id)->update([
                    'email_tentativas' => (int) $a->email_tentativas + 1, 'email_erro' => Str::limit($e->getMessage(), 297)]);
                Log::warning('Monitoramento de APIs: e-mail de alerta não enviado', ['erro' => $e->getMessage()]);
            }
        }

        return $enviados;
    }

    /** @return array{total: int, ok: int, disponibilidade: ?float, p95: ?int, media: ?int} */
    public function resumo(?int $apiId, int $horas = 24): array
    {
        $linhas = VerificacaoApi::where('executado_em', '>=', now()->subHours($horas))
            ->when($apiId, fn ($q) => $q->where('api_id', $apiId))->get(['ok', 'latencia_ms']);
        $total = $linhas->count();
        $ok = $linhas->where('ok', true)->count();
        $lat = $linhas->where('ok', true)->pluck('latencia_ms')->filter(fn ($v) => $v !== null)->map(fn ($v) => (int) $v)->sort()->values();

        return [
            'total' => $total,
            'ok' => $ok,
            'disponibilidade' => $total ? round($ok * 100 / $total, 2) : null,
            'p95' => self::p95($lat),
            'media' => $lat->isEmpty() ? null : (int) round($lat->avg()),
        ];
    }

    /** @return array<int, array{total: int, ok: int, disponibilidade: ?float, p95: ?int, media: ?int}> por API (lista) */
    public function resumoPorApi(int $horas = 24): array
    {
        return VerificacaoApi::where('executado_em', '>=', now()->subHours($horas))->get(['api_id', 'ok', 'latencia_ms'])
            ->groupBy(fn ($v) => (int) $v->api_id)->map(function (Collection $ls) {
                $ok = $ls->where('ok', true);
                $lat = $ok->pluck('latencia_ms')->filter(fn ($v) => $v !== null)->map(fn ($v) => (int) $v)->sort()->values();

                return ['total' => $ls->count(), 'ok' => $ok->count(), 'disponibilidade' => round($ok->count() * 100 / $ls->count(), 2),
                    'p95' => self::p95($lat), 'media' => $lat->isEmpty() ? null : (int) round($lat->avg())];
            })->all();
    }

    /** Últimas N verificações da API (mais antigas primeiro), para o gráfico. */
    public function serie(int $apiId, int $n = 60): Collection
    {
        return VerificacaoApi::where('api_id', $apiId)->orderByDesc('executado_em')->orderByDesc('id')->limit($n)
            ->get(['ok', 'latencia_ms', 'executado_em', 'erro'])->reverse()->values();
    }

    /** Tráfego enviado pela própria API (telemetria) nas últimas horas. */
    public function trafego(int $apiId, int $horas = 24): array
    {
        $r = DB::table('monitor_apis_requisicoes')->where('api_id', $apiId)->where('ocorrido_em', '>=', now()->subHours($horas))
            ->get(['status', 'latencia_ms', 'consumidor', 'caminho']);
        $lat = $r->pluck('latencia_ms')->filter(fn ($v) => $v !== null)->map(fn ($v) => (int) $v)->sort()->values();

        return [
            'total' => $r->count(),
            'erros_5xx' => $r->filter(fn ($x) => (int) $x->status >= 500)->count(),
            'erros_4xx' => $r->filter(fn ($x) => (int) $x->status >= 400 && (int) $x->status < 500)->count(),
            'p95' => self::p95($lat),
            'por_consumidor' => $r->groupBy(fn ($x) => $x->consumidor ?: '(não informado)')->map->count()->sortDesc()->take(8)->all(),
            'por_caminho' => $r->groupBy('caminho')->map->count()->sortDesc()->take(8)->all(),
        ];
    }

    private static function p95(Collection $ordenada): ?int
    {
        return $ordenada->isEmpty() ? null : (int) $ordenada[(int) max(0, ceil(0.95 * $ordenada->count()) - 1)];
    }

    /**
     * Pontos de atenção (boas práticas) do catálogo, do mais grave ao mais leve.
     *
     * @return list<array{api: string, codigo: string, id: int, nivel: string, texto: string}>
     */
    public function pontosDeAtencao(): array
    {
        $out = [];
        $add = function (ApiMonitorada $a, string $nivel, string $texto) use (&$out) {
            $out[] = ['api' => $a->nome, 'codigo' => $a->codigo, 'id' => (int) $a->id, 'nivel' => $nivel, 'texto' => $texto];
        };
        foreach (ApiMonitorada::with(['endpoints', 'chaves', 'responsavel'])->whereIn('situacao', ApiMonitorada::MONITORADAS)->get() as $a) {
            $chavesConsumo = $a->chaves->filter(fn (ChaveApi $c) => $c->ativa() && $c->tipo === 'consumo');
            if (! $a->emailResponsavel()) {
                $add($a, 'media', 'Sem responsável cadastrado (ninguém recebe os alertas por e-mail).');
            }
            if ($a->situacao === 'ativa' && $a->endpoints->where('monitorar', true)->isEmpty()) {
                $add($a, $a->criticidade === 'alta' ? 'alta' : 'media', 'Nenhum endpoint monitorado.');
            }
            if ($a->auth_tipo === 'nenhuma' && $a->ambiente === 'producao') {
                $add($a, 'alta', 'Produção sem autenticação.');
            }
            if (str_starts_with((string) $a->base_url, 'http://') && $a->ambiente === 'producao') {
                $add($a, 'media', 'Produção sem HTTPS.');
            }
            if ($a->dados_pessoais && ! $a->documentacao_url && ! $a->openapi_url) {
                $add($a, 'media', 'Trata dados pessoais (LGPD) e não tem documentação.');
            }
            if ($a->temSegredo() && $a->segredo() === null) {
                $add($a, 'alta', 'A credencial do monitor não abre (a APP_KEY mudou): informe a credencial de novo.');
            }
            if ($a->situacao === 'depreciada' && $chavesConsumo->isNotEmpty()) {
                $add($a, 'media', 'Depreciada com chaves de consumo ainda ativas.');
            }
            if ($n = $chavesConsumo->whereNull('expira_em')->count()) {
                $add($a, 'baixa', "{$n} chave(s) de consumo sem data de validade.");
            }
            if ($n = $chavesConsumo->filter(fn (ChaveApi $c) => $c->ultimo_uso_em && $c->ultimo_uso_em->lt(now()->subDays(90)))->count()) {
                $add($a, 'baixa', "{$n} chave(s) sem uso há mais de 90 dias (candidatas à revogação).");
            }
            if ($n = $chavesConsumo->filter(fn (ChaveApi $c) => $c->expira_em && $c->expira_em->lt(now()->addDays(30)))->count()) {
                $add($a, 'media', "{$n} chave(s) vencem nos próximos 30 dias.");
            }
        }
        $ordem = ['alta' => 0, 'media' => 1, 'baixa' => 2];
        usort($out, fn ($x, $y) => $ordem[$x['nivel']] <=> $ordem[$y['nivel']]);

        return $out;
    }

    /** Trilha de alterações (nunca apagada); `antes`/`depois` sem segredos. */
    public function evento(string $acao, string $entidade, ?int $id, ?string $resumo, ?Usuario $quem, ?array $antes = null, ?array $depois = null): void
    {
        $limpar = fn (?array $d) => $d ? json_encode(array_diff_key($d, array_flip(['auth_valor_cifrado', 'auth_valor', 'hash'])), JSON_UNESCAPED_UNICODE) : null;
        DB::table('monitor_apis_eventos')->insert([
            'usuario_id' => $quem?->id, 'acao' => $acao, 'entidade' => $entidade, 'entidade_id' => $id,
            'resumo' => $resumo ? Str::limit($resumo, 297) : null, 'antes' => $limpar($antes), 'depois' => $limpar($depois),
            'ip' => request()?->ip(), 'data_hora' => now(),
        ]);
    }

    /**
     * Retenção: apaga em lotes SÓ as verificações e os acessos recebidos antigos (a trilha e os incidentes ficam).
     *
     * @return array{verificacoes: ?int, requisicoes: ?int}
     */
    public function limpar(int $lote = 2000): array
    {
        $apagar = function (string $tabela, string $coluna, int $dias) use ($lote): ?int {
            if ($dias <= 0) {
                return null;
            }
            $limite = now()->subDays($dias);
            $total = 0;
            do {
                $ids = DB::table($tabela)->where($coluna, '<', $limite)->orderBy('id')->limit($lote)->pluck('id')->map(fn ($id) => (int) $id)->all();
                if ($ids !== []) {
                    $total += DB::table($tabela)->whereIntegerInRaw('id', $ids)->delete();
                }
            } while (count($ids) === $lote);

            return $total;
        };

        return [
            'verificacoes' => $apagar('monitor_apis_verificacoes', 'executado_em', (int) config('apis.monitor.dias_verificacoes', 90)),
            'requisicoes' => $apagar('monitor_apis_requisicoes', 'ocorrido_em', (int) config('apis.monitor.dias_requisicoes', 30)),
        ];
    }

    /** Barra nomes que resolvem para metadados de nuvem/link-local (DNS apontado para 169.254.x.x). */
    private function exigirDestinoSeguro(string $url): void
    {
        $host = strtolower(trim((string) parse_url($url, PHP_URL_HOST), '[]'));
        $ips = $host === '' ? [] : (filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []));
        foreach (array_merge([$host], $ips) as $ip) {
            if (self::hostBloqueado($ip)) {
                throw new RuntimeException('Destino bloqueado pela política de segurança do monitor.');
            }
        }
    }

    /** Tira da mensagem de erro qualquer token que o cliente HTTP tenha ecoado. */
    private static function semSegredos(string $msg): string
    {
        return trim((string) preg_replace('/(Bearer|Basic)\s+[A-Za-z0-9._~+\/=-]+/i', '$1 ***', $msg));
    }

    private function quando($em): string
    {
        return Carbon::parse($em)->setTimezone((string) config('oee.fuso_exibicao'))->format('d/m/Y \à\s H:i');
    }
}
