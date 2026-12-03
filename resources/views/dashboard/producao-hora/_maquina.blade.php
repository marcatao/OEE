{{-- Cartão de UMA máquina na Produção por hora (também no Dashboard por máquina). Espera $d (item de ProducaoPorHora::montar). --}}
@use('App\Support\Formato')
@php
  $pcMin = fn ($v) => number_format((float) $v, 1, ',', '.');
  $m = $d['maquina']; $sit = $d['situacao']; $op = $sit['op'] ?? null; $estado = $sit['estado'] ?? 'sem';
  $produto = $d['produto'];
  // Turno que já terminou (dia anterior no filtro): no lugar da "OP atual", as OPs que produziram no turno.
  $passado = $d['fim']->lessThan(now());
  // Cada barra do gráfico abre os apontamentos que formaram aquela hora (calculado só ao clicar).
  $diaTurno = $d['inicio']->copy()->setTimezone(config('oee.fuso_exibicao'))->format('Y-m-d');
  $urlHora = fn ($h) => route('dashboard.maquina.detalhe', ['maquina' => $m, 'item' => 'hora', 'dia' => $diaTurno, 'hora' => $h['inicio']]);
@endphp
@include('dashboard._detalhe-estilo')
<article class="ph-maquina estado-{{ $estado }}">
  <header class="ph-topo">
    <div class="ph-nome">
      <strong>{{ $m->nome }}</strong>
      <small>{{ $m->codigo }}@if ($m->localizacao()) · {{ $m->localizacao() }}@endif</small>
    </div>
    <span class="ph-turno suave">@include('layouts.partials.icone', ['nome' => 'relogio']) {{ $d['rotulo'] }}</span>
    <span class="pm-situacao"><i class="tl-pulso" aria-hidden="true"></i>{{ $sit['rotulo'] ?? 'Sem informação' }}</span>
  </header>

  <div class="ph-corpo">
    <div class="ph-info">
      <div class="ph-op">
        @if ($passado)
          <span class="ph-op-rotulo">{{ count($d['ops']) === 1 ? 'OP do turno' : 'OPs do turno' }}</span>
          @forelse ($d['ops'] as $o)
            @if ($o['op'])
              <span class="ph-op-numero">@include('partials.link-op', ['op' => $o['op']])</span>
              <span class="ph-produto"><b>{{ $o['produto'] ? $o['produto']->codigo() : rtrim($o['op']->c2_produto) }}</b>@if ($o['produto']) · {{ $o['produto']->descricao() }}@endif
                · {{ Formato::inteiro($o['pecas']) }} pç</span>
            @else
              <span class="ph-produto"><b>Sem OP</b> · {{ Formato::inteiro($o['pecas']) }} pç</span>
            @endif
          @empty
            <span class="suave">Nenhuma peça contada pelo IoT no turno.</span>
          @endforelse
        @elseif ($op)
          <span class="ph-op-rotulo">OP atual</span>
          <span class="ph-op-numero">@include('partials.link-op', ['op' => $op])</span>
          <span class="ph-produto"><b>{{ $produto ? $produto->codigo() : rtrim($op->c2_produto) }}</b>@if ($produto) · {{ $produto->descricao() }}@endif</span>
          @include('partials.previsao-op', ['op' => $op])
          @foreach ($sit['moldes'] ?? [] as $molde)
            <small class="suave">Molde {{ $molde['codigo'] }}@if ($molde['ferramenta']) · {{ $molde['ferramenta']->h4_qtdcavativas }}/{{ $molde['ferramenta']->h4_qtdcav }} cav. ativas @endif</small>
          @endforeach
        @else
          <span class="ph-op-rotulo">OP atual</span>
          <span class="suave">Sem OP na máquina</span>
        @endif
      </div>

      @unless ($passado)
        <div class="ph-agora">
          <strong>{{ $pcMin($d['pecasPorMinuto']) }}</strong>
          <span>pç/min agora{{ $d['metaPorMinuto'] !== null ? ' · meta '.$pcMin($d['metaPorMinuto']) : ' · sem meta' }}</span>
        </div>
      @endunless
      @if ($d['moldeConserto'])
        @php($mc = $d['moldeConserto'])
        <p class="aviso alerta" style="margin:0;padding:.4rem .6rem;font-size:.85rem">Molde <b>{{ $mc['codigo'] }}</b> com {{ $mc['ativas'] }}/{{ $mc['total'] }} cavidades ativas e abaixo da meta: indicar para conserto.</p>
      @endif

      <dl class="ph-numeros">
        <div><dt>Peças no turno</dt><dd>{{ Formato::inteiro($d['total']) }}</dd></div>
        <div><dt>Meta do turno</dt><dd class="{{ $d['metaTurno'] === null ? 'suave' : '' }}">{{ $d['metaTurno'] === null ? 'Sem meta' : Formato::inteiro($d['metaTurno']) }}</dd></div>
        <div><dt>Média por hora</dt><dd>{{ $d['mediaHora'] === null ? '—' : Formato::inteiro($d['mediaHora']) }}</dd></div>
        <div><dt>Melhor hora</dt><dd>{{ Formato::inteiro($d['melhorHora']) }}</dd></div>
        <div><dt>Ciclo médio</dt><dd>{{ \App\Support\Segundos::ciclo($d['cicloMedio']) }}</dd></div>
        <div><dt>Cavidades</dt><dd>{{ $d['cavidades'] }}</dd></div>
      </dl>
    </div>

    <div class="ph-grafico">
      @if ($d['horas'])
        @include('dashboard.producao-hora._grafico', ['horas' => $d['horas'], 'urlHora' => $urlHora])
        <div class="ph-tabela-rolagem">
          <table class="ph-tabela">
            <tr><th scope="row">Hora</th>@foreach ($d['horas'] as $h)<td class="{{ $h['atual'] ? 'atual' : '' }}">{{ substr($h['hora'], 0, 2) }}h</td>@endforeach<th scope="col">Total</th></tr>
            <tr><th scope="row">Peças</th>@foreach ($d['horas'] as $h)<td class="{{ $h['atual'] ? 'atual' : '' }} {{ $h['futura'] ? 'suave' : '' }}">{{ $h['futura'] ? '' : Formato::inteiro($h['pecas']) }}</td>@endforeach<th>{{ Formato::inteiro($d['total']) }}</th></tr>
            <tr><th scope="row">Meta</th>@foreach ($d['horas'] as $h)<td class="suave">{{ $h['meta'] === null ? '—' : Formato::inteiro($h['meta']) }}</td>@endforeach<th class="suave">{{ $d['metaTurno'] === null ? '—' : Formato::inteiro($d['metaTurno']) }}</th></tr>
            @if ($d['metaTurno'] !== null)
              <tr><th scope="row">% meta</th>@foreach ($d['horas'] as $h)<td>{{ $h['futura'] || ! $h['meta'] ? '' : Formato::pct($h['pecas'] / $h['meta'], 0) }}</td>@endforeach<th>{{ $d['metaTurno'] ? Formato::pct($d['total'] / $d['metaTurno'], 0) : '' }}</th></tr>
            @endif
          </table>
        </div>
      @else
        <p class="suave">Sem horas de turno neste dia.</p>
      @endif
    </div>
  </div>

  <footer class="ph-ops">
    <span class="suave">OPs no turno:</span>
    @forelse ($d['ops'] as $o)
      <span class="ph-op-chip" title="{{ $o['produto']?->descricao() }}">
        @if ($o['op'])<b>@include('partials.link-op', ['op' => $o['op'], 'texto' => 'OP '.$o['op']->numero])</b> · {{ $o['produto'] ? $o['produto']->codigo() : rtrim($o['op']->c2_produto) }}@else<b>Sem OP</b>@endif
        <strong>{{ Formato::inteiro($o['pecas']) }} pç</strong>
      </span>
    @empty
      <span class="suave">nenhuma peça contada pelo IoT no turno.</span>
    @endforelse
  </footer>
</article>
