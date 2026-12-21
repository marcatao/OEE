<?php

namespace App\Services\Ferramentaria;

use App\Models\Ferramentaria\ComponenteEtapa;
use App\Models\Ferramentaria\ComponenteFerramentaria;
use App\Models\Ferramentaria\LoteFerramentaria;
use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\OrdemServico;
use App\Models\Usuario;
use App\Services\Manutencao\FluxoOrdemServico;
use App\Support\AcessoOs;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Regra ÚNICA dos LOTES DE PEÇAS dos componentes da OS da Ferramentaria (pedido do usuário em 17/12/2026, prévia
 * aprovada):
 * - ao virar OS: 1 lote com todas as peças na 1ª etapa do roteiro (OS que já existia: o lote nasce na primeira vez que a
 *   OS é aberta, com a etapa e as etapas já concluídas do componente — `garantir`);
 * - "Dividir lote": N peças (1 até a quantidade − 1) vão para outra etapa do roteiro que elas ainda não fizeram (nunca a
 *   atual: na mesma etapa elas se juntariam de novo);
 * - OK: conclui a etapa atual para as peças do lote e manda para a próxima etapa não concluída do roteiro (o mantenedor
 *   pode escolher outra ainda não feita); sem nenhuma pendente o lote fica concluído. Só sem OUTRA pessoa apontando no
 *   lote (o controlador encerra antes o apontamento de quem dá o OK). "Passar peças para outra etapa" (Painel TV,
 *   18/12/2026) = o mesmo OK com a quantidade: menos que o lote = só essas peças concluem a etapa e vão (o resto fica);
 * - estado (LoteFerramentaria::ESTADOS): todo lote que CHEGA numa etapa nasce Pendente; o START do apontamento passa
 *   para Andamento (`aoIniciarApontamento`); os outros estados são escolhidos à mão;
 * - lotes do mesmo componente na mesma etapa e com as mesmas etapas concluídas se JUNTAM sozinhos (o mais antigo fica,
 *   o outro é encerrado; os apontamentos abertos passam para o que ficou; estado pela LoteFerramentaria::PRECEDENCIA);
 * - status do componente = Σ etapas concluídas por peça ÷ (peças × etapas do roteiro) — ComponenteFerramentaria::percentual.
 * Tudo vai para o histórico da OS (quem, quando, de → para, quantidade).
 */
class LotesFerramentaria
{
    public function __construct(private readonly FluxoOrdemServico $fluxo) {}

    /** Componente com OS e sem nenhum lote ganha o lote inicial (as OS de antes dos lotes). */
    public function garantir(ComponenteFerramentaria $item): void
    {
        if (! $item->ordem_servico_id || $item->excluido_em || LoteFerramentaria::where('ferr_componente_id', $item->id)->exists()) {
            return;
        }
        DB::transaction(function () use ($item) {
            ComponenteFerramentaria::whereKey($item->id)->lockForUpdate()->first(['id']);
            if (LoteFerramentaria::where('ferr_componente_id', $item->id)->exists()) {
                return;
            }
            $item->load('etapas');
            $feitas = $item->etapas->whereNotNull('concluida_em')->pluck('etapa_id')->map(fn ($id) => (int) $id)->all();
            $lote = new LoteFerramentaria(['ferr_componente_id' => $item->id, 'quantidade' => max(1, (int) $item->quantidade),
                'estado' => $item->estado ?: 'andamento']);
            $lote->definirConcluidas($feitas);
            $pendentes = $item->etapas->whereNull('concluida_em');
            $atual = $pendentes->first(fn ($e) => (int) $e->etapa_id === (int) $item->etapa_atual_id) ?? $pendentes->first();
            $lote->etapa_atual_id = $item->concluido_em || ! $atual ? null : $atual->etapa_id;
            $lote->concluido_em = $lote->etapa_atual_id ? null : ($item->concluido_em ?? now());
            $lote->save();
        });
        $item->unsetRelation('lotes');
    }

    /** @param  iterable<ComponenteFerramentaria>  $itens */
    public function garantirTodos(iterable $itens): void
    {
        foreach ($itens as $item) {
            if ($item->ordem_servico_id && ! ($item->relationLoaded('lotes') && $item->lotes->isNotEmpty())) {
                $this->garantir($item);
            }
        }
    }

    /** Lote inicial da 2ª aprovação: todas as peças na 1ª etapa do roteiro. */
    public function criarInicial(ComponenteFerramentaria $item, Usuario $usuario): LoteFerramentaria
    {
        $item->load('etapas.etapa');
        $primeira = $item->etapas->first();

        return LoteFerramentaria::create(['ferr_componente_id' => $item->id, 'quantidade' => max(1, (int) $item->quantidade),
            'etapa_atual_id' => $primeira?->etapa_id, 'estado' => 'pendente', 'concluidas' => '']);
    }

