{{-- Tags de um pedido de compra (App\Services\Compras\TagsPedidosCompra): uma etiqueta por tag com "×" para remover e
     o campo para incluir UMA tag por vez (sugestões das já usadas: datalist "compras-tags-sugestoes", incluído uma vez
     na página por compras._tags-sugestoes). JS: public/oee/js/compras-tags.js (sem ele, os formulários recarregam a
     página). Variáveis: $filial, $numero, $tags (list de id + tag). --}}
<div class="pc-tags" data-pc-tags>
  <span class="pc-tags-lista" data-pc-tags-lista>
    @foreach ($tags as $t)
      <span class="pc-tag">{{ $t['tag'] }}
        <form method="post" action="{{ route('compras.tags.remover', $t['id']) }}" data-pc-tag-remover>@csrf
          <button type="submit" aria-label="Remover a tag {{ $t['tag'] }} do pedido {{ $numero }}" title="Remover a tag">×</button>
        </form></span>
    @endforeach
  </span>
  <form method="post" action="{{ route('compras.tags.incluir') }}" class="pc-tag-incluir" data-pc-tag-incluir novalidate>@csrf
    <input type="hidden" name="filial" value="{{ $filial }}">
    <input type="hidden" name="numero" value="{{ $numero }}">
    <input class="pc-tag-campo" name="tag" maxlength="{{ \App\Services\Compras\TagsPedidosCompra::MAX }}" list="compras-tags-sugestoes" autocomplete="off"
           placeholder="+ tag" aria-label="Nova tag para o pedido {{ $numero }}">
    <button type="submit" class="botao secundario pequeno">Incluir</button>
  </form>
</div>
