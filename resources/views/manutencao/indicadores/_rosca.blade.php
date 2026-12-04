{{-- Rosca das máquinas que mais consumiram horas no setor (as 3 maiores + "outras"). Parâmetros: $partes (lista de
     ['nome', 'minutos']) e $total (minutos). Cores só do tema (classes ind-cor-N). --}}
@php
  $fatias = collect($partes)->take(3)->values();
  $resto = $total - $fatias->sum('minutos');
  if ($resto > 0) { $fatias->push(['nome' => 'Outras', 'minutos' => $resto]); }
  $acumulado = 0;
@endphp
<div class="ind-rosca">
  <svg viewBox="0 0 42 42" role="img" aria-label="Divisão das horas por máquina">
    <circle cx="21" cy="21" r="15.915" class="ind-rosca-trilha" />
    @foreach ($fatias as $i => $f)
      @php $pct = $total > 0 ? $f['minutos'] / $total * 100 : 0; @endphp
      <circle cx="21" cy="21" r="15.915" class="ind-cor-{{ $f['nome'] === 'Outras' ? 'outras' : $i }}" stroke-dasharray="{{ round($pct, 3) }} {{ round(100 - $pct, 3) }}" stroke-dashoffset="{{ round(25 - $acumulado, 3) }}"><title>{{ $f['nome'] }}: {{ round($pct) }}%</title></circle>
      @php $acumulado += $pct; @endphp
    @endforeach
  </svg>
  <ul>
    @foreach ($fatias as $i => $f)
      <li><i class="ind-cor-{{ $f['nome'] === 'Outras' ? 'outras' : $i }}"></i>{{ $f['nome'] }} <strong>{{ $total > 0 ? round($f['minutos'] / $total * 100) : 0 }}%</strong></li>
    @endforeach
  </ul>
</div>
