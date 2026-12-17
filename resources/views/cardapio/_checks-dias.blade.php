{{-- Checks de segunda a domingo de uma opção de prato + "Marcar todos | Desmarcar todos" ([data-marcar-todos], componentes.js 13). --}}
<fieldset class="cardapio-checks-dias" data-grupo-marcar>
  <legend>{{ $legenda }}</legend>
  @foreach (\App\Services\Cardapio\CardapioSemanal::DIAS_NOMES as $iso => $nomeDiaSemana)
    <label><input type="checkbox" name="dias[]" value="{{ $iso }}" @checked(in_array($iso, $marcados, true))> {{ $nomeDiaSemana }}</label>
  @endforeach
  <button type="button" class="botao secundario pequeno cardapio-marcar-todos" data-marcar-todos>
    {{ count($marcados) === 7 ? 'Desmarcar todos' : 'Marcar todos' }}
  </button>
</fieldset>
