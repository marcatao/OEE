<?php

namespace App\Http\Controllers\Manutencao;

use App\Http\Controllers\Controller;
use App\Models\ApontamentoEstado;
use App\Models\Ferramenta;
use App\Models\Ferramentaria\ComponenteFerramentaria;
use App\Models\Ferramentaria\EtapaFerramentaria;
use App\Models\Ferramentaria\FerramentaMolde;
use App\Models\InventarioTi\ItemTi;
use App\Models\Manutencao\AnexoSolicitacao;
use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\AtivoManutencao;
use App\Models\Manutencao\ComponenteManutencao;
use App\Models\Manutencao\LocalManutencao;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Manutencao\SugestaoDescricao;
use App\Models\Maquina;
use App\Models\Usuario;
use App\Services\Ferramentaria\ComponentesFerramentaria;
use App\Services\Manutencao\AnexosSolicitacao;
use App\Services\Manutencao\FluxoOrdemServico;
use App\Services\Manutencao\SolicitantesUnidade;
use App\Support\AcessoOs;
use App\Support\CentrosCustoLista;
use App\Support\RecursosChamado;
use App\Support\UnidadePadraoTela;
use App\Support\Unidades;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ordens de serviço › Solicitações (SS): qualquer setor abre; a manutenção analisa (aprova → vira OS, ou rejeita com
 * motivo, que volta ao solicitante).
 */
class SolicitacaoController extends Controller
{
    public function __construct(private FluxoOrdemServico $fluxo) {}

    public function index(Request $request): View
    {
        $u = $request->user();
        $status = (string) $request->input('status', AcessoOs::podeAprovar($u) || AcessoOs::ehGestorFerramentaria($u) ? 'pendente' : '');
        // Unidade (04/12/2026): abas "Todas" + as do usuário, com a padrão gravada (como no Painel); busca e ordenação
        // pelos títulos (mesma regra da lista de OS).
        $unidades = AcessoOs::unidadesHabilitadas($u);
        $unidade = UnidadePadraoTela::escolhida($u, self::TELA, $unidades, $request->query('unidade'));
        $busca = trim((string) $request->input('busca', ''));
        $ordenar = in_array($request->query('ordenar'), OrdemServicoController::ORDENAVEIS, true) ? (string) $request->query('ordenar') : '';
        $direcao = $request->query('direcao') === 'desc' ? 'desc' : 'asc';
        // Filtros (10/12/2026): aberta de/até, prioridade, área executante e solicitante — juntos com as abas, os chips e a
        // busca, na URL; entram na consulta-base, então os contadores dos chips acompanham.
        $f = $this->filtrosLista($request);
        $fuso = config('oee.fuso_exibicao');
        $base = fn () => AcessoOs::filtrar(SolicitacaoServico::query(), $u)
            ->when($unidade !== UnidadePadraoTela::TODAS, fn ($q) => $q->where('solicitacoes_servico.unidade', $unidade))
            ->when($f['de'], fn ($q, $d) => $q->where('solicitacoes_servico.criado_em', '>=', CarbonImmutable::parse($d, $fuso)->startOfDay()->utc()))
            ->when($f['ate'], fn ($q, $d) => $q->where('solicitacoes_servico.criado_em', '<', CarbonImmutable::parse($d, $fuso)->addDay()->startOfDay()->utc()))
            // Alta = alta + "urgente" (antiga); Baixa = baixa + "média" (antiga): a mesma conversão de prioridadeAtual().
            ->when($f['prioridade'] === 'alta', fn ($q) => $q->whereIn('solicitacoes_servico.prioridade', SolicitacaoServico::PRIORIDADES_ALTAS))
            ->when($f['prioridade'] === 'baixa', fn ($q) => $q->whereNotIn('solicitacoes_servico.prioridade', SolicitacaoServico::PRIORIDADES_ALTAS))
            ->when($f['area'], fn ($q, $a) => $q->where('solicitacoes_servico.area_executante_id', $a))
            ->when($f['solicitante'], fn ($q, $s) => $q->where('solicitacoes_servico.solicitante_id', $s))
            ->when($f['cc'], fn ($q, $cc) => $q->where('solicitacoes_servico.centro_custo', $cc))
            ->when($request->boolean('minhas'), fn ($q) => $q->where('solicitante_id', $u->id))
            ->when($busca !== '', function ($q) use ($busca) {
                $numero = (int) preg_replace('/\D/', '', $busca);
                $q->where(fn ($w) => $w->where('titulo', 'like', "%{$busca}%")->orWhere('descricao', 'like', "%{$busca}%")
                    ->when($numero > 0, fn ($n) => $n->orWhere('solicitacoes_servico.id', $numero)));
            });
        $consulta = $base()->with(['maquina' => fn ($q) => $q->withoutGlobalScopes(), 'ferramenta', 'ferramentaMolde', 'itemTi', 'ativoManutencao', 'local',
            'areaExecutante' => fn ($q) => $q->withoutGlobalScopes(), 'solicitante', 'ordemServico']);
        // "Concluída (OS)" (14/12/2026): aprovada com a OS concluída ou encerrada; "Aprovada" fica só com as que seguem.
        $osConcluida = fn ($q) => $q->withoutGlobalScopes()->whereIn('status', SolicitacaoServico::STATUS_OS_CONCLUIDA);
        if ($status === SolicitacaoServico::CONCLUIDA_OS) {
            $consulta->where('status', 'aprovada')->whereHas('ordemServico', $osConcluida);
        } elseif ($status === 'aprovada') {
            $consulta->where('status', 'aprovada')->whereDoesntHave('ordemServico', $osConcluida);
        } elseif ($status !== '' && isset(SolicitacaoServico::STATUS[$status])) {
            $consulta->where('status', $status);
        }
        $totais = $base()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $concluidas = (int) $base()->where('status', 'aprovada')->whereHas('ordemServico', $osConcluida)->count();
        $totais[SolicitacaoServico::CONCLUIDA_OS] = $concluidas;
        $totais['aprovada'] = max(0, (int) ($totais['aprovada'] ?? 0) - $concluidas);
        OrdemServicoController::ordenar($consulta, 'solicitacoes_servico', $ordenar, $direcao);
        if ($ordenar === '') {
            $consulta->reorder()->orderByDesc('solicitacoes_servico.id'); // SS: as mais novas primeiro, como antes
        }

        return view('manutencao.solicitacoes.index', [
            'solicitacoes' => $consulta->paginate(30)->withQueryString(),
            'status' => $status,
            'totais' => $totais,
            'unidades' => $unidades,
            'unidade' => $unidade,
            'unidadePadrao' => UnidadePadraoTela::gravada($u, self::TELA),
            'busca' => $busca,
            'ordenar' => $ordenar,
            'direcao' => $direcao,
            'filtros' => $f,
            'areasFiltro' => AcessoOs::areas(),
            // Solicitantes das SS que a pessoa vê (sem os filtros de solicitante), para a lista com busca.
            'solicitantesFiltro' => Usuario::whereIn('id', AcessoOs::filtrar(SolicitacaoServico::query(), $u)->select('solicitante_id'))
                ->orderBy('nome')->get(['id', 'nome']),
            // Centros de custo das SS que a pessoa vê (com a descrição do cadastro, quando existe).
            'centrosFiltro' => CentrosCustoLista::daConsulta(AcessoOs::filtrar(SolicitacaoServico::query(), $u), 'solicitacoes_servico.centro_custo'),
        ]);
    }

