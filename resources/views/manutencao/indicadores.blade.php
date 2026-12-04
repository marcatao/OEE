@extends('layouts.portal')

@section('titulo', 'Indicadores da manutenção')

@use('App\Services\Manutencao\HorasManutencao')
@use('App\Services\Manutencao\IndicadoresManutencao')

{{-- Ordens de serviço › Indicadores (04/12/2026): os indicadores da reunião setorial da manutenção, calculados pelo
     portal (App\Services\Manutencao\IndicadoresManutencao). Abre sempre no mês atual. --}}
@section('conteudo')
@php
  $hh = fn ($min) => $min === null ? '—' : HorasManutencao::hhmm((int) round($min));
  $num = fn ($v, $casas = 2) => $v === null ? '—' : number_format((float) $v, $casas, ',', '.');
  $pct = fn ($v) => $v === null ? '—' : number_format($v * 100, 0, ',', '.').'%';
  $rotuloPeriodo = $de->format('d/m/Y').' a '.$ate->format('d/m/Y');
  [$antDe, $antAte] = $anterior;
  $periodoMeses = [$de->year === $ano ? $de->month : 1, $ate->month];
  $nomeUnidade = $unidade === 'todas' ? 'todas as unidades' : (config('oee.unidades')[$unidade] ?? $unidade);
@endphp
<section class="cartao">
  <p class="trilha">Ordens de serviço</p>
  <div class="titulo-com-acao">
    <h1>Indicadores da manutenção</h1>
  </div>
  @include('manutencao._abas-unidade', ['unidades' => $unidades, 'atual' => $unidade, 'padrao' => $unidadePadrao,
    'rota' => 'os.indicadores', 'rotaPadrao' => 'os.indicadores.padrao', 'manter' => array_filter(['setor' => $setor !== 'linha' ? $setor : null])])
  <form method="get" class="filtros painel-periodo">
    <input type="hidden" name="unidade" value="{{ $unidade }}">
    <label>De <input type="date" name="de" value="{{ $de->format('Y-m-d') }}" required></label>
    <label>Até <input type="date" name="ate" value="{{ $ate->format('Y-m-d') }}" required></label>
    <label>Setor por
      <select name="setor">@foreach (IndicadoresManutencao::SETOR_POR as $v => $r)<option value="{{ $v }}" @selected($setor === $v)>{{ $r }} da máquina</option>@endforeach</select></label>
    <div class="acoes">
      <button class="botao secundario" type="submit">Aplicar</button>
      @unless ($mesAtual)<a class="botao secundario" href="{{ route('os.indicadores', ['unidade' => $unidade]) }}">Mês atual</a>@endunless
    </div>
  </form>
  <p class="suave">{{ ucfirst($nomeUnidade) }} · {{ $rotuloPeriodo }}. Comparação com {{ $antDe->format('d/m/Y') }} a {{ $antAte->format('d/m/Y') }}. Os gráficos mensais mostram {{ $ano }}.</p>

  {{-- 1. Resumo do período --}}
  <div class="kpis ind-kpis">
    <div class="kpi"><span class="kpi-icone">@include('layouts.partials.icone', ['nome' => 'ferramenta'])</span>
      <div><span>OS emitidas</span><strong>{{ $resumo['emitidas'] }}</strong><small>{{ $resumo['corretivas'] }} corretivas · {{ $resumo['preventivas'] }} preventivas</small></div></div>
    <div class="kpi"><span class="kpi-icone">@include('layouts.partials.icone', ['nome' => 'check'])</span>
      <div><span>OS concluídas</span><strong>{{ $resumo['concluidas'] }}</strong><small>backlog agora: {{ $resumo['backlog'] }} abertas</small></div></div>
    <div class="kpi"><span class="kpi-icone">@include('layouts.partials.icone', ['nome' => 'cronometro'])</span>
      <div><span>Horas apontadas</span><strong>{{ $hh($resumo['horas_homem'] + $resumo['horas_maquina']) }}</strong><small>homem {{ $hh($resumo['horas_homem']) }} · máquina {{ $hh($resumo['horas_maquina']) }}</small></div></div>
    <div class="kpi"><span class="kpi-icone {{ $resumo['paradas_agora'] ? 'alerta' : '' }}">@include('layouts.partials.icone', ['nome' => 'maquina'])</span>
      <div><span>Máquinas paradas</span><strong>{{ $resumo['maquinas_paradas'] }}</strong><small>com OS no período · {{ $resumo['paradas_agora'] }} paradas agora</small></div></div>
    <div class="kpi"><span class="kpi-icone">@include('layouts.partials.icone', ['nome' => 'relogio'])</span>
      <div><span>Tempo médio de atendimento</span><strong>{{ $hh($resumo['atendimento']) }}</strong><small>{{ $pct($resumo['dentro_atendimento']) }} dentro da meta · {{ $resumo['os_tempo'] }} OS</small></div></div>
    <div class="kpi"><span class="kpi-icone">@include('layouts.partials.icone', ['nome' => 'ferramenta'])</span>
      <div><span>Tempo médio de reparo</span><strong>{{ $hh($resumo['reparo']) }}</strong><small>{{ $pct($resumo['dentro_reparo']) }} dentro da meta</small></div></div>
  </div>
