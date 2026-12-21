<?php

namespace App\Services\Aplicativo;

use App\Http\Controllers\Manutencao\InteracaoController;
use App\Http\Controllers\Manutencao\OrdemServicoController;
use App\Http\Controllers\Manutencao\SolicitacaoController;
use App\Models\ApontamentoEstado;
use App\Models\CentroCusto;
use App\Models\Estoque\ItemEstoqueOs;
use App\Models\Manutencao\AnexoInteracaoOs;
use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\AssinaturaOs;
use App\Models\Manutencao\ChecklistOs;
use App\Models\Manutencao\InteracaoOs;
use App\Models\Manutencao\Mantenedor;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Manutencao\SugestaoDescricao;
use App\Models\Usuario;
use App\Services\Estoque\EstoqueOrdemServico;
use App\Services\HorarioApontamento;
use App\Services\Manutencao\AnexosSolicitacao;
use App\Services\Manutencao\FilaApontamento;
use App\Services\Manutencao\FluxoOrdemServico;
use App\Services\Manutencao\SolicitantesUnidade;
use App\Services\Manutencao\SsAutomatica;
use App\Support\AcessoOs;
use App\Support\AssinaturaPng;
use App\Support\RecursosChamado;
use App\Support\Unidades;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Função "Ordens de serviço" do aplicativo (mantenedor). Usa as MESMAS regras do portal: AcessoOs (quem vê, aprova e
 * executa) e FluxoOrdemServico (SS → OS, ações, apontamento de horas, avaliação).
 * - "Assumir" uma SS pendente = aprová-la ficando como mantenedor principal (o primeiro que assume leva; os outros
 *   recebem "já assumida").
 * - Apontamento com cronômetro: iniciar / encerrar (com a descrição do serviço, se conclui a OS e se a máquina
 *   estava parada). O fim informado pelo celular vale (entre o início e agora), para não perder minutos sem rede.
 * - Avaliação da OS concluída pelo SOLICITANTE no celular do mantenedor, com assinatura (tabela os_assinaturas).
 */
class OrdensServicoAplicativo
{
    /** Depois de encerrar(): por que a OS não foi concluída (pedido de concluir com pendências), ou null. */
    public ?string $avisoEncerramento = null;

    public function __construct(private FluxoOrdemServico $fluxo) {}

    /** Resumo para o menu e para os alertas (consultado de tempos em tempos pelo app). */
    public function resumo(Usuario $u): array
    {
        $m = AcessoOs::mantenedorDo($u);
        $pendentes = $this->pendentesParaAprovar($u);

        return [
            'servidor_agora' => now()->toIso8601String(),
            'mantenedor' => $m ? ['id' => $m->id, 'nome' => $m->nomeExibicao()] : null,
            'pode_aprovar' => AcessoOs::podeAprovar($u),
            'pode_executar' => AcessoOs::podeExecutar($u),
            'pode_solicitar' => AcessoOs::podeSolicitar($u),
            'pendentes' => $this->comRecusa($pendentes, $u),
            // app 0.30.0+: as que TOCAM (só com cadastro de mantenedor ativo, da unidade dele; pendentesParaAlerta).
            'alerta' => $this->comRecusa($this->pendentesParaCelular($u), $u),
            // app 0.30.0+: sem perfil de mantenedor = só solicitante (vê as SS/OS dele e do centro de custo e abre SS).
            'so_solicitante' => self::soSolicitante($u),
            'minhas_abertas' => $m ? $this->minhasOrdens($u, $m)->count() : 0,
            'avaliacoes' => $m ? $this->paraAvaliar($u, $m)->count() : 0,
            'rodando' => ($ap = $this->rodando($m)) ? $this->apontamento($ap) + ['os' => $this->osResumo($ap->ordemServico)] : null,
        ];
    }

    /**
     * Consulta leve feita a CADA toque do alarme: as SS que ainda devem tocar para o usuário (pendentes, que ele pode
     * aprovar e que ele não recusou). Vazia = parar de tocar (outro mantenedor assumiu, ou ele recusou todas).
     */
    public function alerta(Usuario $u): array
    {
        $recusadas = $this->recusadas($u);

        return $this->pendentesParaCelular($u)->reject(fn ($ss) => in_array((int) $ss->id, $recusadas, true))
            ->map(fn ($ss) => ['id' => $ss->id, 'maquina_parada' => (bool) $ss->maquina_parada, 'titulo' => $ss->titulo,
                'maquina' => $ss->maquina ? trim(rtrim((string) $ss->maquina->codigo).' · '.$ss->maquina->nome) : null])
            ->values()->all();
    }

    /**
     * O mantenedor recusa a SS no aplicativo: só ela deixa de tocar para ele (as próximas tocam) e o histórico da SS
     * registra "SS não aceita por <nome>". A SS continua pendente para os outros mantenedores.
     */
    public function recusar(Usuario $u, int $ssId): void
    {
        $ss = $this->visiveis(SolicitacaoServico::query(), $u)->findOrFail($ssId);
        abort_unless(AcessoOs::podeAprovar($u, $ss), 403, 'Esta SS é de uma área executante que você não atende.');
        if ($ss->status !== 'pendente') {
            throw ValidationException::withMessages(['ss' => 'Esta solicitação já foi analisada.']);
        }
        // Sem insertOrIgnore: o SQL Server não tem. Confere e grava (a chave única segura um toque duplo).
        $tabela = DB::table('os_recusas_aplicativo');
        $nova = ! (clone $tabela)->where('solicitacao_id', $ss->id)->where('usuario_id', $u->id)->exists();
        if ($nova) {
            try {
                $tabela->insert(['solicitacao_id' => $ss->id, 'usuario_id' => $u->id, 'criado_em' => now()]);
            } catch (UniqueConstraintViolationException) {
                $nova = false;
            }
        }
        if ($nova) {
            $this->fluxo->registrar(null, $ss, 'nao_aceita', 'pendente', 'pendente', 'SS não aceita por '.$u->nome.' (aplicativo).', $u);
        }
    }

    /** Ids das SS que o usuário recusou no aplicativo. @return list<int> */
    private function recusadas(Usuario $u): array
    {
        return DB::table('os_recusas_aplicativo')->where('usuario_id', $u->id)->pluck('solicitacao_id')->map(fn ($i) => (int) $i)->all();
    }

    /** SS com a marca "recusada" (por este usuário). */
    private function comRecusa(Collection $lista, Usuario $u): array
    {
        $recusadas = $this->recusadas($u);

        return $lista->map(fn ($ss) => $this->ss($ss) + ['recusada' => in_array((int) $ss->id, $recusadas, true)])->values()->all();
    }

    public function pendentesComRecusa(Usuario $u): array
    {
        return $this->comRecusa($this->pendentesParaAprovar($u), $u);
    }

    /** SS aguardando análise que o usuário pode aprovar (as de máquina parada primeiro). */
    public function pendentesParaAprovar(Usuario $u): Collection
    {
        if (! AcessoOs::podeAprovar($u)) {
            return collect();
        }

        // SS da Ferramentaria (17/12/2026): aprovação em 2 níveis só no portal (componentes, imagem, prioridade, etapas).
        return $this->visiveis(SolicitacaoServico::query(), $u)->where('status', 'pendente')->where('unidade', '<>', 'ferramentaria')
            ->with(['maquina' => fn ($q) => $q->withoutGlobalScopes(), 'areaExecutante' => fn ($q) => $q->withoutGlobalScopes(), 'solicitante'])
            ->orderByDesc('maquina_parada')->orderBy('id')->limit(50)->get()
            ->filter(fn ($ss) => AcessoOs::podeAprovar($u, $ss))->values();
    }

    /**
     * SS que AVISAM (alerta do aplicativo e sino do portal; pedido do usuário em 15/12/2026): só para quem tem cadastro
     * de MANTENEDOR ATIVO ligado ao login e só as SS da unidade desse cadastro (SolicitantesUnidade::unidadesMantenedorAtivo).
     * Administrador ou aprovador sem cadastro de mantenedor ainda avalia pela lista, mas não é avisado.
     */
    public function pendentesParaAlerta(Usuario $u): Collection
    {
        $unidades = SolicitantesUnidade::unidadesMantenedorAtivo($u);
        if ($unidades === []) {
            return collect();
        }

        return $this->pendentesParaAprovar($u)->filter(fn ($ss) => in_array((string) $ss->unidade, $unidades, true))->values();
    }

