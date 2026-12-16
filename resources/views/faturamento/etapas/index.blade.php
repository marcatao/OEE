@extends('layouts.portal')

@section('titulo', 'Etapas dos pedidos')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Faturamento › <a href="{{ route('faturamento.pedidos.index') }}">Pedidos de venda</a></p>
  <div class="tl-topo">
    <h1>Etapas dos pedidos</h1>
    <form method="post" action="{{ route('faturamento.etapas.recalcular') }}">
      @csrf
      <button class="botao secundario pequeno" type="submit" title="Recalcula com o que já está no portal (não lê o Protheus)">Recalcular agora</button>
    </form>
  </div>
  <p class="suave">O status de cada pedido vem do <strong>próprio Protheus</strong>: campo <code>C5_XSTEX</code> do pedido (SC5), com a data de
    cada status. A sincronização "Pedidos de venda" copia o SC5 + SC6 e a procedure <code>sp_calcular_etapas_pedidos_venda</code> resume um pedido por linha.</p>
  <div class="rolagem" tabindex="0" role="region" aria-label="Status dos pedidos">
  <table class="tabela">
    <thead><tr><th>C5_XSTEX</th><th>Etapa no portal</th><th>Data do status</th></tr></thead>
    <tbody>
    @foreach ($etapas as $chave => $e)
      <tr><td><code>{{ $e['codigo'] }}</code></td><td><span class="pv-etapa pv-{{ $chave }}">{{ $e['rotulo'] }}</span></td><td><code>{{ $e['campo'] }}</code></td></tr>
    @endforeach
    </tbody>
  </table>
  </div>
  <ul class="pv-regra-fixa">
    <li><strong>Dias na etapa</strong>: desde a data do status atual (sem data, desde a emissão).</li>
    <li><strong>Em aberto</strong> (de {{ $etapas['carteira']['rotulo'] }} a {{ $etapas['aguardando_faturamento']['rotulo'] }}): a situação de agora, com o valor a faturar
      (saldo dos itens sem resíduo eliminado). <strong>Faturados</strong> e <strong>cancelados</strong>: os do mês escolhido, pela data do status.</li>
    <li><strong>Status em branco</strong> (pedidos de antes do <code>C5_XSTEX</code>): pelos itens — sem saldo e com entrega = faturado (dia = <code>C6_DATFAT</code>),
      sem saldo e nada entregue = cancelado, com saldo = em carteira.</li>
    <li><strong>Movimento do dia</strong>: cada pedido conta no dia da data de cada status, com o valor total do pedido.</li>
  </ul>
</section>

<section class="cartao" id="tipos-operacao">
  <h2 style="margin-top:0">Tipos de operação sincronizados</h2>
  <p class="suave">Só os itens de pedido com o <strong>tipo de operação</strong> (<code>C6_OPER</code>) desta lista vêm do Protheus. "1" e "01" são o
    mesmo tipo. Vale na próxima sincronização "Pedidos de venda" (Segurança › Banco de dados): os pedidos de um tipo excluído, dos
    últimos 3 meses, saem do portal; os mais antigos ficam como histórico.</p>
  @php($ativos = $tiposOperacao->where('ativo', true))
  @if ($ativos->isEmpty())<p class="aviso erro" role="alert">Nenhum tipo de operação na lista: a sincronização dos pedidos de venda para com erro até incluir pelo menos um.</p>@endif
  @if ($errors->tipos->any())<p class="aviso erro" role="alert">{{ $errors->tipos->first() }}</p>@endif
  <div class="rolagem" tabindex="0" role="region" aria-label="Tipos de operação sincronizados">
  <table class="tabela">
    <thead><tr><th>Tipo</th><th>Descrição</th><th>Incluído / alterado</th><th></th></tr></thead>
    <tbody>
    @forelse ($ativos as $t)
      <tr>
        <td><code>{{ $t->codigoProtheus() }}</code></td>
        <td>{{ $t->descricao ?: '-' }}</td>
        <td>@dataHora($t->atualizado_em ?? $t->criado_em)<br><small class="suave">{{ ($t->atualizadoPor ?? $t->criadoPor)?->nome ?? 'carga inicial' }}</small></td>
        <td>
          <form method="post" action="{{ route('faturamento.etapas.tipos.destroy', $t) }}" data-pergunta="Excluir o tipo de operação {{ $t->codigoProtheus() }}? Os pedidos desse tipo dos últimos 3 meses saem do portal na próxima sincronização."
                onsubmit="return confirm(this.dataset.pergunta)">
            @csrf @method('delete')
            <button class="botao secundario pequeno" type="submit">Excluir</button>
          </form>
        </td>
      </tr>
    @empty
      <tr><td colspan="4" class="suave">Nenhum tipo na lista.</td></tr>
    @endforelse
    </tbody>
  </table>
  </div>

  <form method="post" action="{{ route('faturamento.etapas.tipos.store') }}" class="formulario-vertical">
    @csrf
    <div class="campos">
      <label>Tipo de operação
        <input name="codigo" required maxlength="3" inputmode="numeric" value="{{ old('codigo') }}" placeholder="Ex.: 1 ou 01"></label>
      <label>Descrição
        <input name="descricao" maxlength="80" value="{{ old('descricao') }}" placeholder="Ex.: VENDA DE MERCADORIA" style="text-transform:uppercase"></label>
    </div>
    <div class="acoes"><button class="botao" type="submit">Incluir tipo</button></div>
  </form>

  @php($excluidos = $tiposOperacao->where('ativo', false))
  @if ($excluidos->isNotEmpty())
    <details>
      <summary>Excluídos da lista ({{ $excluidos->count() }})</summary>
      <p class="suave"><small>Para voltar um tipo, inclua o código de novo.</small></p>
      <ul>@foreach ($excluidos as $t)<li><code>{{ $t->codigoProtheus() }}</code> {{ $t->descricao }}</li>@endforeach</ul>
    </details>
  @endif
</section>

@endsection
