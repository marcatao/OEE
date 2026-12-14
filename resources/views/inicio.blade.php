@extends('layouts.portal')

@use('App\Support\Formato')

{{-- Tela de entrada: simples e sem nenhuma informação do sistema (pedido do usuário em 14/12/2026). --}}
@php($nomeEntrada = ucfirst(mb_strtolower(config('oee.sigla'))).' Alumbra')
@guest
  @section('titulo_completo', 'Entrar · '.$nomeEntrada)
@endguest

@section('conteudo')
@guest
  <section class="entrada">
    <div class="entrada-cartao">
      <img class="a" src="{{ asset('oee/img/alumbra-icone.svg') }}" alt="">
      <h1>{{ $nomeEntrada }}</h1>
      <p class="suave">Entre com a sua conta corporativa.</p>
      <a class="botao botao-microsoft" href="{{ route('login') }}">
        <svg viewBox="0 0 21 21" aria-hidden="true"><path fill="#f25022" d="M1 1h9v9H1z"/><path fill="#7fba00" d="M11 1h9v9h-9z"/><path fill="#00a4ef" d="M1 11h9v9H1z"/><path fill="#ffb900" d="M11 11h9v9h-9z"/></svg>
        Entrar com Microsoft
      </a>
      <p class="suave"><small>Problemas para entrar? Fale com a TI.</small></p>
    </div>
    <p class="entrada-rodape">© {{ now()->year }} Alumbra</p>
  </section>
@endguest
@endsection
