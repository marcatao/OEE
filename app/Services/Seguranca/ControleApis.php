<?php

namespace App\Services\Seguranca;

use App\Models\Usuario;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as Rotas;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Segurança › Controle de APIs: catálogo (lido das rotas, config/apis.php), situação (suspender/reativar uma API
 * inteira ou um endpoint, com histórico), uso por hora e erros. O middleware ControleApi chama `suspensa()` e
 * `registrar()` em cada chamada; a tela usa o resto. Uma chave é `api:<api>` ou `rota:<nome da rota>`.
 */
class ControleApis
{
    private const CACHE = 'controle_apis.suspensas';

    /** @return array<string, array<string, string>> */
    public static function catalogo(): array
    {
        return config('apis.catalogo', []);
    }

    /** A API (chave do catálogo) a que a rota pertence, pelo nome da rota; null = não é API do catálogo. */
    public static function apiDaRota(?string $nome): ?string
    {
        if (! $nome) {
            return null;
        }
        foreach (self::catalogo() as $chave => $api) {
            if (str_starts_with($nome, $api['rotas'])) {
                return $chave;
            }
        }

        return null;
    }

    /** Motivo da suspensão (da API ou do endpoint) ou null se está ativa. Lido de um cache curto. */
    public function suspensa(string $api, ?string $rota): ?string
    {
        $suspensas = Cache::remember(self::CACHE, (int) config('apis.segundos_cache', 30), fn () => DB::table('controle_apis')
            ->where('ativo', false)->pluck('motivo', 'chave')->map(fn ($m) => (string) $m)->all());

        foreach (["api:{$api}", $rota ? "rota:{$rota}" : null] as $chave) {
            if ($chave && array_key_exists($chave, $suspensas)) {
                return $suspensas[$chave] !== '' ? $suspensas[$chave] : 'suspensa pelo administrador';
            }
        }

        return null;
    }

    /** Suspende ou reativa uma API (`api:x`) ou um endpoint (`rota:nome`), gravando o histórico. */
    public function alterar(string $chave, bool $ativo, ?string $motivo, ?Usuario $por): void
    {
        $motivo = $motivo !== null && trim($motivo) !== '' ? Str::limit(trim($motivo), 297) : null;
        DB::transaction(function () use ($chave, $ativo, $motivo, $por) {
            $dados = ['ativo' => $ativo, 'motivo' => $motivo, 'atualizado_em' => now(), 'atualizado_por_id' => $por?->id];
            if (DB::table('controle_apis')->where('chave', $chave)->update($dados) === 0) {
                DB::table('controle_apis')->insert(['chave' => $chave] + $dados);
            }
            DB::table('controle_apis_historico')->insert(['chave' => $chave, 'ativo' => $ativo, 'motivo' => $motivo,
                'data_hora' => now(), 'usuario_id' => $por?->id]);
        });
        Cache::forget(self::CACHE);
    }

    /** @return array<string, array{ativo: bool, motivo: ?string, em: ?Carbon, por: ?string}> situação gravada por chave */
    public function situacoes(): array
    {
        $nomes = Usuario::pluck('nome', 'id')->mapWithKeys(fn ($n, $id) => [(int) $id => $n]);

        return DB::table('controle_apis')->get()->mapWithKeys(fn ($l) => [$l->chave => [
            'ativo' => (bool) $l->ativo,
            'motivo' => $l->motivo,
            'em' => $l->atualizado_em ? Carbon::parse($l->atualizado_em) : null,
            'por' => $l->atualizado_por_id ? ($nomes[(int) $l->atualizado_por_id] ?? null) : null,
        ]])->all();
    }

    /**
     * Atributo do pedido com o motivo de uma recusa que a API não devolve a quem chamou (ex.: token do Bot do Teams):
     * vale como mensagem do erro quando a resposta não traz uma.
     */
    public const ATRIBUTO_MOTIVO = 'controle_api.motivo';

