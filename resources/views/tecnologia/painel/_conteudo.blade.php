{{-- Área de dados do Painel de TI (trocada a cada 30 s por ?parcial=1). Regra em App\Services\Tecnologia\PainelTi. --}}
@use('App\Services\Tecnologia\PainelTi')
@use('App\Models\Manutencao\SolicitacaoServico')
@php
  $altas = SolicitacaoServico::PRIORIDADES_ALTAS;
  $minDesde = fn ($t) => $t ? max(0, (now()->getTimestamp() - $t->getTimestamp()) / 60) : null;
  $maxGrafico = max(1, collect($grafico)->max(fn ($d) => max($d['abertas'], $d['concluidas'])));
  $totalIot = $iot['lista']->count();
@endphp

{{-- ===== Indicadores ===== --}}
<section class="tv-kpis" aria-label="Indicadores">
  <div class="tv-kpi {{ $kpis['fila'] ? ($kpis['fila_alta'] ? 'tv-kpi-vermelho' : 'tv-kpi-ambar') : 'tv-kpi-verde' }}">
    <span class="tv-kpi-rotulo">SS aguardando</span>
    <strong class="tv-kpi-valor">{{ $kpis['fila'] }}</strong>
    <span class="tv-kpi-sub">
      @if ($kpis['fila'])
        {{ $kpis['fila_alta'] }} de prioridade alta · mais antiga há {{ PainelTi::tempo($minDesde($kpis['mais_antiga'])) }}
      @else
        Fila zerada
      @endif
    </span>
  </div>
  <div class="tv-kpi tv-kpi-azul">
    <span class="tv-kpi-rotulo">OS em andamento</span>
    <strong class="tv-kpi-valor">{{ $kpis['andamento'] }}</strong>
    <span class="tv-kpi-sub">{{ $kpis['atendendo'] }} em atendimento agora · {{ $kpis['por_status']['aguardando_material'] ?? 0 }} ag. material</span>
  </div>
  <div class="tv-kpi tv-kpi-roxo">
    <span class="tv-kpi-rotulo">Abertas hoje</span>
    <strong class="tv-kpi-valor">{{ $kpis['abertas_hoje'] }}</strong>
    <span class="tv-kpi-sub">
      Ontem: {{ $kpis['abertas_ontem'] }}
      @if ($kpis['abertas_hoje'] > $kpis['abertas_ontem']) <span class="tv-seta-sobe">▲</span>@elseif ($kpis['abertas_hoje'] < $kpis['abertas_ontem']) <span class="tv-seta-desce">▼</span>@endif
    </span>
  </div>
  <div class="tv-kpi tv-kpi-verde">
    <span class="tv-kpi-rotulo">Concluídas hoje</span>
    <strong class="tv-kpi-valor">{{ $kpis['concluidas_hoje'] }}</strong>
    <span class="tv-kpi-sub">{{ $kpis['concluidas_mes'] }} no mês</span>
  </div>
  <div class="tv-kpi tv-kpi-azul">
    <span class="tv-kpi-rotulo">Tempo médio (mês)</span>
    <strong class="tv-kpi-valor tv-kpi-valor-texto">{{ PainelTi::tempo($kpis['atendimento_min']) }}</strong>
    <span class="tv-kpi-sub">
      para atender · {{ PainelTi::tempo($kpis['reparo_min']) }} para resolver
      @if ($kpis['dentro_atendimento'] !== null)<br>{{ $kpis['dentro_atendimento'] }}% dentro da meta @endif
    </span>
  </div>
  <div class="tv-kpi tv-kpi-anel">
    @php $sat = $kpis['satisfacao']; $nivelSat = $sat === null ? 'neutro' : ($sat >= 80 ? 'verde' : ($sat >= 60 ? 'ambar' : 'vermelho')); @endphp
    <svg class="tv-anel tv-anel-{{ $nivelSat }}" viewBox="0 0 42 42" aria-hidden="true">
      <circle class="tv-anel-trilha" cx="21" cy="21" r="16" pathLength="100"></circle>
      <circle class="tv-anel-valor" cx="21" cy="21" r="16" pathLength="100" stroke-dasharray="{{ $sat ?? 0 }} 100"></circle>
    </svg>
    <div>
      <span class="tv-kpi-rotulo">Satisfação (mês)</span>
      <strong class="tv-kpi-valor">{{ $sat === null ? '—' : $sat.'%' }}</strong>
      <span class="tv-kpi-sub">{{ $kpis['avaliacoes'] ? 'boa ou excelente em '.$kpis['avaliacoes'].' '.($kpis['avaliacoes'] === 1 ? 'avaliação' : 'avaliações') : 'Sem avaliações no mês' }}</span>
    </div>
  </div>
