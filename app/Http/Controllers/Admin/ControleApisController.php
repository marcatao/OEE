<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MonitorApis\ChaveApi;
use App\Models\Usuario;
use App\Services\Seguranca\ControleApis;
use App\Services\Seguranca\PainelAcessos;
use App\Services\Seguranca\SessoesAtivas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Segurança › Controle de APIs (permissão restrita `seguranca_apis`): as APIs que o portal oferece, com os endpoints
 * (lidos das rotas), o uso e os erros do período, o histórico de suspensões e o botão Suspender/Reativar.
 */
class ControleApisController extends Controller
{
    public const PERIODOS = [1 => 'Hoje', 7 => 'Últimos 7 dias', 30 => 'Últimos 30 dias'];

    public function index(Request $request, ControleApis $controle, SessoesAtivas $sessoes): View
    {
        $catalogo = ControleApis::catalogo();
        $dias = array_key_exists((int) $request->query('dias'), self::PERIODOS) ? (int) $request->query('dias') : 7;
        $api = array_key_exists((string) $request->query('api'), $catalogo) ? (string) $request->query('api') : null;
        $aba = in_array($request->query('aba'), ['visao', 'endpoints', 'erros', 'historico'], true) ? $request->query('aba') : 'visao';
        $inicio = PainelAcessos::inicioDosDias($dias);

        $uso = $controle->uso($inicio);
        $situacoes = $controle->situacoes();
        $endpoints = $controle->endpoints();

        $erros = DB::table('erros_apis')->where('data_hora', '>=', $inicio)
            ->when($api, fn ($q) => $q->where('api', $api))
            ->when($request->query('status') === '4xx', fn ($q) => $q->whereBetween('status', [400, 499]))
            ->when($request->query('status') === '5xx', fn ($q) => $q->where('status', '>=', 500))
            ->orderByDesc('data_hora')->orderByDesc('id')->paginate(50, ['*'], 'pagina')->withQueryString();
        $nomes = Usuario::whereIntegerInRaw('id', collect($erros->items())->pluck('usuario_id')->filter()->map(fn ($id) => (int) $id)->unique()->all())
            ->pluck('nome', 'id')->mapWithKeys(fn ($n, $id) => [(int) $id => $n]);

        $usuariosHistorico = Usuario::pluck('nome', 'id')->mapWithKeys(fn ($n, $id) => [(int) $id => $n]);
        $historico = DB::table('controle_apis_historico')->orderByDesc('data_hora')->orderByDesc('id')->limit(100)->get()
            ->map(fn ($h) => (object) ((array) $h + ['por' => $h->usuario_id ? ($usuariosHistorico[(int) $h->usuario_id] ?? null) : null]));

        return view('admin.apis.index', [
            'catalogo' => $catalogo,
            'dias' => $dias,
            'periodos' => self::PERIODOS,
            'api' => $api,
            'aba' => $aba,
            'status' => $request->query('status'),
            'porApi' => $uso['porApi'],
            'porRota' => $uso['porRota'],
            'grafico' => $this->grafico($uso['porHora'], $inicio, $dias),
            'situacoes' => $situacoes,
            'endpoints' => $endpoints,
            'contagemEndpoints' => $endpoints->countBy('api')->all(),
            'erros' => $erros,
            'nomes' => $nomes,
            'historico' => $historico,
            'consumidores' => [
                'app' => $sessoes->celulares()->count().' celular(es) conectado(s)',
                'iot' => strlen((string) config('oee.iot.token')) >= 32 ? 'Token configurado no .env' : 'Sem IOT_TOKEN no .env (API desligada)',
                'teams' => config('services.teams_bot.app_id') && config('services.teams_bot.segredo') ? 'Bot configurado' : 'Bot sem app_id/segredo no .env (desligado)',
                'site' => 'Aberta a qualquer visitante',
                'monitor' => ChaveApi::where('tipo', 'telemetria')->whereNull('revogada_em')->count().' chave(s) de telemetria emitida(s)',
            ],
        ]);
    }

    /** Suspender (motivo obrigatório) ou reativar uma API inteira ou um endpoint. */
    public function situacao(Request $request, ControleApis $controle): RedirectResponse
    {
        $apis = array_keys(ControleApis::catalogo());
        $rotas = $controle->endpoints()->pluck('rota')->all();
        $dados = $request->validate([
            'chave' => ['required', 'string', Rule::in(array_merge(
                array_map(fn ($a) => "api:{$a}", $apis), array_map(fn ($r) => "rota:{$r}", $rotas)))],
            'ativo' => ['required', 'boolean'],
            'motivo' => ['nullable', 'string', 'max:300', Rule::requiredIf(! $request->boolean('ativo'))],
        ], [
            'chave.in' => 'API ou endpoint desconhecido.',
            'motivo.required' => 'Informe o motivo da suspensão (aparece para quem chamar a API).',
        ]);
        $controle->alterar($dados['chave'], (bool) $dados['ativo'], $dados['motivo'] ?? null, $request->user());
        $nome = str_starts_with($dados['chave'], 'api:')
            ? 'API '.(ControleApis::catalogo()[substr($dados['chave'], 4)]['nome'])
            : 'Endpoint '.substr($dados['chave'], 5);

        return back()->with('ok', $dados['ativo'] ? "{$nome} reativado(a)." : "{$nome} suspenso(a): quem chamar recebe 503 com o motivo.");
    }

    /** Colunas do gráfico: por dia local (ou por hora, quando o período é só hoje). */
    private function grafico($porHora, Carbon $inicio, int $dias): array
    {
        $fuso = config('oee.fuso_exibicao');
        $formato = $dias === 1 ? 'H' : 'Y-m-d';
        $colunas = [];
        $passo = $dias === 1 ? 'addHour' : 'addDay';
        $total = $dias === 1 ? 24 : $dias;
        for ($i = 0, $d = $inicio->copy()->setTimezone($fuso); $i < $total; $i++, $d = $d->copy()->{$passo}()) {
            $colunas[$d->format($formato)] = ['rotulo' => $dias === 1 ? $d->format('H').'h' : $d->format('d/m'), 'chamadas' => 0, 'erros' => 0];
        }
        foreach ($porHora as $l) {
            $chave = Carbon::parse($l->hora, 'UTC')->setTimezone($fuso)->format($formato);
            if (isset($colunas[$chave])) {
                $colunas[$chave]['chamadas'] += (int) $l->chamadas;
                $colunas[$chave]['erros'] += (int) $l->erros;
            }
        }

        return array_values($colunas);
    }
}
