<?php

namespace App\Http\Controllers\Manutencao;

use App\Http\Controllers\Controller;
use App\Models\CentroCusto;
use App\Models\Compras\PedidoCompra;
use App\Models\InventarioTi\ItemTi;
use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\ComponenteOs;
use App\Models\Manutencao\Mantenedor;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Maquina;
use App\Models\Usuario;
use App\Services\Compras\PedidoCompraMuro;
use App\Services\Estoque\EstoqueOrdemServico;
use App\Services\Manutencao\ComponentesOrdemServico;
use App\Services\Manutencao\CustoOrdemServico;
use App\Services\Manutencao\FluxoOrdemServico;
use App\Services\Manutencao\HorasManutencao;
use App\Services\Manutencao\SsAutomatica;
use App\Support\AcessoOs;
use App\Support\UnidadePadraoTela;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Ordens de serviço › OS: fila da manutenção (por unidade), detalhe com apontamentos de horas, materiais, checklist e
 * histórico; mudanças de status, aceite do solicitante e impressão para assinatura.
 */
class OrdemServicoController extends Controller
{
    /** Status "em aberto" (filtro padrão da fila). */
    public const EM_ABERTO = ['aberta', 'em_execucao', 'aguardando_material', 'aguard_solicitante', 'concluida'];

    public function __construct(private FluxoOrdemServico $fluxo) {}

    /** Tela da unidade padrão da lista de OS (filtros_usuarios). */
    public const TELA = 'os_ordens';

    /** Colunas que ordenam pelo título (04/12/2026); vazio = a fila (prioridade e número). */
    public const ORDENAVEIS = ['numero', 'titulo', 'solicitante', 'maquina', 'area', 'emitida', 'prioridade', 'situacao'];

