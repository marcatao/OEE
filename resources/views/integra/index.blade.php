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
  {{-- Barra do topo (14/12/2026, pedido do usuário: tudo numa linha, na largura das postagens): "Mostrar filtros" à
       esquerda (filtros escondidos, padrão da Timeline; com filtro aplicado, a linha resume o que vale e "Limpar" volta) e
       os atalhos do Cardápio e da Igualdade salarial à direita. --}}
  <div class="integra-topo">
    <div class="integra-topo-filtro">
      <button type="button" class="botao secundario pequeno" data-alternar-filtros aria-expanded="false" aria-controls="integra-painel-filtros">
        @include('layouts.partials.icone', ['nome' => 'filtro']) <span data-rotulo>Mostrar filtros</span>
      </button>
      @if ($resumo !== '')
        <button type="button" class="integra-resumo-filtros" data-alternar-filtros title="Mostrar filtros">Filtrado por: {{ $resumo }}</button>
        <a class="integra-link-discreto" href="{{ route('integra.index') }}">Limpar</a>
      @endif
    </div>
    <nav class="integra-atalhos" aria-label="Atalhos">
      @if ($u->pode('aniversariantes'))
        @php($anivHoje = app(\App\Services\RecursosHumanos\Aniversariantes::class)->doDia(app(\App\Services\RecursosHumanos\Aniversariantes::class)->agora())->count())
        <a class="integra-atalho" href="{{ route('aniversariantes.index') }}" title="Aniversariantes do mês, por dia e com o setor">
          <span class="integra-atalho-icone">@include('layouts.partials.icone', ['nome' => 'bolo'])</span>
          <span class="integra-atalho-texto"><strong>Aniversariantes</strong>
            <small>{{ $anivHoje ? ($anivHoje === 1 ? '1 aniversariante hoje 🎉' : $anivHoje.' aniversariantes hoje 🎉') : 'Do mês' }}</small></span>
        </a>
      @endif
      @if ($u->pode('cardapio'))
        @php($cardapio = app(\App\Services\Cardapio\CardapioSemanal::class)->atual())
        <a class="integra-atalho integra-cardapio" href="{{ route('cardapio.index') }}"
           title="Veja o cardápio e escolha o seu prato da semana (cada dia fecha às {{ \App\Services\Cardapio\CardapioSemanal::LIGHT_ATE }})">
          @if ($cardapio)
            <img src="{{ route('cardapio.imagem', $cardapio) }}" alt="" loading="lazy">
          @else
            <span class="integra-atalho-icone">@include('layouts.partials.icone', ['nome' => 'cardapio'])</span>
          @endif
          <span class="integra-atalho-texto"><strong>Cardápio da semana</strong>
            <small>{{ $cardapio ? $cardapio->periodo() : 'Escolha o seu prato' }}</small></span>
        </a>
      @endif
      @if ($u->pode('igualdade_salarial'))
        <a class="integra-atalho" href="{{ route('igualdade-salarial') }}" title="Relatório de Transparência e Igualdade Salarial da Alumbra">
          <span class="integra-atalho-icone">@include('layouts.partials.icone', ['nome' => 'balanca'])</span>
          <span class="integra-atalho-texto"><strong>Igualdade salarial</strong><small>Relatório de transparência</small></span>
        </a>
      @endif
      @if ($u->pode('biblioteca'))
        <a class="integra-atalho" href="{{ route('biblioteca.index') }}" title="Acervo da biblioteca da empresa: busque, veja os disponíveis e reserve">
          <span class="integra-atalho-icone">@include('layouts.partials.icone', ['nome' => 'livro'])</span>
          <span class="integra-atalho-texto"><strong>Biblioteca</strong><small>Busque e reserve livros</small></span>
        </a>
      @endif
    </nav>
  </div>

  <div id="integra-painel-filtros" class="integra-painel-filtros" hidden>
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

  <div class="integra-feed" aria-label="Postagens" data-feed>
    @include('integra._lista')
  </div>

</section>
<script src="{{ asset('oee/js/integra.js') }}?v={{ @filemtime(public_path('js/integra.js')) }}" defer></script>
@endsection
