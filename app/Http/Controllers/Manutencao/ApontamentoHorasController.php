<?php

namespace App\Http\Controllers\Manutencao;

use App\Http\Controllers\Controller;
use App\Models\ApontamentoEstado;
use App\Models\Ferramentaria\ComponenteFerramentaria;
use App\Models\Ferramentaria\LoteFerramentaria;
use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\Mantenedor;
use App\Models\Manutencao\OrdemServico;
use App\Services\Ferramentaria\ComponentesFerramentaria;
use App\Services\Ferramentaria\LotesFerramentaria;
use App\Services\Ferramentaria\PainelFerramentaria;
use App\Services\Manutencao\FilaApontamento;
use App\Services\Manutencao\FluxoOrdemServico;
use App\Support\AcessoOs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Apontamento de horas da OS: o mantenedor inicia e o tempo corre até ele encerrar (com a descrição do serviço). Quem
 * aprova também lança/corrige à mão por qualquer mantenedor ("lançado por" = usuário logado).
 */
class ApontamentoHorasController extends Controller
{
    public function __construct(private FluxoOrdemServico $fluxo) {}

    /** Tela do mantenedor (boa no celular): o apontamento rodando e as OS dele/da fila para começar. */
    public function minhas(Request $request): View
    {
        $u = $request->user();
        // "Apontar como" (padrão: o próprio usuário) e filtros: regra única em FilaApontamento (a mesma do app).
        $eu = AcessoOs::mantenedorDo($u);
        $opcoes = FilaApontamento::opcoes($u);
        $mantenedor = FilaApontamento::escolhido($u, $request->query('mantenedor'));
        $outro = $mantenedor && (! $eu || (int) $mantenedor->id !== (int) $eu->id);
        $filtros = FilaApontamento::filtros($request->query());
        $rodando = $mantenedor ? ApontamentoHoras::where('mantenedor_id', $mantenedor->id)->whereNull('fim')->with('ordemServico')->first() : null;
        $ordens = FilaApontamento::ordenar(FilaApontamento::aplicar(AcessoOs::filtrar(OrdemServico::query(), $u), $mantenedor, $filtros))
            ->with(['maquina' => fn ($q) => $q->withoutGlobalScopes(), 'areaExecutante' => fn ($q) => $q->withoutGlobalScopes(),
                'mantenedores.usuario', 'responsavel.usuario'])
            ->limit(100)->get();
        // Ferramentaria (17/12/2026): START/OK do painel abrem com a OS e o componente escolhidos (?ordem=&componente=): a
        // OS vem primeiro, mesmo fora dos filtros (se o usuário a vê e ela está aberta).
        $ordemPedida = $request->integer('ordem') ?: null;
        if ($ordemPedida) {
            $pedida = $ordens->firstWhere('id', $ordemPedida) ?? AcessoOs::filtrar(OrdemServico::query(), $u)->whereKey($ordemPedida)
                ->whereIn('status', OrdemServico::STATUS_ABERTOS)->with(['maquina' => fn ($q) => $q->withoutGlobalScopes(), 'mantenedores.usuario', 'responsavel.usuario'])->first();
            if ($pedida) {
                $ordens = $ordens->reject(fn ($o) => (int) $o->id === (int) $pedida->id)->prepend($pedida)->values();
            }
        }
        $componentePedido = $request->integer('componente') ?: null;
        $lotePedido = $request->integer('lote') ?: null;
        // Componentes (Kanban) das OS da Ferramentaria da lista e o do apontamento rodando, com os lotes de peças (17/12/2026).
        $ferr = ComponenteFerramentaria::validos()->whereIn('ordem_servico_id', $ordens->where('unidade', 'ferramentaria')->pluck('id')->push($rodando?->ordem_servico_id)->filter()->unique()->values()->all())
            ->with(['componente', 'etapas.etapa', 'etapaAtual', 'ordemServico', 'lotes.etapaAtual'])->orderBy('prioridade')->get();
        app(LotesFerramentaria::class)->garantirTodos($ferr);
        $ferr->each(fn ($c) => $c->loadMissing('lotes.etapaAtual'));
        $ferrRodando = $rodando?->ordem_componente_id ? $ferr->first(fn ($c) => (int) $c->ordem_componente_id === (int) $rodando->ordem_componente_id) : null;
        if ($ferrRodando && $rodando->ferr_lote_id) {
            $lotePedido = (int) $rodando->ferr_lote_id;
        }
        $ferrPrioridades = $ferrRodando && ComponentesFerramentaria::podeMudarPrioridade($u, $ferrRodando) ? app(ComponentesFerramentaria::class)->listaPrioridades() : [];
        // Para outro mantenedor, "Iniciar" só nas OS em que o usuário pode lançar por ele (a mesma regra da tela da OS).
        $podeIniciar = $ordens->mapWithKeys(fn ($os) => [$os->id => ! $outro || AcessoOs::podeAprovar($u, $os)]);
        $cabecalho = $mantenedor ? FilaApontamento::cabecalho($mantenedor) : null;
        // Card "Apontar horas" (pedido do usuário em 17/12/2026): ao entrar pelo menu (sem nada no endereço) a tela abre
        // antes a escolha de quem aponta, com a jornada e as horas de hoje de cada opção. Confirmar = a tela filtrada.
        // 18/12/2026: só a unidade do menu no endereço ainda abre o card; quem já tem apontamento RODANDO não vê o card.
        $escolha = $mantenedor && ! $rodando && array_diff(array_keys($request->query()), ['unidade']) === []
            ? $opcoes->map(fn ($m) => ['mantenedor' => $m, 'eu' => $eu && (int) $m->id === (int) $eu->id] + FilaApontamento::cabecalho($m))->values()
            : null;

        return view('manutencao.apontamentos.minhas', compact('mantenedor', 'rodando', 'ordens', 'opcoes', 'outro', 'filtros', 'podeIniciar', 'cabecalho', 'eu', 'escolha',
            'ferr', 'ferrRodando', 'ferrPrioridades', 'ordemPedida', 'componentePedido', 'lotePedido'));
    }

