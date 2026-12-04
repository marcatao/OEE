{{-- Uma página do feed do Integra ("Carregar mais" troca o botão pela próxima página). --}}
@forelse ($postagens as $post)
  @include('integra._postagem', ['post' => $post])
@empty
  @if ($pagina === 1)
    <div class="cartao integra-vazio">
      <p><strong>Nenhuma postagem encontrada.</strong></p>
      <p class="suave">@if (array_filter($filtros)) Tente outro filtro ou <a href="{{ route('integra.index') }}">veja todas</a>. @else Quando houver postagens para você, elas aparecem aqui. @endif</p>
    </div>
  @endif
@endforelse
@if ($postagens->hasMorePages())
  <button type="button" class="botao secundario integra-mais"
          data-mais="{{ route('integra.index', array_filter($filtros) + ['pagina' => $pagina + 1, 'parcial' => 1]) }}">Carregar mais</button>
@endif
