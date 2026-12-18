{{-- Barras do valor comprado mês a mês (mês escolhido + 12 anteriores). Variáveis: $meses (lista com mes, valor, pedidos),
     $centro, $lado. Clicar numa barra abre o mês. --}}
@php
  $nomes = ['JAN', 'FEV', 'MAR', 'ABR', 'MAI', 'JUN', 'JUL', 'AGO', 'SET', 'OUT', 'NOV', 'DEZ'];
  $n = count($meses); $w = 780; $h = 250; $topo = 30; $base = 206; $esq = 8; $larg = ($w - $esq * 2) / max(1, $n);
  $maximo = max(1, (float) collect($meses)->max('valor')) * 1.18;
  $y = fn ($v) => $base - ($base - $topo) * ($v / $maximo);
  $curto = function (float $v) {
      if ($v >= 1000000) return number_format($v / 1000000, 1, ',', '.').' mi';
      if ($v >= 1000) return number_format($v / 1000, 1, ',', '.').' mil';
      return number_format($v, 0, ',', '.');
  };
@endphp
<svg class="pcc-grafico" viewBox="0 0 {{ $w }} {{ $h }}" role="img" aria-label="Valor comprado nos últimos {{ $n }} meses">
  <line x1="{{ $esq }}" y1="{{ $base }}" x2="{{ $w - $esq }}" y2="{{ $base }}" class="pcc-eixo" />
  @foreach ($meses as $i => $m)
    @php($x = $esq + $i * $larg)
    @php($atual = $loop->last)
    <a href="{{ route('compras.centro-custo', ['cc' => $centro, 'lado' => $lado, 'mes' => $m['mes']->format('Y-m')]) }}">
      <title>{{ $nomes[$m['mes']->month - 1] }}/{{ $m['mes']->format('Y') }}: {{ \App\Support\Formato::moeda($m['valor']) }} ({{ $m['pedidos'] }} {{ $m['pedidos'] === 1 ? 'pedido' : 'pedidos' }})</title>
      <rect x="{{ $x + 1 }}" y="{{ $topo - 20 }}" width="{{ $larg - 2 }}" height="{{ $base - $topo + 40 }}" class="pcc-alvo" />
      @if ($m['valor'] > 0)
        <rect x="{{ $x + $larg * 0.18 }}" y="{{ $y($m['valor']) }}" width="{{ $larg * 0.64 }}" height="{{ max(1, $base - $y($m['valor'])) }}"
              class="{{ $atual ? 'pcc-barra-atual' : 'pcc-barra' }}" rx="3" />
        <text x="{{ $x + $larg / 2 }}" y="{{ $y($m['valor']) - 6 }}" class="pcc-valor" text-anchor="middle">{{ $curto($m['valor']) }}</text>
      @endif
      <text x="{{ $x + $larg / 2 }}" y="{{ $base + 17 }}" @class(['pcc-mes', 'pcc-mes-atual' => $atual]) text-anchor="middle">{{ $nomes[$m['mes']->month - 1] }}</text>
      <text x="{{ $x + $larg / 2 }}" y="{{ $base + 31 }}" class="pcc-ano" text-anchor="middle">{{ $m['mes']->format('y') }}</text>
    </a>
  @endforeach
</svg>
