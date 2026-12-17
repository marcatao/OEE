<?php

namespace App\Http\Controllers\Manutencao;

use App\Http\Controllers\Controller;
use App\Models\CentroCusto;
use App\Models\Manutencao\JustificativaSetor;
use App\Models\Manutencao\SolicitacaoServico;
use App\Services\Manutencao\HorasManutencao;
use App\Services\Manutencao\RelatorioHorasManutencao;
use App\Support\AcessoOs;
use App\Support\PlanilhaXlsx;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ordens de serviço › Relatórios: apontamentos de horas (intranet e planilha geral da contabilidade, com exportação
 * para Excel) e horas por setor × média mensal + aproveitamento da mão de obra (diretoria/gerência).
 */
class RelatorioManutencaoController extends Controller
{
    public function __construct(private RelatorioHorasManutencao $relatorio) {}

    public function horas(Request $request): View|StreamedResponse
    {
        $fuso = HorasManutencao::fuso();
        $hoje = CarbonImmutable::now($fuso);
        $de = $this->data($request->input('de'), $hoje->startOfMonth());
        $ate = $this->data($request->input('ate'), $hoje);
        if ($ate < $de) {
            [$de, $ate] = [$ate, $de];
        }
        $filtros = [
            'tipo' => isset(SolicitacaoServico::TIPOS_TODOS[$request->input('tipo')]) ? $request->input('tipo') : null,
            'maquina' => $request->integer('maquina') ?: null,
            'mantenedor' => $request->integer('mantenedor') ?: null,
            'centro_custo' => trim((string) $request->input('centro_custo')) ?: null,
            // Só as unidades habilitadas no login (as outras nem aparecem na lista).
            'unidade' => in_array($request->input('unidade'), AcessoOs::unidadesHabilitadas($request->user()), true) ? $request->input('unidade') : null,
            'area' => $request->integer('area') ?: null,
        ];
        $consulta = $this->relatorio->apontamentos($request->user(), $de, $ate->addDay(), $filtros);

        if ($request->input('formato') === 'csv') {
            return $this->csv($consulta, "apontamentos-manutencao-{$de->format('Ymd')}-{$ate->format('Ymd')}.csv");
        }

        $linhas = $consulta->get();

        // "Exportar PDF" (pedido do usuário em 17/12/2026): página pronta para imprimir (A4 deitado) com o cabeçalho da
        // Alumbra, a data de geração, os filtros usados, os cards e a tabela — o navegador salva em PDF (sem pacote novo).
        if ($request->input('formato') === 'pdf') {
            return view('manutencao.relatorios.horas-pdf', [
                'linhas' => $linhas, 'de' => $de, 'ate' => $ate,
                'filtrosTexto' => $this->filtrosTexto($filtros),
                'totalNormais' => (int) $linhas->sum('minutos_normais'),
                'totalExtras' => (int) $linhas->sum('minutos_extras'),
                'gerado' => CarbonImmutable::now($fuso),
                'unidades' => AcessoOs::unidadesHabilitadas($request->user()),
            ]);
        }

        return view('manutencao.relatorios.horas', [
            'linhas' => $linhas,
            'de' => $de, 'ate' => $ate, 'filtros' => $filtros,
            'totalNormais' => (int) $linhas->sum('minutos_normais'),
            'totalExtras' => (int) $linhas->sum('minutos_extras'),
            'maquinas' => AcessoOs::maquinasParaChamado(),
            'mantenedores' => AcessoOs::mantenedores(),
            'centros' => AcessoOs::centrosCusto(),
            'unidades' => AcessoOs::unidadesHabilitadas($request->user()),
            'areas' => AcessoOs::areas(),
            'aproveitamento' => $this->relatorio->aproveitamento($request->user(), $de->startOfDay(), $ate->addDay()->startOfDay(), $filtros),
        ]);
    }

