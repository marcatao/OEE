<?php

namespace App\Http\Controllers\Manutencao;

use App\Http\Controllers\Controller;
use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\Mantenedor;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\PlanoPreventiva;
use App\Models\Manutencao\PlanoPreventivaItem;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Maquina;
use App\Services\Manutencao\GeradorPreventivas;
use App\Services\Manutencao\SituacaoPreventiva;
use App\Support\AcessoOs;
use App\Support\CentrosCustoLista;
use App\Support\UnidadePadraoTela;
use App\Support\Unidades;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Ordens de serviço › Preventivas (PAMP): planos com checklist e periodicidade e o calendário anual (meses programados
 * × OS geradas). O sistema gera as OS sozinho (comando os:gerar-preventivas, todo dia) ou pelo botão.
 */
class PlanoPreventivaController extends Controller
{
    /** Teto técnico de itens PREENCHIDOS no checklist de um plano (lista dinâmica; pedido do usuário em 09/12/2026). */
    public const MAX_ITENS = 50;

    /** Tela da unidade padrão (filtros_usuarios), como nas listas de OS e SS. */
    public const TELA = 'os_preventivas';

    public function index(Request $request): View
    {
        $u = $request->user();
        $ano = max(2000, min(2100, $request->integer('ano') ?: (int) now(config('oee.fuso_exibicao'))->year));
        // Unidade (15/12/2026): abas "Todas" + as do login, com "Usar como padrão" (UnidadePadraoTela); vale para o painel e
        // para as duas tabelas. Escolhida uma, os planos dela e os de "Todas"; as OS da unidade.
        $unidades = AcessoOs::unidadesHabilitadas($u);
        $unidadeAba = UnidadePadraoTela::escolhida($u, self::TELA, $unidades, $request->query('unidade'));
        $unidade = $unidadeAba === UnidadePadraoTela::TODAS ? '' : $unidadeAba;
        // Situação do painel (15/12/2026): vale para o painel e para as duas tabelas; padrão "Em aberto + Atrasadas".
        $situacao = array_key_exists((string) $request->query('sit'), SituacaoPreventiva::FILTROS_PAINEL)
            || array_key_exists((string) $request->query('sit'), SituacaoPreventiva::SITUACOES)
            ? (string) $request->query('sit') : SituacaoPreventiva::FILTRO_PADRAO;

        $planos = PlanoPreventiva::naoExcluidas()->when($unidade !== '', fn ($q) => $q->whereIn('unidade', [$unidade, 'ambos']))->with(['maquina' => fn ($q) => $q->withoutGlobalScopes(), 'areaExecutante' => fn ($q) => $q->withoutGlobalScopes(),
            'responsavel' => fn ($q) => $q->withoutGlobalScopes(), 'responsaveis'])->withCount('itens')
            ->orderByDesc('ativo')->orderBy('codigo')->get();

        // OS geradas no ano, por plano e mês (situação para o calendário).
        $ordens = OrdemServico::whereIntegerInRaw('plano_preventiva_id', $planos->pluck('id')->map(fn ($id) => (int) $id)->all())
            ->whereBetween('prevista_para', ["{$ano}-01-01", "{$ano}-12-31"])
            ->get(['id', 'plano_preventiva_id', 'prevista_para', 'status']);
        $calendario = [];
        foreach ($ordens as $os) {
            $calendario[$os->plano_preventiva_id][(int) $os->prevista_para->format('n')][] = $os;
        }

        // Situação na tabela PAMP: só as preventivas com alguma OS do ano nessa situação ("Todas" = todas, até sem OS).
        if ($situacao !== 'todas') {
            $hoje = SituacaoPreventiva::hoje();
            $aceitas = SituacaoPreventiva::situacoesDoFiltro($situacao);
            $comSituacao = $ordens->filter(fn ($os) => in_array(SituacaoPreventiva::de($os, $hoje), $aceitas, true))
                ->pluck('plano_preventiva_id')->map(fn ($id) => (int) $id)->unique()->all();
            // Programação ainda sem OS conta como programada = em aberto (a preventiva recém-cadastrada não some da lista):
            // "P" do calendário (por meses), a próxima data no ano ou, nas outras periodicidades, a preventiva ativa.
            $programada = fn ($p) => $p->ativo && in_array('programada', $aceitas, true)
                && ($p->periodicidade !== 'meses' || ($p->proxima_em && (int) $p->proxima_em->format('Y') === $ano)
                    || collect(range(1, 12))->contains(fn ($m) => empty($calendario[$p->id][$m]) && $p->temNoMes($m)));
            $planos = $planos->filter(fn ($p) => in_array((int) $p->id, $comSituacao, true) || $programada($p))->values();
        }

        // Filtro de mês: só as preventivas com programação ou OS naquele mês do ano exibido.
        $mes = $request->integer('mes');
        $mes = $mes >= 1 && $mes <= 12 ? $mes : 0;
        if ($mes) {
            $planos = $planos->filter(fn ($p) => ! empty($calendario[$p->id][$mes]) || ($p->ativo && $p->temNoMes($mes)))->values();
        }

        return view('manutencao.preventivas.index', compact('planos', 'ano', 'mes', 'calendario', 'unidades', 'unidade', 'unidadeAba', 'situacao')
            + ['unidadePadrao' => UnidadePadraoTela::gravada($u, self::TELA)]
            + $this->ordensDePreventiva($request, $unidade, $situacao));
    }

