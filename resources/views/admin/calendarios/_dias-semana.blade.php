{{-- Escala da semana do calendário (09/12/2026): os dias úteis quando o dia não tem feriado/ajuste. Padrão: Seg–Sex.
     Variável: $calendario. "escala_semana" avisa o servidor que o campo veio (nenhum dia marcado = erro). --}}
@php($marcados = array_map('intval', (array) old('dias_semana', str_split($calendario->diasSemana()))))
<fieldset class="opcoes-linha cal-dias-semana" data-rotulo="Dias úteis da semana">
  <legend>Dias úteis da semana <small class="suave">(os outros são não úteis; feriados e ajustes continuam valendo)</small></legend>
  <input type="hidden" name="escala_semana" value="1">
  @foreach (\App\Models\Calendario::NOMES_DIAS as $n => $nome)
    <label class="opcao"><input type="checkbox" name="dias_semana[]" value="{{ $n }}" @checked(in_array($n, $marcados, true))> <span>{{ $nome }}</span></label>
  @endforeach
</fieldset>