    /**
     * SS que TOCAM no celular (pedido do usuário em 21/12/2026): as de `pendentesParaAlerta`, menos as da Manutenção para
     * o Gestor de Manutenção e o Diretor Industrial — para eles só o ESCALONAMENTO toca (passada a meta da área). O sino
     * do portal continua com todas.
     */
    public function pendentesParaCelular(Usuario $u): Collection
    {
        $lista = $this->pendentesParaAlerta($u);

        return AcessoOs::ehGestaoManutencao($u) ? $lista->reject(fn ($ss) => (string) $ss->unidade === 'manutencao')->values() : $lista;
    }

    /**
     * Perfis que abrem a função Ordens de serviço no app: os de mantenedor e os que "solicitam" em alguma unidade
     * (regra única das rotas da API e do `funcoes.ordens_servico` do /eu). @return list<string>
     */
    public static function perfisComOs(): array
    {
        return array_values(array_unique([...array_values(config('oee.mantenedores_area')),
            ...array_keys(array_filter(config('oee.perfis_acesso'), fn ($p) => ! empty($p['solicita'])))]));
    }

    /**
     * Só solicitante no app (sem perfil de mantenedor e sem aprovar/executar OS): vê as SS/OS dele e do centro de custo
     * (AcessoOs::filtrar) e abre SS; não avalia SS, não aponta horas e não recebe o alerta.
     */
    public static function soSolicitante(Usuario $u): bool
    {
        return ! $u->temPerfil(...array_values(config('oee.mantenedores_area')))
            && ! $u->pode('os_aprovar') && ! $u->pode('solicitacoes_manutencao');
    }

    /**
     * "Meus chamados" do app (0.30.0+; pedido do usuário em 15/12/2026): as SS e as OS que o usuário VÊ pela regra única
     * AcessoOs::filtrar — o solicitante vê as que abriu (ou foram abertas em nome dele) e as do centro de custo dele.
     * SS: as que ainda não viraram OS (pendentes e rejeitadas recentes); OS: as em aberto primeiro, depois as últimas.
     *
     * @return array{ss: list<array<string, mixed>>, os: list<array<string, mixed>>}
     */
    public function chamados(Usuario $u): array
    {
        // 21/12/2026 (app 0.33.0+): todas as situações (pendentes primeiro); cada uma abre o detalhe só leitura (detalheSs).
        $ss = $this->visiveis(SolicitacaoServico::query(), $u)
            ->with(['maquina' => fn ($q) => $q->withoutGlobalScopes(), 'areaExecutante' => fn ($q) => $q->withoutGlobalScopes(), 'solicitante', 'ordemServico'])
            ->orderByRaw("CASE status WHEN 'pendente' THEN 0 ELSE 1 END")->orderByDesc('id')->limit(40)->get();
        $abertos = OrdemServico::STATUS_ABERTOS;
        $os = $this->visiveis(OrdemServico::query(), $u)->with([...$this->relacoes(), 'mantenedores'])
            ->orderByRaw('CASE WHEN status IN ('.implode(',', array_fill(0, count($abertos), '?')).') THEN 0 ELSE 1 END', $abertos)
            ->orderByDesc('id')->limit(60)->get();
        $fuso = config('oee.fuso_exibicao');

        return [
            'ss' => $ss->map(fn ($s) => $this->ss($s) + ['minha' => (int) $s->solicitante_id === (int) $u->id])->values()->all(),
            'os' => $os->map(fn ($o) => $this->osResumo($o) + [
                'emitida_em' => $o->criado_em?->setTimezone($fuso)->format('d/m/Y'),
                'mantenedores_nomes' => $o->mantenedoresAtribuidos()->map(fn ($mt) => $mt->nomeExibicao())->values()->all(),
                'minha' => (int) $o->solicitante_id === (int) $u->id,
            ])->values()->all(),
        ];
    }

    /**
     * Detalhe da SS SÓ PARA LEITURA (app 0.33.0+, pedido do usuário em 21/12/2026: "Minhas solicitações" e "Meus
     * chamados" abrem qualquer SS, inclusive concluída, rejeitada e cancelada): dados, fotos/vídeos da abertura, histórico
     * e a OS gerada (com `ordem_id` só se o usuário vê a OS). Vale a SS do próprio usuário ou uma que ele vê (AcessoOs).
     */
    public function detalheSs(Usuario $u, int $id): array
    {
        $ss = SolicitacaoServico::where('solicitante_id', $u->id)->find($id) ?? $this->visiveis(SolicitacaoServico::query(), $u)->findOrFail($id);
        $ss->load(['maquina' => fn ($q) => $q->withoutGlobalScopes(), 'areaExecutante' => fn ($q) => $q->withoutGlobalScopes(), 'solicitante',
            'ordemServico', 'anexos', 'local', 'historico.usuario']);
        $fuso = HorarioApontamento::fuso();
        $os = $ss->ordemServico;
        $osVisivel = $os && $this->visiveis(OrdemServico::query(), $u)->whereKey($os->id)->exists();

        return $this->ss($ss) + [
            'unidade' => config('oee.unidades')[$ss->unidade] ?? $ss->unidade,
            'anexos' => $ss->anexos->map(fn ($a) => ['id' => (int) $a->id, 'nome' => $a->nome, 'mime' => $a->mime,
                'video' => $a->ehVideo(), 'tamanho' => (int) $a->tamanho, 'tamanho_texto' => $a->tamanhoLegivel()])->values()->all(),
            'historico' => $ss->historico->sortBy('id')->map(fn ($h) => [
                'quando' => $this->hora($h->criado_em, $fuso),
                'texto' => trim($h->rotuloAcao().($h->usuario ? ' — '.$h->usuario->nome : '').($h->observacao ? ': '.$h->observacao : '')),
            ])->values()->all(),
            'ordem' => $os ? [
                'id' => $osVisivel ? (int) $os->id : null,
                'numero' => $os->numeroFormatado(),
                'status_rotulo' => $os->rotuloStatus(),
                'concluida_em' => $this->hora($os->concluida_em, $fuso),
                'mantenedores' => $os->mantenedoresAtribuidos()->map(fn ($mt) => $mt->nomeExibicao())->values()->all(),
            ] : null,
        ];
    }

    /** SS do próprio usuário (as últimas 30). */
    public function minhasSolicitacoes(Usuario $u): Collection
    {
        return SolicitacaoServico::where('solicitante_id', $u->id)
            ->with(['maquina' => fn ($q) => $q->withoutGlobalScopes(), 'areaExecutante' => fn ($q) => $q->withoutGlobalScopes(), 'solicitante', 'ordemServico'])
            ->orderByDesc('id')->limit(30)->get();
    }

    /**
     * O mantenedor assume a SS: ela é aprovada e vira OS com ele como principal. Só o primeiro leva (a SS é relida com
     * trava dentro da transação).
     */
    public function assumir(Usuario $u, int $ssId): OrdemServico
    {
        $m = $this->exigirMantenedor($u);

        return DB::transaction(function () use ($u, $ssId, $m) {
            $ss = $this->visiveis(SolicitacaoServico::query(), $u)->lockForUpdate()->findOrFail($ssId);
            if ($ss->status !== 'pendente') {
                $quem = $ss->ordemServico?->responsavel?->nomeExibicao() ?? $ss->analisadoPor?->nome;
                throw ValidationException::withMessages(['ss' => 'Esta solicitação já foi '.($ss->status === 'aprovada' ? 'assumida' : 'analisada')
                    .($quem ? " por {$quem}" : '').'.']);
            }
            abort_unless(AcessoOs::podeAprovar($u, $ss), 403, 'Esta SS é de uma área executante que você não atende.');

            return $this->fluxo->aprovar($ss, $u, [$m->id], 'Assumida pelo aplicativo.');
        });
    }

