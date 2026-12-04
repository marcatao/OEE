{{-- Comentários de uma postagem do Integra + campo para comentar. Parâmetros: $post e $comentarios. --}}
@php
  $u = auth()->user();
  $acesso = app(\App\Services\Integra\AcessoIntegra::class);
@endphp
@if ($comentarios->isEmpty())
  <p class="suave integra-sem-comentarios">Ninguém comentou ainda.</p>
@else
  <ol class="integra-lista-comentarios">
    @foreach ($comentarios as $c)
      <li>
        @if ($c->usuario)
          @include('partials.avatar', ['usuario' => $c->usuario])
        @else
          <span class="avatar" aria-hidden="true">?</span>
        @endif
        <div class="integra-comentario">
          <p><strong>{{ $c->usuario?->nome ?? 'Pessoa não identificada' }}</strong>
            <small class="suave">@dataHora($c->DT_COMENTARIO)</small></p>
          <p class="integra-comentario-texto">{!! nl2br(e($c->DN_COMENTARIO)) !!}</p>
        </div>
        @if ($acesso->podeExcluirComentario($u, $c))
          <button type="button" class="integra-excluir" data-excluir-comentario="{{ route('integra.comentarios.excluir', $c->ID_COMENTARIO) }}"
                  title="Excluir comentário" aria-label="Excluir o comentário de {{ $c->usuario?->nome ?? 'pessoa não identificada' }}">
            @include('layouts.partials.icone', ['nome' => 'lixeira'])</button>
        @endif
      </li>
    @endforeach
  </ol>
@endif
@if ($post->noAr())
  <form class="integra-comentar" method="post" action="{{ route('integra.comentar', $post->ID_POST) }}" data-comentar>
    @csrf
    <label class="visualmente-oculto" for="comentar-{{ $post->ID_POST }}">Escreva um comentário</label>
    <textarea id="comentar-{{ $post->ID_POST }}" name="texto" rows="1" maxlength="{{ \App\Services\Integra\MuralIntegra::COMENTARIO_MAX }}"
              placeholder="Escreva um comentário (Enter envia, Shift+Enter quebra a linha)" required data-rotulo="Comentário"></textarea>
    <button class="botao" type="submit">Comentar</button>
  </form>
@endif
