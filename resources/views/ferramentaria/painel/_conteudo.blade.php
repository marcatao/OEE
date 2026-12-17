{{-- Conteúdo do Painel TV - Ferramentaria (trocado a cada 30 s). Uma coluna por etapa ativa e UM CARD POR LOTE de peças
     (pedido do usuário em 17/12/2026), pela prioridade do componente. Card só com: título (abre a OS), "OS nº", "Prazo",
     barra do status com %, START, OK e a prioridade (botão com o seletor 1–50 só para os Gestores e o Administrador de
     Ferramentaria; para os outros, só o número). Componente dividido: mesma cor de borda nos lotes dele + selo "2/4 pç".
     Borda verde = alguém apontando no lote; "PARADO" = lote parado. Variáveis: $etapas, $colunas, $rodando, $agora,
     $total, $cores, $pecasTotais, $prioridades. --}}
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
        @foreach ($cards as $lote)
          @php($c = $lote->item)
          @php($os = $c->ordemServico)
          @php($pct = $c->percentual())
          @php($cor = $cores[(int) $c->id] ?? null)
          @php($atrasado = $os?->prazo_entrega && $os->prazo_entrega->format('Y-m-d') < $hoje)
          <article @class(['ferr-card', 'ferr-card-lote', 'ferr-card-rodando' => isset($rodando[(int) $lote->id]), 'ferr-card-parado' => $lote->parado(), 'ferr-cor-'.$cor => $cor])>
            <header class="ferr-card-titulo">
              <a class="ferr-card-link" href="{{ route('os.ordens.show', $c->ordem_servico_id) }}#lote-{{ $lote->id }}" target="_blank" rel="noopener"><u>{{ $c->nome() }}</u></a>
              <span class="ferr-card-selos">
                @if ($lote->parado())<b class="ferr-selo-parado">PARADO</b>@endif
                @if ($cor)<b class="ferr-selo-pecas" title="{{ $lote->quantidade }} de {{ $pecasTotais[(int) $c->id] }} peças">{{ $lote->quantidade }}/{{ $pecasTotais[(int) $c->id] }} pç</b>@endif
                @if ($prioridades)
                  <button type="button" class="ferr-selo-prioridade ferr-prio-botao" data-prioridade-url="{{ route('ferramentaria.componentes.prioridade', $c->id) }}"
                    data-prioridade-atual="{{ $c->prioridade }}" data-prioridade-nome="{{ $c->nome() }} · {{ $os?->numeroFormatado() }}"
                    aria-label="Mudar a prioridade de {{ $c->nome() }} (agora {{ $c->prioridade }})" title="Mudar a prioridade">⇅ P{{ $c->prioridade }}</button>
                @else
                  <b class="ferr-selo-prioridade" title="Prioridade">P{{ $c->prioridade }}</b>
                @endif
              </span>
            </header>
            <div class="ferr-card-texto ferr-card-texto-lote">
              <p>OS nº <strong>{{ str_pad((string) $c->ordem_servico_id, 6, '0', STR_PAD_LEFT) }}</strong></p>
              <p>Prazo: <strong @class(['ferr-atrasado' => $atrasado])>{{ $os?->prazo_entrega?->format('d/m/Y') ?? '—' }}</strong></p>
              <span class="ferr-card-barra" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="Status do componente"><b style="width:{{ $pct }}%"></b></span>
              <small class="ferr-card-suave">{{ $pct }}%</small>
            </div>
            <div class="ferr-card-acoes">
              <a class="ferr-start" href="{{ route('os.minhas', ['ordem' => $c->ordem_servico_id, 'componente' => $c->id, 'lote' => $lote->id]) }}">START</a>
              <a class="ferr-ok" href="{{ route('os.minhas', ['ordem' => $c->ordem_servico_id, 'componente' => $c->id, 'lote' => $lote->id, 'ok' => 1]) }}#componente-{{ $c->id }}">OK</a>
            </div>
          </article>
        @endforeach
      </div>
    </section>
  @endforeach
</div>
@endif
<script type="application/json" data-ferr-prioridades>@json((object) $prioridades)</script>