    /**
     * Filtros do relatório de horas em texto (para o PDF): só os escolhidos, pelo nome.
     *
     * @return array<string, string>
     */
    private function filtrosTexto(array $f): array
    {
        $nome = fn ($lista, $id, callable $texto) => ($item = collect($lista)->first(fn ($x) => (int) $x->id === (int) $id)) ? $texto($item) : (string) $id;

        return array_filter([
            'Unidade' => $f['unidade'] ? (config('oee.unidades')[$f['unidade']] ?? $f['unidade']) : 'Todas as minhas',
            'Área executante' => $f['area'] ? $nome(AcessoOs::areas(), $f['area'], fn ($a) => $a->nome) : 'Todas',
            'Tipo' => $f['tipo'] ? SolicitacaoServico::TIPOS_TODOS[$f['tipo']] : 'Todos',
            'Mantenedor' => $f['mantenedor'] ? $nome(AcessoOs::mantenedores(), $f['mantenedor'], fn ($m) => $m->nome) : 'Todos',
            'Máquina' => $f['maquina'] ? $nome(AcessoOs::maquinasParaChamado(), $f['maquina'], fn ($m) => $m->codigo.' — '.$m->nome) : 'Todas',
            'Centro de custo' => $f['centro_custo'] ?: 'Todos',
        ]);
    }

    public function setores(Request $request): View
    {
        return view('manutencao.relatorios.setores', $this->dadosSetores($request));
    }

    /**
     * "Exportar planilha" (.xlsx): aba de resumo por unidade, uma aba por unidade (código e descrição do setor, horas no
     * mês, média mensal, diferença %, situação e justificativa) e a aba "Apontado x disponível" — os mesmos números da tela.
     */
    public function setoresPlanilha(Request $request): BinaryFileResponse
    {
        $d = $this->dadosSetores($request);
        $nomes = config('oee.unidades');
        $titulo = 'Horas por setor — '.$d['mes']->translatedFormat('F/Y').($d['unidade'] !== '' ? ' — '.($nomes[$d['unidade']] ?? $d['unidade']) : '');
        $gerado = 'Gerado em '.CarbonImmutable::now(HorasManutencao::fuso())->format('d/m/Y H:i');
        $cab = fn (array $c) => array_map(fn ($t) => ['valor' => $t, 'estilo' => 'cabecalho'], $c);
        $pct = fn (?float $v, string $estilo = 'pct') => $v === null ? '—' : ['valor' => $v, 'estilo' => $estilo];
        $horas = fn ($min, string $estilo = 'horas') => ['valor' => (int) round($min), 'estilo' => $estilo];
        $planilha = new PlanilhaXlsx;

        // Resumo por unidade.
        $linhas = [[['valor' => $titulo, 'estilo' => 'titulo']], [$gerado], [],
            $cab(['Unidade', 'Horas no mês', 'Média mensal', 'Diferença %', 'Setores incomuns'])];
        foreach ($d['resumo'] as $unidade => $r) {
            $linhas[] = [$nomes[$unidade] ?? $unidade, $horas($r['minutos']), $horas($r['media']), $pct($r['diferenca']), $r['incomuns']];
        }
        $t = $d['total'];
        $linhas[] = [['valor' => 'Total', 'estilo' => 'total'], $horas($t['minutos'], 'horas_total'), $horas($t['media'], 'horas_total'),
            $pct($t['diferenca'], 'pct_total'), ['valor' => $t['incomuns'], 'estilo' => 'total']];
        $planilha->aba('Resumo por unidade', $linhas, [26, 14, 14, 13, 16]);

        // Uma aba por unidade.
        foreach ($d['porUnidade'] as $unidade => $ls) {
            $linhas = [[['valor' => $titulo.' — '.($nomes[$unidade] ?? $unidade), 'estilo' => 'titulo']], [$gerado], [],
                $cab(['Código do setor', 'Descrição', 'Horas no mês', 'Média mensal', 'Diferença %', 'Situação', 'Justificativa'])];
            foreach ($ls as $l) {
                $cc = (string) $l['centro_custo'];
                $linhas[] = [$cc !== '' ? $cc : 'Sem centro de custo', isset($d['centros'][$cc]) ? $d['centros'][$cc]->descricao() : '',
                    $horas($l['minutos']), $horas($l['media']), $pct($l['diferenca']), $l['incomum'] ? 'Incomum' : 'Aceitável',
                    ['valor' => trim((string) ($d['justificativas'][$l['unidade'].'|'.$cc]->texto ?? '')) ?: '—', 'estilo' => 'quebra']];
            }
            $r = $d['resumo'][$unidade];
            $linhas[] = [['valor' => 'Subtotal '.($nomes[$unidade] ?? $unidade), 'estilo' => 'total'], '', $horas($r['minutos'], 'horas_total'),
                $horas($r['media'], 'horas_total'), $pct($r['diferenca'], 'pct_total')];
            $planilha->aba($nomes[$unidade] ?? $unidade, $linhas, [18, 34, 13, 13, 12, 12, 60]);
        }

        // Total apontado × total disponível (por mantenedor, com a unidade).
        $linhas = [[['valor' => 'Total apontado × total disponível — '.$d['mes']->translatedFormat('F/Y'), 'estilo' => 'titulo']], [$gerado], [],
            $cab(['Unidade', 'Mantenedor', 'Total apontado', 'Total disponível', 'Aproveitamento'])];
        foreach (collect($d['aproveitamento'])->sortBy(fn ($l) => [array_search($l['mantenedor']->unidade, array_keys($nomes), true), $l['mantenedor']->nome]) as $l) {
            $linhas[] = [$nomes[$l['mantenedor']->unidade] ?? $l['mantenedor']->unidade, $l['mantenedor']->nome, $horas($l['apontado']),
                $horas($l['disponivel']), $pct($l['aproveitamento'])];
        }
        $apontado = array_sum(array_column($d['aproveitamento'], 'apontado'));
        $disponivel = array_sum(array_column($d['aproveitamento'], 'disponivel'));
        $linhas[] = [['valor' => 'Total', 'estilo' => 'total'], '', $horas($apontado, 'horas_total'), $horas($disponivel, 'horas_total'),
            $pct($disponivel > 0 ? $apontado / $disponivel : null, 'pct_total')];
        $planilha->aba('Apontado x disponível', $linhas, [16, 32, 15, 15, 15]);

        return $planilha->download('horas-por-setor-'.$d['mes']->format('Y-m').'.xlsx');
    }