    public function index(Request $request): View
    {
        $u = $request->user();
        // Unidade: abas "Todas" + as habilitadas nos perfis do usuário; sem escolha, a padrão gravada (como no Painel).
        $unidades = AcessoOs::unidadesHabilitadas($u);
        $f = [
            'status' => (string) $request->input('status', 'em_aberto'),
            'tipo' => (string) $request->input('tipo', ''),
            'maquina' => $request->integer('maquina') ?: null,
            // Item do inventário de TI (14/12/2026; link "OS abertas" do inventário): vale também para os chips.
            'item_ti' => $request->integer('item_ti') ?: null,
            'responsavel' => $request->integer('responsavel') ?: null,
            'busca' => trim((string) $request->input('busca', '')),
            'unidade' => UnidadePadraoTela::escolhida($u, self::TELA, $unidades, $request->query('unidade')),
            'de' => (string) $request->input('de', ''),
            'ate' => (string) $request->input('ate', ''),
            // Centro de custo (21/12/2026): só na aba Ferramentaria.
            'cc' => trim((string) $request->input('cc', '')),
        ];
        $ferramentaria = $f['unidade'] === 'ferramentaria';
        if (! $ferramentaria) {
            $f['cc'] = '';
        }
        $ordenar = in_array($request->query('ordenar'), self::ORDENAVEIS, true) ? (string) $request->query('ordenar') : '';
        $direcao = $request->query('direcao') === 'desc' ? 'desc' : 'asc';
        $porUnidade = $f['unidade'] !== UnidadePadraoTela::TODAS;
        // Datas: emissão da OS, no fuso local.
        $de = $this->data($f['de']);
        $ate = $this->data($f['ate']);
        $f['de'] = $de?->format('Y-m-d') ?? '';
        $f['ate'] = $ate?->format('Y-m-d') ?? '';
        // Unidade e período valem também para os totais das abas de situação.
        $base = fn () => AcessoOs::filtrar(OrdemServico::query(), $u)
            ->when($porUnidade, fn ($q) => $q->where('ordens_servico.unidade', $f['unidade']))
            ->when($de, fn ($q) => $q->where('ordens_servico.criado_em', '>=', $de->startOfDay()->utc()))
            ->when($ate, fn ($q) => $q->where('ordens_servico.criado_em', '<', $ate->addDay()->startOfDay()->utc()))
            // Item de TI: na OS ou só na SS de origem (21/12/2026, mesma regra do "OS abertas" do inventário).
            ->when($f['item_ti'], fn ($q, $i) => $q->where(fn ($w) => $w->where('ordens_servico.item_ti_id', $i)
                ->orWhere(fn ($s) => $s->whereNull('ordens_servico.item_ti_id')->whereIn('ordens_servico.solicitacao_id',
                    SolicitacaoServico::withoutGlobalScopes()->select('solicitacoes_servico.id')->where('solicitacoes_servico.item_ti_id', $i)))))
            ->when($f['cc'] !== '', fn ($q) => $q->where('ordens_servico.centro_custo', $f['cc']));
        $consulta = $base()
            ->with(['maquina' => fn ($q) => $q->withoutGlobalScopes(), 'ferramenta', 'itemTi', 'ativoManutencao', 'local', 'areaExecutante' => fn ($q) => $q->withoutGlobalScopes(),
                'responsavel' => fn ($q) => $q->withoutGlobalScopes()->with('usuario'), 'mantenedores.usuario', 'solicitante']);
        if ($f['status'] === 'em_aberto') {
            $consulta->whereIn('status', self::EM_ABERTO);
        } elseif ($f['status'] === 'abertas') {
            // "OS abertas" do inventário de TI (21/12/2026): sem a concluída aguardando avaliação.
            $consulta->whereIn('status', OrdemServico::STATUS_ABERTOS);
        } elseif (isset(OrdemServico::STATUS[$f['status']])) {
            $consulta->where('status', $f['status']);
        }
        if (isset(SolicitacaoServico::TIPOS_TODOS[$f['tipo']])) {
            $consulta->where('tipo', $f['tipo']);
        }
        if ($f['maquina']) {
            $consulta->where('maquina_id', $f['maquina']);
        }
        if ($f['responsavel']) {
            $consulta->where(fn ($q) => $q->where('responsavel_id', $f['responsavel'])
                ->orWhereHas('mantenedores', fn ($m) => $m->where('os_mantenedores.id', $f['responsavel'])));
        }
        if ($f['busca'] !== '') {
            $numero = (int) preg_replace('/\D/', '', $f['busca']);
            $consulta->where(fn ($q) => $q->where('descricao', 'like', '%'.$f['busca'].'%')->orWhere('titulo', 'like', '%'.$f['busca'].'%')
                ->when($numero > 0, fn ($q) => $q->orWhere('ordens_servico.id', $numero)->orWhere('solicitacao_id', $numero)));
        }
        $totais = $base()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        self::ordenar($consulta, 'ordens_servico', $ordenar, $direcao);
        $ordens = $consulta->paginate(30)->withQueryString();
        // Coluna "Status" da aba Ferramentaria (21/12/2026): média do % dos componentes da OS (sem os cancelados).
        $andamento = $ferramentaria && $ordens->isNotEmpty() ? ComponenteOs::validos()->where('situacao', '<>', 'cancelado')
            ->whereIntegerInRaw('ordem_servico_id', $ordens->pluck('id')->map(fn ($id) => (int) $id)->all())
            ->selectRaw('ordem_servico_id, avg(percentual) as media')->groupBy('ordem_servico_id')->pluck('media', 'ordem_servico_id')
            ->mapWithKeys(fn ($m, $id) => [(int) $id => (int) round((float) $m)])->all() : [];

        return view('manutencao.ordens.index', [
            'ordens' => $ordens,
            'ferramentaria' => $ferramentaria,
            'andamento' => $andamento,
            'centros' => $ferramentaria ? AcessoOs::centrosCusto() : collect(),
            'f' => $f,
            'itemFiltro' => $f['item_ti'] ? ItemTi::withoutGlobalScopes()->find($f['item_ti']) : null,
            'totais' => $totais,
            'maquinas' => AcessoOs::maquinasParaChamado(),
            'mantenedores' => AcessoOs::mantenedores(),
            'unidades' => $unidades,
            'unidadePadrao' => UnidadePadraoTela::gravada($u, self::TELA),
            'ordenar' => $ordenar,
            'direcao' => $direcao,
        ]);
    }

