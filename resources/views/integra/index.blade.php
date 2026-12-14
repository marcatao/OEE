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
    @if ($podePublicar) {{-- só para quem pode publicar (integra_publicar / integra_moderar) --}}
      <form method="post" action="{{ route('integra.criar') }}">
        @csrf
        <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'mais']) Nova postagem</button>
      </form>
      <a class="botao secundario" href="{{ route('integra.minhas') }}">Minhas postagens</a>
    @endif
    <a class="botao secundario" href="{{ route('perfil') }}">Meu perfil</a>
  </div>
</section>

@unless ($u->temAcesso())
  <section class="cartao">@include('partials.aguardando')</section>
@endunless

<section class="cartao integra" data-integra data-csrf="{{ csrf_token() }}" data-visualizacoes="{{ route('integra.visualizacoes') }}">
  @php
    $tagAtual = $filtros['tag'] ? $facetas['tags']->firstWhere('id', $filtros['tag']) : null;
    $resumo = collect([
      $filtros['q'] ? '“'.$filtros['q'].'”' : null,
      $filtros['ano'] ?: null,
      $tagAtual['nome'] ?? null,
    ])->filter()->join(' · ');
  @endphp
  {{-- Filtros escondidos (padrão da Timeline): o botão mostra o painel; com filtro aplicado, uma linha resume o que está
       valendo (clique para abrir) e "Limpar" volta para tudo. --}}
  <div class="integra-topo-filtro">
    <button type="button" class="botao secundario pequeno" data-alternar-filtros aria-expanded="false" aria-controls="integra-painel-filtros">
      @include('layouts.partials.icone', ['nome' => 'filtro']) <span data-rotulo>Mostrar filtros</span>
    </button>
    @if ($resumo !== '')
      <button type="button" class="integra-resumo-filtros" data-alternar-filtros title="Mostrar filtros">Filtrado por: {{ $resumo }}</button>
      <a class="integra-link-discreto" href="{{ route('integra.index') }}">Limpar</a>
    @endif
  </div>

  <div id="integra-painel-filtros" hidden>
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
  </form>
  </div>

  {{-- Atalho do Cardápio (12/12/2026): o cardápio da semana e o prato light, para todos. --}}
  @if ($u->pode('cardapio'))
    @php($cardapio = app(\App\Services\Cardapio\CardapioSemanal::class)->atual())
    <a class="integra-cardapio" href="{{ route('cardapio.index') }}">
      @if ($cardapio)
        <img src="{{ route('cardapio.imagem', $cardapio) }}" alt="" loading="lazy">
      @else
        @include('layouts.partials.icone', ['nome' => 'cardapio'])
      @endif
      <span><strong>Cardápio da semana{{ $cardapio ? ' · '.$cardapio->periodo() : '' }}</strong>
        <small>Veja o cardápio e peça o seu prato light até as {{ \App\Services\Cardapio\CardapioSemanal::LIGHT_ATE }}.</small></span>
    </a>
  @endif
  @if ($u->pode('igualdade_salarial'))
    {{-- Igualdade salarial (14/12/2026): atalho para o relatório, no mesmo formato do cartão do cardápio. --}}
    <a class="integra-cardapio" href="{{ route('igualdade-salarial') }}">
      @include('layouts.partials.icone', ['nome' => 'balanca'])
      <span><strong>Igualdade salarial</strong>
        <small>Veja o Relatório de Transparência e Igualdade Salarial da Alumbra.</small></span>
    </a>
  @endif
  <div class="integra-feed" aria-label="Postagens" data-feed>
    @include('integra._lista')
  </div>

</section>
<script src="{{ asset('oee/js/integra.js') }}?v={{ @filemtime(public_path('js/integra.js')) }}" defer></script>
@endsection
