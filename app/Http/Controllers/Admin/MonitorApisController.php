<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MonitorApis\ApiMonitorada;
use App\Models\MonitorApis\ChaveApi;
use App\Models\MonitorApis\ConsumidorApi;
use App\Models\MonitorApis\EndpointMonitorado;
use App\Models\MonitorApis\IncidenteApi;
use App\Models\MonitorApis\VerificacaoApi;
use App\Models\Usuario;
use App\Services\Seguranca\ChavesApis;
use App\Services\Seguranca\MonitorApis;
use App\Services\Teams\GatilhosTeams;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Segurança › Monitoramento de APIs (permissão restrita `seguranca_apis`; emitir e revogar chaves só o Administrador de
 * Tecnologia): catálogo das APIs externas, verificação, incidentes, consumidores, chaves, integração e trilha.
 */
class MonitorApisController extends Controller
{
    public const ABAS = ['painel', 'apis', 'incidentes', 'chaves', 'integracao', 'historico'];

    public function __construct(private readonly MonitorApis $monitor) {}

    public function index(Request $request): View
    {
        $aba = in_array($request->query('aba'), self::ABAS, true) ? $request->query('aba') : 'painel';
        $busca = trim((string) $request->query('busca'));
        $apis = ApiMonitorada::with(['incidenteAberto', 'responsavel:id,nome,email'])->withCount('endpoints')
            ->when($busca !== '', fn ($q) => $q->where(fn ($w) => $w->where('nome', 'like', "%{$busca}%")
                ->orWhere('codigo', 'like', "%{$busca}%")->orWhere('base_url', 'like', "%{$busca}%")))
            ->when($request->query('situacao'), fn ($q, $s) => $q->where('situacao', $s))
            ->when($request->query('origem'), fn ($q, $s) => $q->where('sistema_origem', $s))
            ->orderBy('nome')->get();
        $situacaoInc = in_array($request->query('incidentes'), ['abertos', 'fechados', 'todos'], true) ? $request->query('incidentes') : 'abertos';
        $incidentes = IncidenteApi::with(['api:id,nome,codigo', 'endpoint:id,metodo,caminho', 'reconhecidoPor:id,nome', 'fechadoPor:id,nome'])
            ->when($situacaoInc === 'abertos', fn ($q) => $q->whereNull('fechado_em'))
            ->when($situacaoInc === 'fechados', fn ($q) => $q->whereNotNull('fechado_em'))
            ->orderByDesc('aberto_em')->orderByDesc('id')->paginate(30, ['*'], 'pagina_inc')->withQueryString();
        $historico = DB::table('monitor_apis_eventos')->orderByDesc('data_hora')->orderByDesc('id')->paginate(50, ['*'], 'pagina_hist')->withQueryString();
        $nomes = Usuario::whereIntegerInRaw('id', collect($historico->items())->pluck('usuario_id')->filter()->map(fn ($id) => (int) $id)->unique()->all())
            ->pluck('nome', 'id')->mapWithKeys(fn ($n, $id) => [(int) $id => $n]);

        $porApi = $this->monitor->resumoPorApi(24);
        $u = $request->user();

        return view('admin.monitor-apis.index', [
            'aba' => $aba,
            'busca' => $busca,
            'apis' => $apis,
            'porApi' => $porApi,
            'geral24' => $this->monitor->resumo(null, 24),
            'geral7' => $this->monitor->resumo(null, 24 * 7),
            'abertos' => IncidenteApi::abertos()->count(),
            'pontos' => $this->monitor->pontosDeAtencao(),
            'incidentes' => $incidentes,
            'situacaoInc' => $situacaoInc,
            'chaves' => ChaveApi::with(['api:id,nome,codigo', 'consumidor:id,nome', 'criadoPor:id,nome', 'revogadaPor:id,nome'])
                ->orderByRaw('CASE WHEN revogada_em IS NULL THEN 0 ELSE 1 END')->orderByDesc('criado_em')->limit(300)->get(),
            'consumidores' => ConsumidorApi::withCount('chaves')->orderByDesc('ativo')->orderBy('nome')->get(),
            'historico' => $historico,
            'nomes' => $nomes,
            'podeChaves' => $u->podeSeguranca(),
            'base' => rtrim(url('/api/monitor/v1'), '/'),
            'gatilho' => app(GatilhosTeams::class)->todos()->firstWhere('chave', 'api_incidente'),
        ]);
    }