    public function rejeitar(Usuario $u, int $ssId, string $motivo): void
    {
        $ss = $this->visiveis(SolicitacaoServico::query(), $u)->findOrFail($ssId);
        abort_unless(AcessoOs::podeAprovar($u, $ss), 403, 'Esta SS é de uma área executante que você não atende.');
        $this->fluxo->rejeitar($ss, $u, $motivo);
    }

    /**
     * Dados para abrir uma SS no app — o MESMO formulário do portal (SolicitacaoController::dadosFormulario), com as
     * mesmas listas e regras: unidades em que o usuário é Solicitante, áreas executantes, máquinas (inclusive as
     * inativas liberadas para SS), ferramentas/moldes, ativos não produtivos e itens de TI (cada recurso só nas unidades
     * que o aceitam, em `recursos`), centros de custo, tipos, prioridades, sugestões de título, o solicitante padrão (o
     * próprio usuário) e os limites dos anexos. Cada item traz a `unidade` para o app filtrar pela escolhida.
     */
    public function formulario(Usuario $u, bool $comFerramentaria = false): array
    {
        $areas = AcessoOs::areasParaSolicitar($u);

        // Ferramentaria (17/12/2026; no app desde a 0.32.0): só para o app que pede `?ferramentaria=1` — ele já tem o
        // molde (`ferramentas_molde`), os tipos da unidade e o prazo de entrega. Apps antigos não recebem a unidade.
        $unidades = SolicitantesUnidade::unidadesParaAbrir($u);
        if (! $comFerramentaria) {
            $unidades = array_values(array_diff($unidades, ['ferramentaria']));
        }

        return $this->montarFormulario($u, AcessoOs::podeSolicitar($u) && $unidades !== [],
            $unidades, $areas, AcessoOs::maquinasDasAreas($areas));
    }

    /**
     * Revisão da SS pelo aprovador ("Avaliar SS" no app) — os MESMOS dados do detalhe da SS no portal
     * (SolicitacaoController::dadosRevisao): a SS com os valores atuais dos campos, o formulário com as listas que o
     * aprovador pode escolher (as mesmas regras da abertura), as fotos e vídeos da abertura e os mantenedores da área.
     */
    public function revisao(Request $request, int $ssId): array
    {
        $u = $request->user();
        $d = app(SolicitacaoController::class)->dadosRevisao($request, $ssId);
        /** @var SolicitacaoServico $ss */
        $ss = $d['ss'];
        $recurso = match (true) {
            // Ferramenta/molde do portal (Ferramentaria; app 0.32.0+ manda em `ferramenta_molde_id`); `molde` false = SH4.
            (bool) $ss->ferramenta_molde_id => ['tipo' => 'ferramenta', 'id' => (int) $ss->ferramenta_molde_id, 'molde' => true],
            (bool) $ss->ferramenta_id => ['tipo' => 'ferramenta', 'id' => (int) $ss->ferramenta_id, 'molde' => false],
            (bool) $ss->ativo_manutencao_id => ['tipo' => 'ativo', 'id' => (int) $ss->ativo_manutencao_id],
            (bool) $ss->item_ti_id => ['tipo' => 'item_ti', 'id' => (int) $ss->item_ti_id],
            default => ['tipo' => 'maquina', 'id' => $ss->maquina_id ? (int) $ss->maquina_id : null],
        };
        $meu = $d['meuMantenedor'];

        return [
            'ss' => $this->ss($ss) + [
                'unidade' => $ss->unidade,
                'area_executante_id' => (int) $ss->area_executante_id,
                'recurso' => $recurso,
                // "O chamado é para" da SS (app 0.27.0+; inclui "geral" = serviço geral, sem máquina nem componente).
                'chamado_para' => RecursosChamado::doChamado($ss),
                // Componente ("submáquina") escolhido na SS (09/12/2026; app 0.20.0+), só com o recurso máquina.
                'componente_id' => $ss->componente_id ? (int) $ss->componente_id : null,
                // Local escolhido na SS (09/12/2026; app 0.21.0+). App antigo não envia `local_id`: o portal mantém o da SS.
                'local_id' => $ss->local_id ? (int) $ss->local_id : null,
                'centro_custo' => trim((string) $ss->centro_custo) ?: null,
                // Prazo de entrega da Ferramentaria (app 0.32.0+; AAAA-MM-DD ou null).
                'prazo_entrega' => $ss->prazo_entrega?->format('Y-m-d'),
                'tipo_valor' => $ss->tipo,
                'prioridade_valor' => $ss->prioridade,
                'risco_integridade' => (bool) $ss->risco_integridade,
                'solicitante_pessoa' => $ss->solicitante ? $this->pessoa($ss->solicitante) : null,
                'pendente' => $ss->status === 'pendente',
                // Máquina de outra unidade/área que a que vai atender: só aviso, a máquina fica (10/12/2026).
                'aviso_maquina' => $d['avisoMaquina'] ?? null,
            ],
            'formulario' => $this->montarFormulario($u, true, $d['unidadesSs'], $d['areas'], $d['maquinas'], $d['ccUsuario']),
            // Fotos e vídeos da abertura: o app baixa por os/solicitacoes/anexos/{id} (só quem vê a SS).
            'anexos' => $ss->anexos->map(fn ($a) => ['id' => (int) $a->id, 'nome' => $a->nome, 'mime' => $a->mime,
                'video' => $a->ehVideo(), 'tamanho' => (int) $a->tamanho, 'tamanho_texto' => $a->tamanhoLegivel()])->values()->all(),
            // Mantenedores das áreas que o aprovador pode escolher, com as áreas de cada um (app 0.25.0+: "Quem vai
            // atender" acompanha a área escolhida na tela; apps antigos mostram todos).
            'mantenedores' => AcessoOs::mantenedores()
                ->map(fn ($m) => ['m' => $m, 'areas' => $d['areas']->filter(fn ($a) => AcessoOs::mantenedorAtendeArea($m, $a))->pluck('id')->map(fn ($i) => (int) $i)->values()->all()])
                ->filter(fn ($x) => $x['areas'] !== [] || ($meu !== null && (int) $x['m']->id === (int) $meu->id))
                ->map(fn ($x) => ['id' => (int) $x['m']->id, 'nome' => $x['m']->nomeExibicao(), 'areas' => $x['areas'],
                    'eu' => $meu !== null && (int) $x['m']->id === (int) $meu->id])->values()->all(),
            'meu_mantenedor_id' => $meu ? (int) $meu->id : null,
        ];
    }

    /**
     * Aprovar a SS no app (com a revisão dos campos): a MESMA regra do portal (SolicitacaoController::revisarEAprovar).
     *
     * @return array{os: ?OrdemServico, mensagem: string}
     */
    public function aprovar(Request $request, int $ssId): array
    {
        $r = app(SolicitacaoController::class)->revisarEAprovar($request, $ssId);

        return ['os' => $r['os'], 'mensagem' => $r['mensagem']];
    }

    /** "Remover mantenedor" (só quem não tem apontamento nesta OS): a mesma regra do portal. */
    public function removerMantenedor(Usuario $u, int $osId, int $mantenedorId): void
    {
        $os = $this->buscarOs($u, $osId);
        AcessoOs::exigirAberta($os);
        abort_unless(AcessoOs::podeExecutar($u, $os), 403, 'Esta OS não é de uma área executante que você atende.');
        $mantenedor = Mantenedor::withoutGlobalScopes()->find($mantenedorId)
            ?? throw ValidationException::withMessages(['mantenedor_id' => 'Mantenedor não encontrado.']);
        $this->fluxo->removerMantenedor($os, $mantenedor, $u, 'aplicativo');
    }

