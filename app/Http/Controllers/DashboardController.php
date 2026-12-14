<?php

namespace App\Http\Controllers;

use App\Models\Apontamento;
use App\Models\ApontamentoEstado;
use App\Models\Legenda;
use App\Models\Maquina;
use App\Models\Parada;
use App\Services\CiclosIot;
use App\Services\DetalheCalculoMaquina;
use App\Services\HorarioApontamento;
use App\Services\IndicadoresOee;
use App\Services\PanoramaMaquinas;
use App\Services\Periodo;
use App\Services\ProducaoPorHora;
use App\Services\Timeline;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Produção > Dashboard por máquina: panorama de todas as máquinas ativas com IoT ativo e painel de uma máquina.
 *
 * O panorama vem dos APONTAMENTOS REAIS (os da Timeline: situação, OP, molde, tempos e disponibilidade). O OEE
 * completo (performance e qualidade) usa a contagem de peças (tabelas antigas apontamentos/paradas, que virão do IoT)
 * e só aparece quando houver esses dados.
 */
class DashboardController extends Controller
{
    public function index(Request $request, IndicadoresOee $indicadores, PanoramaMaquinas $panorama): View
    {
        $periodo = Periodo::de($request->query('periodo'));
        // Só máquinas ativas e com IoT ativo (canal com dispositivo ativo).
        $maquinas = Maquina::with('linha.planta')->where('ativo', true)->comIotAtivo()->orderBy('nome')->get();

        $dadosPanorama = $panorama->montar($maquinas, $periodo->inicio, $periodo->fim);

        return view('dashboard.maquinas', [
            'periodo' => $periodo,
            'maquinas' => $maquinas,
            'panorama' => $dadosPanorama,
            'opsPeriodo' => $this->opsDoPeriodo($periodo, $maquinas, $dadosPanorama),
            'indicadores' => $maquinas->isEmpty() ? [] : $indicadores->porMaquina($periodo->inicio, $periodo->fim, $maquinas->modelKeys()),
        ]);
    }

    public function maquina(Request $request, Maquina $maquina, IndicadoresOee $indicadores, PanoramaMaquinas $panorama, ProducaoPorHora $producaoHora, CiclosIot $ciclosIot): View
    {
        $periodo = Periodo::de($request->query('periodo'));
        [$diasCiclos, $diaCiclos] = $this->diasDosCiclos($periodo, $request->query('ciclos_dia'));
        HorarioApontamento::fecharAbertosAnteriores((int) $maquina->id); // só o mais recente fica em aberto
        $maquina->load(['linha.planta', 'iot1Dispositivo', 'iot2Dispositivo', 'iot3Dispositivo']);

        return view('dashboard.maquina', [
            'periodo' => $periodo,
            'maquina' => $maquina,
            'maquinas' => Maquina::where(fn ($q) => $q->where('ativo', true)->comIotAtivo())->orWhere('id', $maquina->id)
                ->orderBy('nome')->get(['id', 'codigo', 'nome']),
            'panorama' => $dadosPanorama = $panorama->montar(new Collection([$maquina]), $periodo->inicio, $periodo->fim),
            'opsPeriodo' => $this->opsDoPeriodo($periodo, new Collection([$maquina]), $dadosPanorama),
            // Timeline da máquina no período do filtro (todas as legendas, como a tela Timeline).
            'timelineMaquina' => [
                'blocos' => $dadosPanorama['linhas'][$maquina->id] ?? [],
                'marcas' => app(Timeline::class)->marcas($periodo->inicio, $periodo->fim),
                'agora' => ($agora = now()->getTimestamp()) > $periodo->inicio->getTimestamp() && $agora < $periodo->fim->getTimestamp()
                    ? round(($agora - $periodo->inicio->getTimestamp()) / ($periodo->fim->getTimestamp() - $periodo->inicio->getTimestamp()) * 100, 3) : null,
            ],
            // Produção por hora desta máquina (o mesmo cartão de Dashboards › Produção por hora): o turno de hoje ou,
            // num período que já terminou, o do último dia dele.
            'diaProducao' => $dia = ($periodo->fim->subSecond()->lessThan(CarbonImmutable::now()) ? $periodo->fim->subSecond() : CarbonImmutable::now())
                ->setTimezone(HorarioApontamento::fuso())->startOfDay(),
            'producaoHora' => $producaoHora->montar(new Collection([$maquina->loadMissing('ordemProducao')]), $dia)['maquinas'][0] ?? null,
            // Apontamentos reais (Timeline) que tocam o período, do mais recente para o mais antigo.
            // (sem as legendas com "Exibir em dashboards" = Não; a Timeline mostra todas)
            'apontamentosReais' => ApontamentoEstado::with(['legenda', 'ordemProducao'])->where('maquina_id', $maquina->id)
                ->whereNotIn('legenda_id', Legenda::withoutGlobalScopes()->where('exibir_dashboards', false)->select('id'))
                ->tocando($periodo->inicio, $periodo->fim)
                ->orderByDesc('inicio')->limit(50)->get(),
            'ind' => $indicadores->daMaquina($maquina->id, $periodo->inicio, $periodo->fim),
            'apontamentos' => Apontamento::where('maquina_id', $maquina->id)
                ->where('inicio', '>=', $periodo->inicio)->where('inicio', '<', $periodo->fim)
                ->orderByDesc('inicio')->limit(15)->get(),
            // Ciclo a ciclo do dia escolhido (dentro do período), lido da IOT001 (CiclosIot).
            'diasCiclos' => $diasCiclos,
            'ciclos' => $ciclosIot->doDia($maquina, $diaCiclos),
            'paradaAberta' => Parada::with('motivo')->where('maquina_id', $maquina->id)->whereNull('fim')->latest('inicio')->first(),
        ]);
    }