    /** Grava a unidade padrão da lista de OS (a aba que abre primeiro). */
    public function salvarPadrao(Request $request): RedirectResponse
    {
        $u = $request->user();
        $dados = $request->validate(['unidade' => ['required', Rule::in([UnidadePadraoTela::TODAS, ...AcessoOs::unidadesHabilitadas($u)])]]);
        UnidadePadraoTela::salvar($u, self::TELA, $dados['unidade']);

        return redirect()->route('os.ordens.index', ['unidade' => $dados['unidade']])->with('ok', 'Unidade padrão da lista de OS: '
            .($dados['unidade'] === UnidadePadraoTela::TODAS ? 'todas' : (config('oee.unidades')[$dados['unidade']] ?? $dados['unidade'])).'.');
    }

    /**
     * Ordenação das listas de OS e de SS pelo título da coluna (mesma regra nas duas; $t = tabela). Sem coluna: a fila
     * (prioridade alta primeiro, depois o número mais novo).
     */
    public static function ordenar($consulta, string $t, string $coluna, string $direcao): void
    {
        $prioridade = "CASE {$t}.prioridade WHEN 'urgente' THEN 0 WHEN 'alta' THEN 1 WHEN 'media' THEN 2 ELSE 3 END";
        match ($coluna) {
            'numero' => $consulta->orderBy("{$t}.id", $direcao),
            'titulo' => $consulta->orderBy("{$t}.titulo", $direcao),
            'solicitante' => $consulta->orderBy(Usuario::select('nome')->whereColumn('usuarios.id', "{$t}.solicitante_id"), $direcao),
            'maquina' => $consulta->orderBy(Maquina::withoutGlobalScopes()->select('nome')->whereColumn('maquinas.id', "{$t}.maquina_id"), $direcao),
            'area' => $consulta->orderBy(AreaExecutante::withoutGlobalScopes()->select('nome')->whereColumn('os_areas_executantes.id', "{$t}.area_executante_id"), $direcao),
            'emitida' => $consulta->orderBy("{$t}.criado_em", $direcao),
            // Crescente = a mais urgente primeiro (alta antes de baixa).
            'prioridade' => $consulta->orderByRaw("{$prioridade} {$direcao}"),
            'situacao' => $consulta->orderBy("{$t}.status", $direcao),
            default => $consulta->orderByRaw($prioridade),
        };
        $consulta->orderByDesc("{$t}.id");
    }

