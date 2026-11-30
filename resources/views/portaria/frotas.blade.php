@extends('layouts.portal')

@section('titulo', 'Frotas')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Portaria</p>
  <h1>Frotas</h1>
  <p class="suave">Veículos da frota da Alumbra. <strong>Saída</strong>: escolha o motorista (funcionário) no veículo que está
    na empresa. <strong>Retorno</strong>: no veículo que está em serviço. O veículo e o motorista só saem de novo depois do
    retorno.</p>
</section>

<div data-atualizar-parcial="{{ route('portaria.frotas', ['parcial' => 1]) }}">
  @include('portaria._frota-quadros')
</div>

@if ($podeCadastrar)
<section class="cartao">
  <details @if ($errors->hasAny(['nome', 'placa', 'foto'])) open @endif>
    <summary><strong>Cadastrar veículo na frota</strong> <small class="suave">(administradores)</small></summary>
    <form method="post" action="{{ route('portaria.frotas.veiculos') }}" class="campos">
      @csrf
      <label>Veículo <input name="nome" value="{{ old('nome') }}" required maxlength="50" placeholder="Ex.: STRADA"></label>
      <label>Placa <input name="placa" value="{{ old('placa') }}" required maxlength="50" placeholder="ABC1234 ou ABC1D23"></label>
      @include('portaria._foto', ['campo' => 'foto'])
      <div class="largo"><button class="botao" type="submit">Cadastrar veículo</button></div>
    </form>
  </details>
</section>
@endif

@include('portaria._atualizar')
@endsection