    public function criar(): View
    {
        return view('admin.monitor-apis.form', [
            'api' => new ApiMonitorada(['situacao' => 'rascunho', 'ambiente' => 'producao', 'criticidade' => 'media', 'auth_tipo' => 'bearer',
                'validar_tls' => true, 'falhas_para_incidente' => (int) config('apis.monitor.falhas_para_incidente', 3)]),
            'usuarios' => $this->usuarios(),
        ]);
    }

    public function salvar(Request $request): RedirectResponse
    {
        $dados = $this->validar($request);
        $api = DB::transaction(function () use ($request, $dados) {
            $api = new ApiMonitorada($dados);
            $api->definirSegredo($request->input('auth_valor'));
            $api->save();
            if ($caminho = trim((string) $request->input('caminho_saude'))) {
                $api->endpoints()->create(['metodo' => 'GET', 'caminho' => '/'.ltrim($caminho, '/'), 'descricao' => 'Verificação de saúde']);
            }
            $this->monitor->evento('criar', 'api', $api->id, "API {$api->codigo} cadastrada", $request->user(), null, $api->toArray());

            return $api;
        });

        return redirect()->route('admin.monitor-apis.ver', $api)->with('ok', 'API cadastrada.'.($api->monitorada() ? '' : ' Ela só é verificada com a situação Ativa ou Depreciada.'));
    }

    public function ver(ApiMonitorada $api): View
    {
        $api->load(['responsavel:id,nome,email', 'endpoints' => fn ($q) => $q->orderBy('caminho'),
            'incidentes' => fn ($q) => $q->orderByDesc('aberto_em')->limit(10), 'chaves.consumidor']);

        return view('admin.monitor-apis.ver', [
            'api' => $api,
            'r24' => $this->monitor->resumo($api->id, 24),
            'r7' => $this->monitor->resumo($api->id, 24 * 7),
            'serie' => $this->monitor->serie($api->id, 60),
            'verificacoes' => VerificacaoApi::with('endpoint:id,metodo,caminho')->where('api_id', $api->id)
                ->orderByDesc('executado_em')->orderByDesc('id')->limit(15)->get(),
            'trafego' => $this->monitor->trafego($api->id, 24),
            'historico' => DB::table('monitor_apis_eventos')->where('entidade', 'api')->where('entidade_id', $api->id)
                ->orderByDesc('data_hora')->orderByDesc('id')->limit(10)->get(),
            'nomes' => Usuario::pluck('nome', 'id')->mapWithKeys(fn ($n, $id) => [(int) $id => $n]),
            'podeChaves' => request()->user()->podeSeguranca(),
        ]);
    }

    public function editar(ApiMonitorada $api): View
    {
        return view('admin.monitor-apis.form', ['api' => $api, 'usuarios' => $this->usuarios()]);
    }

    public function atualizar(Request $request, ApiMonitorada $api): RedirectResponse
    {
        $dados = $this->validar($request, $api);
        $antes = $api->only(array_keys($dados));
        $api->fill($dados);
        if ($request->boolean('limpar_segredo')) {
            $api->auth_valor_cifrado = null;
        } else {
            $api->definirSegredo($request->input('auth_valor'));
        }
        $trocouSegredo = $api->isDirty('auth_valor_cifrado');
        $api->save();
        $mudou = array_intersect_key($api->getChanges(), $antes);
        $this->monitor->evento('editar', 'api', $api->id, "API {$api->codigo} alterada".($trocouSegredo ? ' (credencial do monitor trocada)' : ''),
            $request->user(), array_intersect_key($antes, $mudou), $mudou);

        return redirect()->route('admin.monitor-apis.ver', $api)->with('ok', 'API atualizada.');
    }

    public function verificar(Request $request, ApiMonitorada $api): RedirectResponse
    {
        $r = $this->monitor->verificarApi($api, $request->user());

        return back()->with('ok', $r['verificados'] ? "{$r['verificados']} endpoint(s) verificado(s), {$r['falhas']} com falha."
            : 'Nenhum endpoint monitorado para verificar.');
    }

    public function salvarEndpoint(Request $request, ApiMonitorada $api): RedirectResponse
    {
        $e = $api->endpoints()->create($this->validarEndpoint($request));
        $this->monitor->evento('criar', 'endpoint', $e->id, "Endpoint {$e->metodo} {$e->caminho} em {$api->codigo}", $request->user(), null, $e->toArray());

        return redirect()->to(route('admin.monitor-apis.ver', $api).'#endpoints')->with('ok', 'Endpoint incluído.');
    }