    /** "AAAA-MM-DD" do filtro => início do dia no fuso local (inválida = sem filtro). */
    private function data(string $valor): ?CarbonImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
            return null;
        }
        $data = CarbonImmutable::createFromFormat('Y-m-d', $valor, HorasManutencao::fuso());

        return $data && $data->format('Y-m-d') === $valor ? $data->startOfDay() : null;
    }

    public function show(Request $request, int $ordem): View
    {
        $os = $this->buscar($request, $ordem);
        $u = $request->user();

        $historico = $os->historicoCompleto()->with('usuario')->orderByDesc('criado_em')->orderByDesc('id')->get();
        $materiais = $os->materiais()->with('criadoPor')->orderBy('id')->get();
        // Pedidos de compra da OS, com a situação lida agora na tabela muro do Protheus.
        $pedidos = PedidoCompra::with(['itens', 'criadoPor'])->where('ordem_servico_id', $os->id)->orderByDesc('id')->get();
        $muroOk = app(PedidoCompraMuro::class)->atualizarSemFalhar($pedidos);
        $this->fluxo->garantirChecklistDoPlano($os); // itens incluídos no plano depois que a OS foi gerada
        $adminDaUnidade = AcessoOs::ehAdminDa($u, $os->unidade);
        $estoqueOs = app(EstoqueOrdemServico::class);

        return view('manutencao.ordens.show', [
            'os' => $os,
            'marcos' => $this->marcos($os, $historico),
            // SQL Server ignora os espaços à direita do código do Protheus na comparação.
            'ccDescricao' => $os->centro_custo ? CentroCusto::withoutGlobalScope('unidade')->where('ctt_custo', trim((string) $os->centro_custo))->first()?->descricao() : null,
            'apontamentos' => $os->apontamentos()->with(['mantenedor' => fn ($q) => $q->withoutGlobalScopes(), 'criadoPor', 'componenteOs.componente'])->orderBy('inicio')->get(),
            'materiais' => $materiais,
            'pedidos' => $pedidos,
            'muroOk' => $muroOk,
            'custo' => CustoOrdemServico::resumo($os, $pedidos, $materiais, $estoqueOs->custo($os)),
            // Quadro "Estoque" (consumíveis; regra única EstoqueOrdemServico, a mesma do app).
            'itensEstoque' => $estoqueOs->itens($os),
            'produtosEstoque' => $estoqueOs->podeMexer($u, $os) ? $estoqueOs->produtosParaOs($os) : collect(),
            'podeEstoque' => $estoqueOs->podeMexer($u, $os),
            'podeAdministrarPedidos' => $adminDaUnidade,
            'podeGerarPedido' => $adminDaUnidade && $os->estaAberta(),
            'centrosPedido' => $adminDaUnidade && $os->estaAberta() ? AcessoOs::centrosCusto() : collect(),
            'checklist' => $os->checklist()->with('respondidoPor')->orderBy('ordem')->orderBy('id')->get(),
            'historico' => $historico,
            'acoes' => FluxoOrdemServico::acoesPossiveis($os),
            // O que impede concluir (apontamento RODANDO de outra pessoa, componentes): aviso junto do botão; mantenedor
            // vinculado sem apontamento é só informativo (18/12/2026).
            'impedimentosConcluir' => $os->estaAberta() ? $this->fluxo->impedimentosConcluir($os) : [],
            'avisosConcluir' => $os->estaAberta() ? $this->fluxo->avisosConcluir($os) : [],
            'mantenedores' => AcessoOs::mantenedoresDaArea($os),
            // "Mantenedores da área" (Salvar mantenedores): todos os ativos da unidade da OS (21/12/2026).
            'mantenedoresParaIncluir' => AcessoOs::mantenedoresDaUnidade($os),
            'meuMantenedor' => AcessoOs::mantenedorDo($u),
            'podeAprovar' => AcessoOs::podeAprovar($u, $os),
            'podeExecutar' => AcessoOs::podeExecutar($u, $os),
            'podeCancelar' => AcessoOs::podeCancelar($u, $os),
            'podeAvaliar' => AcessoOs::podeAvaliar($u, $os),
            // Áreas executantes da unidade da OS (e de "Todas") para informar quem atendeu ao concluir.
            'areasConclusao' => $this->areasDaOs($os),
            // Avaliada (encerrada): nota, comentário e a assinatura feita no aplicativo (se houver). Concluída de novo depois
            // de uma avaliação Ruim ainda espera a nova avaliação.
            'avaliada' => $os->status === 'encerrada' && $os->avaliacao !== null,
            'assinatura' => $os->status === 'encerrada' ? $os->assinaturaDaAvaliacao() : null,
            'editavel' => $os->estaAberta(),
            // Interações (mensagens e anexos) e histórico juntos, em ordem cronológica, como uma conversa só.
            'conversa' => self::conversa($os->interacoes()->with(['usuario', 'anexos'])->orderBy('id')->get(), $historico),
            'limiteAnexoKb' => InteracaoController::limiteKb(),
            // Compras no Protheus (pedido/solicitação pela tabela muro): fora da tela da OS por enquanto (04/12/2026).
            'comprasProtheus' => (bool) config('oee.os_compras_protheus', false),
        ] + $this->dadosComponentes($os, $u));
    }

    /** Box "Componentes" (04/12/2026; só no portal): componentes da OS, horas de cada um e o que dá para escolher. */
    private function dadosComponentes(OrdemServico $os, $u): array
    {
        $componentes = $os->componentes()->with(['componente', 'criadoPor'])->get()
            ->sortBy(fn ($c) => [$c->situacao === 'andamento' ? 0 : 1, array_search($c->prioridade, array_keys(ComponenteOs::PRIORIDADES), true),
                $c->prazo?->format('Y-m-d') ?? '9999-12-31', $c->id])->values();
        $pode = ComponentesOrdemServico::podeGerir($u, $os);

        return [
            'componentesOs' => $componentes,
            'horasComponentes' => ComponentesOrdemServico::horas($os, $componentes),
            'podeGerirComponentes' => $pode,
            'componentesDisponiveis' => $pode ? ComponentesOrdemServico::disponiveis($os)
                ->reject(fn ($c) => $componentes->contains('componente_id', $c->id))->values() : collect(),
            'mantenedoresUnidade' => $pode ? ComponentesOrdemServico::mantenedoresDaUnidade($os) : collect(),
        ];
    }

    public function imprimir(Request $request, int $ordem): View
    {
        $os = $this->buscar($request, $ordem);

        return view('manutencao.ordens.imprimir', [
            'os' => $os,
            'apontamentos' => $os->apontamentos()->with(['mantenedor' => fn ($q) => $q->withoutGlobalScopes()])->orderBy('inicio')->get(),
            'materiais' => $os->materiais()->where('status', '<>', 'cancelado')->orderBy('id')->get(),
            'checklist' => $os->checklist()->orderBy('ordem')->orderBy('id')->get(),
            'assinatura' => $os->status === 'encerrada' ? $os->assinaturaDaAvaliacao() : null,
        ]);
    }

    /**
     * Máquina parada / voltou a funcionar: único dado da OS que ainda muda depois de emitida (com a OS aberta), por quem
     * atende a OS. O resto da OS não se altera (os dados foram revisados na aprovação da SS).
     */
    public function maquinaParada(Request $request, int $ordem): RedirectResponse
    {
        $os = $this->buscar($request, $ordem);
        AcessoOs::exigirAberta($os);
        abort_unless(AcessoOs::podeExecutar($request->user(), $os), 403, 'Esta OS não é de uma área executante que você atende.');
        $parada = $request->boolean('maquina_parada');
        if ($parada !== (bool) $os->maquina_parada) {
            $os->forceFill(['maquina_parada' => $parada])->save();
            $this->fluxo->registrar($os, null, 'maquina_parada', $os->status, $os->status, $parada ? 'Máquina parada' : 'Máquina voltou a funcionar', $request->user());
        }

        return back()->with('ok', $parada ? 'OS marcada com máquina parada.' : 'Máquina marcada como funcionando.');
    }

    /** Distribui a OS para um ou mais mantenedores (nenhum = definir depois). */
    public function distribuir(Request $request, int $ordem): RedirectResponse
    {
        $os = $this->buscar($request, $ordem);
        AcessoOs::exigirAberta($os);
        abort_unless(AcessoOs::podeAprovar($request->user(), $os), 403, 'Esta OS não é de uma área executante que você atende.');
        $dados = $request->validate(['mantenedores' => ['nullable', 'array'], 'mantenedores.*' => ['integer', Rule::exists('os_mantenedores', 'id')]]);
        // Quem já apontou horas na OS não sai dela (mesma regra do "Remover" e do app).
        $ficam = array_map('intval', $dados['mantenedores'] ?? []);
        $comApontamento = $os->apontamentos()->pluck('mantenedor_id')->map(fn ($i) => (int) $i)->unique()->all();
        if ($saem = array_diff($comApontamento, $ficam)) {
            $motivos = Mantenedor::withoutGlobalScopes()->whereIn('id', $saem)->get()
                ->map(fn ($m) => $m->nomeExibicao().' '.FluxoOrdemServico::motivoNaoRemover($os, (int) $m->id))->join(' ');
            throw ValidationException::withMessages(['mantenedores' => $motivos]);
        }
        // 21/12/2026: quem ENTRA precisa ser mantenedor ativo da unidade da OS (de qualquer área).
        $jaNaOs = $os->mantenedores()->pluck('os_mantenedores.id')->map(fn ($i) => (int) $i)->all();
        $podem = AcessoOs::mantenedoresDaUnidade($os)->pluck('id')->map(fn ($i) => (int) $i)->all();
        if (array_diff($ficam, $jaNaOs, $podem)) {
            throw ValidationException::withMessages(['mantenedores' => 'Escolha mantenedores ativos da unidade desta OS.']);
        }
        $os->atribuirMantenedores($dados['mantenedores'] ?? []);
        $nomes = $os->mantenedores()->with('usuario')->get()->map->nomeExibicao()->join(', ');
        $this->fluxo->registrar($os, null, 'distribuida', $os->status, $os->status, 'Mantenedores: '.($nomes ?: 'definir depois'), $request->user());

        return back()->with('ok', 'Mantenedores atualizados.');
    }

    /** "Remover" um mantenedor da OS que ainda não apontou horas nela (FluxoOrdemServico::removerMantenedor). */
    public function removerMantenedor(Request $request, int $ordem, int $mantenedor): RedirectResponse
    {
        $os = $this->buscar($request, $ordem);
        AcessoOs::exigirAberta($os);
        abort_unless(AcessoOs::podeExecutar($request->user(), $os), 403, 'Esta OS não é de uma área executante que você atende.');
        $m = Mantenedor::withoutGlobalScopes()->findOrFail($mantenedor);
        $this->fluxo->removerMantenedor($os, $m, $request->user());

        return back()->with('ok', "{$m->nomeExibicao()} foi removido da OS.");
    }

    public function acao(Request $request, int $ordem): RedirectResponse
    {
        $os = $this->buscar($request, $ordem);
        // "iniciar" não vem da tela: a OS entra em atendimento no primeiro apontamento de horas (FluxoOrdemServico::iniciarApontamento).
        $dados = $request->validate(['acao' => ['required', Rule::in(array_diff(array_keys(FluxoOrdemServico::ACOES), ['iniciar']))],
            'observacao' => ['nullable', 'string', 'max:2000'],
            // "Data/hora da conclusão" (21/12/2026): hora LOCAL do campo; as regras ficam em FluxoOrdemServico::conferirDataConclusao.
            'concluida_em' => ['nullable', 'date_format:Y-m-d\TH:i']],
            ['concluida_em.date_format' => 'Informe a data e a hora da conclusão.']);
        if ($dados['acao'] !== 'reabrir') {
            AcessoOs::exigirAberta($os);
        }
        if (in_array($dados['acao'], ['cancelar', 'reabrir'], true)) {
            abort_unless(AcessoOs::podeCancelar($request->user(), $os), 403, 'Só o autor da solicitação ou o administrador da área pode cancelar ou reabrir.');
        } else {
            abort_unless(AcessoOs::podeExecutar($request->user(), $os), 403, 'Esta OS não é de uma área executante que você atende.');
        }
        if ($dados['acao'] === 'concluir') {
            $this->definirAreaNaConclusao($request, $os);
        }
        $concluidaEm = $dados['acao'] === 'concluir' && ! empty($dados['concluida_em'])
            ? CarbonImmutable::createFromFormat('Y-m-d\TH:i', $dados['concluida_em'], config('oee.fuso_exibicao'))->utc() : null;
        $this->fluxo->executarAcao($os, $dados['acao'], $request->user(), $dados['observacao'] ?? null, $concluidaEm);

        return redirect()->route('os.ordens.show', $os)->with('ok', 'OS '.mb_strtolower(OrdemServico::STATUS[$os->status]).'.');
    }

    /** Avaliação do solicitante (Excelente, Boa ou Ruim — Ruim reabre a OS e pede o motivo). */
    public function avaliar(Request $request, int $ordem): RedirectResponse
    {
        $os = $this->buscar($request, $ordem);
        $u = $request->user();
        abort_unless($os->status !== 'concluida' || AcessoOs::podeAvaliar($u, $os), 403,
            $os->automatica && SsAutomatica::solicitanteEhIot($os->solicitante_id)
                ? 'OS aberta pelo IoT: quem avalia é o administrador da unidade.' : 'Só quem solicitou o serviço pode avaliar a OS.');
        $dados = $request->validate(['avaliacao' => ['required', Rule::in(array_keys(OrdemServico::AVALIACOES))], 'observacao' => ['nullable', 'string', 'max:500'],
            'origem' => ['nullable', Rule::in(['teams'])]],
            ['avaliacao.required' => 'Escolha Excelente, Boa ou Ruim.']);
        $this->fluxo->avaliar($os, $u, $dados['avaliacao'], $dados['observacao'] ?? null, $dados['origem'] ?? null);

        return redirect()->route('os.ordens.show', $os)->with('ok', $dados['avaliacao'] === 'ruim'
            ? 'Avaliação registrada: a OS voltou para a manutenção com o seu motivo.'
            : 'Obrigado! Avaliação registrada e OS encerrada.');
    }

    public function checklist(Request $request, int $ordem): RedirectResponse
    {
        $os = $this->buscar($request, $ordem);
        AcessoOs::exigirAberta($os);
        abort_unless(AcessoOs::podeExecutar($request->user(), $os), 403, 'Esta OS não é de uma área executante que você atende.');
        $dados = $request->validate(['resposta' => ['array'], 'resposta.*' => ['nullable', Rule::in(['ok', 'nok', 'na'])],
            'observacao' => ['array'], 'observacao.*' => ['nullable', 'string', 'max:300']]);
        // A tela manda o checklist inteiro: item sem resposta = limpo.
        $respostas = $os->checklist->mapWithKeys(fn ($item) => [(int) $item->id => [
            'resposta' => $dados['resposta'][$item->id] ?? null, 'observacao' => $dados['observacao'][$item->id] ?? null,
        ]])->all();
        $this->fluxo->responderChecklist($os, $respostas, $request->user());

        return back()->with('ok', 'Checklist salvo.');
    }

    /**
     * Linha do tempo da OS: abertura da SS → aprovação → início do atendimento → conclusão → avaliação, com quem fez e o
     * tempo desde a etapa anterior (lida do histórico, que guarda tudo; as datas da OS completam as antigas).
     *
     * @return list<array{rotulo: string, quando: ?CarbonInterface, quem: ?string, detalhe: ?string}>
     */
    /** Áreas executantes ativas da unidade da OS (e as de "Todas"), mais a atual da OS. */
    private function areasDaOs(OrdemServico $os): Collection
    {
        $areas = AreaExecutante::withoutGlobalScopes()->where('ativo', true)->whereIn('unidade', [$os->unidade, 'ambos'])->orderBy('nome')->get();
        if ($os->areaExecutante && ! $areas->contains('id', $os->area_executante_id)) {
            $areas->prepend($os->areaExecutante);
        }

        return $areas;
    }

    /**
     * Concluir exige a área executante que atendeu (vem a da OS; pode corrigir para outra da mesma unidade). Mudou:
     * grava na OS e no histórico (os tempos e as metas do painel são por área).
     */
    private function definirAreaNaConclusao(Request $request, OrdemServico $os): void
    {
        $request->mergeIfMissing(['area_executante_id' => $os->area_executante_id]);
        $id = (int) $request->validate(['area_executante_id' => ['required', 'integer']],
            ['area_executante_id.required' => 'Informe a área executante que atendeu para concluir a OS.'])['area_executante_id'];
        $area = $this->areasDaOs($os)->firstWhere('id', $id);
        if (! $area) {
            throw ValidationException::withMessages(['area_executante_id' => 'Escolha uma área executante da unidade da OS para concluir.']);
        }
        if ((int) $os->area_executante_id !== $area->id) {
            $antes = $os->areaExecutante?->nome;
            $os->forceFill(['area_executante_id' => $area->id])->save();
            $this->fluxo->registrar($os, null, 'alterada', $os->status, $os->status, "Área executante na conclusão: {$antes} → {$area->nome}.", $request->user());
        }
    }

    /**
     * Mensagens e eventos do histórico numa lista só, do mais antigo para o mais novo (no mesmo instante, o evento
     * vem antes da mensagem). @return Collection<int, array{tipo: string, item: mixed}>
     */
    /** Mensagens e histórico da OS em ordem (a mesma conversa no portal e no app). */
    public static function conversa(Collection $interacoes, Collection $historico): Collection
    {
        return $interacoes->map(fn ($m) => ['tipo' => 'mensagem', 'item' => $m])
            ->concat($historico->map(fn ($h) => ['tipo' => 'evento', 'item' => $h]))
            ->sortBy(fn ($l) => [$l['item']->criado_em?->getTimestamp() ?? 0, $l['tipo'] === 'evento' ? 0 : 1, $l['item']->id])
            ->values();
    }

    private function marcos(OrdemServico $os, $historico): array
    {
        $cronologico = $historico->sortBy(fn ($h) => [$h->criado_em?->getTimestamp(), $h->id])->values();
        $primeiro = fn (array $acoes) => $cronologico->first(fn ($h) => in_array($h->acao, $acoes, true));
        $ultimo = fn (array $acoes) => $cronologico->last(fn ($h) => in_array($h->acao, $acoes, true));

        $abertura = $primeiro(['aberta', 'gerada_preventiva']);
        $aprovacao = $primeiro(['aprovada']);
        $inicio = $primeiro(['iniciar']);
        $conclusao = $ultimo(['concluir']);
        $avaliacao = $ultimo(['avaliada', 'avaliada_ruim', 'aceite']);
        $preventiva = $os->plano_preventiva_id !== null;

        $marcos = [
            ['rotulo' => $preventiva ? 'OS gerada (PAMP)' : 'SS aberta', 'quando' => $abertura?->criado_em ?? $os->solicitacao?->criado_em ?? $os->criado_em,
                'quem' => $abertura?->usuario?->nome ?? $os->solicitante?->nome, 'detalhe' => null],
            ['rotulo' => $preventiva ? 'Programada para' : 'Aprovada', 'quando' => $preventiva ? $os->prevista_para : ($aprovacao?->criado_em ?? $os->solicitacao?->analisado_em),
                'quem' => $preventiva ? null : ($aprovacao?->usuario?->nome ?? $os->aprovadoPor?->nome), 'detalhe' => null],
            ['rotulo' => 'Em atendimento', 'quando' => $inicio?->criado_em ?? $os->iniciada_em, 'quem' => $inicio?->usuario?->nome, 'detalhe' => null],
            ['rotulo' => 'Concluída', 'quando' => $conclusao?->criado_em ?? $os->concluida_em, 'quem' => $conclusao?->usuario?->nome,
                'detalhe' => $os->total_minutos > 0 ? HorasManutencao::hhmm($os->total_minutos).' h apontadas' : null],
            ['rotulo' => 'Avaliada', 'quando' => $os->status === 'encerrada' ? ($avaliacao?->criado_em ?? $os->aceite_em) : null,
                'quem' => $os->status === 'encerrada' ? ($avaliacao?->usuario?->nome ?? $os->aceitePor?->nome) : null,
                'detalhe' => $os->status === 'encerrada' && $os->avaliacao ? OrdemServico::AVALIACOES[$os->avaliacao] : null],
        ];
        // Tempo desde a etapa anterior concluída.
        $anterior = null;
        foreach ($marcos as &$m) {
            $m['duracao'] = $m['quando'] && $anterior && ! $preventiva ? self::duracao($anterior, $m['quando']) : null;
            if ($m['quando']) {
                $anterior = $m['quando'];
            }
        }

        return $marcos;
    }

    /** "2 d 3 h", "4 h 10 min", "25 min". */
    public static function duracao($de, $ate): string
    {
        $min = max(0, intdiv($ate->getTimestamp() - $de->getTimestamp(), 60));
        if ($min >= 1440) {
            return intdiv($min, 1440).' d '.intdiv($min % 1440, 60).' h';
        }

        return $min >= 60 ? intdiv($min, 60).' h '.($min % 60).' min' : $min.' min';
    }

    private function buscar(Request $request, int $id): OrdemServico
    {
        return AcessoOs::filtrar(OrdemServico::query(), $request->user())
            ->with(['maquina' => fn ($q) => $q->withoutGlobalScopes(), 'ferramenta', 'itemTi', 'ativoManutencao', 'local', 'areaExecutante' => fn ($q) => $q->withoutGlobalScopes(),
                'responsavel' => fn ($q) => $q->withoutGlobalScopes(), 'mantenedores.usuario', 'solicitante', 'aprovadoPor', 'solicitacao', 'plano' => fn ($q) => $q->withoutGlobalScopes(), 'checklist'])
            ->findOrFail($id);
    }
}