    /** Dados da tela, da impressão e da planilha do "Horas por setor" (mesma conta nos três). */
    private function dadosSetores(Request $request): array
    {
        $mes = $this->mes($request->input('mes'));
        // Unidade (14/12/2026): só as habilitadas no login; vazio = todas as minhas. Tela, impressão e planilha usam a mesma.
        $unidades = AcessoOs::unidadesHabilitadas($request->user());
        $unidade = in_array($request->input('unidade'), $unidades, true) ? (string) $request->input('unidade') : '';
        $linhas = $this->relatorio->setores($request->user(), $mes);
        if ($unidade !== '') {
            $linhas = array_values(array_filter($linhas, fn ($l) => $l['unidade'] === $unidade));
        }
        $justificativas = JustificativaSetor::whereDate('competencia', $mes->format('Y-m-01'))->get()
            ->keyBy(fn ($j) => $j->unidade.'|'.trim($j->centro_custo));
        $centros = CentroCusto::withoutGlobalScope('unidade')->get(['ctt_custo', 'ctt_desc01'])->keyBy(fn ($c) => trim($c->ctt_custo));
        $aproveitamento = $this->relatorio->aproveitamento($request->user(), $mes->startOfMonth(), $mes->startOfMonth()->addMonth(),
            $unidade !== '' ? ['unidade' => $unidade] : null);

        return compact('mes', 'linhas', 'justificativas', 'centros', 'aproveitamento', 'unidade', 'unidades') + RelatorioHorasManutencao::agruparSetores($linhas);
    }