</section>

{{-- 2. Horas apontadas por setor --}}
<section class="cartao">
  <h2>Horas apontadas por setor</h2>
  <p class="suave">Horas dos apontamentos (normais + extras, hora homem e máquina) feitos no período, pelo setor ({{ mb_strtolower(IndicadoresManutencao::SETOR_POR[$setor]) }}) da máquina da OS.
    Média = média mensal dos 12 meses antes do período (só os meses com apontamento).</p>
  @if ($setores->isEmpty())
    <p class="suave">Nenhuma hora apontada no período.</p>
  @else
  <div class="ind-setores">
    @foreach ($setores as $s)
      @php
        $variacao = $s['anterior'] > 0 ? ($s['minutos'] - $s['anterior']) / $s['anterior'] : null;
      @endphp
      <article class="ind-setor">
        <header><h3>{{ $s['nome'] }}</h3><small class="suave">{{ $s['os'] }} OS</small></header>
        <div class="ind-setor-topo">
          <dl class="ind-numeros">
            <div><dt>Período</dt><dd class="ind-destaque-num">{{ $hh($s['minutos']) }}</dd></div>
            <div><dt>Anterior</dt><dd>{{ $hh($s['anterior']) }}
              @if ($variacao !== null)<small @class(['ind-var', 'ind-var-sobe' => $variacao > 0, 'ind-var-desce' => $variacao < 0])>{{ $variacao > 0 ? '▲' : ($variacao < 0 ? '▼' : '') }} {{ number_format(abs($variacao) * 100, 0, ',', '.') }}%</small>@endif</dd></div>
            <div><dt>Média</dt><dd>{{ $hh($s['media']) }}</dd></div>
          </dl>
          @include('manutencao.indicadores._rosca', ['partes' => $s['maquinas']->map(fn ($m) => ['codigo' => $m['nome'], 'rotulo' => $m['descricao'] ?: $m['nome'], 'minutos' => $m['minutos']])->all(), 'total' => $s['minutos']])
        </div>
        <table class="tabela ind-tabela">
          <thead><tr><th>Máquina</th><th class="num">Horas</th><th>OS (horas) e descrição</th></tr></thead>
          <tbody>
          @foreach ($s['maquinas']->take(5) as $m)
            <tr>
              <td><strong>{{ $m['nome'] }}</strong>@if ($m['descricao'] && $m['descricao'] !== $m['nome'])<small class="suave">{{ $m['descricao'] }}</small>@endif</td>
              <td class="num">{{ $hh($m['minutos']) }}</td>
              <td>
                @foreach ($m['ordens'] as $o)
                  <div class="ind-os">@if ($o['os'])<a href="{{ route('os.ordens.show', $o['os']->id) }}">{{ $o['os']->numeroFormatado() }}</a>@endif
                    <span class="num">{{ $hh($o['minutos']) }}</span>
                    <span class="ind-os-texto">{{ \Illuminate\Support\Str::limit($o['os']?->titulo ?: $o['os']?->descricao, 70) }}</span></div>
                @endforeach
              </td>
            </tr>
          @endforeach
          @if ($s['maquinas']->count() > 5)
            <tr><td colspan="3" class="suave">+ {{ $s['maquinas']->count() - 5 }} máquina(s): {{ $hh($s['maquinas']->slice(5)->sum('minutos')) }}</td></tr>
          @endif
          </tbody>
        </table>
      </article>
    @endforeach
  </div>
  @endif
