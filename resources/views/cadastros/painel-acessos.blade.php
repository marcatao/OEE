@extends('layouts.portal')

@section('titulo', 'Painel de logins')

@php
  $maxDia = max(1, collect($porDia)->max(fn ($d) => $d['entradas'] + $d['recusas']));
  $maxHora = max(1, max($porHora));
  $passoRotulo = (int) ceil(count($porDia) / 10);
  $fuso = config('oee.fuso_exibicao');
  $podeHistorico = auth()->user()->pode('seguranca_historico');
  $deLocal = $inicio->copy()->setTimezone($fuso)->format('Y-m-d');
  $hojeLocal = now($fuso)->format('Y-m-d');
  $base = ['dias' => $dias, 'sem_uso' => $semUsoDias];
  $filtrado = $busca !== '' || $motivo !== '' || $dia !== '';
  $situacoes = ['nunca' => ['Nunca entrou', 'erro'], 'sem_uso' => ['Sem uso', 'alerta'], 'hoje' => ['Usou hoje', 'ok'], 'em_uso' => ['Em uso', 'suave']];
@endphp

@section('conteudo')
<section class="cartao">
  <p class="trilha">Segurança</p>
  <h1>Painel de logins</h1>
  <p>Entradas no portal, recusas, usuários ativos e o último uso de cada usuário (login, página aberta ou aplicativo).
    Dias e horas no horário local.</p>

  <form method="get" class="filtros">
    <label>Período
      <select name="dias">
        @foreach ($periodos as $p)<option value="{{ $p }}" @selected($dias === $p)>Últimos {{ $p }} dias</option>@endforeach
      </select>
    </label>
    <label>Sem uso há mais de (dias) <input type="number" name="sem_uso" min="1" max="3650" value="{{ $semUsoDias }}"></label>
    @if ($mostrar)<input type="hidden" name="mostrar" value="{{ $mostrar }}">@endif
    <button class="botao" type="submit">Atualizar</button>
  </form>

  <div class="kpis">
    <div class="kpi"><div class="kpi-icone">@include('layouts.partials.icone', ['nome' => 'usuarios'])</div>
      <div><span>Usuários ativos hoje</span><strong>{{ $ativosHoje }}</strong><small>portal ou aplicativo</small></div></div>
    @if ($podeHistorico)
      <a class="kpi" href="{{ route('cadastros.acessos', ['de' => $hojeLocal, 'ate' => $hojeLocal]) }}" title="Ver no Histórico de logins quem entrou e quem foi recusado hoje">
        <div class="kpi-icone">@include('layouts.partials.icone', ['nome' => 'logins'])</div>
        <div><span>Entradas hoje</span><strong>{{ $entradasHoje }}</strong><small>{{ $entradasPeriodo }} em {{ $dias }} dias</small></div></a>
    @else
      <div class="kpi"><div class="kpi-icone">@include('layouts.partials.icone', ['nome' => 'logins'])</div>
        <div><span>Entradas hoje</span><strong>{{ $entradasHoje }}</strong><small>{{ $entradasPeriodo }} em {{ $dias }} dias</small></div></div>
    @endif
    <a class="kpi" href="{{ route('cadastros.painel-acessos', $base + ['mostrar' => 'recusados']) }}#usuarios" title="Ver quem foi recusado na conexão">
      <div @class(['kpi-icone', 'alerta' => $recusasPeriodo > 0])>@include('layouts.partials.icone', ['nome' => 'alerta'])</div>
      <div><span>Recusas em {{ $dias }} dias</span><strong>{{ $recusasPeriodo }}</strong><small>{{ $usuariosRecusados }} usuário(s) ou e-mail(s)</small></div></a>
    <a class="kpi" href="{{ route('cadastros.painel-acessos', $base + ['mostrar' => 'nunca']) }}#usuarios">
      <div @class(['kpi-icone', 'alerta' => $nuncaEntraram > 0])>@include('layouts.partials.icone', ['nome' => 'perfil'])</div>
      <div><span>Ativos que nunca entraram</span><strong>{{ $nuncaEntraram }}</strong></div></a>
    <a class="kpi" href="{{ route('cadastros.painel-acessos', $base + ['mostrar' => 'sem_uso']) }}#usuarios">
      <div @class(['kpi-icone', 'alerta' => $semUso > 0])>@include('layouts.partials.icone', ['nome' => 'relogio'])</div>
      <div><span>Sem uso há {{ $semUsoDias }}+ dias</span><strong>{{ $semUso }}</strong><small>candidatos a bloqueio</small></div></a>
  </div>