    /** Formulário da SS para o app (abertura e revisão), com as listas já filtradas pelas regras do portal. */
    private function montarFormulario(Usuario $u, bool $pode, array $unidades, Collection $areas, Collection $maquinas, ?string $ccUsuario = null): array
    {
        return [
            'pode_solicitar' => $pode,
            'unidades' => array_map(fn ($un) => ['valor' => $un, 'rotulo' => config('oee.unidades')[$un] ?? $un], $unidades),
            'areas' => $areas->map(fn ($a) => ['id' => $a->id, 'nome' => $a->nome, 'unidade' => $a->unidade])->values()->all(),
            'maquinas' => $maquinas->map(fn ($mq) => [
                'id' => $mq->id, 'codigo' => rtrim((string) $mq->codigo), 'nome' => $mq->nome, 'unidade' => $mq->unidade,
                'areas' => $areas->filter(fn ($a) => AcessoOs::maquinaDaArea($mq, $a))->pluck('id')->values()->all(),
                // Centro de custo do cadastro da máquina (o portal o trava): o app mostra e não deixa trocar.
                'centro_custo' => trim((string) $mq->centro_custo) ?: null,
                // A máquina que a SS já tem: fica na lista mesmo de outra unidade (a tela não a tira ao filtrar).
                'fixa' => (bool) $mq->fixa,
            ])->values()->all(),
            // Recursos no lugar da máquina, cada um só nas unidades que o aceitam (apps antigos, até a 0.26.x).
            'recursos' => [
                'ferramenta' => RecursosChamado::unidadesDo('ferramenta'),
                'ativo' => RecursosChamado::unidadesDo('ativo'),
                'item_ti' => RecursosChamado::unidadesDo('item_ti'),
            ],
            // "O chamado é para:" (app 0.27.0+): opções por unidade, padrão e unidades sem "risco à integridade".
            'chamado_para' => RecursosChamado::paraApi(),
            'ferramentas' => AcessoOs::ferramentas()->map(fn ($f) => [
                'id' => $f->id, 'codigo' => $f->codigo(), 'descricao' => trim((string) $f->h4_descri), 'unidade' => $f->unidade,
            ])->values()->all(),
            'ativos' => AcessoOs::ativosManutencao()->map(fn ($a) => [
                'id' => $a->id, 'codigo' => $a->codigo, 'descricao' => $a->descricao, 'tipo' => $a->tipo, 'local' => $a->nomeDoLocal(),
                'unidade' => $a->unidade, 'centro_custo' => trim((string) $a->centro_custo) ?: null,
            ])->values()->all(),
            'itens_ti' => AcessoOs::itensTi()->map(fn ($i) => [
                'id' => $i->id, 'codigo' => $i->codigo(), 'descricao' => $i->descricao, 'unidade' => $i->unidade,
                'centro_custo' => trim((string) $i->centro_custo) ?: null, 'comigo' => (int) $i->responsavel_id === (int) $u->id,
                'rotulo' => AcessoOs::rotuloItemTi($i, $u), 'busca' => AcessoOs::buscaItemTi($i),
            ])->values()->all(),
            // Componentes ("submáquinas", 09/12/2026): TODOS os ativos da unidade, sem filtrar pela máquina, com onde cada
            // um está hoje; só no recurso máquina (com ou sem a máquina).
            'componentes' => AcessoOs::componentes()->map(fn ($c) => [
                'id' => (int) $c->id, 'codigo' => $c->codigo, 'descricao' => $c->descricao, 'unidade' => $c->unidade,
                'onde' => ltrim(AcessoOs::ondeEstaComponente($c), '· '),
            ])->values()->all(),
            // Locais (salas, banheiros…, 09/12/2026; app 0.21.0+): todas as unidades, sozinho ou junto do recurso; o CC
            // do local é a sugestão quando o CC não vem da máquina, do ativo ou do item de TI.
            'locais' => AcessoOs::locais()->map(fn ($l) => [
                'id' => (int) $l->id, 'codigo' => $l->codigo, 'nome' => $l->nome, 'tipo' => $l->tipo,
                'edificacao' => $l->edificacao?->nome, 'andar' => $l->andar, 'unidade' => $l->unidade,
                'centro_custo' => trim((string) $l->centro_custo) ?: null,
            ])->values()->all(),
            // Ferramentas/moldes do portal (Ferramentaria › Ferramentas / moldes; app 0.32.0+): o "Ferramenta / molde" da SS
            // da Ferramentaria (campo `ferramenta_molde_id`), como o `ferramentasMolde` do formulário do portal.
            'ferramentas_molde' => AcessoOs::ferramentasMolde()->map(fn ($f) => [
                'id' => (int) $f->id, 'codigo' => (string) $f->codigo, 'descricao' => (string) $f->descricao, 'unidade' => $f->unidade,
            ])->values()->all(),
            'tipos' => $this->opcoes(SolicitacaoServico::TIPOS),
            // Tipos de cada unidade (app 0.32.0+; SolicitacaoServico::tiposDaUnidade): Ferramentaria = Corretiva, Troca de
            // formação e Andamento. `tipos` continua para os apps antigos.
            'tipos_por_unidade' => collect(Unidades::areas())->mapWithKeys(fn ($un) => [$un => $this->opcoes(SolicitacaoServico::tiposDaUnidade($un))])->all(),
            // Prazo de entrega (app 0.32.0+): só nestas unidades, opcional e nunca no passado (data local de hoje).
            'prazo_entrega' => ['unidades' => ['ferramentaria'], 'hoje' => now(config('oee.fuso_exibicao'))->format('Y-m-d')],
            // Unidades sem o campo Local (Ferramentaria; a SS antiga fica com o que tinha).
            'sem_local' => ['ferramentaria'],
            'prioridades' => $this->opcoes(SolicitacaoServico::PRIORIDADES),
            // Texto só (apps antigos) e, no 0.25.0+, com unidade, máquina e local para filtrar como o portal
            // (SugestaoDescricao::escolher; no app, FormularioSs::sugestoesPara).
            'sugestoes' => array_column(SugestaoDescricao::paraTela(), 'texto'),
            'sugestoes_detalhe' => SugestaoDescricao::paraTela(),
            'centro_custo_usuario' => $ccUsuario ?? AcessoOs::centroCustoDo($u),
            // Lista para escolher o centro de custo quando não há máquina (ou a máquina não tem CC), como no portal.
            'centros_custo' => AcessoOs::centrosCusto()->map(fn ($c) => ['codigo' => $c->codigo(), 'descricao' => $c->descricao()])->values()->all(),
            // Solicitante padrão = quem está logado. Trocar por outro Solicitante da unidade: só nas unidades em que o
            // login tem cadastro de mantenedor ativo (SolicitantesUnidade::unidadesQueTrocam; app 0.26.0+).
            'solicitante' => $this->pessoa($u),
            'unidades_trocar_solicitante' => SolicitantesUnidade::unidadesQueTrocam($u),
            // app 0.30.0+: unidades em que pode ser ele mesmo o solicitante; nas outras (mantenedor que não é Solicitante
            // da unidade) a escolha de outro solicitante é obrigatória.
            'unidades_eu_mesmo' => AcessoOs::unidadesSolicitante($u),
            'anexos' => [
                'max_arquivos' => AnexosSolicitacao::MAX_ARQUIVOS,
                // O envio inteiro (todos os arquivos juntos) cabe no limite de upload do servidor (com folga para os campos).
                'max_bytes_total' => max(1024 * 1024, InteracaoController::limiteKb() * 1024 - 512 * 1024),
            ],
        ];
    }

    /**
     * Solicitantes possíveis numa unidade (busca por nome ou e-mail): só nas unidades em que quem está logado é Solicitante.
     *
     * @return list<array<string, mixed>>
     */
    public function solicitantes(Usuario $u, string $unidade, string $termo): array
    {
        if (! SolicitantesUnidade::podeTrocar($u, $unidade)) {
            throw ValidationException::withMessages(['unidade' => 'Só quem tem cadastro de mantenedor ativo nesta unidade troca o solicitante.']);
        }

        return app(SolicitantesUnidade::class)->buscar($unidade, $termo)->map(fn ($p) => $this->pessoa($p))->values()->all();
    }

