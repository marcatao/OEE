{{-- Gráfico de linhas "Evolução das preventivas" (15/12/2026): OS previstas em cada um dos últimos meses, pela situação
     de hoje (SituacaoPreventiva::painel). Só as séries da situação escolhida no painel. Variáveis: $evolucao, $aceitas, $mesesNome. --}}
@php
  $series = array_values(array_filter([
    ['chave' => 'feita', 'rotulo' => 'Concluídas', 'classe' => 'prev-serie-feita', 'mostra' => in_array('feita', $aceitas, true)],
    ['chave' => 'em_aberto', 'rotulo' => 'Em aberto', 'classe' => 'prev-serie-aberto', 'mostra' => (bool) array_intersect(['aberta', 'programada'], $aceitas)],
    ['chave' => 'atrasada', 'rotulo' => 'Atrasadas', 'classe' => 'prev-serie-atrasada', 'mostra' => in_array('atrasada', $aceitas, true)],
  ], fn ($s) => $s['mostra']));
  $maximo = max(1, ...array_map(fn ($m) => max(array_map(fn ($s) => $m[$s['chave']], $series) ?: [0]), $evolucao));
  // Escala "redonda" (múltiplo de 4 para 4 faixas).
  $topo = (int) (ceil($maximo / 4) * 4);
  $l = 36; $r = 590; $t = 14; $b = 176;
  $x = fn (int $i) => count($evolucao) > 1 ? $l + 20 + $i * (($r - $l - 40) / (count($evolucao) - 1)) : ($l + $r) / 2;
  $y = fn (int $v) => $b - ($v / $topo) * ($b - $t);
  $nomeMes = fn ($m) => mb_strtolower(mb_substr($mesesNome[$m['mes']->month - 1], 0, 3));
@endphp
<figure class="prev-evolucao">
  <figcaption><strong>Evolução das preventivas</strong> <small class="suave">— OS previstas nos últimos {{ count($evolucao) }} meses, pela situação de hoje</small></figcaption>
  <svg viewBox="0 0 600 200" role="img" aria-label="Evolução das preventivas: {{ collect($evolucao)->map(fn ($m) => $nomeMes($m).' '.collect($series)->map(fn ($s) => $s['rotulo'].' '.$m[$s['chave']])->join(', '))->join('; ') }}">
    @for ($i = 0; $i <= 4; $i++)
      @php($valor = (int) ($topo * $i / 4))
      <line class="prev-grade-linha" x1="{{ $l }}" x2="{{ $r }}" y1="{{ $y($valor) }}" y2="{{ $y($valor) }}"/>
      <text class="prev-eixo" x="{{ $l - 6 }}" y="{{ $y($valor) + 4 }}" text-anchor="end">{{ $valor }}</text>
    @endfor
    @foreach ($evolucao as $i => $m)
      <text class="prev-eixo" x="{{ $x($i) }}" y="194" text-anchor="middle">{{ $nomeMes($m) }}</text>
    @endforeach
    @foreach ($series as $s)
      <polyline class="{{ $s['classe'] }}" fill="none" points="{{ collect($evolucao)->map(fn ($m, $i) => round($x($i), 1).','.round($y($m[$s['chave']]), 1))->join(' ') }}"/>
      @foreach ($evolucao as $i => $m)
        <circle class="{{ $s['classe'] }}" cx="{{ round($x($i), 1) }}" cy="{{ round($y($m[$s['chave']]), 1) }}" r="4"><title>{{ $s['rotulo'] }} em {{ $nomeMes($m) }}/{{ $m['mes']->format('Y') }}: {{ $m[$s['chave']] }}</title></circle>
      @endforeach
    @endforeach
  </svg>
  <div class="prev-legenda">
    @foreach ($series as $s)<span><i class="{{ $s['classe'] }}"></i>{{ $s['rotulo'] }}</span>@endforeach
  </div>
</figure>