    /** Conta a chamada no contador da hora e, se a resposta for 4xx/5xx, grava o detalhe do erro. */
    public function registrar(Request $request, Response $resposta, string $api, int $ms): void
    {
        $rota = (string) ($request->route()?->getName() ?? $request->path());
        $metodo = $request->method();
        $status = $resposta->getStatusCode();
        $faixa = max(1, min(5, intdiv($status, 100)));
        $chave = ['hora' => now()->startOfHour(), 'rota' => Str::limit($rota, 147), 'metodo' => $metodo, 'faixa' => $faixa];
        $incremento = [
            'chamadas' => DB::raw('chamadas + 1'),
            'duracao_total_ms' => DB::raw('duracao_total_ms + '.$ms),
            'duracao_max_ms' => DB::raw("CASE WHEN duracao_max_ms < {$ms} THEN {$ms} ELSE duracao_max_ms END"),
        ];
        if (DB::table('uso_apis')->where($chave)->update($incremento) === 0) {
            try {
                DB::table('uso_apis')->insert($chave + ['api' => $api, 'chamadas' => 1, 'duracao_total_ms' => $ms, 'duracao_max_ms' => $ms]);
            } catch (UniqueConstraintViolationException) {
                DB::table('uso_apis')->where($chave)->update($incremento); // outra chamada criou a linha ao mesmo tempo
            }
        }

        if ($status >= 400) {
            DB::table('erros_apis')->insert([
                'data_hora' => now(), 'api' => $api, 'rota' => $chave['rota'], 'metodo' => $metodo,
                'caminho' => Str::limit('/'.ltrim($request->path(), '/'), 297), 'status' => $status, 'duracao_ms' => $ms,
                'usuario_id' => $request->user()?->id, 'ip' => $request->ip(), 'mensagem' => self::mensagemDe($resposta) ?? self::motivoInterno($request),
            ]);
        }
    }

    /** Texto do erro devolvido pela API (campos mensagem, erro ou message do JSON). */
    private static function mensagemDe(Response $resposta): ?string
    {
        $json = json_decode((string) $resposta->getContent(), true);
        $texto = is_array($json) ? ($json['mensagem'] ?? $json['message'] ?? $json['erro'] ?? null) : null;

        return is_string($texto) && $texto !== '' ? Str::limit($texto, 297) : null;
    }

    private static function motivoInterno(Request $request): ?string
    {
        $texto = $request->attributes->get(self::ATRIBUTO_MOTIVO);

        return is_string($texto) && $texto !== '' ? Str::limit($texto, 297) : null;
    }