    public function atualizarEndpoint(Request $request, ApiMonitorada $api, EndpointMonitorado $endpoint): RedirectResponse
    {
        abort_unless((int) $endpoint->api_id === (int) $api->id && $endpoint->excluido_em === null, 404);
        $antes = $endpoint->only(['metodo', 'caminho', 'descricao', 'monitorar', 'status_esperado', 'timeout_s', 'intervalo_min', 'latencia_alerta_ms']);
        $endpoint->fill($this->validarEndpoint($request))->save();
        $mudou = array_intersect_key($endpoint->getChanges(), $antes);
        $this->monitor->evento('editar', 'endpoint', $endpoint->id, "Endpoint {$endpoint->metodo} {$endpoint->caminho} em {$api->codigo}",
            $request->user(), array_intersect_key($antes, $mudou), $mudou);

        return redirect()->to(route('admin.monitor-apis.ver', $api).'#endpoints')->with('ok', 'Endpoint atualizado.');
    }

    public function removerEndpoint(Request $request, ApiMonitorada $api, EndpointMonitorado $endpoint): RedirectResponse
    {
        abort_unless((int) $endpoint->api_id === (int) $api->id && $endpoint->excluido_em === null, 404);
        $endpoint->forceFill(['excluido_em' => now(), 'excluido_por_id' => $request->user()->id, 'monitorar' => false])->save();
        $this->monitor->evento('remover', 'endpoint', $endpoint->id, "Endpoint {$endpoint->metodo} {$endpoint->caminho} em {$api->codigo}", $request->user());

        return redirect()->to(route('admin.monitor-apis.ver', $api).'#endpoints')->with('ok', 'Endpoint removido (o histórico das verificações fica).');
    }

    public function reconhecer(Request $request, IncidenteApi $incidente): RedirectResponse
    {
        $this->monitor->reconhecer($incidente, $request->user());

        return back()->with('ok', 'Incidente reconhecido: os outros veem que alguém está cuidando.');
    }

    public function encerrar(Request $request, IncidenteApi $incidente): RedirectResponse
    {
        $dados = $request->validate(['nota' => ['nullable', 'string', 'max:2000']]);
        $this->monitor->resolver($incidente, $dados['nota'] ?? null, $request->user());

        return back()->with('ok', 'Incidente encerrado.');
    }

    public function incluirConsumidor(Request $request): RedirectResponse
    {
        return $this->gravarConsumidor($request, null);
    }

    public function atualizarConsumidor(Request $request, ConsumidorApi $consumidor): RedirectResponse
    {
        return $this->gravarConsumidor($request, $consumidor);
    }