    /** Pessoa para o app: nome, setor, centro de custo e se tem foto (GET /api/app/os/usuarios/{id}/foto). */
    private function pessoa(Usuario $p): array
    {
        return ['id' => (int) $p->id, 'nome' => $p->nome, 'email' => $p->email, 'setor' => $p->setor ?: $p->departamento,
            'centro_custo' => AcessoOs::centroCustoDo($p), 'foto' => $p->temFoto(), 'iniciais' => $p->iniciais()];
    }

    /** OS em aberto do mantenedor (as dele e as ainda sem ninguém), como "Minhas OS" do portal. */
    public function minhasOrdens(Usuario $u, ?Mantenedor $m): Builder
    {
        return $this->visiveis(OrdemServico::query(), $u)
            ->whereIn('status', OrdemServico::STATUS_ABERTOS)
            ->when($m, fn ($q) => $q->where(fn ($q) => $q->where('responsavel_id', $m->id)
                ->orWhereHas('mantenedores', fn ($w) => $w->where('os_mantenedores.id', $m->id))
                ->orWhere(fn ($q) => $q->whereNull('responsavel_id')->whereDoesntHave('mantenedores'))));
    }

    /**
     * "Minhas OS" do app = a mesma fila da página "Apontar horas" do portal (FilaApontamento): do mantenedor escolhido
     * em "Apontar como" (padrão: o próprio) e com os mesmos filtros. Sem parâmetros = a lista antiga.
     */
    public function listaOrdens(Usuario $u, array $parametros = []): array
    {
        $m = FilaApontamento::escolhido($u, $parametros['mantenedor_id'] ?? null);
        $ordens = FilaApontamento::aplicar($this->visiveis(OrdemServico::query(), $u), $m, FilaApontamento::filtros($parametros))
            ->with([...$this->relacoes(), 'mantenedores'])
            ->orderByDesc('maquina_parada')
            ->orderByRaw("CASE prioridade WHEN 'urgente' THEN 0 WHEN 'alta' THEN 1 WHEN 'media' THEN 2 ELSE 3 END")
            ->orderBy('id')->limit(100)->get();

        return $ordens->map(fn ($os) => $this->osResumo($os) + [
            'emitida_em' => $os->criado_em?->setTimezone(config('oee.fuso_exibicao'))->format('d/m/Y'),
            'mantenedores_nomes' => $os->mantenedoresAtribuidos()->map(fn ($mt) => $mt->nomeExibicao())->values()->all(),
        ])->values()->all();
    }

    /** Opções do "Apontar como" e o cabeçalho (jornada e horas de hoje) do mantenedor escolhido. */
    public function apontarComo(Usuario $u, mixed $mantenedorId): array
    {
        $m = FilaApontamento::escolhido($u, $mantenedorId);
        $eu = AcessoOs::mantenedorDo($u);

        return [
            // app 0.33.0+: `areas` = nomes das áreas do escolhido (check "Todas as OS das minhas áreas executantes").
            'escolhido' => $m ? ['id' => (int) $m->id, 'nome' => $m->nomeExibicao(), 'eu' => $eu && (int) $eu->id === (int) $m->id,
                'areas' => $m->areas()->orderBy('nome')->pluck('nome')->values()->all()]
                + FilaApontamento::cabecalho($m) : null,
            'opcoes' => FilaApontamento::opcoes($u)->map(fn ($mt) => ['id' => (int) $mt->id, 'nome' => FilaApontamento::rotulo($mt, $u)])->values()->all(),
            'situacoes' => $this->opcoes(FilaApontamento::SITUACOES),
            'responsavel' => $this->opcoes(FilaApontamento::RESPONSAVEL),
        ];
    }

    /** OS concluídas (dele) esperando a avaliação do solicitante. */
    public function paraAvaliar(Usuario $u, Mantenedor $m): Builder
    {
        return $this->visiveis(OrdemServico::query(), $u)->where('status', 'concluida')
            ->where(fn ($q) => $q->where('responsavel_id', $m->id)->orWhereHas('mantenedores', fn ($w) => $w->where('os_mantenedores.id', $m->id)));
    }

    public function listaAvaliacoes(Usuario $u): array
    {
        $m = AcessoOs::mantenedorDo($u);
        if (! $m) {
            return [];
        }

        return $this->paraAvaliar($u, $m)->with($this->relacoes())->orderByDesc('concluida_em')->limit(50)->get()
            ->map(fn ($os) => $this->osResumo($os))->values()->all();
    }

    public function buscarOs(Usuario $u, int $id): OrdemServico
    {
        return $this->visiveis(OrdemServico::query(), $u)
            ->with([...$this->relacoes(), 'apontamentos.mantenedor', 'solicitacao', 'mantenedores.usuario'])->findOrFail($id);
    }

    /** Tudo da OS para a tela do app (e para a tela travada do apontamento e a avaliação). */
    public function detalhe(Usuario $u, OrdemServico $os): array
    {
        $m = AcessoOs::mantenedorDo($u);
        $fuso = HorarioApontamento::fuso();
        $podeExecutar = AcessoOs::podeExecutar($u, $os);
        $acoes = $os->estaAberta() && $podeExecutar ? FluxoOrdemServico::acoesPossiveis($os) : [];
        unset($acoes['cancelar'], $acoes['reabrir'], $acoes['iniciar']); // cancelar/reabrir: só no portal; iniciar = apontamento
        $meu = $m ? $os->apontamentos->first(fn ($a) => (int) $a->mantenedor_id === (int) $m->id && $a->fim === null) : null;
        $aberta = $os->estaAberta();
        $this->fluxo->garantirChecklistDoPlano($os); // o checklist cadastrado na preventiva (inclusive itens novos do plano)
        $plano = $os->plano_preventiva_id ? $os->plano()->first() : null;
        $naOs = $os->mantenedoresAtribuidos();
        $disponiveis = $aberta && $podeExecutar
            ? AcessoOs::mantenedoresDaUnidade($os)->reject(fn ($mt) => $naOs->contains('id', (int) $mt->id))->values() : collect();

        return $this->osResumo($os) + [
            'servidor_agora' => now()->toIso8601String(),
            'descricao' => $os->descricao,
            'solucao' => $os->solucao,
            'tipo' => $os->rotuloTipo(),
            'abertura' => $this->hora($os->solicitacao?->criado_em ?? $os->criado_em, $fuso),
            'concluida_em' => $this->hora($os->concluida_em, $fuso),
            // app 0.33.0+: limite inferior do campo "Data/hora da conclusão" (abertura da OS ou fim do último apontamento), ISO.
            'conclusao_minimo' => collect([$os->criado_em, $os->apontamentos->max('fim')])->filter()->max()?->toIso8601String(),
            'total_minutos' => (int) $os->total_minutos,
            'pode_executar' => $podeExecutar,
            'pode_avaliar' => $os->status === 'concluida' && $podeExecutar && $os->solicitante_id !== null,
            'acoes' => collect($acoes)->map(fn ($rotulo, $acao) => ['acao' => $acao, 'rotulo' => $rotulo])->values()->all(),
            'meu_apontamento' => $meu ? $this->apontamento($meu) : null,
            'apontamentos' => $os->apontamentos->sortBy('inicio')->map(fn ($a) => $this->apontamento($a))->values()->all(),
            // Checklist da preventiva: o mantenedor responde no app (concluir exige todos respondidos).
            'checklist' => $os->checklist()->with('respondidoPor')->orderBy('ordem')->orderBy('id')->get()->map(fn ($i) => [
                'id' => (int) $i->id, 'descricao' => $i->descricao, 'resposta' => $i->resposta, 'observacao' => $i->observacao,
                'respondido_por' => $i->respondidoPor?->nome, 'respondido_em' => $this->hora($i->respondido_em, $fuso),
            ])->values()->all(),
            'respostas_checklist' => $this->opcoes(ChecklistOs::RESPOSTAS),
            // De qual preventiva (PAMP) a OS veio; preventiva sem plano ou plano sem itens: o app explica por que não há checklist.
            'plano' => $plano ? trim($plano->codigo.' — '.$plano->descricao) : null,
            'checklist_aviso' => $os->tipo !== 'preventiva' || $os->checklist()->exists() ? null
                : ($plano ? "A preventiva {$plano->codigo} não tem itens de checklist cadastrados (Ordens de serviço › Preventivas)."
                    : 'Esta OS preventiva foi aberta por uma solicitação, sem plano de preventiva: não há checklist cadastrado.'),
            'pode_responder_checklist' => $aberta && $podeExecutar,
            // Mantenedores da OS e os que este mantenedor pode incluir ("Adicionar mantenedor").
            // pode_remover: só quem ainda não tem apontamento nesta OS (regra de FluxoOrdemServico::removerMantenedor).
            'mantenedores' => $naOs->map(fn ($mt) => ['id' => (int) $mt->id, 'nome' => $mt->nomeExibicao(),
                'principal' => (int) $mt->id === (int) $os->responsavel_id,
                'apontando' => $os->apontamentos->contains(fn ($a) => (int) $a->mantenedor_id === (int) $mt->id && $a->fim === null),
                'pode_remover' => $aberta && $podeExecutar && ! $os->apontamentos->contains(fn ($a) => (int) $a->mantenedor_id === (int) $mt->id),
                // app 0.33.0+: por que não pode sair (apontando agora / já tem apontamento), FluxoOrdemServico::motivoNaoRemover.
                'motivo_nao_remover' => $aberta && $podeExecutar ? FluxoOrdemServico::motivoNaoRemover($os, (int) $mt->id) : null,
            ])->values()->all(),
            // O que ainda impede concluir (apontamento aberto de outro, mantenedor sem apontamento): o app avisa antes.
            'impedimentos_concluir' => $aberta ? $this->fluxo->impedimentosConcluir($os, $meu?->id) : [],
            'pode_adicionar_mantenedor' => $disponiveis->isNotEmpty(),
            // 21/12/2026: os ativos de QUALQUER área da unidade da OS, com as áreas (app 0.33.0+ busca por nome ou área).
            'mantenedores_disponiveis' => $disponiveis->map(fn ($mt) => ['id' => (int) $mt->id, 'nome' => $mt->nomeExibicao(),
                'areas' => $mt->areas->pluck('nome')->join(', ')])->values()->all(),
            // "Apontar como" (app 0.25.0+; a MESMA regra do select da OS no portal): quem aprova OS da área inicia o
            // cronômetro e lança horas à mão por qualquer mantenedor da área; "lançado por" = quem está logado.
            'apontar_como' => $this->apontarComoNaOs($u, $os, $m),
            'pode_lancar_horas' => $aberta && AcessoOs::podeAprovar($u, $os),
            // Quadro "Estoque" (app 0.25.0+): regra única EstoqueOrdemServico, a mesma do portal.
            'estoque' => $this->estoqueDaOs($u, $os),
            // "Ver imagens (N)" (app 0.25.0+): fotos e vídeos da OS (os da SS, levados na aprovação, e os anexados depois).
            'imagens' => count($this->anexosDaOs($os)),
        ];
    }

