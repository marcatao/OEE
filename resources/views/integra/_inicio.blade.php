{{-- Cartão "Integra" da página inicial: as últimas postagens do mural para o usuário. Parâmetro: $integra (coleção). --}}
@php($texto = app(\App\Services\Integra\HtmlPostagem::class))
<section class="cartao" aria-labelledby="inicio-integra">
  <div class="titulo-com-acao">
    <h2 id="inicio-integra" style="margin:0">Integra — últimas do mural</h2>
    <a class="botao secundario" href="{{ route('integra.index') }}">Ver o mural</a>
  </div>
  @if ($integra->isEmpty())
    <p class="suave">Nenhuma postagem para você por enquanto.</p>
  @else
    <ul class="integra-inicio-lista">
      @foreach ($integra as $post)
        <li><a href="{{ route('integra.show', $post->ID_POST) }}">
          <strong>{{ $post->portal?->titulo ?: \Illuminate\Support\Str::limit($texto->texto($post->MENSAGEM, 200) ?: 'Postagem com imagem', 90) }}</strong>
          <small>{{ $post->autor?->nome ?? 'Autor não identificado' }} · @dataHora($post->DT_POST ?? $post->DT_DESTAQUE)@if ($post->tag) · #{{ trim($post->tag->NOME_TAG) }}@endif
            · {{ $post->curtidas_count }} {{ $post->curtidas_count === 1 ? 'curtida' : 'curtidas' }} · {{ $post->comentarios_count }} {{ $post->comentarios_count === 1 ? 'comentário' : 'comentários' }}</small>
        </a></li>
      @endforeach
    </ul>
  @endif
</section>