</section>

<div class="tv-colunas">
  {{-- ===== SS abertas (em destaque) ===== --}}
  <section class="tv-painel tv-painel-ss" aria-labelledby="tv-titulo-ss">
    <header class="tv-painel-topo">
      <h2 id="tv-titulo-ss"><span class="tv-marcador tv-marcador-vermelho" aria-hidden="true"></span>SS abertas</h2>
      <span class="tv-contagem">{{ $pendentes->count() }}</span>
    </header>
    <div class="tv-lista" data-tv-rolar tabindex="0" role="region" aria-label="SS abertas aguardando atendimento">
      @forelse ($pendentes as $s)
        @php
          $alta = in_array($s->prioridade, $altas, true);
          $nova = $s->criado_em && $minDesde($s->criado_em) < PainelTi::MINUTOS_NOVA;
          $espera = PainelTi::espera($s->criado_em, $s->areaExecutante?->meta_atendimento_min ? (int) $s->areaExecutante->meta_atendimento_min : null);
          [$recurso, $recursoDetalhe] = PainelTi::recurso($s);
        @endphp
        <article class="tv-ss {{ $alta ? 'tv-ss-alta' : '' }} {{ $nova ? 'tv-ss-nova' : '' }}">
          <div class="tv-ss-linha1">
            <span class="tv-numero">{{ $s->numeroFormatado() }}</span>
            <span class="tv-chip {{ $alta ? 'tv-chip-vermelho' : 'tv-chip-neutro' }}">{{ $s->rotuloPrioridade() }}</span>
            @if ($s->risco_integridade)<span class="tv-chip tv-chip-ambar">⚠ Risco</span>@endif
            @if ($nova)<span class="tv-chip tv-chip-verde">Nova</span>@endif
            <span class="tv-ha">há {{ PainelTi::tempo($minDesde($s->criado_em)) }}</span>
          </div>
          <h3 class="tv-ss-titulo">{{ $s->titulo }}</h3>
          <div class="tv-ss-pessoa">
            @if ($s->solicitante)
              @include('partials.avatar', ['usuario' => $s->solicitante, 'classe' => 'tv-avatar'])
              <span><strong>{{ $s->solicitante->nome }}</strong>@if ($s->solicitante->setor)<em>{{ $s->solicitante->setor }}</em>@endif</span>
            @endif
            @if ($s->areaExecutante)<span class="tv-area">{{ $s->areaExecutante->nome }}</span>@endif
          </div>
          @if ($recurso !== '')
            <p class="tv-ss-recurso"><span>{{ $recurso }}@if ($recursoDetalhe) <em>· {{ $recursoDetalhe }}</em>@endif</span></p>
          @endif
          <div class="tv-espera tv-espera-{{ $espera['nivel'] }}" role="img" aria-label="Tempo de espera: {{ $espera['pct'] }}% da meta de atendimento">
            <span style="width: {{ max(3, $espera['pct']) }}%"></span>
          </div>
        </article>
      @empty
        <div class="tv-vazio">
          <span class="tv-vazio-icone" aria-hidden="true">✓</span>
          <strong>Nenhuma SS aguardando</strong>
          <span>Toda a fila da TI foi atendida.</span>
        </div>
      @endforelse
    </div>
  </section>

  {{-- ===== OS em andamento ===== --}}
  <section class="tv-painel" aria-labelledby="tv-titulo-os">
    <header class="tv-painel-topo">
      <h2 id="tv-titulo-os"><span class="tv-marcador tv-marcador-azul" aria-hidden="true"></span>Em andamento</h2>
      <span class="tv-contagem">{{ $andamento->count() }}</span>
    </header>
    <div class="tv-lista" data-tv-rolar tabindex="0" role="region" aria-label="Ordens de serviço em andamento">
      @forelse ($andamento as $o)
        @php
          $agoraOs = $atendendo[(int) $o->id] ?? collect();
          $alta = in_array($o->prioridade, $altas, true);
          [$recurso, $recursoDetalhe] = PainelTi::recurso($o);
          $statusCor = match ($o->status) { 'em_execucao' => 'azul', 'aguardando_material' => 'ambar', 'aguard_solicitante' => 'roxo', default => 'neutro' };
          $desde = $o->solicitacao?->criado_em ?? $o->criado_em;
        @endphp
        <article class="tv-os {{ $agoraOs->isNotEmpty() ? 'tv-os-ativa' : '' }}">
          <div class="tv-ss-linha1">
            <span class="tv-numero">{{ $o->numeroFormatado() }}</span>
            <span class="tv-chip tv-chip-{{ $statusCor }}">{{ $o->rotuloStatusCurto() }}</span>
            @if ($alta)<span class="tv-chip tv-chip-vermelho">{{ $o->rotuloPrioridade() }}</span>@endif
            <span class="tv-ha">há {{ PainelTi::tempo($minDesde($desde)) }}</span>
          </div>
          <h3 class="tv-ss-titulo">{{ $o->titulo }}</h3>
          @if ($recurso !== '' || $o->solicitante)
            <p class="tv-ss-recurso">
              @if ($o->solicitante)<span><em>Solicitante:</em> {{ $o->solicitante->nome }}</span>@endif
              @if ($recurso !== '')<span><em>·</em> {{ $recurso }}@if ($recursoDetalhe) <em>· {{ $recursoDetalhe }}</em>@endif</span>@endif
            </p>
          @endif
          @if ($agoraOs->isNotEmpty())
            <p class="tv-atendendo">
              <span class="tv-ponto" aria-hidden="true"></span>
              Em atendimento agora:
              @foreach ($agoraOs as $a)
                <strong>{{ $a->mantenedor?->nomeExibicao() }}</strong> há {{ PainelTi::tempo($minDesde($a->inicio)) }}@if (! $loop->last),@endif
              @endforeach
            </p>
          @else
            @php $equipe = $o->mantenedoresAtribuidos(); @endphp
            @if ($equipe->isNotEmpty())
              <div class="tv-equipe">
                <em>Equipe:</em>
                @foreach ($equipe->take(4) as $m)
                  @if ($m->usuario)@include('partials.avatar', ['usuario' => $m->usuario, 'classe' => 'tv-avatar tv-avatar-mini'])@endif
                @endforeach
                <span>{{ $equipe->map(fn ($m) => $m->nomeExibicao())->implode(', ') }}</span>
              </div>
            @endif
          @endif
        </article>
      @empty
        <div class="tv-vazio">
          <span class="tv-vazio-icone" aria-hidden="true">☕</span>
          <strong>Nenhuma OS em andamento</strong>
        </div>
      @endforelse
    </div>
  </section>

  {{-- ===== Gráfico + IoT ===== --}}
  <div class="tv-direita">
    <section class="tv-painel tv-painel-grafico" aria-labelledby="tv-titulo-grafico">
      <header class="tv-painel-topo">
        <h2 id="tv-titulo-grafico"><span class="tv-marcador tv-marcador-verde" aria-hidden="true"></span>Últimos {{ PainelTi::DIAS_GRAFICO }} dias</h2>
        <span class="tv-legenda"><i class="tv-leg-abertas"></i>SS abertas <i class="tv-leg-concluidas"></i>OS concluídas</span>
      </header>
      @php $n = count($grafico); $larg = 100 / max(1, $n); @endphp
      <svg class="tv-grafico" viewBox="0 0 700 190" preserveAspectRatio="none" role="img"
        aria-label="SS abertas e OS concluídas por dia nos últimos {{ PainelTi::DIAS_GRAFICO }} dias">
        @foreach ([0.25, 0.5, 0.75, 1] as $g)
          <line class="tv-grade" x1="0" x2="700" y1="{{ 160 - 150 * $g }}" y2="{{ 160 - 150 * $g }}"></line>
        @endforeach
        @foreach ($grafico as $i => $d)
          @php
            $x = $i * 700 / $n;
            $w = 700 / $n;
            $ha = 150 * $d['abertas'] / $maxGrafico;
            $hc = 150 * $d['concluidas'] / $maxGrafico;
          @endphp
          <rect class="tv-barra-abertas" x="{{ $x + $w * .14 }}" y="{{ 160 - $ha }}" width="{{ $w * .34 }}" height="{{ $ha }}" rx="3"><title>{{ $d['dia']->format('d/m') }}: {{ $d['abertas'] }} SS abertas</title></rect>
          <rect class="tv-barra-concluidas" x="{{ $x + $w * .52 }}" y="{{ 160 - $hc }}" width="{{ $w * .34 }}" height="{{ $hc }}" rx="3"><title>{{ $d['dia']->format('d/m') }}: {{ $d['concluidas'] }} OS concluídas</title></rect>
          @if ($d['abertas'])<text class="tv-grafico-num" x="{{ $x + $w * .31 }}" y="{{ 155 - $ha }}">{{ $d['abertas'] }}</text>@endif
          @if ($d['concluidas'])<text class="tv-grafico-num" x="{{ $x + $w * .69 }}" y="{{ 155 - $hc }}">{{ $d['concluidas'] }}</text>@endif
          <text class="tv-grafico-dia {{ $loop->last ? 'tv-grafico-hoje' : '' }}" x="{{ $x + $w / 2 }}" y="182">{{ $loop->last ? 'hoje' : $d['dia']->format('d') }}</text>
        @endforeach
      </svg>
    </section>

    <section class="tv-painel tv-painel-iot" aria-labelledby="tv-titulo-iot">
      <header class="tv-painel-topo">
        <h2 id="tv-titulo-iot"><span class="tv-marcador tv-marcador-verde" aria-hidden="true"></span>Dispositivos IoT</h2>
        <span class="tv-iot-resumo">
          <span class="tv-iot-n tv-iot-online">{{ $iot['online'] }} online</span>
          @if ($iot['sem_sinal'])<span class="tv-iot-n tv-iot-sem_sinal">{{ $iot['sem_sinal'] }} sem sinal</span>@endif
          @if ($iot['nunca'])<span class="tv-iot-n tv-iot-nunca">{{ $iot['nunca'] }} nunca</span>@endif
        </span>
      </header>
      @if ($totalIot)
        <div class="tv-iot-barra" role="img" aria-label="{{ $iot['online'] }} de {{ $totalIot }} dispositivos online">
          <span class="tv-iot-online" style="width: {{ 100 * $iot['online'] / $totalIot }}%"></span>
          <span class="tv-iot-sem_sinal" style="width: {{ 100 * $iot['sem_sinal'] / $totalIot }}%"></span>
          <span class="tv-iot-nunca" style="width: {{ 100 * $iot['nunca'] / $totalIot }}%"></span>
        </div>
      @endif
      <div class="tv-lista tv-iot-lista" data-tv-rolar tabindex="0" role="region" aria-label="Dispositivos IoT e máquinas ligadas">
        @forelse ($iot['lista'] as $item)
          @php $d = $item['dispositivo']; @endphp
          <article class="tv-iot tv-iot-{{ $item['situacao'] }}">
            <div class="tv-iot-cabeca">
              <span class="tv-iot-luz" aria-hidden="true"></span>
              <strong>{{ $d->nome ?: $d->codigo }}</strong>
            </div>
            <div class="tv-iot-dados">
              <span class="tv-iot-situacao">{{ $d->rotuloSituacao() }}</span>
              @if ($d->endereco)<span>{{ $d->endereco }}{{ $d->porta ? ':'.$d->porta : '' }}</span>@endif
              @if ($d->protocolo)<span>{{ strtoupper($d->protocolo) }}</span>@endif
              <span>{{ $d->ultimo_sinal_em ? 'sinal há '.PainelTi::tempo($minDesde($d->ultimo_sinal_em)) : 'sem sinal registrado' }}</span>
            </div>
            @if ($item['ligacoes']->isNotEmpty())
              <ul class="tv-iot-ligacoes">
                @foreach ($item['ligacoes'] as $l)
                  <li class="{{ $l['maquina']->ativo ? '' : 'tv-inativa' }}">
                    <span class="tv-ligacao-seta" aria-hidden="true">↳</span>
                    {{ $l['maquina']->nome }} <em>{{ $l['canal'] }}</em>
                    @if (! $l['maquina']->ativo)<em>(inativa)</em>@endif
                  </li>
                @endforeach
              </ul>
            @else
              <p class="tv-iot-sem-ligacao">Sem máquina ligada</p>
            @endif
          </article>
        @empty
          <div class="tv-vazio"><strong>Nenhum dispositivo IoT ativo</strong></div>
        @endforelse
      </div>
    </section>
  </div>
</div>
