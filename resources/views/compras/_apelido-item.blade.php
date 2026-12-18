{{-- Apelido de UM item do pedido (etiqueta + "✎"). Variáveis: $id (único na página), $editar
     (um elemento de ApelidosCompras::itensParaEditar) e $titulo. --}}
@include('compras._apelidos', ['id' => $id, 'itens' => [$editar], 'titulo' => $titulo])