    public function justificar(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'mes' => ['required', 'date_format:Y-m'],
            'unidade' => ['required', Rule::in(array_keys(config('oee.unidades')))],
            'centro_custo' => ['nullable', 'string', 'max:120'],
            'texto' => ['nullable', 'string', 'max:1000'],
        ]);
        $visiveis = $request->user()->unidadesVisiveis();
        abort_unless($visiveis === null || in_array($dados['unidade'], $visiveis, true), 403);
        JustificativaSetor::updateOrCreate(
            ['unidade' => $dados['unidade'], 'centro_custo' => (string) ($dados['centro_custo'] ?? ''), 'competencia' => $dados['mes'].'-01'],
            ['texto' => (string) ($dados['texto'] ?? '')],
        );

        return back()->with('ok', 'Justificativa salva.');
    }

    private function csv($consulta, string $arquivo): StreamedResponse
    {
        $fuso = HorasManutencao::fuso();

        return response()->streamDownload(function () use ($consulta, $fuso) {
            $saida = fopen('php://output', 'w');
            fwrite($saida, "\xEF\xBB\xBF"); // Excel abre acentos certos com o BOM
            fputcsv($saida, ['Cód. OS', 'Data', 'Unidade', 'Área executante', 'Máquina', 'Tipo OS', 'Hora inicial', 'Hora final', 'Total hrs sem hora extra', 'Total hora extra',
                'Total hora normal + extra', 'Décimo', 'Funcionário', 'Usuário (lançado por)', 'Centro de custo', 'C.C. solicitante', 'Descrição'], ';');
            $consulta->chunk(500, function ($linhas) use ($saida, $fuso) {
                foreach ($linhas as $a) {
                    $os = $a->ordemServico;
                    $total = (int) $a->minutos_normais + (int) $a->minutos_extras;
                    fputcsv($saida, array_map(self::celulaSegura(...), [
                        $os->numeroFormatado(), $a->inicio->setTimezone($fuso)->format('d/m/Y'),
                        config('oee.unidades')[$os->unidade] ?? $os->unidade, $os->areaExecutante?->nome,
                        trim(($os->maquina?->codigo ?? '').' '.($os->maquina?->nome ?? '')), SolicitacaoServico::TIPOS_TODOS[$os->tipo] ?? $os->tipo,
                        $a->inicio->setTimezone($fuso)->format('H:i'), $a->fim->setTimezone($fuso)->format('H:i'),
                        HorasManutencao::hhmm($a->minutos_normais), HorasManutencao::hhmm($a->minutos_extras), HorasManutencao::hhmm($total),
                        HorasManutencao::decimal($total), $a->mantenedor?->nome, $a->criadoPor?->nome, $os->centro_custo, $os->centro_custo_solicitante,
                        $a->descricao,
                    ]), ';');
                }
            });
            fclose($saida);
        }, $arquivo, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Texto digitado que começa com = + - @ viraria fórmula no Excel (CSV injection): vai com apóstrofo na frente. */
    private static function celulaSegura(mixed $valor): mixed
    {
        return is_string($valor) && $valor !== '' && in_array($valor[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$valor : $valor;
    }

    private function data(?string $valor, CarbonImmutable $padrao): CarbonImmutable
    {
        try {
            return $valor ? CarbonImmutable::createFromFormat('Y-m-d', $valor, HorasManutencao::fuso())->startOfDay() : $padrao->startOfDay();
        } catch (\Throwable) {
            return $padrao->startOfDay();
        }
    }

    private function mes(?string $valor): CarbonImmutable
    {
        try {
            return $valor ? CarbonImmutable::createFromFormat('Y-m-d', $valor.'-01', HorasManutencao::fuso())->startOfMonth() : CarbonImmutable::now(HorasManutencao::fuso())->startOfMonth();
        } catch (\Throwable) {
            return CarbonImmutable::now(HorasManutencao::fuso())->startOfMonth();
        }
    }
}
