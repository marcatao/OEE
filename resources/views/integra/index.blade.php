@extends('layouts.portal')

@section('titulo', 'Integra')

@section('conteudo')
@php
  $u = auth()->user();
  $podePublicar = app(\App\Services\Integra\AcessoIntegra::class)->podePublicar($u);
  $agora = now(config('oee.fuso_exibicao'))->locale('pt_BR');
  $saudacao = $agora->hour < 12 ? 'Bom dia' : ($agora->hour < 18 ? 'Boa tarde' : 'Boa noite');
@endphp
{{-- Integra = página inicial do portal (pedido do usuário em 10/12/2026): caixa de boas-vindas + o mural numa caixa do
     módulo, com o filtro na horizontal (padrão das outras telas) e as postagens numa coluna só. --}}
<section class="heroi">
  <div>
    <p class="heroi-data">{{ \Illuminate\Support\Str::ucfirst($agora->translatedFormat('l, d \d\e F \d\e Y')) }}</p>
    <h1>{{ $saudacao }}, {{ $u->primeiroNome() }}!</h1>
    <p>{{ collect([$u->cargo, $u->setor])->filter()->join(' · ') ?: 'Bem-vindo ao '.config('oee.nome').'.' }}</p>
  </div>
  <div class="acoes">
    @if ($podePublicar)
      <form method="post" action="{{ route('integra.criar') }}">
        @csrf
        <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'mais']) Nova postagem</button>
      </form>
    @endif
    <a class="botao secundario" href="{{ route('perfil') }}">Meu perfil</a>
  </div>
</section>

@unless ($u->temAcesso())
  <section class="cartao">@include('partials.aguardando')</section>
@endunless

<section class="cartao integra" data-integra data-csrf="{{ csrf_token() }}" data-visualizacoes="{{ route('integra.visualizacoes') }}">
  <div class="titulo-com-acao">
    <h2 class="integra-modulo-titulo">Mural</h2>
    @if ($podePublicar)<a class="integra-link-discreto" href="{{ route('integra.minhas') }}">Minhas postagens</a>@endif
  </div>

  <form method="get" action="{{ route('integra.index') }}" class="filtros integra-filtros" role="search" novalidate>
    <label class="integra-filtro-busca">Buscar
      <input type="search" name="q" value="{{ $filtros['q'] }}" placeholder="Texto, título ou assunto" maxlength="100" data-atalho-busca></label>
    <label>Ano
      <select name="ano" data-filtro-auto>
        <option value="">Todos</option>
        @foreach ($facetas['anos'] as $ano => $total)
          <option value="{{ $ano }}" @selected($filtros['ano'] === $ano)>{{ $ano }} ({{ $total }})</option>
        @endforeach
      </select></label>
    <label class="integra-filtro-assunto">Assunto
      <select name="tag" data-busca data-filtro-auto>
        <option value="">Todos</option>
        @foreach ($facetas['tags'] as $tag)
          <option value="{{ $tag['id'] }}" @selected($filtros['tag'] === $tag['id'])>{{ $tag['nome'] }} ({{ $tag['total'] }})</option>
        @endforeach
      </select></label>
    <button class="botao secundario" type="submit">Filtrar</button>
    @if (array_filter($filtros))<a class="integra-link-discreto" href="{{ route('integra.index') }}">Limpar</a>@endif
  </form>

  <div class="integra-feed" aria-label="Postagens" data-feed>
    @include('integra._lista')
  </div>

  @include('integra._imagem')
</section>
<script src="{{ asset('js/integra.js') }}?v={{ @filemtime(public_path('js/integra.js')) }}" defer></script>
@endsection