    /** Grava a unidade padrão da tela de preventivas (a aba que abre primeiro). */
    public function salvarPadrao(Request $request): RedirectResponse
    {
        $u = $request->user();
        $dados = $request->validate(['unidade' => ['required', Rule::in([UnidadePadraoTela::TODAS, ...AcessoOs::unidadesHabilitadas($u)])]]);
        UnidadePadraoTela::salvar($u, self::TELA, $dados['unidade']);

        return redirect()->route('os.preventivas.index', ['unidade' => $dados['unidade']])->with('ok', 'Unidade padrão das preventivas: '
            .($dados['unidade'] === UnidadePadraoTela::TODAS ? 'todas' : (config('oee.unidades')[$dados['unidade']] ?? $dados['unidade'])).'.');
    }

    /**
     * Painel (cards, evolução de 6 meses, status) + seção "OS de preventiva" com os filtros dela (período, área,
     * responsável e centro de custo); unidade e situação vêm do topo. Só o que o usuário pode ver (AcessoOs::filtrar).
     * Situações pela regra única SituacaoPreventiva.
     */
    private function ordensDePreventiva(Request $request, string $unidade, string $situacao): array
    {
        $u = $request->user();
        $f = [
            'sit' => $situacao,
            'de' => $this->data($request->query('de')), 'ate' => $this->data($request->query('ate')),
            'area' => $request->integer('area') ?: null, 'resp' => $request->integer('resp') ?: null,
            'cc' => mb_substr(trim((string) $request->query('cc', '')), 0, 20) ?: null,
        ];
        $base = AcessoOs::filtrar(OrdemServico::query(), $u)->where('ordens_servico.tipo', 'preventiva')->whereNotNull('ordens_servico.plano_preventiva_id')
            ->when($unidade !== '', fn ($q) => $q->where('ordens_servico.unidade', $unidade));
        $painel = SituacaoPreventiva::painel(clone $base);

        $consulta = SituacaoPreventiva::filtrar(clone $base, $f['sit'])
            ->when($f['de'], fn ($q, $d) => $q->where('ordens_servico.prevista_para', '>=', $d))
            ->when($f['ate'], fn ($q, $d) => $q->where('ordens_servico.prevista_para', '<', CarbonImmutable::parse($d)->addDay()->format('Y-m-d')))
            ->when($f['area'], fn ($q, $a) => $q->where('ordens_servico.area_executante_id', $a))
            ->when($f['cc'], fn ($q, $cc) => $q->where('ordens_servico.centro_custo', $cc))
            ->when($f['resp'], fn ($q, $r) => $q->where(fn ($w) => $w->where('ordens_servico.responsavel_id', $r)
                ->orWhereHas('mantenedores', fn ($m) => $m->where('os_mantenedores.id', $r))));
        $ordensPreventiva = SituacaoPreventiva::ordenar($consulta)
            ->with(['plano' => fn ($q) => $q->withoutGlobalScopes(), 'maquina' => fn ($q) => $q->withoutGlobalScopes(),
                'areaExecutante' => fn ($q) => $q->withoutGlobalScopes(), 'mantenedores', 'responsavel'])
            ->paginate(20, ['ordens_servico.*'], 'pagina_os')->withQueryString()->fragment('os-preventiva');

        return [
            'painel' => $painel, 'filtroOs' => $f, 'ordensPreventiva' => $ordensPreventiva,
            'areasFiltro' => AcessoOs::areas(), 'mantenedoresFiltro' => AcessoOs::mantenedores(),
            'centrosFiltro' => CentrosCustoLista::daConsulta(clone $base, 'ordens_servico.centro_custo'),
        ];
    }

