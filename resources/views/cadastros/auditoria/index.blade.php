@extends('layouts.portal')

@section('titulo', 'Auditoria de acessos')

@use('App\Services\Seguranca\AuditoriaAcessos')

@php
  // Filtros atuais (sem os vazios) para os links das abas, dos indicadores e da página escolhida.
  $base = array_filter($filtros);
  $unidades = config('oee.unidades', []);
  $ind = [
    ['ativo', 'situacao', 'aud-c-ok', 'Ativos com perfil', 'entram e veem dados'],
    ['sem_perfil', 'situacao', 'aud-c-alerta', 'Ativos sem perfil', 'só os módulos de todos'],
    ['bloqueado', 'situacao', 'aud-c-neutro', 'Bloqueados', 'não entram'],
    ['admin', 'atencao', 'aud-c-info', 'Administradores', 'de alguma área'],
    ['restrita', 'atencao', 'aud-c-roxo', 'Com páginas restritas', 'dados pessoais ou moderação'],
    ['direto', 'atencao', 'aud-c-alerta', 'Liberações diretas', 'fora dos grupos'],
    ['sem_efeito', 'atencao', 'aud-c-erro', 'Permissão sem efeito', 'recebem e não abrem'],
    ['sem_uso', 'atencao', 'aud-c-erro', 'Com acesso e sem uso', 'há '.AuditoriaAcessos::DIAS_SEM_USO.' dias ou mais'],
    ['pendente', 'revisao', 'aud-c-alerta', 'Revisão pendente', 'nunca revisado, atrasado ou mudou'],
  ];
@endphp