    /**
     * Galeria da OS: fotos e vídeos de todas as interações (inclusive os da abertura da SS, que viram interação na
     * aprovação). O app baixa cada um por os/interacoes/anexos/{id} (a mesma regra do portal: só quem vê a OS).
     *
     * @return list<array<string, mixed>>
     */
    public function anexosDaOs(OrdemServico $os): array
    {
        return AnexoInteracaoOs::whereIn('interacao_id', InteracaoOs::where('ordem_servico_id', $os->id)->select('id'))
            ->orderBy('id')->get()
            ->filter(fn ($a) => $a->ehImagem() || str_starts_with((string) $a->mime, 'video/'))
            ->map(fn ($a) => $this->anexoApp($a))->values()->all();
    }

    public function galeria(Usuario $u, int $osId): array
    {
        return ['anexos' => $this->anexosDaOs($this->buscarOs($u, $osId))];
    }

    /**
     * "Ver chat" (app 0.25.0+): as mensagens e o histórico da OS em ordem — a MESMA conversa da tela da OS no portal
     * (OrdemServicoController::conversa) —, com os anexos de cada mensagem e se dá para escrever (OS aberta).
     */
    public function conversa(Usuario $u, int $osId): array
    {
        $os = $this->buscarOs($u, $osId);
        $fuso = HorarioApontamento::fuso();
        $historico = $os->historicoCompleto()->with('usuario')->get();
        $linhas = OrdemServicoController::conversa($os->interacoes()->with(['usuario', 'anexos'])->orderBy('id')->get(), $historico);

        return [
            'pode_escrever' => $os->estaAberta(),
            'max_anexos' => InteracaoController::MAX_ARQUIVOS,
            'max_bytes' => InteracaoController::limiteKb() * 1024,
            'itens' => $linhas->map(function ($l) use ($u, $fuso) {
                $i = $l['item'];
                $base = ['id' => (int) $i->id, 'autor' => $i->usuario?->nome ?? 'Sistema', 'autor_id' => $i->usuario_id ? (int) $i->usuario_id : null,
                    'minha' => $i->usuario_id !== null && (int) $i->usuario_id === (int) $u->id, 'quando' => $this->hora($i->criado_em, $fuso)];
                if ($l['tipo'] === 'mensagem') {
                    return $base + ['tipo' => 'mensagem', 'texto' => $i->texto,
                        'anexos' => $i->anexos->map(fn ($a) => $this->anexoApp($a))->values()->all()];
                }

                return $base + ['tipo' => 'evento', 'acao' => $i->rotuloAcao(), 'status' => $i->mudancaStatus() ?: null, 'texto' => $i->observacao];
            })->values()->all(),
        ];
    }

    /** Envia a mensagem (texto e/ou fotos) pelo app — a regra única do portal (InteracaoController::registrar). */
    public function enviarMensagem(Request $request, int $osId): array
    {
        InteracaoController::registrar($request, $this->buscarOs($request->user(), $osId));

        return $this->conversa($request->user(), $osId);
    }

    private function anexoApp(AnexoInteracaoOs $a): array
    {
        return ['id' => (int) $a->id, 'nome' => $a->nome, 'mime' => $a->mime, 'video' => str_starts_with((string) $a->mime, 'video/'),
            'imagem' => $a->ehImagem(), 'tamanho' => (int) $a->tamanho, 'tamanho_texto' => $this->tamanhoTexto((int) $a->tamanho)];
    }

    private function tamanhoTexto(int $b): string
    {
        return $b >= 1048576 ? number_format($b / 1048576, 1, ',', '.').' MB' : max(1, (int) round($b / 1024)).' KB';
    }

    /** @return list<array{id: int, nome: string, eu: bool}> o próprio primeiro; outros só para quem aprova OS da área */
    private function apontarComoNaOs(Usuario $u, OrdemServico $os, ?Mantenedor $eu): array
    {
        $lista = $eu ? [['id' => (int) $eu->id, 'nome' => 'Eu ('.$eu->nomeExibicao().')', 'eu' => true]] : [];
        if ($os->estaAberta() && AcessoOs::podeAprovar($u, $os)) {
            foreach (AcessoOs::mantenedoresDaArea($os) as $mt) {
                if (! $eu || (int) $mt->id !== (int) $eu->id) {
                    $lista[] = ['id' => (int) $mt->id, 'nome' => $mt->nomeExibicao(), 'eu' => false];
                }
            }
        }

        return $lista;
    }

    private function estoqueDaOs(Usuario $u, OrdemServico $os): array
    {
        $estoque = app(EstoqueOrdemServico::class);
        $pode = $estoque->podeMexer($u, $os);
        $fuso = HorarioApontamento::fuso();
        $itens = $estoque->itens($os);

        return [
            'pode' => $pode,
            'total' => round($itens->sum(fn ($i) => (float) $i->valorTotal()), 2),
            'itens' => $itens->map(fn ($i) => [
                'id' => (int) $i->id, 'produto' => $i->produto?->descricao, 'marca' => $i->produto?->marca, 'quantidade' => (int) $i->quantidade,
                'valor_total' => $i->valorTotal(), 'lancado_por' => $i->criadoPor?->nome, 'data' => $this->hora($i->criado_em, $fuso),
            ])->values()->all(),
            'produtos' => $pode ? $estoque->produtosParaOs($os)->map(fn ($p) => [
                'id' => (int) $p->id, 'descricao' => $p->descricao, 'marca' => $p->marca, 'disponivel' => (int) $p->quantidade,
                'valor_unitario' => $p->valor_unitario !== null ? (float) $p->valor_unitario : null,
            ])->values()->all() : [],
        ];
    }

