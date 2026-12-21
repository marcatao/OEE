<?php

namespace App\Services\Seguranca;

use App\Models\MonitorApis\ApiMonitorada;
use App\Models\MonitorApis\ChaveApi;
use App\Models\Usuario;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Segurança › Monitoramento de APIs: chaves por consumidor (regra ÚNICA). Formato `alb_<8>_<40>`; só o SHA-256 é
 * gravado e o valor completo aparece UMA vez, na emissão. Chave de consumo nasce com validade (1 ano se não informada).
 * Também recebe a telemetria das APIs (query string sempre descartada) e confere as chaves de consumo para elas.
 */
class ChavesApis
{
    public const VALIDADE_PADRAO_DIAS = 365;

    public function __construct(private readonly MonitorApis $monitor) {}

    /** @return array{0: ChaveApi, 1: string} a chave gravada e o valor completo (mostrado uma única vez) */
    public function emitir(ApiMonitorada $api, array $dados, Usuario $quem): array
    {
        do {
            $prefixo = 'alb_'.Str::lower(Str::random(8));
        } while (ChaveApi::where('prefixo', $prefixo)->exists());
        $completa = $prefixo.'_'.Str::random(40);

        $tipo = $dados['tipo'] ?? 'consumo';
        $expira = ! empty($dados['expira_em'])
            ? Carbon::parse($dados['expira_em'], (string) config('oee.fuso_exibicao'))->endOfDay()->utc()
            : ($tipo === 'consumo' ? now()->addDays(self::VALIDADE_PADRAO_DIAS) : null);

        $chave = ChaveApi::create([
            'api_id' => $api->id, 'consumidor_id' => $dados['consumidor_id'] ?? null, 'tipo' => $tipo,
            'descricao' => $dados['descricao'] ?? null, 'prefixo' => $prefixo, 'hash' => hash('sha256', $completa),
            'escopos' => self::normalizarEscopos($dados['escopos'] ?? null), 'expira_em' => $expira,
        ]);
        $this->monitor->evento('emitir', 'chave', $chave->id, "Chave {$prefixo} ({$tipo}) para {$api->codigo}", $quem, null,
            $chave->only(['api_id', 'consumidor_id', 'tipo', 'escopos', 'expira_em']));

        return [$chave, $completa];
    }

    public function revogar(ChaveApi $chave, Usuario $quem): void
    {
        if ($chave->revogada_em === null) {
            $chave->forceFill(['revogada_em' => now(), 'revogada_por_id' => $quem->id])->save();
            $this->monitor->evento('revogar', 'chave', $chave->id, "Chave {$chave->prefixo} revogada", $quem);
        }
    }

    /** A chave, se o valor confere e ela está ativa (e é da API, do tipo e do escopo pedidos). */
    public function validar(string $completa, ?int $apiId = null, ?string $escopo = null, ?string $tipo = null): ?ChaveApi
    {
        if (! preg_match('/^(alb_[a-z0-9]{8})_[A-Za-z0-9]{40}$/', $completa, $m)) {
            return null;
        }
        $chave = ChaveApi::with('consumidor')->where('prefixo', $m[1])->first();
        if (! $chave || ! hash_equals((string) $chave->hash, hash('sha256', $completa)) || ! $chave->ativa()) {
            return null;
        }
        if (($apiId !== null && (int) $chave->api_id !== $apiId) || ($tipo !== null && $chave->tipo !== $tipo)) {
            return null;
        }
        $escopos = $chave->listaEscopos();
        if ($escopo !== null && $escopos !== [] && ! in_array($escopo, $escopos, true) && ! in_array('*', $escopos, true)) {
            return null;
        }
        if ($chave->ultimo_uso_em === null || $chave->ultimo_uso_em->lt(now()->subMinutes(5))) {
            $chave->forceFill(['ultimo_uso_em' => now()])->saveQuietly();
        }

        return $chave;
    }

    /**
     * Grava os acessos enviados pela API (dona da chave de telemetria). Nunca guarda a query string.
     *
     * @param  list<array<string, mixed>>  $eventos  já validados
     */
    public function receberTelemetria(ChaveApi $chave, array $eventos): int
    {
        $agora = now();
        $linhas = array_map(function (array $e) use ($chave, $agora) {
            $quando = isset($e['ocorrido_em']) ? Carbon::parse($e['ocorrido_em'])->utc() : $agora;

            return [
                'api_id' => $chave->api_id, 'chave_id' => $chave->id, 'ocorrido_em' => $quando->gt($agora) ? $agora : $quando,
                'metodo' => Str::upper(Str::limit((string) $e['metodo'], 7, '')),
                'caminho' => Str::limit((string) strtok((string) $e['caminho'], '?'), 297),
                'status' => (int) $e['status'], 'latencia_ms' => isset($e['latencia_ms']) ? (int) $e['latencia_ms'] : null,
                'ip' => $e['ip'] ?? null, 'consumidor' => isset($e['consumidor']) ? Str::limit((string) $e['consumidor'], 97) : null,
            ];
        }, $eventos);
        foreach (array_chunk($linhas, 100) as $lote) {
            DB::table('monitor_apis_requisicoes')->insert($lote);
        }

        return count($linhas);
    }

    public static function normalizarEscopos(?string $escopos): ?string
    {
        $lista = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $escopos)))));

        return $lista === [] ? null : implode(',', $lista);
    }
}
