{{-- Rosca do que mais consumiu horas no setor (as 3 maiores + "outras"; máquinas, itens de TI, ativos, ferramentas e serviço geral). Parâmetros: $partes (lista de
     ['id', 'codigo', 'rotulo', 'minutos'] — rotulo = descrição da máquina, a mesma da tabela; sem descrição, o código;
     id = chave do "Onde", ex.: maquina:12, item_ti:3, local:5, geral) e $total (minutos). Legenda numa linha só com reticências; a dica (title) da legenda
     e da fatia traz "código – descrição". Cores só do tema (classes ind-cor-N). Fatias e itens da legenda levam
     data-rosca-maquina: na tela dos indicadores, clicar filtra a lista de OS do card por aquela máquina. --}}
@php
  $fatias = collect($partes)->take(3)->values()->map(function ($p) {
      $codigo = trim((string) ($p['codigo'] ?? ''));
      $rotulo = trim((string) ($p['rotulo'] ?? '')) ?: $codigo;
      $dica = $codigo !== '' && $codigo !== $rotulo ? $codigo.' – '.$rotulo : $rotulo;

      return ['id' => array_key_exists('id', $p) ? (string) $p['id'] : null, 'rotulo' => $rotulo, 'dica' => $dica, 'minutos' => $p['minutos'], 'classe' => null];
  });
  $resto = $total - $fatias->sum('minutos');
  if ($resto > 0) { $fatias->push(['id' => null, 'rotulo' => 'Outras', 'dica' => 'Outros lugares do setor', 'minutos' => $resto, 'classe' => 'outras']); }
  $acumulado = 0;
@endphp
<div class="ind-rosca">
  <svg viewBox="0 0 42 42" role="img" aria-label="Divisão das horas por onde foi o serviço">
    <circle cx="21" cy="21" r="15.915" class="ind-rosca-trilha" />
    @foreach ($fatias as $i => $f)
      @php $pct = $total > 0 ? $f['minutos'] / $total * 100 : 0; @endphp
      <circle cx="21" cy="21" r="15.915" class="ind-cor-{{ $f['classe'] ?? $i }}" stroke-dasharray="{{ round($pct, 3) }} {{ round(100 - $pct, 3) }}" stroke-dashoffset="{{ round(25 - $acumulado, 3) }}" @if ($f['id'] !== null) data-rosca-maquina="{{ $f['id'] }}" @endif><title>{{ $f['dica'] }}: {{ round($pct) }}%</title></circle>
      @php $acumulado += $pct; @endphp
    @endforeach
  </svg>
  <ul>
    @foreach ($fatias as $i => $f)
      <li title="{{ $f['dica'] }}" @if ($f['id'] !== null) data-rosca-maquina="{{ $f['id'] }}" tabindex="0" role="button" @endif><i class="ind-cor-{{ $f['classe'] ?? $i }}"></i><span class="ind-rosca-nome">{{ $f['rotulo'] }}</span>
        <strong>{{ $total > 0 ? round($f['minutos'] / $total * 100) : 0 }}%</strong></li>
    @endforeach
  </ul>
</div>