    public function iniciar(Request $request, int $ordem): RedirectResponse|JsonResponse
    {
        $os = $this->buscarOs($request, $ordem);
        AcessoOs::exigirAberta($os);
        $this->exigirArea($request, $os);
        $mantenedor = $this->mantenedor($request, $os);
        // Ferramentaria (17/12/2026): com componentes no Kanban, o apontamento é sempre num LOTE de peças ainda em
        // andamento (START no card do lote); só o componente vale quando ele tem um lote aberto só.
        $ordemComponenteId = null;
        $loteId = null;
        $doKanban = ComponenteFerramentaria::validos()->where('ordem_servico_id', $os->id)->get();
        if ($doKanban->isNotEmpty()) {
            app(LotesFerramentaria::class)->garantirTodos($doKanban);
            $lote = $request->filled('lote_id') ? LotesFerramentaria::doApontamento($request->integer('lote_id'), (int) $os->id) : null;
            if (! $lote && $request->filled('componente_id')) {
                $item = $doKanban->firstWhere('id', $request->integer('componente_id'));
                $abertos = $item ? $item->lotes()->whereNull('concluido_em')->get() : collect();
                $lote = $abertos->count() === 1 ? $abertos->first() : null;
            }
            if (! $lote) {
                throw ValidationException::withMessages(['lote_id' => 'Escolha o lote de peças (ainda em andamento) em que vai apontar.']);
            }
            $ordemComponenteId = (int) $doKanban->firstWhere('id', $lote->ferr_componente_id)->ordem_componente_id;
            $loteId = (int) $lote->id;
        }
        // START do Painel TV (21/12/2026): quem já aponta em QUALQUER OS não começa outro — a frase pedida pelo usuário.
        if ($request->input('voltar') === 'painel' && ($aberto = ApontamentoHoras::where('mantenedor_id', $mantenedor->id)->whereNull('fim')->first())) {
            throw ValidationException::withMessages(['mantenedor_id' => PainelFerramentaria::mensagemJaApontando($aberto, $mantenedor->nomeExibicao())]);
        }
        $this->fluxo->iniciarApontamento($os, $mantenedor, $request->user(), $ordemComponenteId, $loteId);
        $mensagem = "Apontamento iniciado na {$os->numeroFormatado()} para {$mantenedor->nome}.";

        // START pelo pop-up do Painel TV da Ferramentaria (18/12/2026): volta para o painel, com a mensagem dele; pelo
        // JavaScript do painel (21/12/2026) responde em JSON e o painel só atualiza os cards.
        return $this->voltarPainel($request, $mensagem) ?? back()->with('ok', $mensagem);
    }

