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
  $periodoMeses = [$de->year === $ano ? $de->month : 1, $ate->month];
  $nomeUnidade = $unidade === 'todas' ? 'todas as unidades' : (config('oee.unidades')[$unidade] ?? $unidade);
  // Estado da tela na URL (17/12/2026): cada seção tem os seus checks e os formulários levam os das outras.
  $estado = array_filter(['unidade' => $unidade, 'de' => $de->format('Y-m-d'), 'ate' => $ate->format('Y-m-d'),
    'setor' => $setor !== IndicadoresManutencao::SETOR_PADRAO ? $setor : null,
    'setor_parada' => $opcoes['setor_parada'] ? 1 : null, 'setor_aprendizes' => $opcoes['setor_aprendizes'] ? 1 : null,
    'parada' => $soParada ? 1 : null, 'aprendizes' => $opcoes['tempo_aprendizes'] ? 1 : null, 'tempo' => $tempo === 'soma' ? 'soma' : null,
    'dist_aprendizes' => $opcoes['dist_aprendizes'] ? null : '0'], fn ($v) => $v !== null);
  $sem = fn (array $campos) => array_diff_key($estado, array_flip($campos));
  $pctTexto = fn ($v) => $v === null ? '—' : number_format($v * 100, 1, ',', '.').'%';
@endphp
<section class="cartao">
  <p class="trilha">Ordens de serviço</p>
  <div class="titulo-com-acao">
    <h1>Indicadores da manutenção</h1>
  </div>
  @include('manutencao._abas-unidade', ['unidades' => $unidades, 'atual' => $unidade, 'padrao' => $unidadePadrao,
    'rota' => 'os.indicadores', 'rotaPadrao' => 'os.indicadores.padrao', 'manter' => $sem(['unidade', 'de', 'ate'])])
  <form method="get" class="filtros painel-periodo">
    @foreach ($sem(['de', 'ate', 'setor']) as $campo => $valor)<input type="hidden" name="{{ $campo }}" value="{{ $valor }}">@endforeach
    <label>De <input type="date" name="de" value="{{ $de->format('Y-m-d') }}" required></label>
    <label>Até <input type="date" name="ate" value="{{ $ate->format('Y-m-d') }}" required></label>
    <label>Setor por
      <select name="setor">@foreach (IndicadoresManutencao::SETOR_POR as $v => $r)<option value="{{ $v }}" @selected($setor === $v)>{{ $r }} da máquina</option>@endforeach</select></label>
    <div class="acoes">
      <button class="botao secundario" type="submit">Aplicar</button>
      @unless ($mesAtual)<a class="botao secundario" href="{{ route('os.indicadores', ['unidade' => $unidade]) }}">Mês atual</a>@endunless
    </div>
  </form>
  <p class="suave">{{ ucfirst($nomeUnidade) }} · {{ $rotuloPeriodo }}. Os gráficos mensais mostram {{ $ano }}.</p>

  {{-- 1. Resumo do período (17/12/2026: cards "neon/vidro", uma cor por card; mesmos dados e textos). --}}
  <div class="ind-neon-grade">
    <div class="ind-neon ind-neon-verde"><span class="ind-neon-icone">@include('layouts.partials.icone', ['nome' => 'ferramenta'])</span>
      <span class="ind-neon-rotulo">OS emitidas</span><strong>{{ $resumo['emitidas'] }}</strong><small>{{ $resumo['corretivas'] }} corretivas · {{ $resumo['preventivas'] }} preventivas</small></div>
    <div class="ind-neon ind-neon-azul"><span class="ind-neon-icone">@include('layouts.partials.icone', ['nome' => 'check'])</span>
      <span class="ind-neon-rotulo">OS concluídas</span><strong>{{ $resumo['concluidas'] }}</strong><small>backlog agora: {{ $resumo['backlog'] }} abertas</small></div>
    <div class="ind-neon ind-neon-roxo"><span class="ind-neon-icone">@include('layouts.partials.icone', ['nome' => 'cronometro'])</span>
      <span class="ind-neon-rotulo">Horas apontadas</span><strong>{{ $hh($resumo['horas_homem'] + $resumo['horas_maquina']) }}</strong><small>homem {{ $hh($resumo['horas_homem']) }} · máquina {{ $hh($resumo['horas_maquina']) }}</small></div>
    <div class="ind-neon ind-neon-laranja"><span class="ind-neon-icone">@include('layouts.partials.icone', ['nome' => 'maquina'])</span>
      <span class="ind-neon-rotulo">Máquinas paradas</span><strong>{{ $resumo['maquinas_paradas'] }}</strong><small>com OS no período · {{ $resumo['paradas_agora'] }} paradas agora</small></div>
    <div class="ind-neon ind-neon-ciano"><span class="ind-neon-icone">@include('layouts.partials.icone', ['nome' => 'relogio'])</span>
      <span class="ind-neon-rotulo">Tempo médio de atendimento</span><strong>{{ $hh($resumo['atendimento']) }}</strong><small>{{ $pct($resumo['dentro_atendimento']) }} dentro da meta · {{ $resumo['os_tempo'] }} OS</small></div>
    <div class="ind-neon ind-neon-verde"><span class="ind-neon-icone">@include('layouts.partials.icone', ['nome' => 'ferramenta'])</span>
      <span class="ind-neon-rotulo">Tempo médio de reparo</span><strong>{{ $hh($resumo['reparo']) }}</strong><small>{{ $pct($resumo['dentro_reparo']) }} dentro da meta</small></div>
  </div>
