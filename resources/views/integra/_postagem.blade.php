{{-- Cartão de uma postagem do Integra. Parâmetros: $post (com curtidas_count, comentarios_count, visualizacoes_count e
     curtiu, do MuralIntegra) e opcional $aberta (comentários já abertos, tela da postagem) + $comentarios. --}}
@php
  $html = app(\App\Services\Integra\HtmlPostagem::class);
  $publico = $post->publicos->isEmpty() ? null
    : ($post->publicos->contains(fn ($p) => $p->grupo_id === null) ? 'Todos' : $post->publicos->map(fn ($p) => $p->grupo?->nome)->filter()->join(', '));
  $aberta = $aberta ?? false;
  $podeEditar = app(\App\Services\Integra\AcessoIntegra::class)->podeEditar(auth()->user(), $post);
@endphp
<article @class(['integra-post', 'fixada' => $post->fixada()]) data-post-id="{{ $post->ID_POST }}" aria-labelledby="post-{{ $post->ID_POST }}-titulo">
  <header class="integra-post-topo">
    @if ($post->autor)
      @include('partials.pessoa-cartao', ['usuario' => $post->autor, 'id' => 'integra-autor-'.$post->ID_POST.($aberta ? '-a' : '')])
    @else
      <span class="pessoa"><span class="avatar" aria-hidden="true">?</span><span class="pessoa-texto"><span class="pessoa-nome">Autor não identificado</span></span></span>
    @endif
    <div class="integra-post-meta">
      <a href="{{ route('integra.show', $post->ID_POST) }}" class="suave" title="Abrir a postagem">@dataHora($post->DT_POST ?? $post->DT_DESTAQUE)</a>
      @if ($post->portal?->editado_em)<span class="suave">· editada</span>@endif
      @if ($post->fixada())<span class="etiqueta integra-fixada">Fixada</span>@endif
      @if ($post->tag)<a class="etiqueta" href="{{ route('integra.index', ['tag' => $post->TAG]) }}">#{{ trim($post->tag->NOME_TAG) }}</a>@endif
      @if ($podeEditar)
        <a class="integra-editar" href="{{ route('integra.editar', $post->ID_POST) }}">Editar</a>
      @endif
    </div>
  </header>

  <div class="integra-texto">
    <h2 id="post-{{ $post->ID_POST }}-titulo" @class(['integra-titulo', 'visualmente-oculto' => ! $post->portal?->titulo])>
      {{ $post->portal?->titulo ?: 'Postagem de '.($post->autor?->nome ?? 'autor não identificado') }}</h2>
    {!! $html->limpar($post->MENSAGEM) !!}
  </div>

  @php
    $olho = '<svg viewBox="0 0 24 24" class="icone" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
    $vistas = number_format($post->visualizacoes_count, 0, ',', '.');
    $podeAudiencia = app(\App\Services\Integra\AcessoIntegra::class)->podeVerAudiencia(auth()->user(), $post);
  @endphp
  <footer class="integra-post-rodape">
    <button type="button" class="integra-acao" data-curtir="{{ route('integra.curtir', $post->ID_POST) }}"
            aria-pressed="{{ $post->curtiu ? 'true' : 'false' }}">
      <svg viewBox="0 0 24 24" class="icone" aria-hidden="true"><path d="M7 11v9H4v-9zM7 11l4-8c1.7 0 3 1.3 3 3v3h5.2a2 2 0 0 1 2 2.4l-1.4 7A2 2 0 0 1 17.8 20H7"/></svg>
      <span>Curtir</span> <span class="integra-num" data-total>{{ number_format($post->curtidas_count, 0, ',', '.') }}</span><span class="visualmente-oculto"> curtidas</span>
    </button>
    <button type="button" class="integra-acao" data-abrir-comentarios="{{ route('integra.comentarios', $post->ID_POST) }}"
            aria-expanded="{{ $aberta ? 'true' : 'false' }}" aria-controls="comentarios-{{ $post->ID_POST }}">
      @include('layouts.partials.icone', ['nome' => 'solicitacao'])
      <span>Comentar</span> <span class="integra-num" data-total-comentarios>{{ number_format($post->comentarios_count, 0, ',', '.') }}</span><span class="visualmente-oculto"> comentários</span>
    </button>
    @if ($podeAudiencia)
      {{-- Autor e moderadores: o olho abre quem viu e quem curtiu. --}}
      <button type="button" class="integra-acao integra-vistas" data-ver-audiencia="{{ route('integra.audiencia', $post->ID_POST) }}"
              aria-expanded="false" aria-controls="audiencia-{{ $post->ID_POST }}" title="Ver quem viu e quem curtiu">
        {!! $olho !!} <span class="integra-num" data-total-vistas>{{ $vistas }}</span><span class="visualmente-oculto"> visualizações — ver quem viu</span>
      </button>
    @else
      <span class="integra-vistas suave" title="Pessoas que viram">{!! $olho !!} <span data-total-vistas>{{ $vistas }}</span><span class="visualmente-oculto"> visualizações</span></span>
    @endif
    @if ($publico && $podeEditar) {{-- quem vê: só para o autor e os moderadores (leitura sem poluição) --}}
      <span class="integra-publico suave" title="Quem vê esta postagem">@include('layouts.partials.icone', ['nome' => 'usuarios']) {{ $publico }}</span>
    @endif
  </footer>

  <div class="integra-comentarios" id="comentarios-{{ $post->ID_POST }}" data-comentarios @unless ($aberta) hidden @endunless>
    @if ($aberta)
      @include('integra._comentarios', ['post' => $post, 'comentarios' => $comentarios])
    @endif
  </div>
  @if ($podeAudiencia)
    <div class="integra-comentarios" id="audiencia-{{ $post->ID_POST }}" data-audiencia-bloco hidden></div>
  @endif
</article>
