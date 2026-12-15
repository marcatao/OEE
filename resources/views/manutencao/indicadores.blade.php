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
    'rota' => 'os.indicadores', 'rotaPadrao' => 'os.indicadores.padrao', 'manter' => array_filter(['setor' => $setor !== IndicadoresManutencao::SETOR_PADRAO ? $setor : null, 'parada' => $soParada ? 1 : null, 'tempo' => $tempo === 'soma' ? 'soma' : null])])
  <form method="get" class="filtros painel-periodo">
    <input type="hidden" name="unidade" value="{{ $unidade }}">
    @if ($soParada)<input type="hidden" name="parada" value="1">@endif
    @if ($tempo === 'soma')<input type="hidden" name="tempo" value="soma">@endif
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
      <article class="ind-setor" data-ind-setor>
        <header><h3 title="{{ $s['nome'] }}">{{ $s['titulo'] }}</h3><small class="suave">{{ $s['os'] }} OS</small></header>
        <div class="ind-setor-topo">
          <dl class="ind-numeros">
            <div><dt>Período</dt><dd class="ind-destaque-num">{{ $hh($s['minutos']) }}</dd></div>
            <div><dt>Anterior</dt><dd>{{ $hh($s['anterior']) }}
              @if ($variacao !== null)<small @class(['ind-var', 'ind-var-sobe' => $variacao > 0, 'ind-var-desce' => $variacao < 0])>{{ $variacao > 0 ? '▲' : ($variacao < 0 ? '▼' : '') }} {{ number_format(abs($variacao) * 100, 0, ',', '.') }}%</small>@endif</dd></div>
            <div><dt>Média</dt><dd>{{ $hh($s['media']) }}</dd></div>
          </dl>
          @include('manutencao.indicadores._rosca', ['partes' => $s['maquinas']->map(fn ($m) => ['id' => $m['chave'], 'codigo' => $m['nome'], 'rotulo' => $m['descricao'] ?: $m['nome'], 'minutos' => $m['minutos']])->all(), 'total' => $s['minutos']])
        </div>
        {{-- Lista de TODAS as OS do setor (mais horas primeiro), filtrável por "Onde" no navegador (09/12/2026; desde 15/12/2026
             máquinas, itens de TI, ativos, ferramentas e serviço geral juntos). --}}
        <div class="ind-filtro">
          <label>Onde
            <select data-ind-maquina @if ($s['maquinas']->count() > 8) data-busca data-compacto @endif aria-label="Filtrar as OS de {{ $s['titulo'] }} por onde foi o serviço">
              <option value="">Todos</option>
              @foreach ($s['maquinas'] as $m)
                <option value="{{ $m['chave'] }}">{{ $m['tipo'] === 'Serviço geral' || $m['tipo'] === 'Máquina' ? $m['rotulo'] : $m['tipo'].' — '.$m['rotulo'] }} ({{ $hh($m['minutos']) }})</option>
              @endforeach
            </select></label>
          <span class="ind-filtro-total"><span data-ind-qtd>{{ $s['ordens']->count() }}</span> OS · <strong data-ind-total>{{ $hh($s['minutos']) }}</strong></span>
        </div>
        <div class="ind-lista" tabindex="0" role="region" aria-label="Ordens de serviço de {{ $s['titulo'] }}">
          <table class="tabela ind-tabela">
            <thead><tr><th>OS</th><th class="num">Horas</th><th>Onde</th><th>Descrição da OS</th></tr></thead>
            <tbody>
            @foreach ($s['ordens'] as $o)
              <tr data-maquina="{{ $o['onde'] }}" data-minutos="{{ $o['minutos'] }}">
                <td>@if ($o['os'])<a href="{{ route('os.ordens.show', $o['os']->id) }}">{{ $o['os']->numeroFormatado() }}</a>@endif</td>
                <td class="num">{{ $hh($o['minutos']) }}</td>
                <td>{{ $o['onde_rotulo'] }}</td>
                <td class="ind-os-texto">{{ \Illuminate\Support\Str::limit($o['os']?->titulo ?: $o['os']?->descricao, 90) }}</td>
              </tr>
            @endforeach
            </tbody>
          </table>
        </div>
      </article>
    @endforeach
  </div>
  <script>
    // Filtro "Onde" de cada card (independente): mostra só as OS daquele lugar e refaz o total. Clicar numa fatia ou
    // num item da legenda da rosca escolhe; clicar de novo volta para "Todos".
    document.addEventListener('DOMContentLoaded', function () {
      function hhmm(min) { return Math.floor(min / 60) + ':' + String(min % 60).padStart(2, '0'); }
      document.querySelectorAll('[data-ind-setor]').forEach(function (card) {
        var select = card.querySelector('[data-ind-maquina]');
        function aplicar() {
          var id = select.value, total = 0, qtd = 0;
          card.querySelectorAll('tbody tr[data-maquina]').forEach(function (tr) {
            var ok = id === '' || tr.dataset.maquina === id;
            tr.hidden = !ok;
            if (ok) { total += parseInt(tr.dataset.minutos, 10) || 0; qtd++; }
          });
          card.querySelector('[data-ind-total]').textContent = hhmm(total);
          card.querySelector('[data-ind-qtd]').textContent = qtd;
          card.querySelectorAll('[data-rosca-maquina]').forEach(function (el) {
            el.classList.toggle('ind-rosca-escolhida', id !== '' && el.dataset.roscaMaquina === id);
          });
        }
        select.addEventListener('change', aplicar);
        card.querySelectorAll('[data-rosca-maquina]').forEach(function (el) {
          function escolher() {
            select.value = select.value === el.dataset.roscaMaquina ? '' : el.dataset.roscaMaquina;
            select.dispatchEvent(new Event('change', { bubbles: true }));
          }
          el.addEventListener('click', escolher);
          el.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); escolher(); } });
        });
      });
    });
  </script>
  @endif