    /** Estado do lote: Andamento, Pendente, Parado ou Concluído (LoteFerramentaria::ESTADOS). */
    public function mudarEstado(LoteFerramentaria $lote, string $estado, Usuario $usuario): void
    {
        if (! isset(LoteFerramentaria::ESTADOS[$estado])) {
            throw ValidationException::withMessages(['estado' => 'Escolha Andamento, Pendente, Parado ou Concluído.']);
        }
        $item = $this->itemAberto($lote);
        $this->exigirLoteEmAndamento($lote);
        if ($lote->estado === $estado) {
            return;
        }
        DB::transaction(function () use ($lote, $estado, $item, $usuario) {
            $de = $lote->rotuloEstado();
            $lote->forceFill(['estado' => $estado])->save();
            $this->registrar($item, 'lote_estado', "{$item->nome()}: estado do lote de {$lote->rotuloPecas()} em {$lote->etapaAtual?->nome} {$de} → {$lote->rotuloEstado()}.", $usuario);
            $this->atualizarComponente($item);
        });
    }

    /**
     * START do apontamento num lote (FluxoOrdemServico::iniciarApontamento): o lote passa para Andamento (de Pendente,
     * Parado ou Concluído), com a linha no histórico. Lote que não está mais em aberto: nada muda.
     */
    public function aoIniciarApontamento(int $loteId, Usuario $usuario): void
    {
        $lote = LoteFerramentaria::ativos()->whereNull('concluido_em')->with('etapaAtual')->find($loteId);
        $item = $lote && $lote->estado !== 'andamento' ? ComponenteFerramentaria::validos()->with(['etapas', 'ordemServico'])->find($lote->ferr_componente_id) : null;
        if (! $item) {
            return;
        }
        $de = $lote->rotuloEstado();
        $lote->forceFill(['estado' => 'andamento'])->save();
        $this->registrar($item, 'lote_estado', "{$item->nome()}: estado do lote de {$lote->rotuloPecas()} em {$lote->etapaAtual?->nome} {$de} → Andamento (início do apontamento).", $usuario);
        $this->atualizarComponente($item);
    }

    /** "Dividir lote": $quantidade peças vão para $etapaId (etapa do roteiro que elas não fizeram e que não é a atual). */
    public function dividir(LoteFerramentaria $lote, int $quantidade, int $etapaId, Usuario $usuario): LoteFerramentaria
    {
        $item = $this->itemAberto($lote);
        $this->exigirLoteEmAndamento($lote);
        if ($lote->quantidade < 2) {
            throw ValidationException::withMessages(['quantidade' => 'Um lote de 1 peça não se divide.']);
        }
        if ($quantidade < 1 || $quantidade > $lote->quantidade - 1) {
            throw ValidationException::withMessages(['quantidade' => 'Informe de 1 a '.($lote->quantidade - 1).' peça(s).']);
        }
        $destino = $this->etapasParaDividir($item, $lote)->first(fn ($e) => (int) $e->etapa_id === $etapaId);
        if (! $destino) {
            throw ValidationException::withMessages(['etapa_id' => 'Escolha uma etapa do roteiro que essas peças ainda não fizeram (e que não seja a atual).']);
        }

        return DB::transaction(function () use ($lote, $quantidade, $destino, $item, $usuario) {
            $lote = $this->travar($lote);
            if ($quantidade > $lote->quantidade - 1) {
                throw ValidationException::withMessages(['quantidade' => 'O lote mudou: agora tem '.$lote->rotuloPecas().'.']);
            }
            $de = $lote->etapaAtual?->nome;
            $lote->forceFill(['quantidade' => $lote->quantidade - $quantidade])->save();
            $novo = new LoteFerramentaria(['ferr_componente_id' => $item->id, 'quantidade' => $quantidade, 'etapa_atual_id' => $destino->etapa_id, 'estado' => 'pendente']);
            $novo->definirConcluidas($lote->concluidasIds());
            $novo->save();
            $this->registrar($item, 'lote_dividido', "{$item->nome()}: lote dividido — {$quantidade} pç {$de} → {$destino->etapa?->nome} (ficaram {$lote->rotuloPecas()} em {$de}).", $usuario);
            $this->juntar($item, $usuario);
            $this->atualizarComponente($item);

            return $novo->fresh() ?? $novo;
        });
    }

