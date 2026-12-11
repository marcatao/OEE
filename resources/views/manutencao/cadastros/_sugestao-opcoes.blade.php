{{-- Lista com busca da máquina ou do local de uma sugestão (linha da tabela). Variáveis: nome, form, atual, vazio,
     rotulo, busca e opcoes (['id', 'unidade', 'texto']). O JS da tela tira as que não são da unidade da linha. --}}
<select name="{{ $nome }}" form="{{ $form }}" data-busca="{{ $busca }}" data-compacto data-por-unidade aria-label="{{ $rotulo }}">
  <option value="">{{ $vazio }}</option>
  @foreach ($opcoes as $o)<option value="{{ $o['id'] }}" data-unidade="{{ $o['unidade'] }}" @selected((int) $atual === $o['id'])>{{ $o['texto'] }}</option>@endforeach
</select>
