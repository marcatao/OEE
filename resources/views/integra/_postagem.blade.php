{{-- Cartão de uma postagem do Integra, no estilo das redes sociais (12/12/2026: autor e tempo no topo, imagens em
     galeria — carrossel com várias, clique amplia —, ações curtir/comentar, título e texto com "ver mais"). Parâmetros:
     $post (com curtidas_count, comentarios_count, visualizacoes_count e curtiu, do MuralIntegra) e opcional $aberta
     (comentários já abertos e texto inteiro, tela da postagem) + $comentarios. --}}
@php
  $html = app(\App\Services\Integra\HtmlPostagem::class);
  $acesso = app(\App\Services\Integra\AcessoIntegra::class);
  // Quem vê: "Todos" ou os grupos (vários grupos = uma linha recolhida com "…", ver o rodapé do cartão; 15/12/2026).
  $todos = $post->publicos->contains(fn ($p) => $p->grupo_id === null);
  $gruposPublico = $todos ? collect() : $post->publicos->map(fn ($p) => $p->grupo?->nome)->filter()->unique()->values();
  $publico = $post->publicos->isEmpty() ? null : ($todos ? 'Todos' : $gruposPublico->join(', '));
  $aberta = $aberta ?? false;
  $podeEditar = $acesso->podeEditar(auth()->user(), $post);
  $podeAudiencia = $acesso->podeVerAudiencia(auth()->user(), $post);
  $partes = $html->separarImagens($html->limpar($post->MENSAGEM));
  $imagens = $partes['imagens'];
  $texto = $partes['html'];
  $longo = ! $aberta && (mb_strlen($html->texto($texto, 2000)) > 320 || substr_count($texto, '<p') + substr_count($texto, '<li') > 4);
  $quando = $post->DT_POST ?? $post->DT_DESTAQUE;
  $relativo = $quando && $quando->greaterThan(now()->subDays(7)) ? \App\Support\UnidadePadraoTela::ha($quando)
    : $quando?->copy()->setTimezone(config('oee.fuso_exibicao'))->format('d/m/Y');
  $titulo = $post->portal?->titulo;
  // Postagem automática dos aniversariantes do dia (16/12/2026): cartão animado com as fotos no lugar da galeria; o
  // texto (lista de nomes) fica só para a busca e para o leitor de tela.
  $diaAniversario = app(\App\Services\RecursosHumanos\Aniversariantes::class)->diaDaPostagem((int) $post->ID_POST);
  // Postagem automática "Livro novo na biblioteca" (16/12/2026): cartão com a capa na estante no lugar da galeria.
  $livroNovo = $diaAniversario ? null : app(\App\Services\Biblioteca\PostagensLivro::class)->livroDaPostagem((int) $post->ID_POST);
  // Postagem "Cegonha" (21/12/2026): cartão animado com a foto do bebê (a 1ª imagem) no lugar da galeria; as outras
  // imagens continuam na galeria e o texto de quem publicou continua visível.
  $cegonha = ($diaAniversario || $livroNovo) ? null : app(\App\Services\Integra\CegonhaIntegra::class)->daPostagem((int) $post->ID_POST);
  $fotoCegonha = null;
  if ($cegonha) {
      $fotoCegonha = $imagens[0]['src'] ?? null;
      $imagens = array_values(array_slice($imagens, 1));
  }
  if ($diaAniversario || $livroNovo) {
      $imagens = [];
      $longo = false;
  }
  $n = fn ($v) => number_format((int) $v, 0, ',', '.');
