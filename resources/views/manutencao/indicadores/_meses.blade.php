{{-- Barras mês a mês (JAN–DEZ) de um tempo em minutos, com a linha da meta (Indicadores da manutenção).
     Parâmetros: $valores [1..12 => ?float minutos], $meta (?int minutos), $periodo [mês inicial, mês final] destacados
     e $rotulo (texto para o leitor de tela). Acima da meta = vermelho; dentro = verde; sem meta = verde da marca. --}}
@php
  $nomes = ['JAN', 'FEV', 'MAR', 'ABR', 'MAI', 'JUN', 'JUL', 'AGO', 'SET', 'OUT', 'NOV', 'DEZ'];
  $w = 640; $h = 230; $topo = 26; $base = 196; $esq = 8; $larg = ($w - $esq * 2) / 12;
  $maximo = max(1, (float) collect($valores)->filter()->max(), (float) ($meta ?? 0)) * 1.18;
  $y = fn ($v) => $base - ($base - $topo) * ($v / $maximo);
  $hhmm = fn ($min) => $min === null ? '' : sprintf('%d:%02d', intdiv((int) round($min), 60), (int) round($min) % 60);
@endphp
<svg class="ind-meses" viewBox="0 0 {{ $w }} {{ $h }}" role="img" aria-label="{{ $rotulo }}">
  <line x1="{{ $esq }}" y1="{{ $base }}" x2="{{ $w - $esq }}" y2="{{ $base }}" class="ind-eixo" />
  @foreach ($nomes as $i => $nome)
    @php
      $m = $i + 1;
      $v = $valores[$m] ?? null;
      $x = $esq + $i * $larg;
      $noPeriodo = $m >= $periodo[0] && $m <= $periodo[1];
      $classe = $v === null ? '' : ($meta ? ($v > $meta ? 'ind-barra-fora' : 'ind-barra-dentro') : 'ind-barra');
    @endphp
    @if ($noPeriodo)<rect x="{{ $x + 2 }}" y="{{ $topo - 18 }}" width="{{ $larg - 4 }}" height="{{ $base - $topo + 18 }}" class="ind-destaque" rx="6" />@endif
    @if ($v !== null)
      <rect x="{{ $x + $larg * 0.2 }}" y="{{ $y($v) }}" width="{{ $larg * 0.6 }}" height="{{ max(1, $base - $y($v)) }}" class="{{ $classe }}" rx="3">
        <title>{{ $nome }}: {{ $hhmm($v) }}@if ($meta) (meta {{ $hhmm($meta) }})@endif</title></rect>
      <text x="{{ $x + $larg / 2 }}" y="{{ $y($v) - 5 }}" class="ind-valor" text-anchor="middle">{{ $hhmm($v) }}</text>
    @endif
    <text x="{{ $x + $larg / 2 }}" y="{{ $base + 18 }}" @class(['ind-mes', 'ind-mes-atual' => $noPeriodo]) text-anchor="middle">{{ $nome }}</text>
  @endforeach
  @if ($meta)
    <line x1="{{ $esq }}" y1="{{ $y($meta) }}" x2="{{ $w - $esq }}" y2="{{ $y($meta) }}" class="ind-meta" />
  @endif
</svg>
