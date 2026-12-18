{{-- Sugestões do campo de tag (uma vez por página) + o JS das tags. --}}
<datalist id="compras-tags-sugestoes">
  @foreach (app(\App\Services\Compras\TagsPedidosCompra::class)->sugestoes() as $t)<option value="{{ $t }}">@endforeach
</datalist>
<script src="{{ asset('oee/js/compras-tags.js') }}?v={{ @filemtime(public_path('oee/js/compras-tags.js')) }}" defer></script>