@endphp
<article @class(['integra-post', 'fixada' => $post->fixada()]) data-post-id="{{ $post->ID_POST }}" aria-labelledby="post-{{ $post->ID_POST }}-titulo">
  <header class="integra-post-topo">
    @if ($post->autor)
      @include('partials.pessoa-cartao', ['usuario' => $post->autor, 'id' => 'integra-autor-'.$post->ID_POST.($aberta ? '-a' : '')])
    @else
      <span class="pessoa"><span class="avatar" aria-hidden="true">?</span><span class="pessoa-texto"><span class="pessoa-nome">Autor não identificado</span></span></span>
    @endif
    <div class="integra-post-meta">
      @if ($post->fixada())<span class="etiqueta integra-fixada">Fixada</span>@endif
      @if ($quando)
        <a href="{{ route('integra.show', $post->ID_POST) }}" class="suave integra-quando-post" title="@dataHora($quando) — abrir a postagem">
          <time datetime="{{ $quando->toIso8601String() }}">{{ $relativo }}</time></a>
      @endif
      @if ($post->portal?->editado_em)<span class="suave">· editada</span>@endif
      @if ($podeEditar)
        <a class="integra-editar" href="{{ route('integra.editar', $post->ID_POST) }}" title="Editar a postagem">Editar</a>
      @endif
    </div>
  </header>

  @if ($diaAniversario)
    @include('aniversariantes._postagem-integra', ['dia' => $diaAniversario, 'post' => $post])
  @elseif ($livroNovo)
    @include('biblioteca._postagem-integra', ['livro' => $livroNovo, 'post' => $post])
  @elseif ($cegonha)
    @include('integra._cegonha', ['cegonha' => $cegonha, 'foto' => $fotoCegonha, 'post' => $post])
  @endif

  @if ($imagens !== [])
    @php($varias = count($imagens) > 1)
    <div @class(['integra-midia', 'varias' => $varias]) data-ampliar-grupo @if ($varias) data-carrossel @endif>
      <div class="integra-slides" data-slides @if ($varias) tabindex="0" role="region" aria-label="Imagens da postagem ({{ count($imagens) }}): use as setas" @endif>
        @foreach ($imagens as $i => $img)
          <figure class="integra-slide">
            <img src="{{ $img['src'] }}" alt="{{ $img['alt'] !== '' ? $img['alt'] : 'Imagem '.($i + 1).' da postagem' }}"
                 loading="{{ $i === 0 ? 'eager' : 'lazy' }}" decoding="async" data-ampliar tabindex="0" title="Clique para ampliar">
          </figure>
        @endforeach
      </div>
      @if ($varias)
        <button type="button" class="integra-seta anterior" data-carrossel-passo="-1" aria-label="Imagem anterior" hidden>‹</button>
        <button type="button" class="integra-seta proxima" data-carrossel-passo="1" aria-label="Próxima imagem">›</button>
        <span class="integra-contador" data-carrossel-contador aria-hidden="true">1/{{ count($imagens) }}</span>
        <span class="integra-pontos" aria-hidden="true">
          @foreach ($imagens as $i => $img)<span @class(['ativo' => $i === 0])></span>@endforeach
        </span>
      @endif
    </div>
  @endif

  <footer class="integra-post-rodape">
    <button type="button" class="integra-acao integra-curtir" data-curtir="{{ route('integra.curtir', $post->ID_POST) }}"
            aria-pressed="{{ $post->curtiu ? 'true' : 'false' }}" title="Curtir">
      @include('layouts.partials.icone', ['nome' => 'coracao'])
      <span class="visualmente-oculto">Curtir — </span><span class="integra-num" data-total>{{ $n($post->curtidas_count) }}</span><span class="visualmente-oculto"> curtidas</span>
    </button>
    <button type="button" class="integra-acao" data-abrir-comentarios="{{ route('integra.comentarios', $post->ID_POST) }}"
            aria-expanded="{{ $aberta ? 'true' : 'false' }}" aria-controls="comentarios-{{ $post->ID_POST }}" title="Comentar">
      @include('layouts.partials.icone', ['nome' => 'mensagem'])
      <span class="visualmente-oculto">Comentar — </span><span class="integra-num" data-total-comentarios>{{ $n($post->comentarios_count) }}</span><span class="visualmente-oculto"> comentários</span>
    </button>
    @if ($podeAudiencia)
      {{-- Autor e moderadores: o olho abre quem viu e quem curtiu. --}}
      <button type="button" class="integra-acao integra-vistas" data-ver-audiencia="{{ route('integra.audiencia', $post->ID_POST) }}"
              aria-expanded="false" aria-controls="audiencia-{{ $post->ID_POST }}" title="Ver quem viu e quem curtiu">
        @include('layouts.partials.icone', ['nome' => 'olho']) <span class="integra-num" data-total-vistas>{{ $n($post->visualizacoes_count) }}</span><span class="visualmente-oculto"> visualizações — ver quem viu</span>
      </button>
    @else
      <span class="integra-vistas suave" title="Pessoas que viram">@include('layouts.partials.icone', ['nome' => 'olho']) <span data-total-vistas>{{ $n($post->visualizacoes_count) }}</span><span class="visualmente-oculto"> visualizações</span></span>
    @endif
  </footer>

  <div class="integra-legenda">
    <h2 id="post-{{ $post->ID_POST }}-titulo" @class(['integra-titulo', 'visualmente-oculto' => ! $titulo])>
      {{ $titulo ?: 'Postagem de '.($post->autor?->nome ?? 'autor não identificado') }}</h2>
    @if ($texto !== '')
      <div @class(['integra-texto', 'recolhido' => $longo, 'visualmente-oculto' => $diaAniversario || $livroNovo]) id="texto-{{ $post->ID_POST }}{{ $aberta ? '-a' : '' }}" @if ($longo) data-texto-recolhido @endif>
        {!! $texto !!}
      </div>
      @if ($longo)
        <button type="button" class="integra-ver-mais" data-ver-mais aria-expanded="false" aria-controls="texto-{{ $post->ID_POST }}">ver mais</button>
      @endif
    @endif
    <div class="integra-marcadores">
      @if ($post->tag)<a class="integra-tag" href="{{ route('integra.index', ['tag' => $post->TAG]) }}">#{{ trim($post->tag->NOME_TAG) }}</a>@endif
      @if ($publico && $podeEditar) {{-- quem vê: só para o autor e os moderadores --}}
        @if ($gruposPublico->count() > 1)
          {{-- Vários grupos: recolhido numa linha (reticências + "…"); o clique mostra todos. <details> nativo: teclado e
               leitor de tela sem JavaScript. --}}
          <details class="integra-publico integra-publico-grupos suave">
            <summary title="Quem vê esta postagem: {{ $gruposPublico->count() }} grupos — clique para ver todos"
                     aria-label="Quem vê esta postagem: {{ $gruposPublico->count() }} grupos. Mostrar todos">
              @include('layouts.partials.icone', ['nome' => 'usuarios'])
              <span class="integra-publico-nomes">{{ $publico }}</span>
              <span class="integra-publico-mais" aria-hidden="true"><span class="fechado">…</span><span class="aberto">mostrar menos</span></span>
            </summary>
          </details>
        @else
          <span class="integra-publico suave" title="Quem vê esta postagem">@include('layouts.partials.icone', ['nome' => 'usuarios']) {{ $publico }}</span>
        @endif
      @endif
    </div>
    @if (! $aberta && $post->comentarios_count > 0)
      <button type="button" class="integra-ver-comentarios" data-abrir-comentarios="{{ route('integra.comentarios', $post->ID_POST) }}"
              aria-controls="comentarios-{{ $post->ID_POST }}" aria-expanded="false">
        {{ $post->comentarios_count == 1 ? 'Ver o comentário' : 'Ver os '.$n($post->comentarios_count).' comentários' }}</button>
    @endif
  </div>

  <div class="integra-comentarios" id="comentarios-{{ $post->ID_POST }}" data-comentarios @unless ($aberta) hidden @endunless>
    @if ($aberta)
      @include('integra._comentarios', ['post' => $post, 'comentarios' => $comentarios])
    @endif
  </div>
  @if ($podeAudiencia)
    <div class="integra-comentarios" id="audiencia-{{ $post->ID_POST }}" data-audiencia-bloco hidden></div>
  @endif
</article>
