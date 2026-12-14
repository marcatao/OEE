{{-- Administradores: corrigir nome/placa do veículo da frota (o mesmo registro, com o histórico). Desativar só com
     'portaria_remover' (Administrador de Tecnologia) e só na empresa (em serviço, registre o retorno antes). --}}
<details class="portaria-frota-editar" @if ($errors->hasAny(['nome', 'placa']) && (int) old('veiculo_editado') === (int) $v->ID) open @endif>
  <summary class="suave">@include('layouts.partials.icone', ['nome' => 'engrenagem']) {{ $desativar ? 'Corrigir ou desativar' : 'Corrigir' }}</summary>
  <form method="post" action="{{ route('portaria.frotas.editar', $v->ID) }}">
    @csrf
    <input type="hidden" name="veiculo_editado" value="{{ $v->ID }}">
    <label>Veículo <input name="nome" value="{{ (int) old('veiculo_editado') === (int) $v->ID ? old('nome') : $v->NOME }}" required maxlength="50"></label>
    <label>Placa <input name="placa" value="{{ (int) old('veiculo_editado') === (int) $v->ID ? old('placa') : $v->PLACA }}" required maxlength="50" placeholder="ABC1234 ou ABC1D23"></label>
    <button class="botao secundario" type="submit">Salvar correção</button>
  </form>
  @if ($desativar)
    <form method="post" action="{{ route('portaria.frotas.situacao', $v->ID) }}" onsubmit="return confirm(@js('Desativar '.$v->NOME.' ('.$v->PLACA.')? Ele sai dos quadros e não sai mais em serviço; o histórico fica nos relatórios.'))">
      @csrf
      <input type="hidden" name="ativar" value="0">
      <button class="botao perigo pequeno" type="submit">@include('layouts.partials.icone', ['nome' => 'lixeira']) Desativar veículo</button>
    </form>
  @endif
</details>
