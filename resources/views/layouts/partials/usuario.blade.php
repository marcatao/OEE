@php($eu = auth()->user())
{{-- Tema claro/escuro: sem escolha segue o sistema; o botão alterna e guarda no navegador (public/js/componentes.js). --}}
<button type="button" class="topo-icone tema-botao" data-alternar-tema title="Alternar tema claro/escuro" aria-label="Alternar tema claro/escuro">
  <span class="tema-icone-claro">@include('layouts.partials.icone', ['nome' => 'lua'])</span>
  <span class="tema-icone-escuro">@include('layouts.partials.icone', ['nome' => 'sol'])</span>
</button>
{{-- Sugestões e melhorias: o formulário já abre com o módulo da tela atual (App\Support\ModuloAtual). --}}
@if ($eu->pode('sugestoes'))
  @php($deOnde = request()->routeIs('sugestoes.*') ? [] : array_filter(['modulo' => \App\Support\ModuloAtual::chave() ?? 'geral', 'pagina' => request()->getRequestUri()]))
  {{-- Contador (21/12/2026): sugestões novas para quem gerencia + respostas ainda não lidas do autor; atualiza junto com o sino. --}}
  @php($ideias = rescue(fn () => app(\App\Services\Notificacoes\NotificacoesUsuario::class)->sugestoesPendentes($eu), 0, false))
  <a href="{{ route('sugestoes.index', $deOnde) }}" class="topo-icone ideias-botao" data-tour="sugestoes" data-ideias-botao
     title="Sugestões e melhorias{{ $ideias ? ' ('.$ideias.' pendente'.($ideias > 1 ? 's' : '').')' : '' }}"
     aria-label="Sugestões e melhorias{{ $ideias ? ' ('.$ideias.' pendente'.($ideias > 1 ? 's' : '').')' : '' }}">@include('layouts.partials.icone', ['nome' => 'lampada'])<span class="notificacoes-contador ideias-contador" data-ideias-contador @if (! $ideias) hidden @endif>{{ $ideias > 99 ? '99+' : $ideias }}</span></a>
@endif
@include('layouts.partials.notificacoes')
<a href="{{ route('perfil') }}" class="topo-usuario" title="Meu perfil">
  @include('partials.avatar', ['usuario' => $eu])
  <span class="topo-usuario-texto">
    <strong>{{ $eu->nome ?? $eu->email }}</strong>
    <small>{{ $eu->cargo ?: $eu->rotuloPerfilCurto() }}</small>
  </span>
</a>
<form method="post" action="{{ route('logout') }}">
  @csrf
  <button class="topo-icone" type="submit" title="Sair" aria-label="Sair" data-tour="sair">@include('layouts.partials.icone', ['nome' => 'sair'])</button>
</form>
