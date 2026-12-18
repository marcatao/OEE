{{-- Um LOTE de peças de um componente da OS da Ferramentaria (17/12/2026): "2 pç — RETÍFICA — Andamento", as etapas que
     essas peças já concluíram e, para quem executa a OS, o estado (Andamento, Pendente, Parado, Concluído — 18/12/2026),
     "Dividir lote", OK (quadros <dialog>) e Apontar
     horas. Regra única: LotesFerramentaria. Variáveis: $lote, $item, $mexe, $voltar (os | apontar | painel), $mantenedorId
     (opcional), $comApontar (opcional, padrão true). --}}
@use('App\Services\Ferramentaria\LotesFerramentaria')
@php($nomesEtapas = $item->etapas->mapWithKeys(fn ($e) => [(int) $e->etapa_id => $e->etapa?->nome]))
@php($feitasLote = $nomesEtapas->filter(fn ($nome, $id) => $lote->concluiu((int) $id))->values())
@php($concluido = (bool) $lote->concluido_em)
<li @class(['ferr-lote', 'ferr-lote-parado' => ! $concluido && $lote->parado(), 'ferr-lote-concluido' => $concluido]) id="lote-{{ $lote->id }}">
  <span class="ferr-lote-texto"><b>{{ $lote->rotuloPecas() }}</b> — <strong>{{ $concluido ? 'Concluído' : $lote->etapaAtual?->nome }}</strong>
    @unless ($concluido) — <span @class(['ferr-lote-estado', 'erro' => $lote->parado()])>{{ $lote->rotuloEstado() }}</span>@endunless
    <small class="suave ferr-lote-feitas">{{ $feitasLote->isEmpty() ? 'nenhuma etapa concluída' : '✓ '.$feitasLote->join(' ✓ ') }}</small></span>
  @if ($mexe && ! $concluido)
    @php([$opcoesOk, $padraoOk] = app(LotesFerramentaria::class)->opcoesDoOk($item, $lote))
    @php($paraDividir = app(LotesFerramentaria::class)->etapasParaDividir($item, $lote))
    <span class="ferr-lote-acoes">
      <form method="post" action="{{ route('ferramentaria.lotes.estado', $lote->id) }}">@csrf
        <input type="hidden" name="voltar" value="{{ $voltar }}"><input type="hidden" name="mantenedor_id" value="{{ $mantenedorId ?? '' }}">
        <select name="estado" class="ferr-lote-estado-campo" data-auto-enviar aria-label="Estado do lote de {{ $lote->rotuloPecas() }}">
          @foreach (\App\Models\Ferramentaria\LoteFerramentaria::ESTADOS as $chave => $rotulo)
            <option value="{{ $chave }}" @selected($lote->estado === $chave)>{{ $rotulo }}</option>
          @endforeach
        </select>
        <noscript><button class="botao secundario pequeno" type="submit">Mudar estado</button></noscript></form>
      @if ($lote->quantidade > 1 && $paraDividir->isNotEmpty())
        <button type="button" class="botao secundario pequeno" data-abrir-dialogo="dividir-{{ $lote->id }}">Dividir lote</button>
      @endif
      @if ($comApontar ?? true)
        <a class="botao secundario pequeno" href="{{ route('os.minhas', ['ordem' => $item->ordem_servico_id, 'componente' => $item->id, 'lote' => $lote->id]) }}">Apontar horas</a>
      @endif
      <button type="button" class="botao pequeno" data-abrir-dialogo="ok-{{ $lote->id }}">@include('layouts.partials.icone', ['nome' => 'check']) OK</button>
    </span>
    <dialog class="dialogo" id="dividir-{{ $lote->id }}" aria-labelledby="dividir-{{ $lote->id }}-t">
      <form method="post" action="{{ route('ferramentaria.lotes.dividir', $lote->id) }}">@csrf
        <input type="hidden" name="voltar" value="{{ $voltar }}"><input type="hidden" name="mantenedor_id" value="{{ $mantenedorId ?? '' }}">
        <h2 id="dividir-{{ $lote->id }}-t">Dividir lote — {{ $lote->rotuloPecas() }} em {{ $lote->etapaAtual?->nome }}</h2>
        <p class="suave">{{ $item->nome() }}. As peças separadas vão para outra etapa do roteiro que elas ainda não fizeram.</p>
        <div class="campos">
          <label>Quantas peças saem
            <input type="number" name="quantidade" min="1" max="{{ $lote->quantidade - 1 }}" value="1" required data-rotulo="Quantidade de peças"></label>
          <label>Para qual etapa
            <select name="etapa_id" required data-rotulo="Etapa">
              @foreach ($paraDividir as $e)<option value="{{ $e->etapa_id }}">{{ $e->etapa?->nome }}</option>@endforeach
            </select></label>
        </div>
        <small class="suave">De 1 a {{ $lote->quantidade - 1 }} peça(s).</small>
        <div class="acoes"><button class="botao" type="submit">Dividir</button>
          <button class="botao secundario" type="button" data-fechar-dialogo>Cancelar</button></div>
      </form>
    </dialog>
    <dialog class="dialogo" id="ok-{{ $lote->id }}" aria-labelledby="ok-{{ $lote->id }}-t">
      <form method="post" action="{{ route('ferramentaria.lotes.ok', $lote->id) }}">@csrf
        <input type="hidden" name="voltar" value="{{ $voltar }}"><input type="hidden" name="mantenedor_id" value="{{ $mantenedorId ?? '' }}">
        <h2 id="ok-{{ $lote->id }}-t">OK — {{ $lote->rotuloPecas() }} em {{ $lote->etapaAtual?->nome }}</h2>
        <p>Concluir <strong>{{ $lote->etapaAtual?->nome }}</strong> para estas {{ $lote->rotuloPecas() }} de {{ $item->nome() }}.</p>
        @if ($opcoesOk->isEmpty())
          <p class="aviso">É a última etapa do roteiro para estas peças: o lote fica concluído.</p>
        @else
          <label>Próxima etapa
            <select name="proxima_etapa_id" data-rotulo="Próxima etapa">
              @foreach ($opcoesOk as $e)<option value="{{ $e->etapa_id }}" @selected((int) $e->etapa_id === (int) $padraoOk)>{{ $e->etapa?->nome }}</option>@endforeach
            </select></label>
          <small class="suave">Padrão: a próxima etapa do roteiro ainda não feita. Pode escolher outra.</small>
        @endif
        <label>Descrição do serviço <small class="suave">(opcional; encerra o seu apontamento neste lote, se houver)</small>
          <textarea name="descricao" rows="2" maxlength="1000"></textarea></label>
        <div class="acoes"><button class="botao" type="submit">Confirmar OK</button>
          <button class="botao secundario" type="button" data-fechar-dialogo>Cancelar</button></div>
      </form>
    </dialog>
  @endif
</li>
