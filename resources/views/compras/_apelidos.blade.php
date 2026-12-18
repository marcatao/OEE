{{-- Apelidos de um pedido (fornecedor + produto; App\Services\Compras\ApelidosCompras): etiquetas + "✎" que abre o quadro
     para criar ou alterar. Variáveis: $id (único na página), $itens (ApelidosCompras::itensParaEditar) e $titulo. --}}
@php($apelidos = collect($itens)->pluck('apelido')->filter()->unique()->values())
<span class="pc-apelidos">
  @foreach ($apelidos as $a)<span class="pc-apelido">{{ $a }}</span>@endforeach
  <button type="button" class="pc-apelido-editar" data-abrir-dialogo="{{ $id }}"
          title="{{ $apelidos->isEmpty() ? 'Dar um apelido' : 'Alterar o apelido' }}" aria-label="{{ $apelidos->isEmpty() ? 'Dar um apelido' : 'Alterar o apelido' }} — {{ $titulo }}">✎{{ $apelidos->isEmpty() ? ' apelido' : '' }}</button>
</span>
<dialog class="dialogo" id="{{ $id }}">
  <form method="post" action="{{ route('compras.apelidos.salvar') }}">@csrf
    <h2>Apelido — {{ $titulo }}</h2>
    <p class="suave"><small>O apelido vale para o fornecedor + produto: todos os pedidos desse fornecedor com esse produto
      aparecem com ele. Em branco = sem apelido.</small></p>
    @foreach ($itens as $n => $i)
      <input type="hidden" name="itens[{{ $n }}][fornecedor]" value="{{ $i['fornecedor'] }}">
      <input type="hidden" name="itens[{{ $n }}][loja]" value="{{ $i['loja'] }}">
      <input type="hidden" name="itens[{{ $n }}][produto]" value="{{ $i['produto'] }}">
      <label><span><code>{{ $i['produto'] }}</code> {{ $i['descricao'] }}</span>
        <input name="itens[{{ $n }}][apelido]" value="{{ $i['apelido'] }}" maxlength="{{ \App\Services\Compras\ApelidosCompras::MAX }}"
               placeholder="Ex.: Linhas de celular" autocomplete="off"></label>
    @endforeach
    <div class="acoes">
      <button class="botao" type="submit">Salvar apelido</button>
      <button class="botao secundario" type="button" data-fechar-dialogo>Cancelar</button>
    </div>
  </form>
</dialog>