</section>

<div class="grade duas">
  <section class="cartao">
    <h2>Entradas por dia</h2>
    @if ($podeHistorico)<p class="suave">Clique num dia para ver no Histórico de logins quem entrou e quem foi recusado.</p>@endif
    <div class="grafico-colunas" @unless ($podeHistorico) role="img" @endunless aria-label="Entradas e recusas por dia">
      @foreach ($porDia as $d)
        @php($titulo = $d['dia']->format('d/m').': '.$d['entradas'].' entrada(s), '.$d['usuarios'].' usuário(s), '.$d['recusas'].' recusa(s)')
        @if ($podeHistorico)
          <a href="{{ route('cadastros.acessos', ['de' => $d['dia']->format('Y-m-d'), 'ate' => $d['dia']->format('Y-m-d')]) }}" title="{{ $titulo }}" aria-label="{{ $titulo }}">
            @if ($d['recusas'])<i class="recusa" style="height: {{ round($d['recusas'] / $maxDia * 100, 1) }}%"></i>@endif
            @if ($d['entradas'])<i style="height: {{ round($d['entradas'] / $maxDia * 100, 1) }}%"></i>@endif
          </a>
        @else
          <div title="{{ $titulo }}">
            @if ($d['recusas'])<i class="recusa" style="height: {{ round($d['recusas'] / $maxDia * 100, 1) }}%"></i>@endif
            @if ($d['entradas'])<i style="height: {{ round($d['entradas'] / $maxDia * 100, 1) }}%"></i>@endif
          </div>
        @endif
      @endforeach
    </div>
    <div class="grafico-eixo">
      @foreach ($porDia as $i => $d)<span>{{ $i % $passoRotulo === 0 ? $d['dia']->format('d/m') : '' }}</span>@endforeach
    </div>
    <div class="grafico-legenda"><span><i></i>Entradas</span><span><i class="recusa"></i>Recusas</span></div>
  </section>

  <section class="cartao">
    <h2>Entradas por hora do dia <small class="suave">({{ $dias }} dias)</small></h2>
    <div class="grafico-colunas" role="img" aria-label="Entradas por hora do dia">
      @foreach ($porHora as $h => $n)
        <div title="{{ sprintf('%02d', $h) }}h: {{ $n }} entrada(s)">@if ($n)<i style="height: {{ round($n / $maxHora * 100, 1) }}%"></i>@endif</div>
      @endforeach
    </div>
    <div class="grafico-eixo">
      @foreach ($porHora as $h => $n)<span>{{ $h % 3 === 0 ? sprintf('%02d', $h) : '' }}</span>@endforeach
    </div>
  </section>

  <section class="cartao">
    <h2>Recusas por motivo</h2>
    @if ($recusasPorMotivo->isEmpty())
      <p class="suave">Nenhuma recusa no período.</p>
    @else
    <table class="tabela">
      <thead><tr><th>Motivo</th><th class="num">Tentativas</th><th class="num">Quem</th></tr></thead>
      <tbody>
      @foreach ($recusasPorMotivo as $m => $n)
        @php($valorMotivo = $m === 'sem motivo informado' ? '-' : $m)
        <tr><td class="quebra">
          @if ($podeHistorico)
            <a href="{{ route('cadastros.acessos', ['resultado' => 'recusado', 'motivo' => $valorMotivo, 'de' => $deLocal]) }}">{{ $m }}</a>
          @else {{ $m }} @endif
        </td><td class="num">{{ $n }}</td>
        <td class="num"><a href="{{ route('cadastros.painel-acessos', $base + ['mostrar' => 'recusados', 'motivo' => $valorMotivo]) }}#usuarios">Ver</a></td></tr>
      @endforeach
      </tbody>
    </table>
    @endif
  </section>

  <section class="cartao">
    <h2>Páginas mais abertas</h2>
    @if ($paginas->isEmpty())
      <p class="suave">Nenhuma página registrada no período.</p>
    @else
    <div class="rolagem">
    <table class="tabela">
      <thead><tr><th>Página</th><th class="num">Vezes</th><th class="num">Usuários</th></tr></thead>
      <tbody>
      @foreach ($paginas as $p)
        <tr><td class="quebra">{{ $rotulosPaginas[$p->rota] ?? ($p->rota ?? '-') }}</td><td class="num">{{ (int) $p->total }}</td><td class="num">{{ (int) $p->usuarios }}</td></tr>
      @endforeach
      </tbody>
    </table>
    </div>
    @endif
  </section>