    private function data(mixed $valor): ?string
    {
        return is_string($valor) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) && strtotime($valor) ? $valor : null;
    }

    public function create(Request $request): View
    {
        return view('manutencao.preventivas.form', $this->dados(new PlanoPreventiva([
            'ativo' => true, 'periodicidade' => 'meses', 'meses' => '111111111111', 'dia_mes' => 1, 'antecedencia_dias' => 7, 'prioridade' => 'baixa',
        ])));
    }

    public function store(Request $request): RedirectResponse
    {
        $plano = new PlanoPreventiva;
        $this->salvar($request, $plano);

        return redirect()->route('os.preventivas.index')->with('ok', "Preventiva {$plano->codigo} cadastrada. Próxima: ".($plano->proxima_em?->format('d/m/Y') ?? '-').'.');
    }

    public function edit(int $preventiva): View
    {
        return view('manutencao.preventivas.form', $this->dados(PlanoPreventiva::naoExcluidas()->with('itens')->findOrFail($preventiva)));
    }

    public function update(Request $request, int $preventiva): RedirectResponse
    {
        $plano = PlanoPreventiva::naoExcluidas()->findOrFail($preventiva);
        $this->salvar($request, $plano);

        return redirect()->route('os.preventivas.index')->with('ok', "Preventiva {$plano->codigo} atualizada.");
    }

    /**
     * Excluir a preventiva: some da lista e não gera mais OS. Nada é apagado — a linha fica como histórico (com quem
     * excluiu e quando) e as OS já geradas por ela continuam como estão.
     */
    public function destroy(Request $request, int $preventiva): RedirectResponse
    {
        $plano = PlanoPreventiva::naoExcluidas()->findOrFail($preventiva);
        $plano->forceFill(['ativo' => false, 'excluido_em' => now(), 'excluido_por_id' => $request->user()->id])->save();

        return redirect()->route('os.preventivas.index')->with('ok', "Preventiva {$plano->codigo} excluída. As OS já geradas por ela continuam como estão.");
    }

    public function gerar(GeradorPreventivas $gerador): RedirectResponse
    {
        $criadas = $gerador->gerar();

        return back()->with('ok', $criadas ? count($criadas).' OS preventiva(s) gerada(s).' : 'Nenhuma preventiva para gerar agora.');
    }

    private function dados(PlanoPreventiva $plano): array
    {
        return [
            'plano' => $plano,
            'itens' => $plano->exists ? $plano->itens()->orderBy('ordem')->orderBy('id')->get() : collect(),
            // As mesmas da abertura de SS: ativas + inativas do Protheus com "Liberado para SS" = Sim.
            'maquinas' => AcessoOs::maquinasParaChamado(),
            'areas' => $areas = AcessoOs::areas(),
            // Cada mantenedor ativo leva as áreas que atende: a tela mostra só os da área escolhida.
            'mantenedores' => AcessoOs::mantenedores()->each(fn ($m) => $m->setAttribute('areas_atendidas',
                $areas->filter(fn ($a) => AcessoOs::mantenedorAtendeArea($m, $a))->pluck('id')->map(fn ($i) => (int) $i)->values()->all())),
            'responsaveisMarcados' => $plano->exists ? $plano->idsResponsaveis() : [],
            'centros' => AcessoOs::centrosCusto(),
        ];
    }

    private function salvar(Request $request, PlanoPreventiva $plano): void
    {
        $dados = $request->validate([
            'unidade' => Unidades::regras($request->user(), $plano->exists ? $plano->unidade : null),
            'codigo' => ['required', 'string', 'max:20', Rule::unique('os_planos_preventiva', 'codigo')->ignore($plano->id)],
            'descricao' => ['required', 'string', 'max:200'],
            'maquina_id' => ['nullable', 'integer', Rule::exists('maquinas', 'id')],
            'area_executante_id' => ['required', 'integer', Rule::exists('os_areas_executantes', 'id')],
            'responsaveis' => ['required', 'array', 'min:1'], 'responsaveis.*' => ['integer', Rule::exists('os_mantenedores', 'id')],
            'centro_custo' => ['nullable', 'string', 'max:20'],
            'prioridade' => ['required', Rule::in(array_keys(SolicitacaoServico::PRIORIDADES))],
            'periodicidade' => ['required', Rule::in(array_keys(PlanoPreventiva::PERIODICIDADES))],
            'meses' => ['array'], 'meses.*' => ['integer', 'between:1,12'],
            'dia_mes' => ['nullable', 'integer', 'between:1,28'],
            'proxima_em' => ['nullable', 'date'],
            'antecedencia_dias' => ['nullable', 'integer', 'between:0,90'],
            'duracao_prevista_min' => ['nullable', 'integer', 'between:1,100000'],
            'ativo' => ['required', 'boolean'],
            'itens' => ['array'], 'itens.*.id' => ['nullable', 'integer'], 'itens.*.descricao' => ['nullable', 'string', 'max:300'],
            'itens.*.ativo' => ['nullable', 'boolean'],
        ], [
            'codigo.required' => 'Informe o código da preventiva.', 'codigo.unique' => 'Já existe uma preventiva com esse código.',
            'descricao.required' => 'Informe a descrição.', 'area_executante_id.required' => 'Escolha a área executante.',
            'responsaveis.required' => 'Escolha pelo menos um mantenedor responsável pela preventiva.',
        ]);
        // Máquina e área: só as que o usuário enxerga (escopo de unidade; a que o plano já tinha continua valendo) —
        // sem isso, um id de outra unidade gerava OS cruzando as unidades.
        if (! empty($dados['maquina_id']) && (int) $dados['maquina_id'] !== (int) $plano->maquina_id
            && ! Maquina::whereKey((int) $dados['maquina_id'])->exists()) {
            back()->withErrors(['maquina_id' => 'Máquina não encontrada.'])->withInput()->throwResponse();
        }
        if ((int) $dados['area_executante_id'] !== (int) $plano->area_executante_id
            && ! AcessoOs::areas()->contains(fn ($a) => (int) $a->id === (int) $dados['area_executante_id'])) {
            back()->withErrors(['area_executante_id' => 'Área executante não encontrada.'])->withInput()->throwResponse();
        }
        // Máquina: a mesma regra da SS (a que o plano já tinha continua valendo).
        $maquina = ! empty($dados['maquina_id']) ? Maquina::withoutGlobalScopes()->find($dados['maquina_id']) : null;
        if ($maquina && (int) $maquina->id !== (int) $plano->maquina_id && ! $maquina->liberadaParaChamado()) {
            back()->withErrors(['maquina_id' => 'Esta máquina está inativa e não está liberada para SS.'])->withInput()->throwResponse();
        }
        // Centro de custo: com máquina, o dela (sempre); sem máquina (serviço geral), obrigatório e do cadastro.
        $dados['centro_custo'] = $maquina ? (trim((string) $maquina->centro_custo) ?: null) : trim((string) ($dados['centro_custo'] ?? ''));
        if (! $maquina) {
            if ($dados['centro_custo'] === '') {
                back()->withErrors(['centro_custo' => 'Sem máquina (serviço geral), informe o centro de custo.'])->withInput()->throwResponse();
            }
            if (! AcessoOs::centrosCusto()->contains(fn ($c) => $c->codigo() === $dados['centro_custo'])
                && $dados['centro_custo'] !== trim((string) $plano->centro_custo)) {
                back()->withErrors(['centro_custo' => 'Centro de custo não encontrado.'])->withInput()->throwResponse();
            }
        }
        // Responsáveis: mantenedores ATIVOS que atendem a área escolhida (os que a preventiva já tinha continuam valendo).
        $area = AreaExecutante::withoutGlobalScopes()->find($dados['area_executante_id']);
        $jaEram = $plano->exists ? $plano->idsResponsaveis() : [];
        $ids = array_values(array_unique(array_map('intval', $dados['responsaveis'])));
        $mantenedores = Mantenedor::withoutGlobalScopes()->with('areas')->whereIn('id', $ids)->get()->keyBy('id');
        foreach ($ids as $id) {
            $m = $mantenedores->get($id);
            if (in_array($id, $jaEram, true)) {
                continue;
            }
            if (! $m || ! $m->ativo || ! AcessoOs::mantenedorAtendeArea($m, $area)) {
                back()->withErrors(['responsaveis' => ($m?->nomeExibicao() ?? "Mantenedor #{$id}").' não é mantenedor ativo da área executante escolhida.'])
                    ->withInput()->throwResponse();
            }
        }
        $dados['responsaveis'] = $ids;
        $marcados = array_map('intval', $dados['meses'] ?? []);
        $mascara = implode('', array_map(fn ($m) => in_array($m, $marcados, true) ? '1' : '0', range(1, 12)));
        $preenchidos = collect($dados['itens'] ?? [])->filter(fn ($l) => trim((string) ($l['descricao'] ?? '')) !== '')->count();
        if ($preenchidos > self::MAX_ITENS) {
            back()->withErrors(['itens' => 'O checklist aceita até '.self::MAX_ITENS.' itens.'])->withInput()->throwResponse();
        }
        if ($dados['periodicidade'] === 'meses' && ! str_contains($mascara, '1')) {
            back()->withErrors(['meses' => 'Marque pelo menos um mês.'])->withInput()->throwResponse();
        }
        if ($dados['periodicidade'] !== 'meses' && empty($dados['proxima_em'])) {
            back()->withErrors(['proxima_em' => 'Informe a data da primeira preventiva (define o dia da semana).'])->withInput()->throwResponse();
        }

        DB::transaction(function () use ($plano, $dados, $mascara) {
            $mudouProgramacao = ! $plano->exists || $plano->periodicidade !== $dados['periodicidade'] || $plano->meses !== $mascara
                || (int) $plano->dia_mes !== (int) ($dados['dia_mes'] ?? 1);
            $plano->fill([
                'unidade' => $dados['unidade'], 'codigo' => mb_strtoupper(trim($dados['codigo'])), 'descricao' => $dados['descricao'],
                'maquina_id' => $dados['maquina_id'] ?? null, 'area_executante_id' => $dados['area_executante_id'],
                'responsavel_id' => $dados['responsaveis'][0], 'centro_custo' => $dados['centro_custo'], 'prioridade' => $dados['prioridade'],
                'periodicidade' => $dados['periodicidade'], 'meses' => $mascara, 'dia_mes' => (int) ($dados['dia_mes'] ?? 1),
                'antecedencia_dias' => (int) ($dados['antecedencia_dias'] ?? 7), 'duracao_prevista_min' => $dados['duracao_prevista_min'] ?? null,
                'ativo' => (bool) $dados['ativo'],
            ]);
            if (! empty($dados['proxima_em'])) {
                $plano->proxima_em = $dados['proxima_em'];
            } elseif ($mudouProgramacao) {
                $plano->proxima_em = null;
                $plano->proxima_em = GeradorPreventivas::proximaData($plano, CarbonImmutable::now(config('oee.fuso_exibicao'))->subDay()->startOfDay());
            }
            $plano->save();
            $plano->definirResponsaveis($dados['responsaveis']);

            $ordem = 0;
            foreach ($dados['itens'] ?? [] as $linha) {
                $texto = trim((string) ($linha['descricao'] ?? ''));
                $item = ! empty($linha['id']) ? PlanoPreventivaItem::where('plano_preventiva_id', $plano->id)->find($linha['id']) : null;
                if ($texto === '' && ! $item) {
                    continue;
                }
                $item ??= new PlanoPreventivaItem(['plano_preventiva_id' => $plano->id]);
                $item->fill(['descricao' => $texto !== '' ? $texto : $item->descricao, 'ordem' => $ordem += 10,
                    'ativo' => $texto !== '' && (bool) ($linha['ativo'] ?? true)])->save();
            }
        });
    }
}