    /**
     * OK: conclui a etapa atual para as peças do lote. Próxima = $proximaId (uma etapa do roteiro ainda não feita por
     * elas) ou a padrão (a seguinte do roteiro ainda não feita; depois as que ficaram para trás). Sem pendente = concluído.
     * $quantidade menor que o lote ("Passar peças para outra etapa" do Painel TV) = só essas peças concluem a etapa e vão
     * num lote novo; o resto fica na etapa atual (e quem aponta nele continua apontando).
     */
    /** @return ?LoteFerramentaria o lote em que as peças estão agora (null = concluíram o roteiro) — 21/12/2026, para o painel reiniciar o apontamento nele. */
    public function ok(LoteFerramentaria $lote, ?int $proximaId, Usuario $usuario, ?int $quantidade = null): ?LoteFerramentaria
    {
        $item = $this->itemAberto($lote);
        $this->exigirLoteEmAndamento($lote);
        if ($quantidade !== null && $quantidade !== (int) $lote->quantidade) {
            return $this->destino($this->okParcial($lote, $item, $quantidade, $proximaId, $usuario));
        }
        $outros = $this->apontando($lote, $item);
        if ($outros->isNotEmpty()) {
            throw ValidationException::withMessages(['ok' => $outros->map(fn ($a) => $a->mantenedor?->nomeExibicao() ?? 'Um mantenedor')->unique()->join(', ')
                .' ainda está apontando neste lote: o OK só vale quando ninguém mais estiver apontando nele.']);
        }
        DB::transaction(function () use ($lote, $proximaId, $item, $usuario) {
            $lote = $this->travar($lote);
            $atual = $lote->etapa_atual_id;
            $de = $lote->etapaAtual?->nome;
            $feitas = [...$lote->concluidasIds(), (int) $atual];
            $proxima = $this->proximaEtapa($item, $feitas, (int) $atual, $proximaId);
            $lote->definirConcluidas($feitas);
            // Na etapa nova o lote chega Pendente (o START passa para Andamento).
            $lote->forceFill(['etapa_atual_id' => $proxima?->etapa_id, 'concluido_em' => $proxima ? null : now(), 'estado' => $proxima ? 'pendente' : 'andamento'])->save();
            $this->registrar($item, 'lote_ok', "{$item->nome()}: OK — {$lote->rotuloPecas()} concluíram {$de}"
                .($proxima ? " → {$proxima->etapa?->nome}" : ' — todas as etapas do roteiro').'.', $usuario);
            $this->juntar($item, $usuario);
            $this->atualizarComponente($item);
        });

        return $this->destino($lote);
    }

    /** Onde as peças ficaram depois do OK: o lote (ou aquele em que ele foi juntado), se ainda está numa etapa. */
    private function destino(LoteFerramentaria $lote): ?LoteFerramentaria
    {
        $lote = LoteFerramentaria::find($lote->id);
        if ($lote?->juntado_no_id) {
            $lote = LoteFerramentaria::find($lote->juntado_no_id);
        }

        return $lote && ! $lote->concluido_em && ! $lote->encerrado_em && $lote->etapa_atual_id ? $lote : null;
    }

    /** OK de só $quantidade peças do lote: elas concluem a etapa atual e vão num lote novo para a próxima. */
    private function okParcial(LoteFerramentaria $lote, ComponenteFerramentaria $item, int $quantidade, ?int $proximaId, Usuario $usuario): LoteFerramentaria
    {
        if ($quantidade < 1 || $quantidade > $lote->quantidade) {
            throw ValidationException::withMessages(['quantidade' => 'Informe de 1 a '.$lote->quantidade.' peça(s).']);
        }

        return DB::transaction(function () use ($lote, $item, $quantidade, $proximaId, $usuario) {
            $lote = $this->travar($lote);
            if ($quantidade > $lote->quantidade - 1) {
                throw ValidationException::withMessages(['quantidade' => 'O lote mudou: agora tem '.$lote->rotuloPecas().'.']);
            }
            $atual = (int) $lote->etapa_atual_id;
            $de = $lote->etapaAtual?->nome;
            $feitas = [...$lote->concluidasIds(), $atual];
            $proxima = $this->proximaEtapa($item, $feitas, $atual, $proximaId);
            $lote->forceFill(['quantidade' => $lote->quantidade - $quantidade])->save();
            $novo = new LoteFerramentaria(['ferr_componente_id' => $item->id, 'quantidade' => $quantidade, 'etapa_atual_id' => $proxima?->etapa_id,
                'estado' => $proxima ? 'pendente' : 'andamento', 'concluido_em' => $proxima ? null : now()]);
            $novo->definirConcluidas($feitas);
            $novo->save();
            $this->registrar($item, 'lote_ok', "{$item->nome()}: OK de {$quantidade} pç — concluíram {$de}"
                .($proxima ? " → {$proxima->etapa?->nome}" : ' — todas as etapas do roteiro')." (ficaram {$lote->rotuloPecas()} em {$de}).", $usuario);
            $this->juntar($item, $usuario);
            $this->atualizarComponente($item);

            return $novo;
        });
    }

