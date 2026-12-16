{{-- Área de dados do Painel de TI (trocada a cada 30 s por ?parcial=1). Regra em App\Services\Tecnologia\PainelTi. --}}
@use('App\Services\Tecnologia\PainelTi')
@use('App\Models\Manutencao\SolicitacaoServico')
@php
  $altas = SolicitacaoServico::PRIORIDADES_ALTAS;
  $minDesde = fn ($t) => $t ? max(0, (now()->getTimestamp() - $t->getTimestamp()) / 60) : null;
  $maxGrafico = max(1, collect($grafico)->max(fn ($d) => max($d['abertas'], $d['concluidas'])));
  $totalIot = $iot['lista']->count();
@endphp

<div class="tv-layout">
{{-- ===== Indicadores (sobre as duas primeiras colunas) ===== --}}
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
</section>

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
  <section class="tv-painel tv-painel-os" aria-labelledby="tv-titulo-os">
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

  {{-- ===== Mantenedores (do topo ao fim) ===== --}}
    <section class="tv-painel tv-painel-mant" aria-labelledby="tv-titulo-mant">
      <header class="tv-painel-topo">
        <h2 id="tv-titulo-mant"><span class="tv-marcador tv-marcador-roxo" aria-hidden="true"></span>Mantenedores</h2>
        <span class="tv-mant-resumo">
          <span class="tv-iot-n tv-iot-online">{{ $mantenedores->filter(fn ($l) => $l['atendendo'])->count() }} atendendo</span>
          <span class="tv-iot-n tv-mant-livres">{{ $mantenedores->filter(fn ($l) => $l['chamados']->isEmpty())->count() }} livres</span>
        </span>
      </header>
      <div class="tv-lista" data-tv-rolar tabindex="0" role="region" aria-label="Mantenedores e os chamados de cada um">
        @forelse ($mantenedores as $l)
          @php
            $m = $l['mantenedor'];
            $at = $l['atendendo'];
            $estado = $at ? 'atendendo' : ($l['chamados']->isNotEmpty() ? 'ocupado' : 'livre');
          @endphp
          <article class="tv-mant tv-mant-{{ $estado }}">
            <div class="tv-mant-cabeca">
              @if ($m->usuario)
                @include('partials.avatar', ['usuario' => $m->usuario, 'classe' => 'tv-avatar'])
              @else
                <span class="avatar tv-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($m->nomeExibicao(), 0, 2)) }}</span>
              @endif
              <div class="tv-mant-nome">
                <strong>{{ $m->nomeExibicao() }}</strong>
                <span>
                  @if ($at)
                    <span class="tv-ponto" aria-hidden="true"></span> Atendendo {{ $at->ordemServico?->numeroFormatado() }} há {{ PainelTi::tempo($minDesde($at->inicio)) }}
                  @elseif ($l['chamados']->isNotEmpty())
                    Com chamados, sem apontamento agora
                  @else
                    Sem chamados
                  @endif
                </span>
              </div>
              <span class="tv-mant-qtd" title="Chamados em aberto com {{ $m->nomeExibicao() }}">{{ $l['chamados']->count() }}</span>
            </div>
            @if ($l['chamados']->isNotEmpty())
              <ul class="tv-mant-chamados">
                @foreach ($l['chamados'] as $o)
                  @php
                    $statusCor = match ($o->status) { 'em_execucao' => 'azul', 'aguardando_material' => 'ambar', 'aguard_solicitante' => 'roxo', default => 'neutro' };
                    $agoraNesta = $at && (int) $at->ordem_servico_id === (int) $o->id;
                  @endphp
                  <li @class(['tv-mant-agora' => $agoraNesta])>
                    <span class="tv-numero">{{ $o->numeroFormatado() }}</span>
                    @if ($o->solicitacao)<em>{{ $o->solicitacao->numeroFormatado() }}</em>@endif
                    <span class="tv-mant-titulo">{{ $o->titulo }}</span>
                    @if (in_array($o->prioridade, $altas, true))<span class="tv-chip tv-chip-vermelho">Alta</span>@endif
                    <span class="tv-chip tv-chip-{{ $statusCor }}">{{ $o->rotuloStatusCurto() }}</span>
                  </li>
                @endforeach
              </ul>
            @endif
          </article>
        @empty
          <div class="tv-vazio"><strong>Nenhum mantenedor de TI cadastrado</strong></div>
        @endforelse
      </div>
    </section>

  {{-- ===== IoT (compacto) + agenda do Office 365 + gráfico ===== --}}
  <div class="tv-direita">
    {{-- IoT compacto: só "2/2 online" e, se houver, os que estão com problema. --}}
    @php
      $problemas = $iot['lista']->filter(fn ($i) => $i['situacao'] !== 'online')->values();
      $nivelIot = ! $totalIot ? 'nunca' : ($iot['online'] === $totalIot ? 'online' : ($iot['sem_sinal'] ? 'sem_sinal' : 'nunca'));
    @endphp
    <section class="tv-iot-mini tv-iot-{{ $nivelIot }}" aria-label="Dispositivos IoT: {{ $iot['online'] }} de {{ $totalIot }} online">
      <span class="tv-iot-luz" aria-hidden="true"></span>
      <span class="tv-iot-mini-rotulo">Dispositivos IoT</span>
      <strong class="tv-iot-mini-valor">{{ $iot['online'] }}/{{ $totalIot }} <small>online</small></strong>
      @if ($totalIot)
        <span class="tv-iot-mini-barra" aria-hidden="true"><span style="width: {{ 100 * $iot['online'] / $totalIot }}%"></span></span>
      @endif
      @if ($problemas->isNotEmpty())
        <span class="tv-iot-mini-problemas">
          @foreach ($problemas->take(3) as $p)<span>{{ $p['dispositivo']->nome ?: $p['dispositivo']->codigo }} · {{ $p['dispositivo']->rotuloSituacao() }}</span>@endforeach
          @if ($problemas->count() > 3)<span>+{{ $problemas->count() - 3 }}</span>@endif
        </span>
      @endif
    </section>

    <section class="tv-painel tv-painel-agenda" aria-labelledby="tv-titulo-agenda">
      <header class="tv-painel-topo">
        <h2 id="tv-titulo-agenda"><span class="tv-marcador tv-marcador-azul" aria-hidden="true"></span>Agenda</h2>
        <span class="tv-agenda-fonte">Office 365</span>
      </header>
      <div class="tv-lista tv-agenda" data-tv-rolar tabindex="0" role="region" aria-label="Compromissos dos mantenedores">
        @if ($agenda['erro'])
          <p class="tv-agenda-aviso">{{ $agenda['erro'] }}</p>
        @endif
        @forelse ($agenda['dias'] as $dia)
          <h3 class="tv-agenda-dia">{{ $dia['rotulo'] }} <span>{{ count($dia['eventos']) }}</span></h3>
          @foreach ($dia['eventos'] as $e)
            <article @class(['tv-agenda-item', 'tv-agenda-agora' => $e['agora'], 'tv-agenda-passou' => $e['passou'], 'tv-agenda-particular' => $e['particular']])>
              <div class="tv-agenda-hora">
                @if ($e['dia_todo'])
                  <strong>Dia todo</strong>
                @else
                  <strong>{{ $e['inicio_local']->format('H:i') }}</strong>
                  <span>{{ $e['fim_local']->format('H:i') }}</span>
                @endif
              </div>
              <div class="tv-agenda-corpo">
                <h4>@if ($e['agora'])<span class="tv-chip tv-chip-verde">Agora</span> @endif{{ $e['titulo'] }}</h4>
                @if ($e['local'] || $e['online'])
                  <p class="tv-agenda-local">
                    @if ($e['online'])<span class="tv-agenda-online">● Online</span>@endif
                    @if ($e['local']){{ $e['local'] }}@endif
                  </p>
                @endif
                <div class="tv-agenda-pessoas">
                  @foreach ($e['pessoas'] as $m)
                    <span class="tv-agenda-pessoa">
                      @if ($m->usuario)@include('partials.avatar', ['usuario' => $m->usuario, 'classe' => 'tv-avatar tv-avatar-mini'])@endif
                      {{ $m->nomeExibicao() }}
                    </span>
                  @endforeach
                </div>
              </div>
            </article>
          @endforeach
        @empty
          @unless ($agenda['erro'])
            <div class="tv-vazio">
              <span class="tv-vazio-icone" aria-hidden="true">📅</span>
              <strong>Agenda livre</strong>
              <span>Nenhum compromisso hoje nem amanhã.</span>
            </div>
          @endunless
        @endforelse
        @if ($agenda['sem_conta'])
          <p class="tv-agenda-semconta">Sem conta do Office 365: {{ implode(', ', $agenda['sem_conta']) }}</p>
        @endif
      </div>
    </section>

    <section class="tv-painel tv-painel-grafico" aria-labelledby="tv-titulo-grafico">
      <header class="tv-painel-topo">
        <h2 id="tv-titulo-grafico"><span class="tv-marcador tv-marcador-verde" aria-hidden="true"></span>Últimos {{ PainelTi::DIAS_GRAFICO }} dias</h2>
        <span class="tv-legenda"><i class="tv-leg-abertas"></i>SS abertas <i class="tv-leg-concluidas"></i>OS concluídas</span>
      </header>
      @php $n = count($grafico); @endphp
      <svg class="tv-grafico" viewBox="0 0 700 120" preserveAspectRatio="none" role="img"
        aria-label="SS abertas e OS concluídas por dia nos últimos {{ PainelTi::DIAS_GRAFICO }} dias">
        @foreach ([0.25, 0.5, 0.75, 1] as $g)
          <line class="tv-grade" x1="0" x2="700" y1="{{ 98 - 86 * $g }}" y2="{{ 98 - 86 * $g }}"></line>
        @endforeach
        @foreach ($grafico as $i => $d)
          @php
            $x = $i * 700 / $n;
            $w = 700 / $n;
            $ha = 86 * $d['abertas'] / $maxGrafico;
            $hc = 86 * $d['concluidas'] / $maxGrafico;
          @endphp
          <rect class="tv-barra-abertas" x="{{ $x + $w * .14 }}" y="{{ 98 - $ha }}" width="{{ $w * .34 }}" height="{{ $ha }}" rx="3"><title>{{ $d['dia']->format('d/m') }}: {{ $d['abertas'] }} SS abertas</title></rect>
          <rect class="tv-barra-concluidas" x="{{ $x + $w * .52 }}" y="{{ 98 - $hc }}" width="{{ $w * .34 }}" height="{{ $hc }}" rx="3"><title>{{ $d['dia']->format('d/m') }}: {{ $d['concluidas'] }} OS concluídas</title></rect>
          @if ($d['abertas'])<text class="tv-grafico-num" x="{{ $x + $w * .31 }}" y="{{ 94 - $ha }}">{{ $d['abertas'] }}</text>@endif
          @if ($d['concluidas'])<text class="tv-grafico-num" x="{{ $x + $w * .69 }}" y="{{ 94 - $hc }}">{{ $d['concluidas'] }}</text>@endif
          <text class="tv-grafico-dia {{ $loop->last ? 'tv-grafico-hoje' : '' }}" x="{{ $x + $w / 2 }}" y="116">{{ $loop->last ? 'hoje' : $d['dia']->format('d') }}</text>
        @endforeach
      </svg>
    </section>
  </div>
</div>
