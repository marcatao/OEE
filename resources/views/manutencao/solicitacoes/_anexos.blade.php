{{-- Fotos e vídeos da abertura da SS em miniaturas (21/12/2026: também nas aprovações, logo abaixo de "Conte o problema").
     Foto: clique amplia em tela cheia (img[data-ampliar], setas entre as fotos); vídeo: abre num quadro com o player. --}}
<div class="ss-anexos" data-ampliar-grupo>
  @foreach ($ss->anexos as $a)
    @if ($a->ehImagem())
      <figure class="ss-anexo">
        <img src="{{ route('os.solicitacoes.anexo', $a->id) }}" alt="{{ $a->nome }}" loading="lazy" data-ampliar tabindex="0" title="{{ $a->nome }} · clique para ampliar">
        <small>{{ $a->tamanhoLegivel() }}</small>
      </figure>
    @else
      <figure class="ss-anexo">
        <button type="button" class="ss-anexo-video" data-abrir-dialogo="ss-video-{{ $a->id }}" title="{{ $a->nome }} · clique para assistir">
          @include('layouts.partials.icone', ['nome' => 'camera']) Vídeo</button>
        <small>{{ $a->tamanhoLegivel() }}</small>
      </figure>
      <dialog id="ss-video-{{ $a->id }}" class="ss-video-dialogo" aria-label="Vídeo {{ $a->nome }}">
        <video src="{{ route('os.solicitacoes.anexo', $a->id) }}" controls preload="metadata"></video>
        <div class="acoes"><button type="button" class="botao secundario" data-fechar-dialogo>Fechar</button></div>
      </dialog>
    @endif
  @endforeach
</div>
