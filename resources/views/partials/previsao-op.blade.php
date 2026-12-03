{{-- Previsão de término da OP (App\Services\PrevisaoTerminoOp: falta produzir ÷ meta em pç/min, encaixado nos turnos e
     dias de trabalho da máquina; sem máquina com a OP = indeterminado). Parâmetros: $op e, opcional, $forma = 'linha'
     (uma linha discreta, para cartões de máquina — padrão) ou 'kpi' (cartão de indicador, tela da OP). A conta completa
     vai na dica (title). --}}
@php($p = app(\App\Services\PrevisaoTerminoOp::class)->daOp($op ?? null))
@php($forma ??= 'linha')
@once
  <style>
    .prev-op { display:inline-flex; align-items:center; gap:.3rem; font-size:.8rem; color:var(--suave); line-height:1.3; white-space:nowrap; }
    .prev-op .icone { width:.95rem; height:.95rem; flex:none; }
    .prev-op b { color:var(--texto); font-weight:650; }
    .prev-op.prev-concluida b, .prev-op.prev-concluida { color:var(--ok); }
    .kpi .prev-kpi-valor { white-space:nowrap; }
    .kpi .prev-kpi-quando { display:block; }
  </style>
@endonce
@if ($forma === 'kpi')
  <div class="kpi" title="{{ $p['detalhe'] }}">
    <div class="kpi-icone">@include('layouts.partials.icone', ['nome' => 'relogio'])</div>
    <div><span>Previsão de término</span>
      @if ($p['situacao'] === 'prevista')
        <strong class="prev-kpi-valor">{{ $p['texto'] }}</strong>
        @php($quando = $p['termina_em']->setTimezone(\App\Services\HorarioApontamento::fuso()))
        <small class="prev-kpi-quando">{{ ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'][$quando->dayOfWeek] }} {{ $quando->format('d/m') }} às {{ $quando->format('H:i') }}</small>
        <small class="prev-kpi-quando">faltam {{ \App\Support\Formato::quantidade($p['saldo']) }} pç · {{ implode(', ', $p['maquinas']) }}</small>
      @elseif ($p['situacao'] === 'indeterminada')
        <strong>Indeterminado</strong>
        <small>{{ $p['detalhe'] }}</small>
      @else
        <strong>{{ $p['texto'] }}</strong>
        <small>{{ $p['detalhe'] }}</small>
      @endif
    </div>
  </div>
@else
  <small class="prev-op prev-{{ $p['situacao'] }}" title="{{ $p['detalhe'] }}">@include('layouts.partials.icone', ['nome' => 'relogio'])
    @switch($p['situacao'])
      @case('prevista') Termina em <b>{{ $p['texto'] }}</b> @break
      @case('indeterminada') Prazo para terminar: <b>indeterminado</b> @break
      @default <b>{{ $p['texto'] }}</b>
    @endswitch
  </small>
@endif