    /** @return array{de: ?string, ate: ?string, prioridade: string, area: ?int, solicitante: ?int, cc: ?string} */
    private function filtrosLista(Request $request): array
    {
        $data = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : null;

        return [
            'de' => $data($request->query('de')), 'ate' => $data($request->query('ate')),
            'prioridade' => in_array($request->query('prioridade'), array_keys(SolicitacaoServico::PRIORIDADES), true) ? (string) $request->query('prioridade') : '',
            'area' => $request->integer('area') ?: null, 'solicitante' => $request->integer('solicitante') ?: null,
            'cc' => mb_substr(trim((string) $request->query('cc', '')), 0, 20) ?: null,
        ];
    }

    /** Tela da unidade padrão da lista de SS (filtros_usuarios). */
    public const TELA = 'os_solicitacoes';

    /** Grava a unidade padrão da lista de SS (a aba que abre primeiro). */
    public function salvarPadrao(Request $request): RedirectResponse
    {
        $u = $request->user();
        $dados = $request->validate(['unidade' => ['required', Rule::in([UnidadePadraoTela::TODAS, ...AcessoOs::unidadesHabilitadas($u)])]]);
        UnidadePadraoTela::salvar($u, self::TELA, $dados['unidade']);

        return redirect()->route('os.solicitacoes.index', ['unidade' => $dados['unidade']])->with('ok', 'Unidade padrão da lista de SS: '
            .($dados['unidade'] === UnidadePadraoTela::TODAS ? 'todas' : (config('oee.unidades')[$dados['unidade']] ?? $dados['unidade'])).'.');
    }

    public function create(Request $request): View
    {
        $this->exigirSolicitante($request);
        $ss = new SolicitacaoServico(['tipo' => 'corretiva', 'prioridade' => 'baixa', 'maquina_parada' => false]);
        // Aberta a partir de uma parada do apontamento real (Timeline): já vem com a máquina e a OP.
        if ($request->filled('apontamento')) {
            $ap = ApontamentoEstado::with('maquina')->find($request->integer('apontamento'));
            if ($ap) {
                $ss->fill(['maquina_id' => $ap->maquina_id, 'apontamento_estado_id' => $ap->id, 'ordem_producao_id' => $ap->ordem_producao_id,
                    'maquina_parada' => $ap->fim === null, 'centro_custo' => $ap->maquina?->centro_custo]);
            }
        } elseif ($request->filled('maquina')) {
            $ss->maquina_id = $request->integer('maquina');
        } elseif ($request->filled('ativo')) {
            // Aberta pelo cadastro do ativo (Ordens de serviço › Ativos): o ativo, a unidade e o centro de custo dele já vêm.
            $ativo = AcessoOs::ativosManutencao()->firstWhere('id', $request->integer('ativo'));
            if ($ativo) {
                $ss->ativo_manutencao_id = $ativo->id;
                $ss->unidade = $ativo->unidade !== 'ambos' ? $ativo->unidade : null;
                $ss->centro_custo = $ativo->centro_custo;
            }
        } elseif ($request->filled('local')) {
            // Aberta pelo cadastro do local (Ordens de serviço › Locais): o local, a unidade e o centro de custo dele já vêm.
            $local = AcessoOs::locais()->firstWhere('id', $request->integer('local'));
            if ($local) {
                $ss->local_id = $local->id;
                $ss->unidade = $local->unidade !== 'ambos' ? $local->unidade : null;
                $ss->centro_custo = $local->centro_custo;
            }
        } elseif ($request->filled('item_ti')) {
            // Aberta pela tela do item do inventário de TI: o item e a unidade dele já vêm escolhidos.
            $item = AcessoOs::itensTi()->firstWhere('id', $request->integer('item_ti'));
            if ($item) {
                $ss->item_ti_id = $item->id;
                $ss->unidade = $item->unidade !== 'ambos' ? $item->unidade : null;
                $ss->centro_custo = $item->centro_custo;
            }
        }

        return view('manutencao.solicitacoes.form', $this->dadosFormulario($ss, $request));
    }

    public function store(Request $request): RedirectResponse
    {
        $ss = $this->abrir($request);

        return redirect()->route('os.solicitacoes.show', $ss)->with('ok', "Solicitação {$ss->numeroFormatado()} enviada para a manutenção.");
    }