    /** Próxima etapa depois de concluir a atual: a escolhida (ainda não feita) ou a padrão; null = não falta nenhuma. */
    private function proximaEtapa(ComponenteFerramentaria $item, array $feitas, int $atual, ?int $proximaId): ?ComponenteEtapa
    {
        $pendentes = $item->etapas->filter(fn ($e) => ! in_array((int) $e->etapa_id, $feitas, true))->values();
        if ($pendentes->isEmpty()) {
            return null;
        }
        if ($proximaId) {
            return $pendentes->first(fn ($e) => (int) $e->etapa_id === $proximaId)
                ?? throw ValidationException::withMessages(['proxima_etapa_id' => 'Escolha uma etapa do roteiro que essas peças ainda não fizeram.']);
        }
        $ordemAtual = (int) ($item->etapas->first(fn ($e) => (int) $e->etapa_id === $atual)?->ordem ?? 0);

        return $pendentes->first(fn ($e) => $e->ordem > $ordemAtual) ?? $pendentes->first();
    }

    /** Etapas do roteiro para onde o lote pode ir ao dividir: não feitas por ele e diferentes da atual. */
    public function etapasParaDividir(ComponenteFerramentaria $item, LoteFerramentaria $lote): Collection
    {
        $item->loadMissing('etapas.etapa');
        $feitas = $lote->concluidasIds();

        return $item->etapas->filter(fn ($e) => ! in_array((int) $e->etapa_id, $feitas, true) && (int) $e->etapa_id !== (int) $lote->etapa_atual_id)->values();
    }

    /** Etapas que podem vir depois do OK (as do roteiro ainda não feitas, sem a atual) e a padrão. @return array{0: Collection, 1: ?int} */
    public function opcoesDoOk(ComponenteFerramentaria $item, LoteFerramentaria $lote): array
    {
        $opcoes = $this->etapasParaDividir($item, $lote);
        $ordemAtual = (int) ($item->etapas->first(fn ($e) => (int) $e->etapa_id === (int) $lote->etapa_atual_id)?->ordem ?? 0);
        $padrao = $opcoes->first(fn ($e) => $e->ordem > $ordemAtual) ?? $opcoes->first();

        return [$opcoes, $padrao ? (int) $padrao->etapa_id : null];
    }

    /**
     * Apontamentos abertos de OUTRAS pessoas no lote (e os antigos, sem lote, no componente). $mantenedorId = quem está
     * dando o OK (o dele não conta: o controlador encerra antes).
     */
    public function apontando(LoteFerramentaria $lote, ComponenteFerramentaria $item, ?int $mantenedorId = null): Collection
    {
        return ApontamentoHoras::whereNull('fim')
            ->where(fn ($q) => $q->where('ferr_lote_id', $lote->id)
                ->orWhere(fn ($s) => $s->whereNull('ferr_lote_id')->where('ordem_componente_id', $item->ordem_componente_id ?: -1)))
            ->when($mantenedorId, fn ($q) => $q->where('mantenedor_id', '<>', $mantenedorId))
            ->with(['mantenedor' => fn ($q) => $q->withoutGlobalScopes()])->get();
    }

    /** Lote que se pode trabalhar (para o Apontar horas): ativo, não concluído, de um componente de OS aberta. */
    public static function doApontamento(int $loteId, int $osId): ?LoteFerramentaria
    {
        $lote = LoteFerramentaria::ativos()->whereNull('concluido_em')->with('item')->find($loteId);

        return $lote && $lote->item && ! $lote->item->excluido_em && (int) $lote->item->ordem_servico_id === $osId ? $lote : null;
    }

