@extends('layouts.portal')

@section('titulo', 'Integra')

@section('conteudo')
<div class="integra" data-integra data-csrf="{{ csrf_token() }}" data-visualizacoes="{{ route('integra.visualizacoes') }}">
  <div class="titulo-com-acao">
    <div>
      <h1>Integra</h1>
      <p class="suave">O mural da empresa: comunicados, novidades e avisos para você.</p>
    </div>
    @php($acessoIntegra = app(\App\Services\Integra\AcessoIntegra::class))
    @if ($acessoIntegra->podePublicar(auth()->user()))
      <div class="integra-topo-acoes">
        <a class="botao secundario" href="{{ route('integra.minhas') }}">Minhas postagens</a>
        <form method="post" action="{{ route('integra.criar') }}">
          @csrf
          <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'mais']) Nova postagem</button>
        </form>
      </div>
    @endif
  </div>

  <div class="integra-grade">
    <aside class="integra-filtros" aria-label="Filtros do mural">
      <form method="get" action="{{ route('integra.index') }}" role="search" novalidate>
        <label class="visualmente-oculto" for="integra-busca">Buscar nas postagens</label>
        <div class="integra-busca">
          <input id="integra-busca" type="search" name="q" value="{{ $filtros['q'] }}" placeholder="Buscar…" maxlength="100">
          @if ($filtros['tag'])<input type="hidden" name="tag" value="{{ $filtros['tag'] }}">@endif
          @if ($filtros['ano'])<input type="hidden" name="ano" value="{{ $filtros['ano'] }}">@endif
          <button class="botao" type="submit">Buscar</button>
        </div>
      </form>

      @if ($facetas['tags']->isNotEmpty())
        <h2 class="integra-filtro-titulo">Assuntos</h2>
        <div class="integra-chips">
          <a href="{{ route('integra.index', array_filter(['q' => $filtros['q'], 'ano' => $filtros['ano']])) }}"
             @class(['integra-chip', 'ativo' => ! $filtros['tag']]) @if (! $filtros['tag']) aria-current="true" @endif>Todos</a>
          @foreach ($facetas['tags'] as $tag)
            <a href="{{ route('integra.index', array_filter(['q' => $filtros['q'], 'ano' => $filtros['ano'], 'tag' => $tag['id']])) }}"
               @class(['integra-chip', 'ativo' => $filtros['tag'] === $tag['id']]) @if ($filtros['tag'] === $tag['id']) aria-current="true" @endif>
              {{ $tag['nome'] }} <span class="suave">{{ $tag['total'] }}</span></a>
          @endforeach
        </div>
      @endif

      @if ($facetas['anos'] !== [])
        <h2 class="integra-filtro-titulo">Por ano</h2>
        <ul class="integra-anos">
          <li><a href="{{ route('integra.index', array_filter(['q' => $filtros['q'], 'tag' => $filtros['tag']])) }}"
                 @if (! $filtros['ano']) aria-current="true" @endif>Todos os anos</a></li>
          @foreach ($facetas['anos'] as $ano => $total)
            <li><a href="{{ route('integra.index', array_filter(['q' => $filtros['q'], 'tag' => $filtros['tag'], 'ano' => $ano])) }}"
                   @if ($filtros['ano'] === $ano) aria-current="true" @endif><span>{{ $ano }}</span><span class="suave">{{ $total }}</span></a></li>
          @endforeach
        </ul>
      @endif

      @if (array_filter($filtros))
        <p><a href="{{ route('integra.index') }}">Limpar filtros</a></p>
      @endif
    </aside>

    <section class="integra-feed" aria-label="Postagens" data-feed>
      @include('integra._lista')
    </section>
  </div>

  @include('integra._imagem')
</div>
<script src="{{ asset('js/integra.js') }}?v={{ @filemtime(public_path('js/integra.js')) }}" defer></script>
@endsection
