{{-- Busca + filtro (fora do envio: form inexistente) das listas recolhidas da edição do usuário ([data-selecao] em componentes.js). --}}
@php($idFiltro = 'selecao-'.\Illuminate\Support\Str::random(6))
<div class="selecao-ferramentas">
  <input type="search" form="selecao-sem-envio" data-selecao-busca placeholder="{{ $rotulo }}" aria-label="{{ $rotulo }}">
  <div class="selecao-filtro" role="radiogroup" aria-label="Mostrar">
    <label><input type="radio" name="{{ $idFiltro }}" value="sim" form="selecao-sem-envio" data-selecao-filtro> Selecionados</label>
    <label><input type="radio" name="{{ $idFiltro }}" value="nao" form="selecao-sem-envio" data-selecao-filtro> Não selecionados</label>
    <label><input type="radio" name="{{ $idFiltro }}" value="" form="selecao-sem-envio" data-selecao-filtro checked> Todos</label>
  </div>
</div>
