{{-- Componentes da 1ª aprovação (só leitura) na SS da Ferramentaria. Variáveis: $itens. --}}
<div class="ferr-cartoes">
  @foreach ($itens as $item)
    <div class="ferr-cartao-ss">
      @if ($item->imagem_caminho)
        <img src="{{ route('ferramentaria.componentes.imagem', $item->id) }}" alt="Imagem de {{ $item->nome() }}" class="ferr-miniatura" loading="lazy" data-ampliar>
      @else<span class="ferr-miniatura ferr-sem-imagem">sem imagem</span>@endif
      <span><strong>{{ $item->nome() }}</strong><br><small class="suave">{{ $item->componente?->codigo }} · @if ((int) $item->prioridade > 0)prioridade <strong>{{ $item->prioridade }}</strong>@else<span class="texto-alerta">sem prioridade</span>@endif · {{ $item->quantidade }} peça(s)</small></span>
    </div>
  @endforeach
</div>
