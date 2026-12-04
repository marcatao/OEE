@extends('layouts.portal')

@section('titulo', $post->portal?->titulo ?: 'Postagem do Integra')

@section('conteudo')
<div class="integra integra-uma" data-integra data-csrf="{{ csrf_token() }}">
  <p class="trilha"><a href="{{ route('integra.index') }}">Integra</a></p>
  @if ($post->rascunho())
    <p class="texto-alerta"><strong>Rascunho:</strong> só você vê esta postagem até ela ser publicada.</p>
  @elseif ($post->agendada())
    <p class="texto-alerta"><strong>Agendada:</strong> entra no mural em @dataHora($post->portal->publicar_em).</p>
  @endif
  @include('integra._postagem', ['post' => $post, 'aberta' => true, 'comentarios' => $comentarios])
  @if (app(\App\Services\Integra\AcessoIntegra::class)->podeVerAudiencia(auth()->user(), $post))
    <details class="cartao integra-quem" data-audiencia="{{ route('integra.audiencia', $post->ID_POST) }}">
      <summary>Quem curtiu e quem viu <small class="suave">(só o autor e os moderadores veem esta lista)</small></summary>
      <div data-audiencia-lista><p class="suave">Carregando…</p></div>
    </details>
  @endif
  @include('integra._imagem')
</div>
<script src="{{ asset('js/integra.js') }}?v={{ @filemtime(public_path('js/integra.js')) }}" defer></script>
@endsection
