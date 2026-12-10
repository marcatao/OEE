@extends('layouts.portal')

@section('titulo', $post->portal?->titulo ?: 'Postagem do Integra')

@section('conteudo')
<section class="cartao integra" data-integra data-csrf="{{ csrf_token() }}">
  <p class="trilha"><a href="{{ route('integra.index') }}">Integra</a></p>
  @if ($post->rascunho())
    <p class="texto-alerta"><strong>Rascunho:</strong> só você vê esta postagem até ela ser publicada.</p>
  @elseif ($post->agendada())
    <p class="texto-alerta"><strong>Agendada:</strong> entra no mural em @dataHora($post->portal->publicar_em).</p>
  @endif
  <div class="integra-feed">
    @include('integra._postagem', ['post' => $post, 'aberta' => true, 'comentarios' => $comentarios])
  </div>
  @include('integra._imagem')
</section>
<script src="{{ asset('js/integra.js') }}?v={{ @filemtime(public_path('js/integra.js')) }}" defer></script>
@endsection
