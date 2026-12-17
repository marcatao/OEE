{{-- Conteúdo do Painel TV - Ferramentaria (trocado a cada 30 s). Uma coluna por etapa ativa; cards pela prioridade.
     Card: imagem à esquerda; nome do componente (sublinhado), "O.S: nº | DATA: prazo", ferramenta/molde, roteiro, status
     com a barra verde e os botões START e OK (Apontar horas com a OS e o componente). Faixa verde = apontamento rodando;
     "Parado" = destaque cinza/vermelho. Variáveis: $etapas, $colunas, $rodando, $agora, $total. --}}
@php($hoje = $agora->format('Y-m-d'))
@if ($etapas->isEmpty())
  <p class="tv-vazio">Nenhuma etapa ativa (Ferramentaria › Etapas).</p>
@else
<div class="ferr-kanban" style="--ferr-colunas: {{ $etapas->count() }}">
  @foreach ($etapas as $etapa)
    @php($cards = $colunas[(int) $etapa->id] ?? collect())
    <section class="ferr-coluna" aria-label="Etapa {{ $etapa->nome }}">
      <header class="ferr-coluna-cab"><span>{{ $etapa->nome }}</span><span class="ferr-contador">{{ $cards->count() }}</span></header>
      <div class="ferr-coluna-cards" data-tv-rolar>
        @foreach ($cards as $c)
          @php($os = $c->ordemServico)
          @php($molde = $os?->ferramentaMolde ?? $os?->ferramenta)
          @php($pct = $c->percentual())
          @php($atrasado = $os?->prazo_entrega && $os->prazo_entrega->format('Y-m-d') < $hoje)
          <article @class(['ferr-card', 'ferr-card-rodando' => isset($rodando[(int) $c->ordem_componente_id]), 'ferr-card-parado' => $c->parado()])>
            <header class="ferr-card-titulo"><u>{{ $c->nome() }}</u>
              <span class="ferr-card-selos">@if ($c->parado())<b class="ferr-selo-parado">PARADO</b>@endif<b class="ferr-selo-prioridade" title="Prioridade">P{{ $c->prioridade }}</b></span></header>
            <div class="ferr-card-corpo">
              <div class="ferr-card-imagem">
                @if ($c->imagem_caminho)<img src="{{ route('ferramentaria.componentes.imagem', $c->id) }}" alt="" loading="lazy">@else<span>sem imagem</span>@endif
              </div>
              <div class="ferr-card-texto">
                <p>O.S: <strong>{{ $os?->id }}</strong> | DATA: <strong @class(['ferr-atrasado' => $atrasado])>{{ $os?->prazo_entrega?->format('d/m/Y') ?? '—' }}</strong></p>
                <p class="ferr-card-suave">{{ $molde ? $molde->codigo().' | '.trim((string) $molde->h4_descri) : 'Serviço geral' }}</p>
                <p class="ferr-card-roteiro">
                  @foreach ($c->etapas as $e)@if (! $loop->first) -&gt; @endif<span @class(['feito' => $e->concluida_em, 'atual' => (int) $e->etapa_id === (int) $c->etapa_atual_id])>{{ $e->etapa?->nome }}</span>@endforeach
                </p>
                <p>STATUS: <strong>{{ $c->etapasConcluidas() }} de {{ $c->totalEtapas() }}</strong> <span class="ferr-card-suave">· {{ $c->quantidade }} pç</span></p>
                <span class="ferr-card-barra" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="Andamento"><b style="width:{{ $pct }}%"></b></span>
                <small class="ferr-card-suave">{{ $pct }}%</small>
              </div>
            </div>
            <div class="ferr-card-acoes">
              <a class="ferr-start" href="{{ route('os.minhas', ['ordem' => $c->ordem_servico_id, 'componente' => $c->id]) }}">START</a>
              <a class="ferr-ok" href="{{ route('os.minhas', ['ordem' => $c->ordem_servico_id, 'componente' => $c->id]) }}#componente-{{ $c->id }}">OK</a>
            </div>
          </article>
        @endforeach
      </div>
    </section>
  @endforeach
</div>
@endif
