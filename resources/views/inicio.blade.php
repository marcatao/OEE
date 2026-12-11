@extends('layouts.portal')

@use('App\Support\Formato')

@section('conteudo')
@guest
  {{-- Visitante: tela de entrada --}}
  <section class="entrada">
    <div class="entrada-marca">
      <img class="logo" src="{{ asset('oee/img/alumbra-logo.svg') }}" alt="Alumbra">
      <div>
        <h1>{{ config('oee.nome') }}</h1>
        <p>{{ config('oee.descricao') }}: acompanhe a produção, as paradas e a eficiência de cada máquina.</p>
        <ul>
          <li>@include('layouts.partials.icone', ['nome' => 'check']) Disponibilidade × Performance × Qualidade</li>
          <li>@include('layouts.partials.icone', ['nome' => 'check']) Painéis por máquina, linha e turno</li>
          <li>@include('layouts.partials.icone', ['nome' => 'check']) Dados das máquinas via IoT</li>
        </ul>
      </div>
    </div>
    <div class="entrada-acesso">
      <img class="a" src="{{ asset('oee/img/alumbra-icone.svg') }}" alt="">
      <h2>Acesse o portal</h2>
      <p class="suave">Entre com a sua conta corporativa da Alumbra (Microsoft Entra ID). Não é preciso outra senha.</p>
      <a class="botao botao-microsoft" href="{{ route('login') }}">
        <svg viewBox="0 0 21 21" aria-hidden="true"><path fill="#f25022" d="M1 1h9v9H1z"/><path fill="#7fba00" d="M11 1h9v9h-9z"/><path fill="#00a4ef" d="M1 11h9v9H1z"/><path fill="#ffb900" d="M11 11h9v9h-9z"/></svg>
        Entrar com Microsoft
      </a>
      <p class="suave"><small>No primeiro acesso o seu cadastro é criado e um administrador libera as telas que você pode usar.</small></p>
    </div>
  </section>
@endguest
@endsection
