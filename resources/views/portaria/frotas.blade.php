@extends('layouts.portal')

@section('titulo', 'Frotas')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Portaria</p>
  <h1>Frotas</h1>
  <p class="suave">Veículos da frota da Alumbra. <strong>Saída</strong>: escolha o motorista (funcionário) no veículo que está
    na empresa. <strong>Retorno</strong>: no veículo que está em serviço. O veículo e o motorista só saem de novo depois do
    retorno.</p>

  @if ($podeCadastrar)
  {{-- Cadastro recolhido no topo; abre sozinho só quando voltou com erro. --}}
  <details class="portaria-cadastro-topo" @if ($errors->hasAny(['nome', 'placa'])) open @endif>
    <summary><strong>Cadastrar veículo na frota</strong> <small class="suave">(administradores)</small></summary>
    <form method="post" action="{{ route('portaria.frotas.veiculos') }}" class="campos">
      @csrf
      <label>Veículo <input name="nome" value="{{ old('nome') }}" required maxlength="50" placeholder="Ex.: STRADA"></label>
      <label>Placa <input name="placa" value="{{ old('placa') }}" required maxlength="50" placeholder="ABC1234 ou ABC1D23"></label>
      <div class="largo"><button class="botao" type="submit">Cadastrar veículo</button></div>
    </form>
  </details>
  @endif
</section>

<div data-atualizar-parcial="{{ route('portaria.frotas', ['parcial' => 1]) }}">
  @include('portaria._frota-quadros')
</div>

@include('portaria._atualizar')
@endsection