</section>

{{-- 2. Horas apontadas por setor (17/12/2026: números numa linha abaixo do título, em horas e %, e os checks "Só máquina
     parada" e "Retirar aprendizes" desta seção à direita da descrição). --}}
<section class="cartao" id="horas-setor">
  <div class="ind-sec-cab">
    <div>
      <h2>Horas apontadas por setor</h2>
      <p class="suave">Horas dos apontamentos (normais + extras, hora homem e máquina) feitos no período, pelo setor ({{ mb_strtolower(IndicadoresManutencao::SETOR_POR[$setor]) }}) da máquina da OS.
        Horas (%) = horas do setor e a parte dele no total de horas do período; {{ $mes_anterior }} = o mês anterior; Média {{ $ano_anterior }} = a parte do setor nas horas de {{ $ano_anterior }}.</p>
    </div>
    <form method="get" class="ind-tempo-controles" action="{{ route('os.indicadores') }}#horas-setor">
      @foreach ($sem(['setor_parada', 'setor_aprendizes']) as $campo => $valor)<input type="hidden" name="{{ $campo }}" value="{{ $valor }}">@endforeach
      <label class="ind-caixa"><input type="checkbox" name="setor_parada" value="1" @checked($opcoes['setor_parada']) onchange="this.form.submit()"> Só máquina parada</label>
      <label class="ind-caixa" title="Tira os apontamentos dos mantenedores da área {{ IndicadoresManutencao::AREA_APRENDIZES }}"><input type="checkbox" name="setor_aprendizes" value="1" @checked($opcoes['setor_aprendizes']) onchange="this.form.submit()"> Retirar aprendizes</label>
      <noscript><button class="botao pequeno secundario" type="submit">Aplicar</button></noscript>
    </form>
  </div>
  @if ($setores->isEmpty())
    <p class="suave">Nenhuma hora apontada no período.</p>
  @else
  <div class="ind-setores">
    @foreach ($setores as $s)
      <article class="ind-setor" data-ind-setor>
        <header><h3 title="{{ $s['nome'] }}">{{ $s['titulo'] }}</h3><small class="suave">{{ $s['os'] }} OS</small></header>
        <dl class="ind-numeros ind-numeros-linha">
          <div><dt>Horas (%)</dt><dd class="ind-destaque-num">{{ $hh($s['minutos']) }}<small>({{ $pctTexto($s['pct']) }})</small></dd></div>
          <div><dt>Horas (%) {{ $mes_anterior }}</dt><dd>{{ $hh($s['mes_anterior']) }}<small>({{ $pctTexto($s['mes_anterior_pct']) }})</small></dd></div>
          <div><dt>Média {{ $ano_anterior }}</dt><dd>{{ $pctTexto($s['ano_anterior_pct']) }}</dd></div>
        </dl>
        <div class="ind-setor-topo ind-so-rosca">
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
     para os dois quadros; no modo Soma não há meta (a meta da área é por OS). 17/12/2026: os controles ficam à direita
     da descrição, com "Retirar aprendizes" (os apontamentos dos aprendizes não contam no 1º apontamento). --}}
@php
  $somaTempo = $tempo === 'soma';
  $estadoTempos = $sem(['parada', 'aprendizes', 'tempo']) + array_filter(['parada' => $soParada ? 1 : null, 'aprendizes' => $opcoes['tempo_aprendizes'] ? 1 : null]);
@endphp
@foreach (['atendimento' => ['Tempo de atendimento', 'Da abertura do chamado (SS; preventiva: emissão da OS) ao 1º apontamento de horas.'],
           'reparo' => ['Tempo de reparo', 'Do 1º apontamento de horas à conclusão da OS (relógio corrido: o tempo aguardando material ou o solicitante conta).']] as $tipo => [$titulo, $explica])
<section class="cartao" id="tempo-{{ $tipo }}">
  <div class="ind-sec-cab">
    <div>
      <h2>{{ $titulo }} por área executante</h2>
      <p class="suave">{{ $explica }} {{ $somaTempo ? 'Soma' : 'Média' }} das OS concluídas em cada mês de {{ $ano }}{{ $soParada ? ', só as com máquina parada' : '' }}{{ $opcoes['tempo_aprendizes'] ? ', sem os apontamentos dos aprendizes' : '' }}@unless ($somaTempo); a linha tracejada é a meta da área (Ordens de serviço › Áreas executantes)@endunless. A mesma conta do Painel.</p>
    </div>
    <form method="get" class="ind-tempo-controles" action="{{ route('os.indicadores') }}#tempo-{{ $tipo }}">
      @foreach ($sem(['parada', 'aprendizes']) as $campo => $valor)<input type="hidden" name="{{ $campo }}" value="{{ $valor }}">@endforeach
      <label class="ind-caixa"><input type="checkbox" name="parada" value="1" @checked($soParada) onchange="this.form.submit()"> Só máquina parada</label>
      <label class="ind-caixa" title="Tira os apontamentos dos mantenedores da área {{ IndicadoresManutencao::AREA_APRENDIZES }}"><input type="checkbox" name="aprendizes" value="1" @checked($opcoes['tempo_aprendizes']) onchange="this.form.submit()"> Retirar aprendizes</label>
      <span class="ind-alternar" role="group" aria-label="Mostrar a média ou a soma">
        <a href="{{ route('os.indicadores', $estadoTempos) }}#tempo-{{ $tipo }}" @class(['ativo' => ! $somaTempo]) @unless ($somaTempo) aria-current="true" @endunless>Média</a>
        <a href="{{ route('os.indicadores', $estadoTempos + ['tempo' => 'soma']) }}#tempo-{{ $tipo }}" @class(['ativo' => $somaTempo]) @if ($somaTempo) aria-current="true" @endif>Soma</a>
      </span>
      <noscript><button class="botao pequeno secundario" type="submit">Aplicar</button></noscript>
    </form>
  </div>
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

{{-- 5. Distribuição das horas por área (17/12/2026: cards "neon/vidro" com cor e ícone por área e "Retirar aprendizes",
     MARCADO por padrão: tira os aprendizes dos cards das OUTRAS áreas; o card da área deles fica com os próprios dados). --}}
@php
  $coresArea = ['verde', 'azul', 'roxo', 'laranja', 'ciano'];
  $iconeArea = function (string $nome, int $i) {
      $n = mb_strtolower(\Illuminate\Support\Str::ascii($nome));
      foreach (['senai' => 'livro', 'aprendiz' => 'livro', 'eletr' => 'lampada', 'mecan' => 'engrenagem', 'ferrament' => 'ferramenta',
          'tecnolog' => 'celular', 'predial' => 'inicio', 'civil' => 'inicio', 'utilidade' => 'atualizar', 'molde' => 'caixa'] as $trecho => $icone) {
          if (str_contains($n, $trecho)) {
              return $icone;
          }
      }

      return ['engrenagem', 'ferramenta', 'maquina', 'estrutura', 'caixa'][$i % 5];
  };
@endphp
<section class="cartao" id="distribuicao">
  <div class="ind-sec-cab">
    <div>
      <h2>Distribuição das horas por área</h2>
      <p class="suave">Dias úteis do período até hoje pelos calendários: dias em que ao menos um colaborador da área trabalha (calendário, feriados e dias de trabalho do cadastro dele; área sem colaborador = segunda a sexta sem feriados). Colaboradores = mantenedores ativos de hora homem que atendem a área, OS = emitidas no período.@if ($opcoes['dist_aprendizes']) Sem os aprendizes (área {{ IndicadoresManutencao::AREA_APRENDIZES }}) nas outras áreas: colaboradores, horas e as OS só deles.@endif</p>
    </div>
    <form method="get" class="ind-tempo-controles" action="{{ route('os.indicadores') }}#distribuicao">
      @foreach ($sem(['dist_aprendizes']) as $campo => $valor)<input type="hidden" name="{{ $campo }}" value="{{ $valor }}">@endforeach
      <input type="hidden" name="dist_aprendizes" value="0">
      <label class="ind-caixa" title="Tira os mantenedores da área {{ IndicadoresManutencao::AREA_APRENDIZES }} dos cards das outras áreas"><input type="checkbox" name="dist_aprendizes" value="1" @checked($opcoes['dist_aprendizes']) onchange="this.form.submit()"> Retirar aprendizes</label>
      <noscript><button class="botao pequeno secundario" type="submit">Aplicar</button></noscript>
    </form>
  </div>
  @if ($distribuicao->isEmpty())
    <p class="suave">Nenhuma área com OS ou mantenedores no período.</p>
  @else
  <div class="ind-dist ind-neon-grade">
    @foreach ($distribuicao as $i => $d)
      <article class="ind-neon ind-neon-{{ $coresArea[$i % count($coresArea)] }}">
        <span class="ind-neon-icone">@include('layouts.partials.icone', ['nome' => $iconeArea($d['area']->nome, $i)])</span>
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