    /**
     * "Como chegamos neste número": o quadro com os registros que formam o valor clicado (calculado só agora, ao
     * clicar). `item` = DetalheCalculoMaquina::ITENS; `hora` (ISO) + `dia` (AAAA-MM-DD) para uma hora da Produção por
     * hora; `legenda` (id) para o tempo de uma legenda. Responde só o pedaço de HTML do quadro.
     */
    /**
     * Conferência ciclo a ciclo de UM apontamento real (CiclosIot::doApontamento): cada mudança do contador com a hora
     * exata, o intervalo, o ciclo por peça e a classificação; `?todas=1` lista também as leituras sem mudança e
     * `?formato=csv` baixa tudo. Só de máquina que o usuário enxerga (404).
     */
    public function ciclosApontamento(Request $request, ApontamentoEstado $apontamento, CiclosIot $ciclosIot): View|StreamedResponse
    {
        abort_unless(Maquina::whereKey($apontamento->maquina_id)->exists(), 404);
        $csv = $request->query('formato') === 'csv';
        $todas = $csv || $request->boolean('todas');
        $dados = $ciclosIot->doApontamento($apontamento, $todas);
        if ($csv) {
            return $this->csvCiclos($apontamento, $dados);
        }

        return view('dashboard._ciclos-apontamento', ['a' => $apontamento, 'c' => $dados, 'todas' => $todas,
            'voltar' => $this->voltarSeguro($request->query('voltar'))]);
    }

    /** "Voltar" do quadro: só para o próprio detalhe do Dashboard (nunca um endereço de fora). */
    private function voltarSeguro(mixed $url): ?string
    {
        $url = is_string($url) ? $url : '';
        $base = route('dashboard.maquina.detalhe', ['maquina' => 0]);
        $prefixo = substr($base, 0, (int) strrpos($base, '/0/'));

        return $url !== '' && str_starts_with($url, $prefixo.'/') && str_contains($url, '/detalhe') ? $url : null;
    }