    public function encerrar(Request $request, int $apontamento): RedirectResponse|JsonResponse
    {
        $ap = $this->buscar($request, $apontamento);
        abort_unless($ap->fim === null, 422, 'Este apontamento já foi encerrado.');
        $dados = $request->validate(['descricao' => ['required', 'string', 'max:1000'], 'concluir_os' => ['nullable', 'boolean'],
            'estado_lote' => ['nullable', 'in:'.implode(',', array_keys(LoteFerramentaria::ESTADOS))]],
            ['descricao.required' => 'Descreva o serviço feito neste apontamento.']);
        // "Encerrar horas" do pop-up do Painel TV da Ferramentaria (18/12/2026): encerra, muda o estado do lote (se pediu)
        // e volta para o painel. Regra do estado: LotesFerramentaria::mudarEstado.
        // 21/12/2026: o pop-up do OK também tem "Concluir a OS" (mesmas regras do Apontar horas: o que impede concluir não
        // impede encerrar as horas).
        if ($request->input('voltar') === 'painel') {
            $osPainel = $ap->ordemServico()->first();
            $faltas = [];
            if ($request->boolean('concluir_os')) {
                abort_unless(AcessoOs::podeExecutar($request->user(), $osPainel), 403, 'Esta OS não é de uma área executante que você atende.');
                $faltas = $this->fluxo->impedimentosConcluir($osPainel, (int) $ap->mantenedor_id) ?: [];
            }
            $this->fluxo->encerrarApontamento($ap, $dados['descricao']);
            $lote = $ap->ferr_lote_id && ! empty($dados['estado_lote']) ? LoteFerramentaria::ativos()->whereNull('concluido_em')->find($ap->ferr_lote_id) : null;
            if ($lote && $lote->estado !== $dados['estado_lote']) {
                app(LotesFerramentaria::class)->mudarEstado($lote, $dados['estado_lote'], $request->user());
            }
            $mensagem = 'Apontamento de '.($ap->mantenedor()->withoutGlobalScopes()->value('nome') ?? '').' encerrado.';
            if ($request->boolean('concluir_os') && $faltas === []) {
                $this->fluxo->executarAcao($osPainel->fresh(), 'concluir', $request->user(), $dados['descricao']);
                $mensagem .= ' OS '.$osPainel->numeroFormatado().' concluída: agora é com o solicitante, que vai avaliar.';
            } elseif ($faltas !== []) {
                $mensagem .= ' A OS continua aberta: '.implode(' ', $faltas);
            }

            return $this->voltarPainel($request, $mensagem);
        }
        $os = $ap->ordemServico()->first();
        // "Concluir a OS também": só sem outro apontamento aberto e com todo mantenedor da OS tendo apontado. O que
        // impede concluir NUNCA impede encerrar as horas (pedido do usuário em 08/12/2026): encerra e a OS continua aberta.
        $concluir = $request->boolean('concluir_os');
        $faltas = [];
        if ($concluir) {
            abort_unless(AcessoOs::podeExecutar($request->user(), $os), 403, 'Esta OS não é de uma área executante que você atende.');
            AcessoOs::exigirAberta($os);
            $faltas = $this->fluxo->impedimentosConcluir($os, (int) $ap->mantenedor_id);
            $concluir = $faltas === [];
        }
        $this->fluxo->encerrarApontamento($ap, $dados['descricao']);
        if ($faltas !== []) {
            return back()->with('ok', 'Apontamento encerrado.')->with('erro', 'A OS continua aberta: '.implode(' ', $faltas));
        }

        if ($concluir) {
            $this->fluxo->executarAcao($os->fresh(), 'concluir', $request->user(), $dados['descricao']);

            return redirect()->route('os.ordens.show', $os)->with('ok', 'Apontamento encerrado e OS concluída: agora é com o solicitante, que vai avaliar.');
        }

        return back()->with('ok', 'Apontamento encerrado. A OS continua aberta.');
    }

    /** Volta para o Painel TV da Ferramentaria: JSON para o JavaScript do painel, senão o redirecionamento. Fora do painel = null. */
    private function voltarPainel(Request $request, string $mensagem): RedirectResponse|JsonResponse|null
    {
        if ($request->input('voltar') !== 'painel') {
            return null;
        }

        return $request->expectsJson() ? response()->json(['ok' => true, 'mensagem' => $mensagem])
            : redirect()->route('ferramentaria.painel')->with('painel_ok', $mensagem);
    }

    /** Lançamento manual (início e fim informados). */
    public function store(Request $request, int $ordem): RedirectResponse
    {
        $os = $this->buscarOs($request, $ordem);
        AcessoOs::exigirAberta($os);
        abort_unless(AcessoOs::podeAprovar($request->user(), $os), 403, 'Esta OS não é de uma área executante que você atende.');
        $dados = $this->validar($request);
        // Só mantenedor ATIVO e da unidade que o usuário enxerga.
        $mantenedor = Mantenedor::where('ativo', true)->findOrFail($dados['mantenedor_id']);
        // Regra única (a mesma do app): FluxoOrdemServico::lancarHoras.
        $manual = isset($dados['minutos_normais'], $dados['minutos_extras']);
        $this->fluxo->lancarHoras($os, $mantenedor, $dados['inicio'], $dados['fim'], $dados['descricao'] ?? null,
            $manual ? (int) $dados['minutos_normais'] : null, $manual ? (int) $dados['minutos_extras'] : null, $request->user());

        return back()->with('ok', 'Horas lançadas.');
    }

