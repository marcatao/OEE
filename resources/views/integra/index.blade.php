@extends('layouts.portal')

@section('titulo', 'Integra')

@section('conteudo')
@php
  $u = auth()->user();
  $podePublicar = app(\App\Services\Integra\AcessoIntegra::class)->podePublicar($u);
  $tagAtual = $filtros['tag'] ? $facetas['tags']->firstWhere('id', $filtros['tag']) : null;
  $ativos = (int) (bool) $filtros['tag'] + (int) (bool) $filtros['ano'];
  $sem = fn (string $tirar) => route('integra.index', array_filter(\Illuminate\Support\Arr::except($filtros, [$tirar])));
@endphp
{{-- Mural limpo (pedido do usuário em 10/12/2026): uma coluna só de conteúdo; a busca fica no topo e os filtros (ano e
     assuntos) num painel lateral recolhido, aberto pelo botão "Filtrar". --}}
<div class="integra integra-mural" data-integra data-csrf="{{ csrf_token() }}" data-visualizacoes="{{ route('integra.visualizacoes') }}">
  <header class="integra-barra-topo">
    <h1>Integra</h1>
    <form method="get" action="{{ route('integra.index') }}" role="search" class="integra-busca" novalidate>
      <label class="visualmente-oculto" for="integra-busca">Buscar no mural</label>
      <input id="integra-busca" type="search" name="q" value="{{ $filtros['q'] }}" placeholder="Buscar no mural…" maxlength="100" data-atalho-busca>
      @if ($filtros['tag'])<input type="hidden" name="tag" value="{{ $filtros['tag'] }}">@endif
      @if ($filtros['ano'])<input type="hidden" name="ano" value="{{ $filtros['ano'] }}">@endif
    </form>
    <button type="button" class="botao secundario integra-abrir-filtros" data-abrir-filtros aria-controls="integra-filtros" aria-expanded="false">
      @include('layouts.partials.icone', ['nome' => 'filtro']) Filtrar @if ($ativos)<span class="integra-contador" aria-label="{{ $ativos }} filtro(s) ativo(s)">{{ $ativos }}</span>@endif
    </button>
    @if ($podePublicar)
      <a class="integra-link-discreto" href="{{ route('integra.minhas') }}">Minhas postagens</a>
      <form method="post" action="{{ route('integra.criar') }}">
        @csrf
        <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'mais']) Nova postagem</button>
      </form>
    @endif
  </header>

  @if (array_filter($filtros))
    <div class="integra-ativos" aria-label="Filtros ativos">
      @if ($filtros['q'])<a class="integra-chip ativo" href="{{ $sem('q') }}" title="Tirar a busca">“{{ $filtros['q'] }}” <span aria-hidden="true">×</span></a>@endif
      @if ($filtros['ano'])<a class="integra-chip ativo" href="{{ $sem('ano') }}" title="Tirar o ano">{{ $filtros['ano'] }} <span aria-hidden="true">×</span></a>@endif
      @if ($filtros['tag'])<a class="integra-chip ativo" href="{{ $sem('tag') }}" title="Tirar o assunto">{{ $tagAtual['nome'] ?? 'Assunto' }} <span aria-hidden="true">×</span></a>@endif
      <a class="integra-link-discreto" href="{{ route('integra.index') }}">Limpar tudo</a>
    </div>
  @endif

  <section class="integra-feed" aria-label="Postagens" data-feed>
    @include('integra._lista')
  </section>

  {{-- Painel de filtros: recolhido; abre por cima da página (Esc ou clique fora fecham). --}}
  <dialog id="integra-filtros" class="integra-gaveta" data-gaveta-filtros aria-labelledby="integra-filtros-titulo">
    <div class="integra-gaveta-topo">
      <h2 id="integra-filtros-titulo">Filtrar o mural</h2>
      <form method="dialog"><button class="integra-fechar" type="submit" aria-label="Fechar os filtros">×</button></form>
    </div>

    @if ($facetas['anos'] !== [])
      <h3 class="integra-filtro-titulo">Ano</h3>
      <div class="integra-chips">
        <a href="{{ route('integra.index', array_filter(['q' => $filtros['q']])) }}" @class(['integra-chip', 'ativo' => ! $filtros['ano']])>Todos</a>
        @foreach ($facetas['anos'] as $ano => $total)
          <a href="{{ route('integra.index', array_filter(['q' => $filtros['q'], 'ano' => $ano])) }}"
             @class(['integra-chip', 'ativo' => $filtros['ano'] === $ano]) @if ($filtros['ano'] === $ano) aria-current="true" @endif>
            {{ $ano }} <span class="suave">{{ $total }}</span></a>
        @endforeach
      </div>
    @endif

    <h3 class="integra-filtro-titulo">Assunto @if ($filtros['ano'])<span class="suave">em {{ $filtros['ano'] }}</span>@endif</h3>
    @if ($facetas['tags']->isEmpty())
      <p class="suave">Nenhum assunto @if ($filtros['ano']) neste ano @endif.</p>
    @else
      @if ($facetas['tags']->count() > 8)
        <label class="visualmente-oculto" for="integra-busca-assunto">Buscar assunto</label>
        <input id="integra-busca-assunto" type="search" class="integra-busca-assunto" placeholder="Buscar assunto…" data-busca-assunto>
      @endif
      <ul class="integra-assuntos" data-lista-assuntos>
        <li><a href="{{ route('integra.index', array_filter(['q' => $filtros['q'], 'ano' => $filtros['ano']])) }}"
               @if (! $filtros['tag']) aria-current="true" @endif><span>Todos os assuntos</span></a></li>
        @foreach ($facetas['tags'] as $tag)
          <li data-nome="{{ mb_strtolower($tag['nome']) }}">
            <a href="{{ route('integra.index', array_filter(['q' => $filtros['q'], 'ano' => $filtros['ano'], 'tag' => $tag['id']])) }}"
               @if ($filtros['tag'] === $tag['id']) aria-current="true" @endif><span>{{ $tag['nome'] }}</span><span class="suave">{{ $tag['total'] }}</span></a></li>
        @endforeach
      </ul>
      <p class="suave" data-assunto-vazio hidden>Nenhum assunto com esse nome.</p>
    @endif
  </dialog>

  @include('integra._imagem')
</div>
<script src="{{ asset('js/integra.js') }}?v={{ @filemtime(public_path('js/integra.js')) }}" defer></script>
@endsection