    /**
     * Abertura da SS — regra única do portal e do aplicativo. Além dos campos da SS:
     * - `solicitante_id` (opcional; o app permite abrir em nome de outra pessoa): usuário ativo que é Solicitante da
     *   unidade escolhida (SolicitantesUnidade::podeSer); o centro de custo padrão passa a ser o dele;
     * - `anexos[]` (opcional): fotos e vídeos (AnexosSolicitacao), que viram interação da OS na aprovação.
     * Quem está logado continua precisando ser Solicitante da unidade. O histórico registra quem abriu e em nome de quem.
     */
    public function abrir(Request $request, string $origem = 'portal'): SolicitacaoServico
    {
        $this->exigirSolicitante($request);
        // Ferramentaria só pelo portal (17/12/2026): prazo de entrega e aprovação em 2 níveis ainda não estão no app.
        if ($origem === 'aplicativo' && $request->input('unidade') === 'ferramentaria') {
            throw ValidationException::withMessages(['unidade' => 'SS da Ferramentaria: abra pelo portal (o aplicativo ainda não pede o prazo de entrega).']);
        }
        $u = $request->user();
        $request->validate(['solicitante_id' => ['nullable', 'integer', Rule::exists('usuarios', 'id')], ...AnexosSolicitacao::regras()],
            AnexosSolicitacao::mensagens());
        $solicitante = $request->filled('solicitante_id') ? Usuario::findOrFail($request->integer('solicitante_id')) : $u;
        $ss = new SolicitacaoServico(['solicitante_id' => $solicitante->id, 'status' => 'pendente',
            'centro_custo_solicitante' => $solicitante->local_escritorio ?: $solicitante->departamento]);
        $anexos = app(AnexosSolicitacao::class);
        $gravados = [];
        try {
            DB::transaction(function () use ($request, $ss, $u, $solicitante, $anexos, $origem, &$gravados) {
                $this->salvar($request, $ss);
                $gravados = $anexos->gravar($ss, $request->file('anexos', []), $u);
                $obs = array_filter([
                    (int) $solicitante->id !== (int) $u->id ? "Aberta por {$u->nome} em nome de {$solicitante->nome}." : null,
                    $gravados ? 'Anexos: '.AnexosSolicitacao::resumo($ss->anexos()->get()).'.' : null,
                    $origem === 'aplicativo' ? '(aplicativo)' : null,
                ]);
                $this->fluxo->registrar(null, $ss, 'aberta', null, 'pendente', $obs ? implode(' ', $obs) : null, $u);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($gravados); // não deixa arquivo solto se o banco falhar

            throw $e;
        }

        return $ss;
    }

    /** Foto ou vídeo da abertura da SS, só para quem vê a SS (a imagem abre no navegador; o vídeo também toca). */
    public function anexo(Request $request, int $anexo): Response
    {
        $a = AnexoSolicitacao::findOrFail($anexo);
        AcessoOs::filtrar(SolicitacaoServico::query(), $request->user())->findOrFail($a->solicitacao_id);
        abort_unless(Storage::disk('local')->exists($a->caminho), 404, 'Arquivo não encontrado neste servidor.');
        $resposta = response()->file(Storage::disk('local')->path($a->caminho), ['Content-Type' => $a->mime ?: 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff']);
        $nomeAscii = preg_replace('/[^A-Za-z0-9._ -]/', '_', Str::ascii($a->nome)) ?: 'anexo';
        $resposta->setContentDisposition('inline', str_replace(['/', '\\'], '-', $a->nome), $nomeAscii);

        return $resposta;
    }

    public function show(Request $request, int $solicitacao): View
    {
        $ss = $this->buscar($request, $solicitacao);
        $revisar = $ss->status === 'pendente' && AcessoOs::podeAprovar($request->user(), $ss);

        return view('manutencao.solicitacoes.show', [
            'ss' => $ss,
            // Aprovador revisa a SS no próprio detalhe: os campos vêm editáveis.
            'revisar' => $revisar,
            'campos' => $revisar ? $this->dadosFormulario($ss, $request) : [],
            'historico' => $ss->historico()->with('usuario')->orderByDesc('criado_em')->orderByDesc('id')->get(),
            'mantenedores' => AcessoOs::mantenedoresDaArea($ss),
            'meuMantenedor' => AcessoOs::mantenedorDo($request->user()),
            'podeAprovar' => AcessoOs::podeAprovar($request->user(), $ss),
            'podeCancelar' => AcessoOs::podeCancelar($request->user(), $ss),
            // Ferramentaria (17/12/2026): componentes da 1ª aprovação, as listas do passo "Componentes" (1º nível) e as
            // etapas ativas do passo "Etapas" (2º nível).
            // 2ª aprovação (17/12/2026): o Gestor da Ferramentaria também edita os componentes (mesmas listas).
            'ferr' => $ss->ehAprovacaoFerramentaria() ? [
                'itens' => $ss->componentesFerramentaria()->with('componente')->get(),
                'componentes' => $revisar
                    ? AcessoOs::componentes()->filter(fn ($c) => in_array($c->unidade, ['ferramentaria', 'ambos'], true))->values() : collect(),
                'prioridades' => $revisar ? app(ComponentesFerramentaria::class)->listaPrioridades() : [],
                'etapas' => $revisar && $ss->aguardaFerramentaria() ? EtapaFerramentaria::withoutGlobalScopes()->ativas()->naOrdem()->get() : collect(),
            ] : null,
        ]);
    }

    public function edit(Request $request, int $solicitacao): View
    {
        $ss = $this->buscar($request, $solicitacao);
        $this->exigirEdicao($request, $ss);

        return view('manutencao.solicitacoes.form', $this->dadosFormulario($ss, $request));
    }

    public function update(Request $request, int $solicitacao): RedirectResponse
    {
        $ss = $this->buscar($request, $solicitacao);
        $this->exigirEdicao($request, $ss);
        $this->salvar($request, $ss);
        $this->fluxo->registrar(null, $ss, 'alterada', $ss->status, $ss->status, null, $request->user());

        return redirect()->route('os.solicitacoes.show', $ss)->with('ok', 'Solicitação atualizada.');
    }

    public function aprovar(Request $request, int $solicitacao): RedirectResponse
    {
        ['os' => $os, 'mensagem' => $mensagem, 'ss' => $ss] = $this->revisarEAprovar($request, $solicitacao);

        return $os ? redirect()->route('os.ordens.show', $os)->with('ok', $mensagem)
            : redirect()->route('os.solicitacoes.show', $ss)->with('ok', $mensagem);
    }

    /**
     * Revisão + aprovação da SS — regra ÚNICA do portal (detalhe da SS) e do aplicativo (tela "Avaliar SS"): o
     * aprovador pode alterar os campos da SS antes (os mesmos da abertura, ficam no histórico), escolhe os mantenedores
     * (quem aprova, se é mantenedor, entra sempre como principal) e a observação. `acao=salvar` só grava a revisão.
     * Sem OS na volta = só salvou (ou a SS passou para uma área que este aprovador não atende).
     *
     * @return array{os: ?OrdemServico, mensagem: string, ss: SolicitacaoServico}
     */
    public function revisarEAprovar(Request $request, int $solicitacao): array
    {
        $ss = $this->buscar($request, $solicitacao);
        $this->exigirArea($request, $ss);
        // Revisão no detalhe: o aprovador pode alterar qualquer campo antes de aprovar (fica no histórico).
        if ($request->has('descricao')) {
            $this->fluxo->exigirPendente($ss);
            $this->salvar($request, $ss);
            $alterados = array_keys($ss->getChanges());
            $alterados = array_values(array_diff($alterados, ['atualizado_em', 'atualizado_por_id']));
            if ($alterados) {
                $this->fluxo->registrar(null, $ss, 'alterada', 'pendente', 'pendente', 'Revisada pelo aprovador: '.implode(', ', $alterados), $request->user());
            }
            if ($request->input('acao') === 'salvar') {
                // 2ª aprovação da Ferramentaria: os componentes editados também são gravados.
                if ($ss->aguardaFerramentaria() && AcessoOs::podeAprovar($request->user(), $ss)) {
                    [$edicao, $novos] = $this->edicaoComponentes($request);
                    app(ComponentesFerramentaria::class)->salvarNaFerramentaria($ss, $edicao, $novos, $request->user());
                }

                return ['os' => null, 'ss' => $ss, 'mensagem' => 'Alterações salvas. A SS continua aguardando aprovação.'];
            }
            $ss->refresh();
            if (! AcessoOs::podeAprovar($request->user(), $ss)) {
                return ['os' => null, 'ss' => $ss, 'mensagem' => 'Alterações salvas. A SS agora é de uma área executante que você não atende: o aprovador dela vai analisar.'];
            }
        }
        // Ferramentaria (17/12/2026): aprovação em 2 níveis — Gestor de Projetos (componentes) e Gestor da Ferramentaria
        // (etapas; gera a OS). Regra única em ComponentesFerramentaria.
        if ($ss->ehAprovacaoFerramentaria()) {
            return $this->aprovarFerramentaria($request, $ss);
        }
        $dados = $request->validate([
            'mantenedores' => ['nullable', 'array'],
            'mantenedores.*' => ['integer', Rule::exists('os_mantenedores', 'id')],
            'observacao' => ['nullable', 'string', 'max:1000'],
        ]);
        $os = $this->fluxo->aprovar($ss, $request->user(), $dados['mantenedores'] ?? [], $dados['observacao'] ?? null);

        return ['os' => $os, 'ss' => $ss, 'mensagem' => "Solicitação aprovada: emitida a {$os->numeroFormatado()}."];
    }

    /**  array{os: ?OrdemServico, mensagem: string, ss: SolicitacaoServico} */
    private function aprovarFerramentaria(Request $request, SolicitacaoServico $ss): array
    {
        $servico = app(ComponentesFerramentaria::class);
        if (! $ss->aguardaFerramentaria()) {
            $request->validate([
                'componentes' => ['required', 'array', 'min:1', 'max:30'],
                'componentes.*.componente_id' => ['required', 'integer'],
                'componentes.*.quantidade' => ['required', 'integer', 'min:1'],
                'componentes.*.prioridade' => ['required', 'integer', 'min:1', 'max:'.ComponenteFerramentaria::PRIORIDADE_MAX],
                'componentes.*.imagem' => ['nullable', 'file', 'image', 'max:'.ComponentesFerramentaria::IMAGEM_MAX_KB],
            ], [
                'componentes.required' => 'Inclua ao menos um componente.',
                'componentes.*.componente_id.required' => 'Escolha o componente.',
                'componentes.*.quantidade.required' => 'Informe a quantidade a fabricar.',
                'componentes.*.prioridade.required' => 'Escolha a prioridade.',
                'componentes.*.imagem.image' => 'A imagem precisa ser uma foto (JPG, PNG…).',
                'componentes.*.imagem.max' => 'A imagem passa de 20 MB.',
            ]);
            $linhas = [];
            foreach ((array) $request->input('componentes', []) as $i => $l) {
                $linhas[] = ['componente_id' => $l['componente_id'] ?? null, 'quantidade' => $l['quantidade'] ?? null,
                    'prioridade' => $l['prioridade'] ?? null, 'imagem' => $request->file("componentes.{$i}.imagem")];
            }
            $servico->aprovarProjetos($ss, $linhas, $request->user());

            return ['os' => null, 'ss' => $ss, 'mensagem' => '1ª aprovação registrada: a SS foi para a aprovação da Ferramentaria.'];
        }
        $dados = $request->validate([
            'etapas' => ['required', 'array'],
            'etapas.*' => ['array'],
            'etapas.*.*' => ['integer'],
            'mantenedores' => ['nullable', 'array'],
            'mantenedores.*' => ['integer', Rule::exists('os_mantenedores', 'id')],
            'observacao' => ['nullable', 'string', 'max:1000'],
        ], ['etapas.required' => 'Marque as etapas de cada componente.']);
        [$edicao, $novos] = $this->edicaoComponentes($request);
        $os = $servico->aprovarFerramentaria($ss, $dados['etapas'], $request->user(), $dados['mantenedores'] ?? [], $dados['observacao'] ?? null, $edicao, $novos);

        return ['os' => $os, 'ss' => $ss, 'mensagem' => "2ª aprovação registrada: emitida a {$os->numeroFormatado()}."];
    }

    /**
     * Componentes editados na 2ª aprovação da Ferramentaria (17/12/2026): `itens[id][componente_id|quantidade|prioridade|
     * imagem|remover]` e os incluídos `novos[n][…]` (como na 1ª aprovação), com os arquivos.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: array<int|string, array<string, mixed>>}
     */
    private function edicaoComponentes(Request $request): array
    {
        $request->validate([
            'itens' => ['nullable', 'array', 'max:30'], 'novos' => ['nullable', 'array', 'max:30'],
            'itens.*.imagem' => ['nullable', 'file', 'image', 'max:'.ComponentesFerramentaria::IMAGEM_MAX_KB],
            'novos.*.imagem' => ['nullable', 'file', 'image', 'max:'.ComponentesFerramentaria::IMAGEM_MAX_KB],
        ], ['itens.*.imagem.image' => 'A imagem precisa ser uma foto (JPG, PNG…).', 'itens.*.imagem.max' => 'A imagem passa de 20 MB.',
            'novos.*.imagem.image' => 'A imagem precisa ser uma foto (JPG, PNG…).', 'novos.*.imagem.max' => 'A imagem passa de 20 MB.']);
        $edicao = [];
        foreach ((array) $request->input('itens', []) as $id => $l) {
            $edicao[(int) $id] = ['componente_id' => $l['componente_id'] ?? null, 'quantidade' => $l['quantidade'] ?? null,
                'prioridade' => $l['prioridade'] ?? null, 'remover' => ! empty($l['remover']), 'imagem' => $request->file("itens.{$id}.imagem")];
        }
        $novos = [];
        foreach ((array) $request->input('novos', []) as $i => $l) {
            $novos[$i] = ['componente_id' => $l['componente_id'] ?? null, 'quantidade' => $l['quantidade'] ?? null,
                'prioridade' => $l['prioridade'] ?? null, 'imagem' => $request->file("novos.{$i}.imagem")];
        }

        return [$edicao, $novos];
    }

    /**
     * Dados da revisão da SS pelo aprovador (os mesmos do detalhe do portal): a SS, as listas do formulário que o
     * aprovador pode escolher e os mantenedores da área. Só para quem aprova a SS pendente.
     *
     * @return array<string, mixed>
     */
    public function dadosRevisao(Request $request, int $solicitacao): array
    {
        $ss = $this->buscar($request, $solicitacao);
        $this->exigirArea($request, $ss);

        return $this->dadosFormulario($ss, $request) + [
            'mantenedoresArea' => AcessoOs::mantenedoresDaArea($ss),
            'meuMantenedor' => AcessoOs::mantenedorDo($request->user()),
        ];
    }

    public function rejeitar(Request $request, int $solicitacao): RedirectResponse
    {
        $ss = $this->buscar($request, $solicitacao);
        $this->exigirArea($request, $ss);
        $dados = $request->validate(['motivo_rejeicao' => ['required', 'string', 'max:500']],
            ['motivo_rejeicao.required' => 'Escreva o motivo da rejeição: ele vai para o solicitante.']);
        $this->fluxo->rejeitar($ss, $request->user(), $dados['motivo_rejeicao']);

        return redirect()->route('os.solicitacoes.index')->with('ok', "Solicitação {$ss->numeroFormatado()} rejeitada. O solicitante vê o motivo.");
    }

    public function cancelar(Request $request, int $solicitacao): RedirectResponse
    {
        $ss = $this->buscar($request, $solicitacao);
        abort_unless(AcessoOs::podeCancelar($request->user(), $ss), 403, 'Só o autor da solicitação ou o administrador da área pode cancelar.');
        $this->fluxo->cancelarSolicitacao($ss, $request->user(), $request->input('observacao'));

        return redirect()->route('os.solicitacoes.show', $ss)->with('ok', 'Solicitação cancelada.');
    }

    /**
     * Aviso (não bloqueia) quando a máquina da SS é de outra unidade ou área que não a que vai atender — ex.: "A máquina
     * é da unidade Manutenção; a SS será atendida por TECNOLOGIA." Regra única da tela do portal e do app.
     */
    public static function avisoMaquina(?Maquina $maquina, ?AreaExecutante $area, ?string $unidade): ?string
    {
        if (! $maquina || ! $area) {
            return null;
        }
        $foraDaUnidade = $unidade && ! in_array($maquina->unidade, [$unidade, 'ambos'], true);
        if (! $foraDaUnidade && AcessoOs::maquinaDaArea($maquina, $area)) {
            return null;
        }
        $nomeUnidade = config('oee.unidades')[$maquina->unidade] ?? $maquina->unidade;

        return "A máquina é da unidade {$nomeUnidade}; a SS será atendida por {$area->nome}.";
    }

    private function buscar(Request $request, int $id): SolicitacaoServico
    {
        return AcessoOs::filtrar(SolicitacaoServico::query(), $request->user())
            ->with(['maquina' => fn ($q) => $q->withoutGlobalScopes(), 'ferramenta', 'ferramentaMolde', 'itemTi', 'ativoManutencao', 'local.edificacao', 'componente.maquina', 'areaExecutante' => fn ($q) => $q->withoutGlobalScopes(), 'solicitante', 'analisadoPor', 'ordemServico', 'anexos'])
            ->findOrFail($id);
    }

    /** Solicitante edita enquanto a SS aguarda análise; quem aprova edita sempre (todos os campos são alteráveis). */
    private function exigirEdicao(Request $request, SolicitacaoServico $ss): void
    {
        $u = $request->user();
        abort_unless(AcessoOs::podeAprovar($u, $ss) || ((int) $ss->solicitante_id === (int) $u->id && $ss->status === 'pendente'), 403,
            'Só quem aprova solicitações pode alterar uma SS que já foi analisada.');
        // Aprovada (virou OS), rejeitada ou cancelada: a SS fica como foi analisada; mudanças vão na OS.
        abort_unless($ss->status === 'pendente', 422, 'Esta SS já foi analisada: não pode mais ser alterada. Altere a OS gerada por ela.');
    }

    /** Aprovar/rejeitar: só quem atende a área executante da SS (ou o administrador da área). */
    private function exigirArea(Request $request, SolicitacaoServico $ss): void
    {
        abort_unless(AcessoOs::podeAprovar($request->user(), $ss), 403,
            'Esta SS é da área executante '.($ss->areaExecutante?->nome ?? '').', que não está no seu cadastro de mantenedor.');
    }

    /** Só quem tem o perfil Solicitante (de Manutenção e/ou de Tecnologia) abre SS. */
    private function exigirSolicitante(Request $request): void
    {
        abort_unless(AcessoOs::podeSolicitar($request->user()), 403,
            'Para abrir solicitações você precisa do perfil Solicitante de Manutenção ou de Tecnologia. Fale com um administrador.');
    }

    /** Quem aprova (ao editar) escolhe qualquer área; quem solicita, só as da unidade em que é Solicitante. */
    private function areasPermitidas(Request $request, SolicitacaoServico $ss)
    {
        $u = $request->user();
        if ($ss->exists && (int) $ss->solicitante_id !== (int) $u->id && AcessoOs::podeAprovar($u, $ss)) {
            return AcessoOs::areas();
        }

        return AcessoOs::areasParaSolicitar($u);
    }

    /**
     * Unidades que a pessoa pode escolher na SS: quem solicita, as em que é Solicitante (ou administrador); quem aprova
     * (ao revisar), as das áreas que pode escolher. Sempre dentro das unidades habilitadas do login. @return list<string>
     */
    private function unidadesPermitidas(Request $request, SolicitacaoServico $ss): array
    {
        $u = $request->user();
        if ($ss->exists && (int) $ss->solicitante_id !== (int) $u->id && AcessoOs::podeAprovar($u, $ss)) {
            $dasAreas = AcessoOs::areas()->pluck('unidade')->all();
            $unidades = in_array('ambos', $dasAreas, true) ? Unidades::areas() : $dasAreas;
            $unidades = array_intersect($unidades, AcessoOs::unidadesHabilitadas($u));
        } elseif ($ss->exists) {
            $unidades = AcessoOs::unidadesSolicitante($u);
        } else {
            // Abertura: as em que é Solicitante + as do cadastro de mantenedor ativo (abre em nome de um Solicitante).
            $unidades = SolicitantesUnidade::unidadesParaAbrir($u);
        }
        if ($ss->exists && $ss->unidade) {
            $unidades[] = $ss->unidade;
        }

        return array_values(array_intersect(Unidades::areas(), $unidades));
    }

    private function dadosFormulario(SolicitacaoServico $ss, Request $request): array
    {
        $u = $request->user();
        $autor = $ss->exists ? ($ss->solicitante ?? $u) : $u;
        $areas = $this->areasPermitidas($request, $ss);
        if ($ss->exists && $ss->area_executante_id && ! $areas->contains('id', $ss->area_executante_id) && $ss->areaExecutante) {
            $areas->push($ss->areaExecutante);
        }
        // Só as máquinas das áreas que a pessoa pode escolher (a tela ainda filtra pela unidade escolhida) e SEMPRE a
        // máquina que a SS já tem, mesmo de outra unidade: fica na lista marcada ("fixa") e selecionada, nunca some.
        $maquinas = AcessoOs::maquinasDasAreas($areas);
        if ($ss->exists && $ss->maquina_id && $ss->maquina) {
            $daSs = $maquinas->first(fn ($m) => (int) $m->id === (int) $ss->maquina_id) ?? $maquinas->push($ss->maquina)->last();
            $daSs->setAttribute('fixa', true);
            $daSs->setAttribute('de_outra_unidade', ! in_array($daSs->unidade, [$ss->unidade, 'ambos'], true));
        }

        return [
            'ss' => $ss,
            'unidadesSs' => $this->unidadesPermitidas($request, $ss),
            'maquinas' => $maquinas,
            'avisoMaquina' => $ss->exists ? self::avisoMaquina($ss->maquina, $ss->areaExecutante, $ss->unidade) : null,
            // Ferramentas/moldes: só nas unidades do RecursosChamado (a tela filtra pela unidade escolhida).
            'ferramentas' => AcessoOs::ferramentas(),
            // Ferramentas/moldes do portal (Ferramentaria › Ferramentas / moldes): o "Ferramenta / molde" da SS da Ferramentaria.
            'ferramentasMolde' => AcessoOs::ferramentasMolde(),
            // Itens do inventário de TI: só nas unidades do RecursosChamado (Tecnologia).
            'itensTi' => AcessoOs::itensTi(),
            // Ativos não produtivos (ar-condicionado…): só nas unidades do RecursosChamado (Manutenção).
            'ativos' => AcessoOs::ativosManutencao(),
            // Componentes ("submáquinas"): todos os ativos das unidades do usuário, sem filtrar pela máquina (09/12/2026).
            'componentes' => AcessoOs::componentes(),
            // Locais (salas, banheiros…, 09/12/2026): todas as unidades; sozinho ou junto do recurso.
            'locais' => AcessoOs::locais(),
            'areas' => $areas,
            'centros' => AcessoOs::centrosCusto(),
            'ccUsuario' => AcessoOs::centroCustoDo($autor),
            // Abrir em nome de outra pessoa (só na abertura): unidades em que o login pode trocar o solicitante e, de
            // cada uma, os usuários que podem ser solicitantes dela.
            'trocaSolicitante' => $ss->exists ? [] : $this->solicitantesPorUnidade($u),
            // Unidades em que troca (cadastro de mantenedor ativo) e em que pode ser ele mesmo (é Solicitante): nas
            // outras o campo "Solicitante" fica obrigatório, sem "Eu mesmo".
            'unidadesTroca' => $ss->exists ? [] : SolicitantesUnidade::unidadesQueTrocam($u),
            'unidadesEuMesmo' => AcessoOs::unidadesSolicitante($u),
            // Com unidade, máquina e local de cada uma: a tela filtra (SugestaoDescricao::escolher, a mesma regra do app).
            'sugestoes' => SugestaoDescricao::paraTela(),
        ];
    }

    /**
     * Pessoas que podem ser o solicitante, nas unidades em que quem está logado troca o solicitante: id → nome, setor,
     * centro de custo e as unidades em que cada uma é Solicitante.
     *
     * @return array<int, array{nome: string, detalhe: string, cc: string, unidades: list<string>}>
     */
    private function solicitantesPorUnidade(Usuario $u): array
    {
        $pessoas = [];
        foreach (SolicitantesUnidade::unidadesQueTrocam($u) as $unidade) {
            foreach (app(SolicitantesUnidade::class)->buscar($unidade, '', 5000) as $p) {
                $pessoas[(int) $p->id] ??= ['nome' => $p->nome, 'detalhe' => (string) ($p->setor ?: $p->departamento ?: $p->email),
                    'cc' => (string) AcessoOs::centroCustoDo($p), 'unidades' => []];
                $pessoas[(int) $p->id]['unidades'][] = $unidade;
            }
        }
        uasort($pessoas, fn ($a, $b) => strcasecmp($a['nome'], $b['nome']));

        return $pessoas;
    }

    private function salvar(Request $request, SolicitacaoServico $ss): void
    {
        $dados = $request->validate([
            'unidade' => ['nullable', 'string', 'max:20'],
            'titulo' => ['required', 'string', 'max:120'],
            'tipo' => ['required', Rule::in(array_keys(SolicitacaoServico::TIPOS_TODOS))],
            'maquina_id' => ['nullable', 'integer', Rule::exists('maquinas', 'id')],
            'ferramenta_id' => ['nullable', 'integer', Rule::exists('ferramentas', 'id')],
            'ferramenta_molde_id' => ['nullable', 'integer', Rule::exists('ferr_ferramentas', 'id')],
            'prazo_entrega' => ['nullable', 'date_format:Y-m-d'],
            'item_ti_id' => ['nullable', 'integer', Rule::exists('ti_itens', 'id')],
            'ativo_manutencao_id' => ['nullable', 'integer', Rule::exists('os_ativos', 'id')],
            'componente_id' => ['nullable', 'integer', Rule::exists('os_componentes', 'id')],
            'local_id' => ['nullable', 'integer', Rule::exists('os_locais', 'id')],
            'area_executante_id' => ['required', 'integer', Rule::exists('os_areas_executantes', 'id')],
            'centro_custo' => ['nullable', 'string', 'max:20'],
            'prioridade' => ['required', Rule::in(array_keys(SolicitacaoServico::PRIORIDADES))],
            'maquina_parada' => ['nullable', 'boolean'],
            'risco_integridade' => ['nullable', 'boolean'],
            'descricao' => ['required', 'string', 'max:2000'],
            'apontamento_estado_id' => ['nullable', 'integer', Rule::exists('apontamentos_estado', 'id')],
            'ordem_producao_id' => ['nullable', 'integer', Rule::exists('ordens_producao', 'id')],
            'recurso' => ['nullable', Rule::in(array_keys(RecursosChamado::ROTULOS))],
        ], [
            'titulo.required' => 'Escreva um título resumido.',
            'area_executante_id.required' => 'Escolha a área executante (quem vai fazer o serviço).',
            'descricao.required' => 'Descreva o problema ou o serviço.',
        ]);
        $dados['maquina_parada'] = (bool) ($dados['maquina_parada'] ?? false);
        $dados['risco_integridade'] = (bool) ($dados['risco_integridade'] ?? false);
        // "O chamado é para:" (14/12/2026, RecursosChamado): a escolha manda — o que não é dela é descartado e o campo
        // dela é obrigatório. Sem o campo (app antigo), vale o que veio preenchido.
        $recurso = (string) ($dados['recurso'] ?? '');
        unset($dados['recurso']);
        if ($recurso !== '') {
            foreach (['maquina' => ['maquina_id', 'componente_id'], 'ativo' => ['ativo_manutencao_id'], 'ferramenta' => ['ferramenta_id', 'ferramenta_molde_id'], 'item_ti' => ['item_ti_id']] as $opcao => $camposDela) {
                if ($opcao !== $recurso) {
                    foreach ($camposDela as $campo) {
                        $dados[$campo] = null;
                    }
                }
            }
            $obrigatorio = ['ativo' => ['ativo_manutencao_id', 'Escolha o ativo.'], 'ferramenta' => ['ferramenta_molde_id', 'Escolha a ferramenta/molde.'],
                'item_ti' => ['item_ti_id', 'Escolha o item do inventário de TI.']][$recurso] ?? null;
            // SS antiga com a ferramenta da SH4 (antes do cadastro do portal): continua valendo enquanto não trocar.
            if ($recurso === 'ferramenta' && empty($dados['ferramenta_molde_id']) && $ss->ferramenta_id && ! $request->filled('ferramenta_id')) {
                $dados['ferramenta_id'] = $ss->ferramenta_id;
                $obrigatorio = null;
            }
            if ($obrigatorio && empty($dados[$obrigatorio[0]])) {
                throw ValidationException::withMessages([$obrigatorio[0] => $obrigatorio[1]]);
            }
            if ($recurso === 'maquina' && empty($dados['maquina_id']) && empty($dados['componente_id'])) {
                throw ValidationException::withMessages(['maquina_id' => 'Escolha a máquina ou o componente (sem eles, use "Serviço geral").']);
            }
        }
        if (filled($dados['unidade'] ?? null) && ! in_array($dados['unidade'], $this->unidadesPermitidas($request, $ss), true)) {
            throw ValidationException::withMessages(['unidade' => 'Escolha uma das unidades liberadas para você.']);
        }
        if (! $this->areasPermitidas($request, $ss)->contains('id', (int) $dados['area_executante_id'])
            && ! ($ss->exists && (int) $ss->area_executante_id === (int) $dados['area_executante_id'])) {
            throw ValidationException::withMessages(['area_executante_id' => 'Você não é solicitante da área desta área executante.']);
        }

        $area = AreaExecutante::withoutGlobalScopes()->find($dados['area_executante_id']);
        $maquina = isset($dados['maquina_id']) ? Maquina::withoutGlobalScopes()->find($dados['maquina_id']) : null;
        // Inativa só se for do Protheus com "Liberado para SS" = Sim (a que a SS já tinha continua valendo).
        if ($maquina && ! $maquina->liberadaParaChamado()
            && ! ($ss->exists && (int) $ss->maquina_id === (int) $maquina->id)) {
            throw ValidationException::withMessages(['maquina_id' => 'Esta máquina está inativa e não está liberada para SS.']);
        }
        // A máquina que a SS JÁ TEM (ex.: SS automática do IoT aberta para outra área) nunca é perdida nem bloqueia: fica
        // como "onde" o serviço acontece, com o centro de custo dela, e a tela só avisa (avisoMaquina). Trocar para outra
        // máquina continua exigindo que ela seja da unidade/área escolhida (pedido do usuário em 10/12/2026).
        $maquinaDaSs = $maquina && $ss->exists && (int) $ss->maquina_id === (int) $maquina->id;
        if ($maquina && ! $maquinaDaSs && ! AcessoOs::maquinaDaArea($maquina, $area)) {
            throw ValidationException::withMessages(['maquina_id' => 'Esta máquina não é da área executante escolhida.']);
        }
        // Unidade escolhida na tela (só as permitidas ao login); a área e a máquina têm de ser dela (ou de "Todas").
        // Sem unidade no envio (ex.: telas antigas), vale a da área/máquina.
        $unidade = trim((string) ($dados['unidade'] ?? '')) ?: OrdemServico::unidadePara($area, $maquina);
        if (! in_array($unidade, $this->unidadesPermitidas($request, $ss), true)) {
            throw ValidationException::withMessages(['unidade' => 'Escolha uma das unidades liberadas para você.']);
        }
        if ($area && ! in_array($area->unidade, [$unidade, 'ambos'], true)) {
            throw ValidationException::withMessages(['area_executante_id' => 'Esta área executante não é da unidade escolhida.']);
        }
        if ($maquina && ! $maquinaDaSs && ! in_array($maquina->unidade, [$unidade, 'ambos'], true)) {
            throw ValidationException::withMessages(['maquina_id' => 'Esta máquina não é da unidade escolhida.']);
        }
        // Cada unidade só com as opções dela (a que a SS já é continua aceita na revisão).
        if ($recurso !== '' && ! RecursosChamado::aceita($unidade, $recurso) && $recurso !== RecursosChamado::doChamado($ss)) {
            throw ValidationException::withMessages(['recurso' => '"'.RecursosChamado::ROTULOS[$recurso].'" não vale para '
                .(config('oee.unidades')[$unidade] ?? $unidade).'.']);
        }
        if ($maquina && ! $maquinaDaSs && ! RecursosChamado::aceita($unidade, 'maquina')) {
            throw ValidationException::withMessages(['maquina_id' => 'Chamado para máquina não vale para '.(config('oee.unidades')[$unidade] ?? $unidade).'.']);
        }
        if (RecursosChamado::semRisco($unidade)) {
            $dados['risco_integridade'] = false;
        }
        // Ferramenta/molde no lugar da máquina: só nas unidades que aceitam (Manutenção e Ferramentaria) e da mesma unidade.
        $ferramenta = isset($dados['ferramenta_id']) ? Ferramenta::withoutGlobalScopes()->validas()->find($dados['ferramenta_id']) : null;
        if (isset($dados['ferramenta_id']) && ! $ferramenta) {
            throw ValidationException::withMessages(['ferramenta_id' => 'Escolha uma ferramenta/molde da lista.']);
        }
        if ($ferramenta) {
            if ($maquina) {
                throw ValidationException::withMessages(['ferramenta_id' => 'Escolha a máquina OU a ferramenta/molde, não os dois.']);
            }
            // A SH4 do Protheus só continua na SS que já a tinha (17/12/2026: o chamado novo usa o cadastro do portal).
            if ((int) $ss->ferramenta_id !== (int) $ferramenta->id) {
                throw ValidationException::withMessages(['ferramenta_id' => 'Escolha a ferramenta/molde do cadastro da Ferramentaria (Ferramentaria › Ferramentas / moldes).']);
            }
            if (! in_array($ferramenta->unidade, [$unidade, 'ambos'], true)) {
                throw ValidationException::withMessages(['ferramenta_id' => 'Esta ferramenta/molde não é da unidade escolhida.']);
            }
        }
        $dados['ferramenta_id'] = $ferramenta?->id;
        // Ferramenta/molde do portal (Ferramentaria › Ferramentas / moldes, 17/12/2026): só na Ferramentaria, da mesma unidade,
        // ativa (a que a SS já tinha continua aceita) e nunca junto da máquina ou da ferramenta da SH4.
        if ($recurso === '' && ! $request->exists('ferramenta_molde_id')) {
            $dados['ferramenta_molde_id'] = $ss->ferramenta_molde_id; // envio sem o campo (app antigo): fica como estava
        }
        $molde = isset($dados['ferramenta_molde_id']) ? FerramentaMolde::withoutGlobalScopes()->find($dados['ferramenta_molde_id']) : null;
        if ($molde) {
            if ($maquina || $ferramenta) {
                throw ValidationException::withMessages(['ferramenta_molde_id' => 'Escolha a máquina OU a ferramenta/molde, não os dois.']);
            }
            if (! RecursosChamado::aceita($unidade, 'ferramenta') && (int) $ss->ferramenta_molde_id !== (int) $molde->id) {
                throw ValidationException::withMessages(['ferramenta_molde_id' => 'Chamado para ferramenta/molde só na Ferramentaria.']);
            }
            if (! in_array($molde->unidade, [$unidade, 'ambos'], true)) {
                throw ValidationException::withMessages(['ferramenta_molde_id' => 'Esta ferramenta/molde não é da unidade escolhida.']);
            }
            if (! $molde->ativo && (int) $ss->ferramenta_molde_id !== (int) $molde->id) {
                throw ValidationException::withMessages(['ferramenta_molde_id' => 'Esta ferramenta/molde está inativa.']);
            }
        }
        $dados['ferramenta_molde_id'] = $molde?->id;
        if ($molde) {
            $ferramenta = $molde; // para as regras de "só um recurso" abaixo
        }
        // Tipo (17/12/2026): cada unidade com os dela (Ferramentaria: Corretiva, Troca de formação, Andamento); o que a SS
        // já é continua aceito na revisão.
        if (! isset(SolicitacaoServico::tiposDaUnidade($unidade)[$dados['tipo']]) && $dados['tipo'] !== $ss->tipo) {
            throw ValidationException::withMessages(['tipo' => 'Escolha um dos tipos de '.(config('oee.unidades')[$unidade] ?? $unidade).'.']);
        }
        // Prazo de entrega (17/12/2026): só na Ferramentaria e OPCIONAL (pedido do usuário em 17/12/2026); data no passado
        // só se for a que a SS já tinha. Nas outras unidades não existe. Na Ferramentaria também não há Local.
        if ($unidade === 'ferramentaria') {
            $prazo = $dados['prazo_entrega'] ?? null;
            $dados['local_id'] = $ss->local_id; // sem o campo Local na Ferramentaria: a SS antiga fica com o que tinha
            $hoje = CarbonImmutable::now(config('oee.fuso_exibicao'))->format('Y-m-d');
            if ($prazo && $prazo < $hoje && $prazo !== $ss->prazo_entrega?->format('Y-m-d')) {
                throw ValidationException::withMessages(['prazo_entrega' => 'O prazo para entrega não pode ser uma data que já passou.']);
            }
        } else {
            $dados['prazo_entrega'] = null;
        }
        // Item do inventário de TI no lugar da máquina: só nas unidades que aceitam (Tecnologia), da mesma unidade e ativo.
        $itemTi = isset($dados['item_ti_id']) ? ItemTi::withoutGlobalScopes()->find($dados['item_ti_id']) : null;
        if ($itemTi) {
            if ($maquina || $ferramenta) {
                throw ValidationException::withMessages(['item_ti_id' => 'Escolha a máquina, a ferramenta OU o item de TI, não mais de um.']);
            }
            if (! RecursosChamado::aceita($unidade, 'item_ti') && (int) $ss->item_ti_id !== (int) $itemTi->id) {
                throw ValidationException::withMessages(['item_ti_id' => 'Chamado para item do inventário de TI só na Tecnologia.']);
            }
            if (! in_array($itemTi->unidade, [$unidade, 'ambos'], true)) {
                throw ValidationException::withMessages(['item_ti_id' => 'Este item não é da unidade escolhida.']);
            }
            if ($itemTi->situacao === 'baixado' && (int) $ss->item_ti_id !== (int) $itemTi->id) {
                throw ValidationException::withMessages(['item_ti_id' => 'Este item está baixado.']);
            }
        }
        $dados['item_ti_id'] = $itemTi?->id;
        // Ativo não produtivo (Ordens de serviço › Ativos) no lugar da máquina: só nas unidades que aceitam (Manutenção),
        // da mesma unidade e ativo (o que a SS já tinha continua aceito mesmo se foi desativado depois).
        $ativo = isset($dados['ativo_manutencao_id']) ? AtivoManutencao::withoutGlobalScopes()->find($dados['ativo_manutencao_id']) : null;
        if ($ativo) {
            if ($maquina || $ferramenta || $itemTi) {
                throw ValidationException::withMessages(['ativo_manutencao_id' => 'Escolha só um: a máquina, a ferramenta, o item de TI OU o ativo.']);
            }
            if (! RecursosChamado::aceita($unidade, 'ativo') && (int) $ss->ativo_manutencao_id !== (int) $ativo->id) {
                throw ValidationException::withMessages(['ativo_manutencao_id' => 'Chamado para ativo não produtivo só na Manutenção.']);
            }
            if (! in_array($ativo->unidade, [$unidade, 'ambos'], true)) {
                throw ValidationException::withMessages(['ativo_manutencao_id' => 'Este ativo não é da unidade escolhida.']);
            }
            if (! $ativo->ativo && (int) $ss->ativo_manutencao_id !== (int) $ativo->id) {
                throw ValidationException::withMessages(['ativo_manutencao_id' => 'Este ativo está inativo.']);
            }
        }
        $dados['ativo_manutencao_id'] = $ativo?->id;
        // Componente ("submáquina", 09/12/2026): só no recurso "Máquina / equipamento" — com a máquina ou sem ela (serviço
        // geral) —, ativo e da unidade escolhida (o que a SS já tinha continua aceito). Não muda a máquina do componente.
        $componente = isset($dados['componente_id']) ? ComponenteManutencao::withoutGlobalScopes()->find($dados['componente_id']) : null;
        if ($componente) {
            if ($ferramenta || $itemTi || $ativo) {
                throw ValidationException::withMessages(['componente_id' => 'Componente só no chamado para máquina / equipamento.']);
            }
            if (! in_array($componente->unidade, [$unidade, 'ambos'], true)) {
                throw ValidationException::withMessages(['componente_id' => 'Este componente não é da unidade escolhida.']);
            }
            if (! $componente->ativo && (int) $ss->componente_id !== (int) $componente->id) {
                throw ValidationException::withMessages(['componente_id' => 'Este componente está inativo.']);
            }
        }
        $dados['componente_id'] = $componente?->id;
        if (! $request->exists('componente_id') && ! ($ferramenta || $itemTi || $ativo)) {
            unset($dados['componente_id']); // envio sem o campo (app antigo): a SS fica com o componente que já tinha
        }
        // Local (sala, banheiro…, 09/12/2026): em qualquer unidade, sozinho ou junto da máquina/ativo/ferramenta/item de TI
        // (não exclui os outros); ativo e da unidade escolhida (o que a SS já tinha continua aceito mesmo se foi desativado).
        $local = isset($dados['local_id']) ? LocalManutencao::withoutGlobalScopes()->find($dados['local_id']) : null;
        if ($local) {
            if (! in_array($local->unidade, [$unidade, 'ambos'], true)) {
                throw ValidationException::withMessages(['local_id' => 'Este local não é da unidade escolhida.']);
            }
            if (! $local->ativo && (int) $ss->local_id !== (int) $local->id) {
                throw ValidationException::withMessages(['local_id' => 'Este local está inativo.']);
            }
        }
        $dados['local_id'] = $local?->id;
        if (! $request->exists('local_id')) {
            unset($dados['local_id']); // envio sem o campo (app antigo): a SS fica com o local que já tinha
            $local = $ss->local_id ? LocalManutencao::withoutGlobalScopes()->find($ss->local_id) : null;
        }

        // Centro de custo: o da máquina (travado); sem máquina ou máquina sem CC, o informado; sem ele, o do item de TI ou
        // do ativo, o do local ou o do autor; senão é obrigatório.
        $ccMaquina = trim((string) $maquina?->centro_custo);
        // Autor = o solicitante da SS (na abertura em nome de outra pessoa, o escolhido); sem ele, quem está logado.
        $autor = $ss->solicitante ?? $request->user();
        $cc = $ccMaquina !== '' ? $ccMaquina : (trim((string) ($dados['centro_custo'] ?? '')) ?: (trim((string) ($itemTi?->centro_custo ?? $ativo?->centro_custo))
            ?: (trim((string) $local?->centro_custo) ?: (string) AcessoOs::centroCustoDo($autor))));
        if ($cc === '') {
            throw ValidationException::withMessages(['centro_custo' => 'Selecione o centro de custo.']);
        }
        if ($ccMaquina === '' && ! AcessoOs::centroCustoExiste($cc)) {
            throw ValidationException::withMessages(['centro_custo' => 'Escolha um centro de custo da lista.']);
        }
        $dados['centro_custo'] = $cc;
        $dados['unidade'] = $unidade;
        $ehAprovadorEditando = $ss->exists && (int) $ss->solicitante_id !== (int) $request->user()->id && AcessoOs::podeAprovar($request->user(), $ss);
        $nomeUnidade = config('oee.unidades')[$dados['unidade']] ?? $dados['unidade'];
        $podeUnidade = $ss->exists ? AcessoOs::unidadesSolicitante($request->user()) : SolicitantesUnidade::unidadesParaAbrir($request->user());
        if (! $ehAprovadorEditando && ! in_array($dados['unidade'], $podeUnidade, true)) {
            throw ValidationException::withMessages(['area_executante_id' => 'Você não é solicitante de '.$nomeUnidade.'.']);
        }
        // Mantenedor ativo que NÃO é Solicitante da unidade (15/12/2026): abre só em nome de um Solicitante ativo dela.
        if (! $ss->exists && (int) $ss->solicitante_id === (int) $request->user()->id
            && ! in_array($dados['unidade'], AcessoOs::unidadesSolicitante($request->user()), true)) {
            throw ValidationException::withMessages(['solicitante_id' => 'Você não é solicitante de '.$nomeUnidade
                .': escolha no campo "Solicitante" a pessoa (solicitante ativo da unidade) em nome de quem a SS será aberta.']);
        }
        // Abertura em nome de outra pessoa: só quem tem cadastro de mantenedor ATIVO na unidade escolhida troca o
        // solicitante, e a pessoa escolhida também tem de ser Solicitante (ativa) dela.
        if (! $ss->exists && $ss->solicitante && (int) $ss->solicitante_id !== (int) $request->user()->id
            && ! SolicitantesUnidade::podeTrocar($request->user(), $dados['unidade'])) {
            throw ValidationException::withMessages(['solicitante_id' => 'Só quem tem cadastro de mantenedor ativo em '
                .(config('oee.unidades')[$dados['unidade']] ?? $dados['unidade']).' pode abrir a SS em nome de outra pessoa.']);
        }
        if (! $ss->exists && $ss->solicitante && (int) $ss->solicitante_id !== (int) $request->user()->id
            && ! SolicitantesUnidade::podeSer($ss->solicitante, $dados['unidade'])) {
            throw ValidationException::withMessages(['solicitante_id' => $ss->solicitante->nome.' não é solicitante de '
                .(config('oee.unidades')[$dados['unidade']] ?? $dados['unidade']).'. Escolha outra pessoa ou outra unidade.']);
        }
        $ss->fill($dados)->save();
    }
}