    /**
     * Endpoints do catálogo, lidos das rotas: API, métodos, endereço, nome, autenticação, permissões e limite.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function endpoints(): Collection
    {
        $lista = [];
        foreach (Rotas::getRoutes() as $rota) {
            /** @var Route $rota */
            $api = self::apiDaRota($rota->getName());
            if (! $api) {
                continue;
            }
            $mw = collect($rota->gatherMiddleware())->filter(fn ($m) => is_string($m));
            $depois = fn (string $prefixo) => $mw->filter(fn ($m) => str_starts_with($m, $prefixo))
                ->map(fn ($m) => Str::after($m, ':'))->values();
            $lista[] = [
                'api' => $api,
                'rota' => $rota->getName(),
                'metodos' => implode(', ', array_diff($rota->methods(), ['HEAD'])),
                'caminho' => '/'.ltrim($rota->uri(), '/'),
                'autenticacao' => match (true) {
                    $mw->contains('aplicativo') => 'Token do app',
                    $mw->contains('integrador') => 'Token IoT',
                    $api === 'monitor' => 'Chave de telemetria',
                    default => $api === 'teams' ? 'Token da Microsoft' : 'Pública',
                },
                'permissoes' => $depois('permissao:')->flatMap(fn ($p) => explode(',', $p))->unique()->values()->all(),
                'perfis' => $depois('perfil:')->flatMap(fn ($p) => explode(',', $p))->unique()->values()->all(),
                'limites' => $depois('throttle:')->map(fn ($t) => preg_match('/^(\d+),(\d+)$/', $t, $m)
                    ? "{$m[1]}/".($m[2] === '1' ? 'min' : "{$m[2]} min") : $t)->all(),
            ];
        }

        return collect($lista)->sortBy(fn ($e) => $e['api'].' '.$e['caminho'].' '.$e['metodos'])->values();
    }

    /**
     * Uso desde `$inicio`: por API, por endpoint (rota + método) e por hora (para o gráfico por dia).
     *
     * @return array{porApi: array, porRota: array, porHora: Collection}
     */
    public function uso(Carbon $inicio): array
    {
        $linhas = DB::table('uso_apis')->where('hora', '>=', $inicio)
            ->select('api', 'rota', 'metodo', 'faixa', DB::raw('SUM(chamadas) as chamadas'),
                DB::raw('SUM(duracao_total_ms) as total_ms'), DB::raw('MAX(duracao_max_ms) as max_ms'), DB::raw('MAX(hora) as ultima'))
            ->groupBy('api', 'rota', 'metodo', 'faixa')->get();

        $somar = function (Collection $ls): array {
            $chamadas = (int) $ls->sum(fn ($l) => (int) $l->chamadas);
            $erros = (int) $ls->filter(fn ($l) => (int) $l->faixa >= 4)->sum(fn ($l) => (int) $l->chamadas);

            return [
                'chamadas' => $chamadas,
                'erros' => $erros,
                'erros_4xx' => (int) $ls->filter(fn ($l) => (int) $l->faixa === 4)->sum(fn ($l) => (int) $l->chamadas),
                'erros_5xx' => (int) $ls->filter(fn ($l) => (int) $l->faixa === 5)->sum(fn ($l) => (int) $l->chamadas),
                'pct_erros' => $chamadas > 0 ? $erros / $chamadas * 100 : 0.0,
                'media_ms' => $chamadas > 0 ? (int) round($ls->sum(fn ($l) => (int) $l->total_ms) / $chamadas) : null,
                'max_ms' => $ls->isEmpty() ? null : (int) $ls->max(fn ($l) => (int) $l->max_ms),
                'ultima' => ($u = $ls->max('ultima')) ? Carbon::parse($u) : null,
            ];
        };

        return [
            'porApi' => $linhas->groupBy('api')->map($somar)->all(),
            'porRota' => $linhas->groupBy(fn ($l) => $l->rota.'|'.$l->metodo)->map($somar)->all(),
            'porHora' => DB::table('uso_apis')->where('hora', '>=', $inicio)
                ->select('hora', DB::raw('SUM(CASE WHEN faixa >= 4 THEN chamadas ELSE 0 END) as erros'), DB::raw('SUM(chamadas) as chamadas'))
                ->groupBy('hora')->get(),
        ];
    }

    /**
     * Retenção: apaga em lotes SÓ dos contadores e dos erros das APIs (tabelas uso_apis e erros_apis).
     *
     * @return array{erros: ?int, uso: ?int} quantas linhas apagou (null = retenção desligada)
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
                $ids = DB::table($tabela)->where($coluna, '<', $limite)->orderBy('id')->limit($lote)->pluck('id')
                    ->map(fn ($id) => (int) $id)->all();
                if ($ids !== []) {
                    $total += DB::table($tabela)->whereIntegerInRaw('id', $ids)->delete();
                }
            } while (count($ids) === $lote);

            return $total;
        };

        return [
            'erros' => $apagar('erros_apis', 'data_hora', (int) config('apis.dias_erros', 30)),
            'uso' => $apagar('uso_apis', 'hora', (int) config('apis.dias_uso', 400)),
        ];
    }
}