</section>

{{-- 3 e 4. Tempo de atendimento e de reparo por área executante --}}
@foreach (['atendimento' => ['Tempo de atendimento', 'Da abertura do chamado (SS; preventiva: emissão da OS) ao 1º apontamento de horas.'],
           'reparo' => ['Tempo de reparo', 'Do 1º apontamento de horas à conclusão da OS.']] as $tipo => [$titulo, $explica])
<section class="cartao">
  <h2>{{ $titulo }} por área executante</h2>
  <p class="suave">{{ $explica }} Média das OS concluídas em cada mês de {{ $ano }}; a linha tracejada é a meta da área (Ordens de serviço › Áreas executantes). A mesma conta do Painel.</p>
  @if ($tempos->isEmpty())
    <p class="suave">Nenhuma OS concluída com apontamento de horas em {{ $ano }}.</p>
  @else
  <div class="ind-areas">
    @foreach ($tempos as $a)
      @php
        $meta = $a['meta_'.$tipo];
        $media = $a['media_'.$tipo];
        $maior = $a['maior_'.$tipo];
      @endphp
      <article class="ind-area">
        <header>
          <h3>{{ $a['nome'] }}</h3>
          <div class="ind-area-metas">
            @if ($meta)<span class="ind-chip-meta">Meta {{ $hh($meta) }}</span>@endif
            <span @class(['ind-chip-media', 'ind-fora' => $meta && $media > $meta, 'ind-dentro' => $meta && $media !== null && $media <= $meta])>Média {{ $hh($media) }}</span>
          </div>
        </header>
        @include('manutencao.indicadores._meses', ['valores' => collect($a['meses'])->map(fn ($m) => $m[$tipo])->all(), 'meta' => $meta,
          'periodo' => $periodoMeses, 'rotulo' => $titulo.' de '.$a['nome'].' mês a mês em '.$ano])
        @if ($maior && $maior['os'])
          <p class="ind-maior">Maior {{ $tipo === 'atendimento' ? 'atendimento' : 'reparo' }} no período:
            <a href="{{ route('os.ordens.show', $maior['os']->id) }}">{{ $maior['os']->numeroFormatado() }}</a> —
            {{ \Illuminate\Support\Str::limit($maior['os']->titulo ?: $maior['os']->descricao, 70) }}@if ($maior['os']->maquina) · {{ $maior['os']->maquina->codigo }}@endif
            · <strong>{{ $hh($maior['minutos']) }}</strong></p>
        @endif
      </article>
    @endforeach
  </div>
  @endif
</section>
@endforeach

{{-- 5. Distribuição das horas por área --}}
<section class="cartao">
  <h2>Distribuição das horas por área</h2>
  <p class="suave">Dias úteis do período até hoje (segunda a sexta, sem feriados), colaboradores = mantenedores ativos de hora homem que atendem a área, OS = emitidas no período.</p>
  @if ($distribuicao->isEmpty())
    <p class="suave">Nenhuma área com OS ou mantenedores no período.</p>
  @else
  <div class="ind-dist">
    @foreach ($distribuicao as $d)
      <article class="ind-dist-area">
        <h3>{{ $d['area']->nome }}</h3>
        <dl>
          <div><dt>Dias úteis</dt><dd>{{ $d['dias'] }}</dd></div>
          <div><dt>Colaboradores</dt><dd>{{ $d['colaboradores'] }}</dd></div>
          <div><dt>Ordens de serviço</dt><dd>{{ $d['os'] }}</dd></div>
          <div><dt>OS por colaborador</dt><dd>{{ $num($d['os_colaborador'], 1) }}</dd></div>
          <div><dt>OS por dia</dt><dd>{{ $num($d['os_dia']) }}</dd></div>
          <div><dt>OS por dia por colaborador</dt><dd>{{ $num($d['os_dia_colaborador']) }}</dd></div>
          <div><dt>Horas homem</dt><dd>{{ $hh($d['horas_homem']) }}</dd></div>
          <div><dt>Horas máquina</dt><dd>{{ $hh($d['horas_maquina']) }}</dd></div>
        </dl>
      </article>
    @endforeach
  </div>
  @endif
</section>
@endsection