</div>

{{-- Recolhido por padrão; abre ao escolher uma opção, filtrar ou pelos cartões do topo. --}}
<details class="cartao teams-grupo" id="usuarios" @if ($blocoAberto) open @endif>
  <summary class="teams-grupo-titulo"><h2>Último uso de cada usuário ativo</h2>
    <small class="suave">{{ $usuarios->count() }} ativo(s) · {{ $usuariosRecusados }} recusado(s) na conexão em {{ $dias }} dias</small></summary>
  <p class="suave">
    @if ($mostrar === 'recusados') Tentativas de entrada recusadas, uma linha por e-mail, a mais recente primeiro.
    @else Mais tempo sem uso primeiro. Para bloquear, abra o cadastro e marque <strong>Inativo</strong>. @endif
  </p>
  <div class="filtros">
    @foreach (['todos' => 'Todos ('.$usuarios->count().')', 'nunca' => 'Nunca entraram ('.$nuncaEntraram.')', 'sem_uso' => "Sem uso há {$semUsoDias}+ dias ({$semUso})", 'hoje' => 'Usaram hoje', 'recusados' => "Recusados na conexão ({$usuariosRecusados})"] as $valor => $rotulo)
      <a @class(['botao pequeno', 'secundario' => ($mostrar ?? 'todos') !== $valor]) href="{{ route('cadastros.painel-acessos', array_filter($base + ['mostrar' => $valor, 'busca' => $busca ?: null])) }}#usuarios">{{ $rotulo }}</a>
    @endforeach
  </div>
  <form method="get" action="{{ route('cadastros.painel-acessos') }}#usuarios" class="filtros">
    <input type="hidden" name="dias" value="{{ $dias }}"><input type="hidden" name="sem_uso" value="{{ $semUsoDias }}">
    @if ($mostrar)<input type="hidden" name="mostrar" value="{{ $mostrar }}">@endif
    <label>Buscar <input type="search" name="busca" value="{{ $busca }}" maxlength="100" placeholder="Nome ou e-mail"></label>
    @if ($mostrar === 'recusados')
      <label>Motivo
        <select name="motivo">
          <option value="">Todos</option>
          @foreach ($recusasPorMotivo->keys() as $m)
            @php($v = $m === 'sem motivo informado' ? '-' : $m)
            <option value="{{ $v }}" @selected($motivo === $v)>{{ $m }}</option>
          @endforeach
        </select>
      </label>
      <label>Dia
        <select name="dia">
          <option value="">Todo o período ({{ $dias }} dias)</option>
          @foreach (array_reverse($porDia) as $d)
            <option value="{{ $d['dia']->format('Y-m-d') }}" @selected($dia === $d['dia']->format('Y-m-d'))>{{ $d['dia']->format('d/m/Y') }} ({{ $d['recusas'] }} recusa(s))</option>
          @endforeach
        </select>
      </label>
    @endif
    <button class="botao" type="submit">Filtrar</button>
    @if ($filtrado)
      <a class="botao secundario" href="{{ route('cadastros.painel-acessos', array_filter($base + ['mostrar' => $mostrar])) }}#usuarios">Limpar</a>
    @endif
  </form>

  @if ($mostrar === 'recusados')
  <div class="rolagem" tabindex="0" role="region" aria-label="Usuários recusados na conexão">
  <table class="tabela">
    <thead><tr><th>E-mail / usuário</th><th>Motivo</th><th class="num">Tentativas</th><th>Última tentativa</th><th>Primeira</th><th>Último IP</th>@if ($podeHistorico)<th></th>@endif</tr></thead>
    <tbody>
    @forelse ($recusados as $rc)
      <tr>
        <td class="quebra">
          @if ($rc['usuario'])
            @include('partials.usuario-seguranca', ['usuario' => $rc['usuario']])
            @unless ($rc['usuario']->ativo)<span class="etiqueta erro">Inativo</span>@endunless
            <small class="suave">{{ $rc['email'] }}</small>
          @else
            {{ $rc['email'] ?: '(sem e-mail)' }} <small class="suave">sem cadastro no portal</small>
          @endif
        </td>
        <td class="quebra">
          @foreach ($rc['motivos'] as $m => $n){{ $m }}@if ($rc['motivos']->count() > 1) ({{ $n }})@endif @if (! $loop->last)<br>@endif @endforeach
        </td>
        <td class="num">{{ $rc['tentativas'] }}</td>
        <td>@dataHora($rc['ultima'])</td>
        <td>@dataHora($rc['primeira'])</td>
        <td>{{ $rc['ip'] ?: '-' }}</td>
        @if ($podeHistorico)
          <td><a href="{{ route('cadastros.acessos', array_filter(['resultado' => 'recusado', 'email' => $rc['email'], 'usuario' => $rc['email'] ? null : $rc['usuario']?->id, 'de' => $dia ?: $deLocal, 'ate' => $dia ?: null])) }}">Histórico</a></td>
        @endif
      </tr>
    @empty
      <tr><td colspan="{{ $podeHistorico ? 7 : 6 }}">Nenhuma recusa com estes filtros.</td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
  @else
  <div class="rolagem" tabindex="0" role="region" aria-label="Último uso de cada usuário ativo">
  <table class="tabela">
    <thead><tr><th>Usuário</th><th>Situação</th><th>Último login</th><th>Última página</th><th>Último uso do app</th>@if ($podeHistorico)<th></th>@endif</tr></thead>
    <tbody>
    @forelse ($lista as $l)
      <tr>
        <td>@include('partials.usuario-seguranca', ['usuario' => $l['usuario']]) <small class="suave">{{ $l['usuario']->email }}</small></td>
        <td><span class="etiqueta {{ $situacoes[$l['situacao']][1] }}">{{ $situacoes[$l['situacao']][0] }}@if ($l['situacao'] === 'sem_uso') há {{ $l['dias_sem_uso'] }} dias @endif</span></td>
        <td>@dataHora($l['ultimo_login'])</td>
        <td>@dataHora($l['ultima_pagina'])</td>
        <td>@dataHora($l['ultimo_app'])</td>
        @if ($podeHistorico)<td><a href="{{ route('cadastros.acessos', ['usuario' => $l['usuario']->id]) }}">Histórico</a></td>@endif
      </tr>
    @empty
      <tr><td colspan="{{ $podeHistorico ? 6 : 5 }}">Nenhum usuário nesta lista.</td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
  @endif
</details>
@endsection