    private function csvCiclos(ApontamentoEstado $a, array $c): StreamedResponse
    {
        $fuso = HorarioApontamento::fuso();
        $nomes = ['normal' => 'Ciclo normal', 'micro' => 'Microparada', 'parada' => 'Parada grande'];
        $arquivo = 'ciclos-apontamento-'.$a->id.'.csv';

        return response()->streamDownload(function () use ($c, $fuso, $nomes) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Data e hora', 'ts_unix', 'Contador', 'Mudou', 'Pulsos (ciclos)', 'Intervalo (s)', 'Ciclo por peça (s)', 'Classificação'], ';');
            foreach ($c['leituras_lista'] ?? [] as $l) {
                fputcsv($out, [
                    CarbonImmutable::createFromTimestamp($l['ts'], $fuso)->format('d/m/Y H:i:s'), $l['ts'],
                    str_replace('.', ',', (string) $l['valor']), $l['mudou'] ? 'sim' : 'não',
                    $l['mudou'] ? $l['pecas'] : '', $l['mudou'] ? ($l['intervalo'] ?? '') : '',
                    $l['mudou'] && $l['por_peca'] !== null ? str_replace('.', ',', (string) $l['por_peca']) : '',
                    $l['mudou'] ? $nomes[$l['nivel']] : '',
                ], ';');
            }
            fclose($out);
        }, $arquivo, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function detalhe(Request $request, Maquina $maquina, DetalheCalculoMaquina $detalhe): View
    {
        $dados = $request->validate([
            'item' => ['required', 'string', Rule::in([...DetalheCalculoMaquina::ITENS, 'legenda'])],
            'periodo' => ['nullable', 'string'],
            'dia' => ['nullable', 'date_format:Y-m-d'],
            'hora' => ['nullable', 'date'],
            'legenda' => ['nullable', 'integer'],
        ]);
        $periodo = Periodo::de($dados['periodo'] ?? null);
        $item = $dados['item'];
        if ($item === 'hora') {
            abort_unless(isset($dados['hora'], $dados['dia']), 422, 'Informe o dia e a hora.');

            return view('dashboard._detalhe', ['item' => $item, 'maquina' => $maquina, 'periodo' => $periodo,
                'h' => $detalhe->hora($maquina, CarbonImmutable::parse($dados['dia'], HorarioApontamento::fuso()), $dados['hora'])]);
        }

        return view('dashboard._detalhe', [
            'item' => $item,
            'maquina' => $maquina,
            'periodo' => $periodo,
            'legendaId' => isset($dados['legenda']) ? (int) $dados['legenda'] : null,
            'calc' => $detalhe->linhas($maquina, $periodo),
            'perdas' => in_array($item, ['perdas', 'qualidade', 'pecas_boas', 'oee'], true) ? $detalhe->perdas($maquina, $periodo) : collect(),
        ]);
    }

    /**
     * OPs do período em cada máquina (filtro diferente de "Hoje"): os cartões mostram todas as OPs do período, não só a
     * atual. Em "Hoje" fica a OP atual da máquina (null).
     *
     * @return array<int, list<array>>|null
     */
    private function opsDoPeriodo(Periodo $periodo, Collection $maquinas, array $dadosPanorama): ?array
    {
        if ($periodo->chave === 'hoje') {
            return null;
        }
        $servico = app(DetalheCalculoMaquina::class);

        return $maquinas->mapWithKeys(fn ($m) => [(int) $m->id => $servico->opsDoPeriodo($dadosPanorama['linhas'][$m->id] ?? [])])->all();
    }

    /**
     * Dias (locais) do período para o gráfico de ciclos, do mais recente ao mais antigo (sem o futuro), e o escolhido
     * (`?ciclos_dia=AAAA-MM-DD`; fora do período ou inválido = o mais recente).
     *
     * @return array{0: list<CarbonImmutable>, 1: CarbonImmutable}
     */
    private function diasDosCiclos(Periodo $periodo, mixed $escolhido): array
    {
        $fuso = HorarioApontamento::fuso();
        $hoje = CarbonImmutable::now($fuso)->startOfDay();
        $dias = [];
        for ($d = $periodo->fim->subSecond()->setTimezone($fuso)->startOfDay(); $d->greaterThanOrEqualTo($periodo->inicio->setTimezone($fuso)->startOfDay()); $d = $d->subDay()) {
            if ($d->lessThanOrEqualTo($hoje)) {
                $dias[] = $d;
            }
        }
        $dias = $dias ?: [$hoje];
        foreach ($dias as $d) {
            if ($d->format('Y-m-d') === (string) $escolhido) {
                return [$dias, $d];
            }
        }

        return [$dias, $dias[0]];
    }
}