@section('conteudo')
@include('dashboard._detalhe-estilo')
<section class="cartao">
  <p class="trilha">Segurança</p>
  <div style="display:flex;justify-content:space-between;gap:1rem;flex-wrap:wrap;align-items:flex-start">
    <div>
      <h1>Auditoria de acessos</h1>
      <p>O que cada usuário consegue abrir no portal e <strong>de onde vem cada acesso</strong>: perfil, perfil pelo grupo,
        grupo, liberação direta no usuário ou módulo aberto a todos os ativos. A conta é a mesma que o portal usa para
        liberar cada tela. Só leitura: para ajustar, use <em>Editar usuário</em> no detalhe.
        <strong>Nenhum acesso expira</strong>: perfis, grupos e liberações só mudam quando o Administrador de Tecnologia
        altera o cadastro. A revisão periódica é só a conferência registrada — atrasada, ela avisa, mas não tira nada.</p>
    </div>
    <div class="acoes" style="margin:0">
      <a class="botao secundario" href="{{ route('cadastros.auditoria', $base + ['formato' => 'csv']) }}">Exportar CSV</a>
      <button class="botao secundario" type="button" onclick="window.print()">Imprimir</button>
    </div>
  </div>

  @if (session('ok'))<p class="aviso ok" role="status">{{ session('ok') }}</p>@endif
  @if (session('erro'))<p class="aviso erro" role="alert">{{ session('erro') }}</p>@endif
  {{-- Registro da consulta (vale como evidência quando impresso). --}}
  <p class="suave aud-gerado">Gerado em @dataHora($geradoEm) por {{ auth()->user()->nome }} · revisão recomendada a cada {{ AuditoriaAcessos::DIAS_REVISAO }} dias ({{ AuditoriaAcessos::DIAS_REVISAO_PRIVILEGIADO }} para administradores e quem abre página restrita).</p>
  {{-- Voltou do cadastro do usuário: o quadro dele abre sozinho (componentes.js 7, data-detalhe-abrir). --}}
  @if ($abrir)<span hidden data-detalhe-url="{{ route('cadastros.auditoria.usuario', $abrir) }}" data-detalhe-rotulo="Acessos do usuário" data-detalhe-abrir></span>@endif

  <div class="aud-indicadores">
    @foreach ($ind as [$valor, $campo, $classe, $rotulo, $dica])
      @php $ativo = $filtros[$campo] === $valor; @endphp
      <a @class(['aud-ind', $classe, 'ativo' => $ativo]) aria-current="{{ $ativo ? 'true' : 'false' }}"
         href="{{ route('cadastros.auditoria', $ativo ? array_diff_key($base, [$campo => 1]) : array_merge($base, [$campo => $valor])) }}"
         title="{{ $ativo ? 'Tirar o filtro' : 'Filtrar a lista' }}">
        <span>{{ $rotulo }}</span><strong>{{ $indicadores[$valor === 'pendente' ? 'revisao_pendente' : $valor] }}</strong><small>{{ $dica }}</small>
      </a>
    @endforeach
  </div>

  <form method="get" class="filtros" role="search">
    <label>Buscar<input type="search" name="busca" value="{{ $filtros['busca'] }}" placeholder="Nome, e-mail, cargo, departamento ou matrícula"></label>
    <label>Situação
      <select name="situacao"><option value="">Todas</option>
        @foreach (AuditoriaAcessos::SITUACOES as $v => $r)<option value="{{ $v }}" @selected($filtros['situacao'] === $v)>{{ $r }}</option>@endforeach
      </select>
    </label>
    <label>Perfil
      <select name="perfil" data-busca><option value="">Todos</option>
        @foreach ($perfis as $v => $p)<option value="{{ $v }}" @selected($filtros['perfil'] === $v)>{{ $p['rotulo'] }}</option>@endforeach
      </select>
    </label>
    <label>Grupo
      <select name="grupo" data-busca><option value="">Todos</option>
        @foreach ($grupos as $g)<option value="{{ $g->id }}" @selected((int) $filtros['grupo'] === (int) $g->id)>{{ $g->nome }}{{ $g->ativo ? '' : ' (inativo)' }}</option>@endforeach
      </select>
    </label>
    <label>Área que vê
      <select name="area"><option value="">Todas</option>
        @foreach (\App\Support\Unidades::areas() as $a)<option value="{{ $a }}" @selected($filtros['area'] === $a)>{{ $unidades[$a] ?? $a }}</option>@endforeach
      </select>
    </label>
    <label>Ponto de atenção
      <select name="atencao"><option value="">Qualquer</option>
        <option value="admin" @selected($filtros['atencao'] === 'admin')>Administrador</option>
        @foreach (AuditoriaAcessos::ATENCAO as $v => [$r])<option value="{{ $v }}" @selected($filtros['atencao'] === $v)>{{ $r }}</option>@endforeach
      </select>
    </label>
    <label>Revisão
      <select name="revisao"><option value="">Qualquer</option>
        <option value="pendente" @selected($filtros['revisao'] === 'pendente')>Pendente (nunca, atrasada, mudou ou ajuste)</option>
        @foreach (AuditoriaAcessos::SITUACOES_REVISAO as $v => [$r])<option value="{{ $v }}" @selected($filtros['revisao'] === $v)>{{ $r }}</option>@endforeach
      </select>
    </label>
    <input type="hidden" name="aba" value="{{ $aba }}">
    @if ($aba === 'paginas')<input type="hidden" name="pagina" value="{{ $paginaEscolhida }}">@endif
    <button class="botao" type="submit">Filtrar</button>
    @if ($filtrado)<a class="botao secundario" href="{{ route('cadastros.auditoria', ['aba' => $aba]) }}">Limpar</a>@endif
  </form>

  <div class="abas" data-abas data-aba-inicial="{{ $aba }}">
    <div class="abas-lista" role="tablist" aria-label="Auditoria de acessos">
      <button type="button" role="tab" data-aba="usuarios">Por usuário <span class="abas-contador">{{ $lista->count() }}</span></button>
      <button type="button" role="tab" data-aba="paginas">Por página</button>
      <button type="button" role="tab" data-aba="matriz">Matriz por módulo</button>
    </div>

    {{-- Por usuário --}}
    <div class="abas-painel" role="tabpanel" data-painel="usuarios">
      <p class="suave">{{ $lista->count() }} de {{ $total }} usuários. Clique na linha para ver tudo o que a pessoa abre e por quê.</p>
      <div class="rolagem" tabindex="0" role="region" aria-label="Usuários e acessos">
        <table class="tabela aud-tabela">
          <thead><tr><th>Usuário</th><th>Situação</th><th>Perfis</th><th>Grupos</th><th>Áreas que vê</th><th>Páginas</th><th>Pontos de atenção</th><th>Revisão</th><th>Último uso</th></tr></thead>
          <tbody>
          @forelse ($usuarios as $l)
            @php $u = $l['usuario']; @endphp
            <tr data-detalhe-url="{{ route('cadastros.auditoria.usuario', $u) }}" data-detalhe-rotulo="Acessos de {{ $u->nome }}"
                tabindex="0" role="button">
              <td><div class="aud-pessoa">@include('partials.avatar', ['usuario' => $u])<div><strong>{{ $u->nome }}</strong><small>{{ $u->email }}</small>@if ($u->cargo || $u->departamento)<small>{{ collect([$u->cargo, $u->departamento])->filter()->implode(' · ') }}</small>@endif</div></div></td>
              <td><span class="aud-sit {{ $l['situacao'] }}">{{ AuditoriaAcessos::SITUACOES[$l['situacao']] }}</span></td>
              <td>@forelse ($l['perfis'] as $p)<span @class(['aud-chip', 'admin' => $p['admin'], 'pelo-grupo' => $p['grupos']]) @if ($p['grupos']) title="Pelo grupo {{ implode(', ', $p['grupos']) }}" @endif>{{ $p['rotulo'] }}</span>@empty<span class="suave">—</span>@endforelse</td>
              <td>@forelse ($l['grupos'] as $g)<span @class(['aud-chip', 'inativo' => ! $g['ativo']]) title="{{ $g['entra'] ? 'Grupo do Entra ID' : 'Grupo do portal' }}{{ $g['ativo'] ? '' : ' (inativo)' }}">{{ $g['nome'] }}</span>@empty<span class="suave">—</span>@endforelse</td>
              <td>{{ collect($l['areas'])->map(fn ($a) => $unidades[$a] ?? $a)->implode(', ') ?: '—' }}</td>
              <td style="white-space:nowrap">{{ count($l['abertas']) }} de {{ $totalPaginas }}<div class="aud-barra" aria-hidden="true"><i style="width: {{ round(count($l['abertas']) / max(1, $totalPaginas) * 100) }}%"></i></div></td>
              <td>@forelse ($l['atencao'] as $a)<span class="aud-al {{ AuditoriaAcessos::ATENCAO[$a['tipo']][1] }}" title="{{ $a['texto'] }}">{{ AuditoriaAcessos::ATENCAO[$a['tipo']][0] }}</span>@empty<span class="suave">—</span>@endforelse</td>
              @include('cadastros.auditoria._revisao-selo', ['r' => $l['revisao']])
              <td style="white-space:nowrap">@if ($l['ultimo_uso'])@dataHora($l['ultimo_uso'])@if ($l['dias_sem_uso'])<br><small class="suave">há {{ $l['dias_sem_uso'] }} {{ $l['dias_sem_uso'] === 1 ? 'dia' : 'dias' }}</small>@endif @else<span class="suave">nunca</span>@endif</td>
            </tr>
          @empty
            <tr><td colspan="9" class="suave">Nenhum usuário com esses filtros.</td></tr>
          @endforelse
          </tbody>
        </table>
      </div>
      {{ $usuarios->links('partials.paginacao') }}
    </div>

    {{-- Por página --}}
    <div class="abas-painel" role="tabpanel" data-painel="paginas" hidden>
      <div class="aud-por-pagina">
        <nav class="aud-lista-paginas" tabindex="0" role="region" aria-label="Páginas do portal">
          @foreach ($catalogo as $menu)
            <h4>{{ $menu['nome'] }}</h4>
            @foreach ($menu['paginas'] as $chave => $rotulo)
              <a href="{{ route('cadastros.auditoria', $base + ['aba' => 'paginas', 'pagina' => $chave]) }}" title="{{ $rotulo }}"
                 @if ($chave === $paginaEscolhida) aria-current="page" @endif>{{ AuditoriaAcessos::rotuloCurto($chave) }}<span>{{ $totaisPorPagina[$chave] ?? 0 }}</span></a>
            @endforeach
          @endforeach
        </nav>
        <div>
          @php
            $quem = $quemRecebe;
            $contar = fn ($tipo) => $quem->filter(fn ($l) => $l['paginas'][$paginaEscolhida]['pode'] && collect($l['paginas'][$paginaEscolhida]['origens'])->contains('tipo', $tipo))->count();
            $semEfeito = $quem->filter(fn ($l) => ! $l['paginas'][$paginaEscolhida]['pode'])->count();
          @endphp
          <h2 style="margin-top:0">{{ AuditoriaAcessos::rotuloCurto($paginaEscolhida) }}</h2>
          <p class="suave">{{ config('oee.permissoes')[$paginaEscolhida] }}
            @if (in_array($paginaEscolhida, config('oee.permissoes_restritas', []), true)) <br><strong>Restrita:</strong> o "todas as páginas" dos administradores de área não cobre.@endif
            @if ($exigido = config('oee.permissoes_exigem_perfil', [])[$paginaEscolhida] ?? null) <br><strong>Só com o perfil {{ $perfis[$exigido]['rotulo'] ?? $exigido }}</strong>: nem grupo nem liberação direta abrem sem ele.@endif
            @if (in_array($paginaEscolhida, config('oee.permissoes_todos_ativos', []), true)) <br><strong>Aberta a todos os usuários ativos</strong>, mesmo sem perfil.@endif
          </p>
          <p>
            <span class="aud-origem perfil">Por perfil: {{ $contar('perfil') }}</span>
            <span class="aud-origem grupo">Por grupo: {{ $contar('grupo') }}</span>
            <span class="aud-origem direto">Direto: {{ $contar('direto') }}</span>
            <span class="aud-origem todos">Todos os ativos: {{ $contar('todos') }}</span>
            <span class="aud-origem sem-efeito">Recebe e não abre: {{ $semEfeito }}</span>
          </p>
          <div class="rolagem" tabindex="0" role="region" aria-label="Quem abre a página">
            <table class="tabela aud-tabela" data-ordenavel>
              <thead><tr><th>Usuário</th><th>Situação</th><th>De onde vem</th></tr></thead>
              <tbody>
              @forelse ($quem as $l)
                @php $r = $l['paginas'][$paginaEscolhida]; @endphp
                <tr data-detalhe-url="{{ route('cadastros.auditoria.usuario', $l['usuario']) }}" data-detalhe-rotulo="Acessos de {{ $l['usuario']->nome }}" tabindex="0" role="button">
                  <td data-valor="{{ $l['usuario']->nome }}"><div class="aud-pessoa">@include('partials.avatar', ['usuario' => $l['usuario']])<div><strong>{{ $l['usuario']->nome }}</strong><small>{{ $l['usuario']->email }}</small></div></div></td>
                  <td><span class="aud-sit {{ $l['situacao'] }}">{{ AuditoriaAcessos::SITUACOES[$l['situacao']] }}</span></td>
                  <td>@include('cadastros.auditoria._origens', ['r' => $r])</td>
                </tr>
              @empty
                <tr><td colspan="3" class="suave">Ninguém (com os filtros acima) recebe esta página.</td></tr>
              @endforelse
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    {{-- Matriz por módulo --}}
    <div class="abas-painel" role="tabpanel" data-painel="matriz" hidden>
      <p class="aud-legenda">Cada célula = quantas páginas do módulo a pessoa abre.
        <span><span class="aud-cel"><span class="aud-n1">1</span></span> algumas</span>
        <span><span class="aud-cel"><span class="aud-n2">5</span></span> metade ou mais</span>
        <span><span class="aud-cel"><span class="aud-n3">8</span></span> todas</span>
        Clique na linha para o detalhe.</p>
      <div class="rolagem" tabindex="0" role="region" aria-label="Matriz de acessos por módulo">
        <table class="tabela aud-tabela aud-matriz">
          <thead><tr><th>Usuário</th>@foreach ($catalogo as $menu)<th class="aud-rot" title="{{ count($menu['paginas']) }} páginas">{{ $menu['nome'] }}</th>@endforeach</tr></thead>
          <tbody>
          @forelse ($usuarios as $l)
            <tr data-detalhe-url="{{ route('cadastros.auditoria.usuario', $l['usuario']) }}" data-detalhe-rotulo="Acessos de {{ $l['usuario']->nome }}" tabindex="0" role="button">
              <td><div class="aud-pessoa">@include('partials.avatar', ['usuario' => $l['usuario']])<div><strong>{{ $l['usuario']->nome }}</strong><small>{{ AuditoriaAcessos::SITUACOES[$l['situacao']] }}</small></div></div></td>
              @foreach ($catalogo as $menu)
                @php $tot = count($menu['paginas']); @endphp
                @php $n = count(array_intersect(array_keys($menu['paginas']), $l['abertas'])); @endphp
                <td class="aud-cel" title="{{ $menu['nome'] }}: {{ $n }} de {{ $tot }}"><span class="{{ $n === 0 ? 'aud-n0' : ($n === $tot ? 'aud-n3' : ($n / $tot >= .5 ? 'aud-n2' : 'aud-n1')) }}">{{ $n ?: '·' }}</span></td>
              @endforeach
            </tr>
          @empty
            <tr><td colspan="{{ count($catalogo) + 1 }}" class="suave">Nenhum usuário com esses filtros.</td></tr>
          @endforelse
          </tbody>
        </table>
      </div>
      {{ $usuarios->links('partials.paginacao') }}
    </div>
  </div>

  {{-- Rastro da própria auditoria: cada exportação fica registrada (quem, quando, filtros). --}}
  <details class="aud-eventos">
    <summary>Exportações registradas <small class="suave">({{ $eventos->count() }} mais recentes)</small></summary>
    @if ($eventos->isEmpty())
      <p class="suave">Nenhuma exportação ainda.</p>
    @else
      <div class="rolagem" tabindex="0" role="region" aria-label="Exportações registradas">
        <table class="tabela">
          <thead><tr><th>Quando</th><th>Quem</th><th>O que</th><th>IP</th></tr></thead>
          <tbody>
          @foreach ($eventos as $e)
            <tr><td style="white-space:nowrap">@dataHora($e->data_hora)</td><td>{{ $e->usuario_nome ?? '-' }}</td><td>{{ $e->detalhe }}</td><td>{{ $e->ip ?? '-' }}</td></tr>
          @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </details>
</section>
@endsection