    /** Inclui um produto do estoque na OS (baixa na hora; a mesma regra do portal). */
    public function incluirEstoque(Usuario $u, int $osId, int $produtoId, int $quantidade): void
    {
        app(EstoqueOrdemServico::class)->incluir($this->buscarOs($u, $osId), $produtoId, $quantidade, $u);
    }

    /** Remove o item da OS (devolve ao estoque). @return int id da OS */
    public function removerEstoque(Usuario $u, int $itemId): int
    {
        $item = ItemEstoqueOs::validos()->findOrFail($itemId);
        $this->buscarOs($u, (int) $item->ordem_servico_id); // só de OS que o usuário enxerga
        app(EstoqueOrdemServico::class)->remover($item, $u);

        return (int) $item->ordem_servico_id;
    }

    /** "Lançar horas manualmente" pelo app: só quem aprova OS da área; a regra única FluxoOrdemServico::lancarHoras. */
    public function lancarHoras(Usuario $u, int $osId, array $dados): void
    {
        $os = $this->buscarOs($u, $osId);
        abort_unless(AcessoOs::podeAprovar($u, $os), 403, 'Só quem aprova OS desta área lança horas à mão.');
        $mantenedor = Mantenedor::withoutGlobalScopes()->where('ativo', true)->findOrFail((int) $dados['mantenedor_id']);
        $manual = isset($dados['minutos_normais'], $dados['minutos_extras']);
        $this->fluxo->lancarHoras($os, $mantenedor, ApontamentoEstado::deHoraLocal($dados['inicio']), ApontamentoEstado::deHoraLocal($dados['fim']),
            $dados['descricao'] ?? null, $manual ? (int) $dados['minutos_normais'] : null, $manual ? (int) $dados['minutos_extras'] : null, $u);
    }

    /** Respostas do checklist enviadas pelo app (só os itens informados): a mesma regra do portal. */
    public function responderChecklist(Usuario $u, int $osId, array $respostas): void
    {
        $os = $this->buscarOs($u, $osId);
        AcessoOs::exigirAberta($os);
        abort_unless(AcessoOs::podeExecutar($u, $os), 403, 'Esta OS não é de uma área executante que você atende.');
        $this->fluxo->responderChecklist($os, collect($respostas)->mapWithKeys(fn ($r) => [(int) $r['id'] => [
            'resposta' => $r['resposta'] ?? null, 'observacao' => $r['observacao'] ?? null,
        ]])->all(), $u);
    }

    /** "Adicionar mantenedor": quem executa a OS inclui outro mantenedor da área; ela passa a aparecer em "Minhas OS" dele. */
    public function adicionarMantenedor(Usuario $u, int $osId, int $mantenedorId): void
    {
        $os = $this->buscarOs($u, $osId);
        AcessoOs::exigirAberta($os);
        abort_unless(AcessoOs::podeExecutar($u, $os), 403, 'Esta OS não é de uma área executante que você atende.');
        $mantenedor = Mantenedor::withoutGlobalScopes()->find($mantenedorId)
            ?? throw ValidationException::withMessages(['mantenedor_id' => 'Mantenedor não encontrado.']);
        $this->fluxo->adicionarMantenedor($os, $mantenedor, $u, 'aplicativo');
    }

    /**
     * Inicia o apontamento: do próprio mantenedor ou, com `mantenedor_id`, de outro — só para quem aprova OS da área
     * (a mesma regra do "Apontar como" da OS no portal); "lançado por" = quem está logado.
     */
    public function iniciar(Usuario $u, int $osId, ?int $mantenedorId = null): ApontamentoHoras
    {
        $os = $this->buscarOs($u, $osId);
        AcessoOs::exigirAberta($os);
        abort_unless(AcessoOs::podeExecutar($u, $os), 403, 'Esta OS não é de uma área executante que você atende.');
        $eu = AcessoOs::mantenedorDo($u);
        if ($mantenedorId && (! $eu || $mantenedorId !== (int) $eu->id)) {
            abort_unless(AcessoOs::podeAprovar($u, $os), 403, 'Só quem aprova OS desta área aponta horas por outro mantenedor.');
            $outro = Mantenedor::withoutGlobalScopes()->where('ativo', true)->findOrFail($mantenedorId);

            return $this->fluxo->iniciarApontamento($os, $outro, $u);
        }

        return $this->fluxo->iniciarApontamento($os, $this->exigirMantenedor($u), $u);
    }

    /**
     * Encerra o apontamento do próprio mantenedor: descrição obrigatória, fim informado pelo celular (entre o início e
     * agora), "a máquina estava/está parada?" (grava na OS) e, se pedido, conclui a OS.
     */
    public function encerrar(Usuario $u, int $apId, string $descricao, bool $concluir, ?bool $maquinaParada, ?string $fimUtc): OrdemServico
    {
        $ap = ApontamentoHoras::findOrFail($apId);
        $os = $this->buscarOs($u, $ap->ordem_servico_id);
        // O próprio apontamento ou, para quem aprova OS da área, o de outro mantenedor (a mesma regra do portal).
        // (int): no SQL Server os ids chegam como texto.
        $eu = AcessoOs::mantenedorDo($u);
        abort_unless(($eu && (int) $ap->mantenedor_id === (int) $eu->id) || AcessoOs::podeAprovar($u, $os), 403, 'Você só pode encerrar os seus apontamentos.');
        $m = Mantenedor::withoutGlobalScopes()->findOrFail((int) $ap->mantenedor_id);
        if ($ap->fim !== null) {
            return $os; // já encerrado (ex.: o celular reenviou): nada a fazer
        }
        AcessoOs::exigirAberta($os);
        // Concluir (pedido do usuário em 08/12/2026): o que impede concluir a OS (outro mantenedor ainda apontando,
        // mantenedor sem apontamento, componentes) NUNCA impede encerrar o próprio apontamento — as horas fecham e
        // a OS continua aberta, com o aviso do que falta.
        $this->avisoEncerramento = null;
        if ($concluir && ($faltas = $this->fluxo->impedimentosConcluir($os, (int) $m->id))) {
            $concluir = false;
            $this->avisoEncerramento = 'Apontamento encerrado, mas a OS continua aberta. '.implode(' ', $faltas);
        }

        $agora = CarbonImmutable::now()->startOfMinute();
        $fim = $fimUtc ? rescue(fn () => CarbonImmutable::parse($fimUtc)->utc()->startOfMinute(), $agora, false) : $agora;
        $fim = $fim->greaterThan($agora) ? $agora : $fim;
        $fim = $fim->lessThan($ap->inicio) ? CarbonImmutable::parse($ap->inicio) : $fim;

        DB::transaction(function () use ($u, $ap, $os, $descricao, $concluir, $maquinaParada, $fim) {
            $this->fluxo->gravarApontamento($ap, $ap->inicio, $fim, $descricao);
            if ($maquinaParada !== null && $os->maquina_id && $maquinaParada !== (bool) $os->maquina_parada) {
                $os->forceFill(['maquina_parada' => $maquinaParada])->save();
                $this->fluxo->registrar($os, null, 'maquina_parada', $os->status, $os->status,
                    $maquinaParada ? 'Máquina parada (informado no aplicativo)' : 'Máquina funcionando (informado no aplicativo)', $u);
            }
            if ($concluir) {
                $this->fluxo->executarAcao($os->fresh(), 'concluir', $u, $descricao);
            }
        });

        return $os->fresh();
    }