</section>

{{-- 3 e 4. Tempo de atendimento e de reparo por área executante. "Só máquina parada" e "Média | Soma" (15/12/2026) valem
     para os dois quadros; no modo Soma não há meta (a meta da área é por OS). --}}
@php
  $somaTempo = $tempo === 'soma';
  $estadoTempos = array_filter(['unidade' => $unidade, 'de' => $de->format('Y-m-d'), 'ate' => $ate->format('Y-m-d'),
    'setor' => $setor !== IndicadoresManutencao::SETOR_PADRAO ? $setor : null]);
@endphp
@foreach (['atendimento' => ['Tempo de atendimento', 'Da abertura do chamado (SS; preventiva: emissão da OS) ao 1º apontamento de horas.'],
           'reparo' => ['Tempo de reparo', 'Do 1º apontamento de horas à conclusão da OS (relógio corrido: o tempo aguardando material ou o solicitante conta).']] as $tipo => [$titulo, $explica])
<section class="cartao" id="tempo-{{ $tipo }}">
  <h2>{{ $titulo }} por área executante</h2>
  <p class="suave">{{ $explica }} {{ $somaTempo ? 'Soma' : 'Média' }} das OS concluídas em cada mês de {{ $ano }}{{ $soParada ? ', só as com máquina parada' : '' }}@unless ($somaTempo); a linha tracejada é a meta da área (Ordens de serviço › Áreas executantes)@endunless. A mesma conta do Painel.</p>
  <form method="get" class="ind-tempo-controles" action="{{ route('os.indicadores') }}#tempo-{{ $tipo }}">
    @foreach ($estadoTempos as $campo => $valor)<input type="hidden" name="{{ $campo }}" value="{{ $valor }}">@endforeach
    @if ($somaTempo)<input type="hidden" name="tempo" value="soma">@endif
    <label class="ind-caixa"><input type="checkbox" name="parada" value="1" @checked($soParada) onchange="this.form.submit()"> Só máquina parada</label>
    <span class="ind-alternar" role="group" aria-label="Mostrar a média ou a soma">
      <a href="{{ route('os.indicadores', $estadoTempos + array_filter(['parada' => $soParada ? 1 : null])) }}#tempo-{{ $tipo }}" @class(['ativo' => ! $somaTempo]) @unless ($somaTempo) aria-current="true" @endunless>Média</a>
      <a href="{{ route('os.indicadores', $estadoTempos + array_filter(['parada' => $soParada ? 1 : null, 'tempo' => 'soma'])) }}#tempo-{{ $tipo }}" @class(['ativo' => $somaTempo]) @if ($somaTempo) aria-current="true" @endif>Soma</a>
    </span>
    <noscript><button class="botao pequeno secundario" type="submit">Aplicar</button></noscript>
  </form>
  @if ($tempos->isEmpty())
    <p class="suave">Nenhuma OS concluída{{ $soParada ? ' com máquina parada' : '' }} com apontamento de horas em {{ $ano }}.</p>
  @else
  <div class="ind-areas">
    @foreach ($tempos as $a)
      @php
        $meta = $somaTempo ? null : $a['meta_'.$tipo];
        $media = $a['media_'.$tipo];
        $soma = $a['soma_'.$tipo];
        $maior = $a['maior_'.$tipo];
      @endphp
      <article class="ind-area">
        <header>
          <h3>{{ $a['nome'] }}</h3>
          <div class="ind-area-metas">
            @if ($somaTempo)
              <span class="ind-chip-media">Soma {{ $hh($soma) }}</span>
            @else
              @if ($meta)<span class="ind-chip-meta">Meta {{ $hh($meta) }}</span>@endif
              <span @class(['ind-chip-media', 'ind-fora' => $meta && $media > $meta, 'ind-dentro' => $meta && $media !== null && $media <= $meta])>Média {{ $hh($media) }}</span>
            @endif
          </div>
        </header>
        @include('manutencao.indicadores._meses', ['valores' => collect($a['meses'])->map(fn ($m) => $somaTempo ? $m['soma_'.$tipo] : $m[$tipo])->all(), 'meta' => $meta,
          'periodo' => $periodoMeses, 'rotulo' => $titulo.' de '.$a['nome'].' mês a mês em '.$ano.($somaTempo ? ' (soma)' : ' (média)')])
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
  <p class="suave">Dias úteis do período até hoje pelos calendários: dias em que ao menos um colaborador da área trabalha (calendário, feriados e dias de trabalho do cadastro dele; área sem colaborador = segunda a sexta sem feriados). Colaboradores = mantenedores ativos de hora homem que atendem a área, OS = emitidas no período.</p>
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
