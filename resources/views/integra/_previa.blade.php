{{-- Pré-visualização do editor: como o cartão vai aparecer no mural (sem gravar). --}}
<h2 class="integra-filtro-titulo">Pré-visualização</h2>
<article class="integra-post">
  <header class="integra-post-topo">
    @if ($post->autor)
      <span class="pessoa">@include('partials.avatar', ['usuario' => $post->autor])<span class="pessoa-texto"><span class="pessoa-nome">{{ $post->autor->nome }}</span></span></span>
    @endif
    <div class="integra-post-meta">
      <span class="suave">@dataHora(now())</span>
      @if ($tag)<span class="etiqueta">#{{ trim($tag->NOME_TAG) }}</span>@endif
    </div>
  </header>
  <div class="integra-texto">
    @if ($titulo !== '')<h2 class="integra-titulo">{{ $titulo }}</h2>@endif
    @if ($html !== ''){!! $html !!}@else<p class="suave">Sem texto ainda.</p>@endif
  </div>
</article>