    public function update(Request $request, int $apontamento): RedirectResponse
    {
        $ap = $this->buscar($request, $apontamento);
        $dados = $this->validar($request);
        // Quem não aprova OS da área só corrige o próprio apontamento (não troca o mantenedor).
        if (! AcessoOs::podeAprovar($request->user(), $ap->ordemServico)) {
            $dados['mantenedor_id'] = $ap->mantenedor_id;
        }
        $ap->mantenedor_id = $dados['mantenedor_id'];
        $ap->unsetRelation('mantenedor');
        $this->gravar($ap, $dados);

        return back()->with('ok', 'Apontamento corrigido.');
    }

    public function destroy(Request $request, int $apontamento): RedirectResponse
    {
        $ap = $this->buscar($request, $apontamento);
        abort_unless(AcessoOs::podeAprovar($request->user(), $ap->ordemServico), 403, 'Só quem aprova OS desta área pode excluir um apontamento.');
        $os = $ap->ordemServico;
        $texto = ($ap->mantenedor()->withoutGlobalScopes()->value('nome') ?? '').': '.$ap->inicio->setTimezone(config('oee.fuso_exibicao'))->format('d/m H:i');
        $ap->delete();
        $this->fluxo->recalcularTotal($os->id);
        $this->fluxo->registrar($os, null, 'horas_excluidas', $os->status, $os->status, $texto, $request->user());

        return back()->with('ok', 'Apontamento excluído.');
    }

    private function validar(Request $request): array
    {
        $dados = $request->validate([
            // Só mantenedores que o usuário enxerga (unidade).
            'mantenedor_id' => ['required', 'integer', function ($campo, $valor, $falhar) {
                if (! Mantenedor::whereKey((int) $valor)->exists()) {
                    $falhar('Mantenedor não encontrado.');
                }
            }],
            'inicio' => ['required', 'date'],
            'fim' => ['required', 'date'],
            'descricao' => ['nullable', 'string', 'max:1000'],
            'minutos_normais' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'minutos_extras' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ], ['inicio.required' => 'Informe o início.', 'fim.required' => 'Informe o fim.']);
        $dados['inicio'] = ApontamentoEstado::deHoraLocal($dados['inicio']);
        $dados['fim'] = ApontamentoEstado::deHoraLocal($dados['fim']);
        $manual = isset($dados['minutos_normais'], $dados['minutos_extras']);
        FluxoOrdemServico::conferirPeriodo($dados['inicio'], $dados['fim'], $manual ? (int) $dados['minutos_normais'] : null,
            $manual ? (int) $dados['minutos_extras'] : null);

        return $dados;
    }

    private function gravar(ApontamentoHoras $ap, array $dados): void
    {
        // Minutos informados à mão valem só se vierem os dois; senão o portal separa normal × extra pela jornada.
        $manual = isset($dados['minutos_normais'], $dados['minutos_extras']);
        $this->fluxo->gravarApontamento($ap, $dados['inicio'], $dados['fim'], $dados['descricao'] ?? null,
            $manual ? (int) $dados['minutos_normais'] : null, $manual ? (int) $dados['minutos_extras'] : null);
    }

    /** O próprio mantenedor (pelo login) ou, para quem aprova, o mantenedor escolhido. */
    private function mantenedor(Request $request, OrdemServico $os): Mantenedor
    {
        if ($request->filled('mantenedor_id') && AcessoOs::podeAprovar($request->user(), $os)) {
            return Mantenedor::withoutGlobalScopes()->where('ativo', true)->findOrFail($request->integer('mantenedor_id'));
        }
        $m = AcessoOs::mantenedorDo($request->user());
        if (! $m) {
            throw ValidationException::withMessages(['mantenedor_id' => 'Seu login não está ligado a um mantenedor. Peça para um administrador ligar em Ordens de serviço › Mantenedores.']);
        }

        return $m;
    }

    private function exigirArea(Request $request, OrdemServico $os): void
    {
        abort_unless(AcessoOs::podeExecutar($request->user(), $os), 403, 'Esta OS não é de uma área executante que você atende.');
    }

    private function buscarOs(Request $request, int $id): OrdemServico
    {
        return AcessoOs::filtrar(OrdemServico::query(), $request->user())->findOrFail($id);
    }

    private function buscar(Request $request, int $id): ApontamentoHoras
    {
        $ap = ApontamentoHoras::findOrFail($id);
        $os = $this->buscarOs($request, $ap->ordem_servico_id);
        AcessoOs::exigirAberta($os); // corrigir, encerrar ou excluir apontamento só com a OS aberta
        $u = $request->user();
        $meu = AcessoOs::mantenedorDo($u);
        abort_unless(AcessoOs::podeAprovar($u, $os) || ($meu && (int) $meu->id === (int) $ap->mantenedor_id), 403, 'Você só pode mexer nos seus apontamentos.');

        return $ap;
    }
}