    private function gravarConsumidor(Request $request, ?ConsumidorApi $consumidor): RedirectResponse
    {
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:150'],
            'tipo' => ['required', Rule::in(array_keys(ConsumidorApi::TIPOS))],
            'contato_nome' => ['nullable', 'string', 'max:120'],
            'contato_email' => ['nullable', 'email', 'max:160'],
            'observacao' => ['nullable', 'string', 'max:2000'],
        ]) + ['ativo' => $consumidor === null ? true : $request->boolean('ativo')];
        $antes = $consumidor?->only(array_keys($dados));
        $consumidor ??= new ConsumidorApi;
        $consumidor->fill($dados)->save();
        $this->monitor->evento($antes ? 'editar' : 'criar', 'consumidor', $consumidor->id, "Consumidor {$consumidor->nome}", $request->user(), $antes, $consumidor->only(array_keys($dados)));

        return redirect()->route('admin.monitor-apis', ['aba' => 'chaves'])->with('ok', 'Consumidor gravado.');
    }

    /** Emitir chave (só o Administrador de Tecnologia): o valor completo aparece só nesta resposta (sem cache). */
    public function emitirChave(Request $request, ChavesApis $chaves): Response|RedirectResponse
    {
        abort_unless($request->user()->podeSeguranca(), 403, 'Só o Administrador de Tecnologia emite chaves.');
        $dados = $request->validate([
            'api_id' => ['required', 'integer', Rule::exists('monitor_apis', 'id')],
            'consumidor_id' => ['nullable', 'integer', Rule::exists('monitor_apis_consumidores', 'id')->where('ativo', true)],
            'tipo' => ['required', Rule::in(array_keys(ChaveApi::TIPOS))],
            'descricao' => ['nullable', 'string', 'max:150'],
            'escopos' => ['nullable', 'string', 'max:300', 'regex:/^[A-Za-z0-9:_*.,\s-]*$/'],
            'expira_em' => ['nullable', 'date', 'after:today'],
        ], ['escopos.regex' => 'Escopos: só letras, números e : _ * . - separados por vírgula.']);
        $api = ApiMonitorada::findOrFail((int) $dados['api_id']);
        [$chave, $completa] = $chaves->emitir($api, $dados, $request->user());

        return response()->view('admin.monitor-apis.chave-emitida', ['chave' => $chave, 'api' => $api, 'completa' => $completa])
            ->header('Cache-Control', 'no-store, private');
    }

    public function revogarChave(Request $request, ChaveApi $chave, ChavesApis $chaves): RedirectResponse
    {
        abort_unless($request->user()->podeSeguranca(), 403, 'Só o Administrador de Tecnologia revoga chaves.');
        $chaves->revogar($chave, $request->user());

        return back()->with('ok', "Chave {$chave->prefixo} revogada: deixa de valer na hora.");
    }

    private function usuarios()
    {
        return Usuario::where('ativo', true)->whereNotNull('email')->orderBy('nome')->get(['id', 'nome', 'email']);
    }

    private function validar(Request $request, ?ApiMonitorada $api = null): array
    {
        return $request->validate([
            'codigo' => ['required', 'regex:/^[a-z0-9][a-z0-9._-]{1,58}$/', Rule::unique('monitor_apis', 'codigo')->ignore($api?->id)],
            'nome' => ['required', 'string', 'max:150'],
            'descricao' => ['nullable', 'string', 'max:2000'],
            'sistema_origem' => ['required', Rule::in(array_keys(ApiMonitorada::SISTEMAS))],
            'ambiente' => ['required', Rule::in(array_keys(ApiMonitorada::AMBIENTES))],
            'base_url' => ['required', 'string', 'max:500', MonitorApis::regraUrl()],
            'versao' => ['nullable', 'string', 'max:20'],
            'situacao' => ['required', Rule::in(array_keys(ApiMonitorada::SITUACOES))],
            'criticidade' => ['required', Rule::in(array_keys(ApiMonitorada::CRITICIDADES))],
            'responsavel_id' => ['nullable', 'integer', Rule::exists('usuarios', 'id')],
            'responsavel_email' => ['nullable', 'email', 'max:160'],
            'auth_tipo' => ['required', Rule::in(array_keys(ApiMonitorada::AUTENTICACOES))],
            'auth_cabecalho' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9-]+$/'],
            'auth_valor' => ['nullable', 'string', 'max:2000'],
            'documentacao_url' => ['nullable', 'url', 'max:500'],
            'openapi_url' => ['nullable', 'url', 'max:500'],
            'falhas_para_incidente' => ['required', 'integer', 'between:1,20'],
            'limite_req_min' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'descontinuacao_em' => ['nullable', 'date'],
            'caminho_saude' => ['nullable', 'string', 'max:300'],
        ], [
            'codigo.regex' => 'Código: letras minúsculas, números, ponto, hífen ou sublinhado (2 a 59).',
            'auth_cabecalho.regex' => 'Cabeçalho: só letras, números e hífen (ex.: X-API-Key).',
        ], ['base_url' => 'endereço base', 'codigo' => 'código'])
            + ['dados_pessoais' => $request->boolean('dados_pessoais'), 'validar_tls' => $request->boolean('validar_tls')];
    }

    private function validarEndpoint(Request $request): array
    {
        $d = $request->validate([
            'metodo' => ['required', Rule::in(EndpointMonitorado::METODOS)],
            'caminho' => ['required', 'string', 'max:300', 'regex:/^\/?[^\s#]*$/'],
            'descricao' => ['nullable', 'string', 'max:200'],
            'status_esperado' => ['required', 'integer', 'between:100,599'],
            'timeout_s' => ['required', 'integer', 'between:1,30'],
            'intervalo_min' => ['required', 'integer', 'between:1,1440'],
            'latencia_alerta_ms' => ['nullable', 'integer', 'min:1', 'max:600000'],
        ], ['caminho.regex' => 'Caminho sem espaços (ex.: /health).']);
        $d['caminho'] = '/'.ltrim($d['caminho'], '/');
        $d['monitorar'] = $request->boolean('monitorar');

        return $d;
    }
}
