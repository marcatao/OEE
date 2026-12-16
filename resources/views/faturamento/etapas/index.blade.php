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
  <p class="suave">Como o portal coloca cada <strong>parte de item</strong> numa etapa: um item pode estar parte em expedição, parte em separação e
    parte em conferência. O cálculo é feito no banco, na procedure <code>sp_calcular_etapas_pedidos_venda</code>, a cada sincronização
    "Pedidos de venda". Quando uma parte se encaixa em mais de uma regra, vale a primeira desta lista, de baixo para cima.</p>
  <ol class="pv-regra-fixa">
    <li><span class="pv-etapa pv-carteira">{{ $etapas['carteira']['rotulo'] }}</span> saldo do item sem liberação: <code>C6_QTDVEN</code> − o liberado na SC9
      (resíduo eliminado, <code>C6_BLQ = R</code>, encerra). Desde a emissão.</li>
    <li><span class="pv-etapa pv-aguardando_faltas">{{ $etapas['aguardando_faltas']['rotulo'] }}</span> o mesmo saldo sem liberação, quando há falta
      <strong>aberta</strong> na ZB5 para o pedido e o produto (Produção › Falta de produtos). Desde a solicitação da falta.</li>
    <li><span class="pv-etapa pv-expedicao">{{ $etapas['expedicao']['rotulo'] }}</span> liberação (SC9) sem serviço do WMS. Desde <code>C9_DATALIB</code>.</li>
    <li><span class="pv-etapa pv-separacao">{{ $etapas['separacao']['rotulo'] }}</span> liberação com serviço na D12 (<code>D12_IDDCF = C9_IDDCF</code>,
      não estornado). Desde a geração (<code>D12_DTGERA</code> + hora).</li>
    <li><span class="pv-etapa pv-conferencia">{{ $etapas['conferencia']['rotulo'] }}</span> já com D12 e o pedido com conferência em andamento na DCU
      (<code>DCU_DATINI</code> preenchido e algum volume ainda não conferido). Desde <code>DCU_DATINI</code>.</li>
    <li><span class="pv-etapa pv-logistica">{{ $etapas['logistica']['rotulo'] }}</span> <code>C9_BLWMS = 05</code> e <code>C5_TRANSP</code> vazio.</li>
    <li><span class="pv-etapa pv-aguardando_faturamento">{{ $etapas['aguardando_faturamento']['rotulo'] }}</span> <code>C9_BLWMS = 05</code> e
      <code>C5_TRANSP</code> preenchido, ainda sem nota.</li>
    <li><span class="pv-etapa pv-faturado">{{ $etapas['faturado']['rotulo'] }}</span> liberação com nota (<code>C9_NFISCAL</code>). Dia = <code>C6_DATFAT</code> do item.</li>
  </ol>
  <h2>Indicadores</h2>
  <ul class="pv-regra-fixa">
    <li><strong>Liberado</strong> do dia: liberações pela <code>C9_DATALIB</code> (quantidade × preço).</li>
    <li><strong>Separado</strong> do dia: movimentos da D12 concluídos (todas as atividades com status 1 = executada) pelo <code>D12_DATFIM</code>.
      Crédito ao operador da última atividade (<code>D12_RECHUM</code>, nome da DCD).</li>
    <li><strong>Conferido</strong> do dia: valor separado do pedido no dia em que a conferência começa (<code>DCU_DATINI</code>). Embalador =
      <code>DCU_OPERAD</code>; o R$ do pedido é rateado pelos volumes de cada embalador.</li>
    <li><strong>Faturado</strong> do dia: liberações com nota (<code>C9_NFISCAL</code>) pelo <code>C6_DATFAT</code> do item (quantidade × preço). A SD2 não é lida.</li>
  </ul>
  <p class="suave"><small>Tempo em cada etapa: pelas datas do Protheus (emissão, liberação, D12, DCU, faturamento do item). Na logística e aguardando faturamento,
    que não têm data no Protheus, conta a partir da sincronização em que o portal viu a mudança.</small></p>
</section>

<section class="cartao" id="tipos-operacao">
  <h2 style="margin-top:0">Tipos de operação sincronizados</h2>
  <p class="suave">Só os itens de pedido com o <strong>tipo de operação</strong> (<code>C6_OPER</code>) desta lista vêm do Protheus. "1" e "01" são o
    mesmo tipo. Vale na próxima sincronização "Pedidos de venda" (Segurança › Banco de dados): os pedidos de um tipo excluído, dos
    últimos 6 meses, saem do portal; os mais antigos ficam como histórico.</p>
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