    public function acao(Usuario $u, int $osId, string $acao, ?string $obs, ?\DateTimeInterface $concluidaEm = null): void
    {
        $os = $this->buscarOs($u, $osId);
        if (! in_array($acao, ['aguardar_material', 'aguardar_solicitante', 'retomar', 'concluir'], true)) {
            throw ValidationException::withMessages(['acao' => 'Esta ação é feita no portal.']);
        }
        AcessoOs::exigirAberta($os);
        abort_unless(AcessoOs::podeExecutar($u, $os), 403, 'Esta OS não é de uma área executante que você atende.');
        $this->fluxo->executarAcao($os, $acao, $u, $obs, $acao === 'concluir' ? $concluidaEm : null);
    }

    /**
     * Avaliação do SOLICITANTE feita no celular do mantenedor, com assinatura. Conta como a avaliação do solicitante
     * (FluxoOrdemServico::avaliar com ele), e o histórico registra quem estava logado no app.
     */
    public function avaliar(Usuario $u, int $osId, string $avaliacao, ?string $obs, string $assinatura, ?string $nome): OrdemServico
    {
        $os = $this->buscarOs($u, $osId);
        abort_unless($os->status === 'concluida', 422, 'Só dá para avaliar uma OS concluída.');
        abort_if($os->automatica && SsAutomatica::solicitanteEhIot($os->solicitante_id), 422, 'OS aberta pelo IoT: quem avalia é o administrador da unidade, no portal.');
        abort_unless(AcessoOs::podeExecutar($u, $os) || (int) $os->solicitante_id === (int) $u->id, 403, 'Esta OS não é sua.');
        $solicitante = $os->solicitante;
        if (! $solicitante) {
            throw ValidationException::withMessages(['os' => 'Esta OS não tem solicitante para avaliar (ex.: preventiva).']);
        }
        $png = $this->conferirAssinatura($assinatura);

        DB::transaction(function () use ($u, $os, $avaliacao, $obs, $png, $nome, $solicitante) {
            $this->fluxo->avaliar($os, $solicitante, $avaliacao, $obs);
            AssinaturaOs::create([
                'ordem_servico_id' => $os->id,
                'assinado_por_id' => $solicitante->id,
                'registrado_por_id' => $u->id,
                'nome_assinante' => mb_substr(trim((string) $nome) ?: $solicitante->nome, 0, 120),
                'avaliacao' => $avaliacao,
                'imagem_png' => $png,
            ]);
            $this->fluxo->registrar($os, null, 'assinatura', $os->status, $os->status,
                'Avaliação feita pelo solicitante no aplicativo, com assinatura, no celular de '.$u->nome.'.', $u);
        });

        return $os->fresh();
    }

    public function rodando(?Mantenedor $m): ?ApontamentoHoras
    {
        return $m ? ApontamentoHoras::where('mantenedor_id', $m->id)->whereNull('fim')
            ->with(['ordemServico' => fn ($q) => $q->with($this->relacoes())])->first() : null;
    }

    /**
     * SS/OS que o usuário vê no aplicativo: exatamente as regras do portal (AcessoOs::filtrar), que já restringem às
     * unidades habilitadas nos perfis do login — o mantenedor não vê nem é alertado por SS/OS de outra unidade.
     */
    public function visiveis(Builder $consulta, Usuario $u): Builder
    {
        return AcessoOs::filtrar($consulta, $u);
    }

    public function exigirMantenedor(Usuario $u): Mantenedor
    {
        return AcessoOs::mantenedorDo($u) ?? throw ValidationException::withMessages(['mantenedor' => 'Seu login não está ligado a um mantenedor. '
            .'Peça para um administrador ligar em Ordens de serviço › Mantenedores.']);
    }

    /** PNG em base64 (com ou sem "data:image/png;base64,"), até 600 KB. */
    private function conferirAssinatura(string $assinatura): string
    {
        return AssinaturaPng::conferir($assinatura, 'assinatura', 'Peça para o solicitante assinar no quadro.');
    }

    private function relacoes(): array
    {
        return ['maquina' => fn ($q) => $q->withoutGlobalScopes(), 'areaExecutante' => fn ($q) => $q->withoutGlobalScopes(),
            'solicitante', 'responsavel' => fn ($q) => $q->withoutGlobalScopes()];
    }

    private function osResumo(OrdemServico $os): array
    {
        $cc = trim((string) $os->centro_custo);

        return [
            'id' => $os->id,
            'numero' => $os->numeroFormatado(),
            'titulo' => $os->titulo,
            'status' => $os->status,
            'status_rotulo' => $os->rotuloStatus(),
            'prioridade' => $os->prioridade,
            'prioridade_rotulo' => $os->rotuloPrioridade(),
            'maquina' => $os->maquina ? trim(rtrim((string) $os->maquina->codigo).' · '.$os->maquina->nome) : null,
            'local' => $os->local?->rotuloCurto(),
            'maquina_parada' => (bool) $os->maquina_parada,
            'area' => $os->areaExecutante?->nome,
            'centro_custo' => $cc !== '' ? trim($cc.' · '.$this->descricaoCc($cc), ' ·') : null,
            'setor' => $os->solicitante?->setor ?: $os->centro_custo_solicitante,
            'solicitante' => $os->solicitante?->nome,
            'responsavel' => $os->responsavel?->nomeExibicao(),
        ];
    }

    private function ss(SolicitacaoServico $ss): array
    {
        return [
            'id' => $ss->id,
            'numero' => $ss->numeroFormatado(),
            'titulo' => $ss->titulo,
            'descricao' => $ss->descricao,
            'status' => $ss->status,
            'status_rotulo' => $ss->rotuloStatus(),
            'prioridade_rotulo' => $ss->rotuloPrioridade(),
            'tipo' => $ss->rotuloTipo(),
            'maquina' => $ss->maquina ? trim(rtrim((string) $ss->maquina->codigo).' · '.$ss->maquina->nome) : null,
            'local' => $ss->local?->rotuloCurto(),
            'maquina_parada' => (bool) $ss->maquina_parada,
            'area' => $ss->areaExecutante?->nome,
            'centro_custo' => $ss->centro_custo,
            'solicitante' => $ss->solicitante?->nome,
            'aberta_em' => $this->hora($ss->criado_em, HorarioApontamento::fuso()),
            'os' => $ss->relationLoaded('ordemServico') ? $ss->ordemServico?->numeroFormatado() : null,
            'motivo_rejeicao' => $ss->motivo_rejeicao,
        ];
    }

    public function ssPublica(SolicitacaoServico $ss): array
    {
        return $this->ss($ss);
    }

    private function apontamento(ApontamentoHoras $a): array
    {
        $fuso = HorarioApontamento::fuso();

        return [
            'id' => $a->id,
            'ordem_servico_id' => $a->ordem_servico_id,
            'mantenedor' => $a->mantenedor?->nomeExibicao(),
            'inicio_utc' => $a->inicio?->toIso8601String(),
            'fim_utc' => $a->fim?->toIso8601String(),
            'inicio' => $this->hora($a->inicio, $fuso),
            'fim' => $this->hora($a->fim, $fuso),
            'minutos' => (int) ($a->minutos_normais ?? 0) + (int) ($a->minutos_extras ?? 0),
            'descricao' => $a->descricao,
            'mantenedor_id' => (int) $a->mantenedor_id,
            'minutos_normais' => $a->fim ? (int) $a->minutos_normais : null,
            'minutos_extras' => $a->fim ? (int) $a->minutos_extras : null,
            'lancado_por' => $a->criadoPor?->nome,
        ];
    }

    private function descricaoCc(string $codigo): string
    {
        static $cache = [];

        return $cache[$codigo] ??= trim((string) CentroCusto::withoutGlobalScope('unidade')->where('ctt_custo', $codigo)->value('ctt_desc01'));
    }

    private function opcoes(array $mapa): array
    {
        return collect($mapa)->map(fn ($rotulo, $valor) => ['valor' => $valor, 'rotulo' => $rotulo])->values()->all();
    }

    private function hora(?CarbonInterface $valor, string $fuso): ?string
    {
        return $valor?->copy()->setTimezone($fuso)->format('d/m/Y H:i');
    }
}