    /** Junta os lotes do componente com a mesma etapa e as mesmas etapas concluídas. */
    private function juntar(ComponenteFerramentaria $item, Usuario $usuario): void
    {
        $lotes = LoteFerramentaria::ativos()->where('ferr_componente_id', $item->id)->orderBy('id')->lockForUpdate()->get();
        foreach ($lotes->groupBy(fn ($l) => $l->chave()) as $grupo) {
            if ($grupo->count() < 2) {
                continue;
            }
            $fica = $grupo->first();
            $saem = $grupo->slice(1);
            $antes = $grupo->map(fn ($l) => $l->rotuloPecas())->join(' + ');
            $estado = collect(LoteFerramentaria::PRECEDENCIA)->first(fn ($e) => $grupo->contains('estado', $e)) ?? 'andamento';
            foreach ($saem as $l) {
                ApontamentoHoras::where('ferr_lote_id', $l->id)->whereNull('fim')->update(['ferr_lote_id' => $fica->id]);
                $l->forceFill(['encerrado_em' => now(), 'juntado_no_id' => $fica->id])->save();
            }
            $fica->forceFill(['quantidade' => (int) $grupo->sum('quantidade'), 'estado' => $estado])->save();
            $onde = $fica->etapa_atual_id ? $fica->etapaAtual?->nome : 'concluídos';
            $this->registrar($item, 'lotes_juntados', "{$item->nome()}: lotes juntados em {$onde} — {$antes} = {$fica->rotuloPecas()}.", $usuario);
        }
    }

    /**
     * Componente acompanha os lotes: etapa concluída quando TODAS as peças a fizeram; concluído quando todos os lotes
     * terminaram; etapa atual = a do lote mais adiantado no roteiro ainda em aberto; parado = todos os abertos parados.
     */
    private function atualizarComponente(ComponenteFerramentaria $item): void
    {
        $item->unsetRelation('lotes');
        $item->load(['etapas', 'lotes']);
        $lotes = $item->lotes;
        foreach ($item->etapas as $e) {
            $todas = $lotes->isNotEmpty() && $lotes->every(fn ($l) => $l->concluiu((int) $e->etapa_id));
            if ($todas && ! $e->concluida_em) {
                $e->forceFill(['concluida_em' => now(), 'concluida_por_id' => auth()->id()])->save();
            } elseif (! $todas && $e->concluida_em) {
                $e->forceFill(['concluida_em' => null, 'concluida_por_id' => null])->save();
            }
        }
        $abertos = $lotes->whereNull('concluido_em');
        $ordem = $item->etapas->mapWithKeys(fn (ComponenteEtapa $e) => [(int) $e->etapa_id => (int) $e->ordem]);
        $atual = $abertos->sortBy(fn ($l) => $ordem[(int) $l->etapa_atual_id] ?? 999)->first();
        $item->forceFill([
            'etapa_atual_id' => $atual?->etapa_atual_id ?? $item->etapa_atual_id,
            'concluido_em' => $abertos->isEmpty() && $lotes->isNotEmpty() ? ($item->concluido_em ?? now()) : null,
            'estado' => $abertos->isNotEmpty() && $abertos->every(fn ($l) => $l->parado()) ? 'parado' : 'andamento',
        ])->save();
        app(ComponentesFerramentaria::class)->sincronizarComponenteOs($item);
    }

    private function itemAberto(LoteFerramentaria $lote): ComponenteFerramentaria
    {
        if ($lote->encerrado_em) {
            throw ValidationException::withMessages(['lote' => 'Este lote já foi juntado a outro: atualize a tela.']);
        }
        $item = ComponenteFerramentaria::validos()->with(['componente', 'etapas.etapa', 'ordemServico'])->find($lote->ferr_componente_id);
        if (! $item || ! $item->ordemServico) {
            throw ValidationException::withMessages(['lote' => 'O componente deste lote não está numa OS.']);
        }
        AcessoOs::exigirAberta($item->ordemServico);

        return $item;
    }

    private function exigirLoteEmAndamento(LoteFerramentaria $lote): void
    {
        if ($lote->concluido_em || ! $lote->etapa_atual_id) {
            throw ValidationException::withMessages(['lote' => 'Este lote já fez todas as etapas do roteiro.']);
        }
    }

    private function travar(LoteFerramentaria $lote): LoteFerramentaria
    {
        $atual = LoteFerramentaria::whereKey($lote->id)->lockForUpdate()->first();
        if (! $atual || $atual->encerrado_em || $atual->concluido_em) {
            throw ValidationException::withMessages(['lote' => 'Este lote acabou de mudar (juntado ou concluído): atualize a tela.']);
        }

        return $atual;
    }

    private function registrar(ComponenteFerramentaria $item, string $acao, string $texto, Usuario $usuario): void
    {
        $os = OrdemServico::withoutGlobalScopes()->find($item->ordem_servico_id);
        $this->fluxo->registrar($os, null, $acao, $os?->status, $os?->status, $texto, $usuario);
    }
}
