@extends('layouts.portal')

@section('titulo', 'Pedido de compra '.$numero)

@section('conteudo')
@php($moeda = fn ($v) => \App\Support\Formato::moeda((float) $v))
@php($qtd = fn ($v) => \App\Support\Formato::quantidade((float) $v))
@php($data = fn ($d) => \App\Services\Compras\PainelPedidosCompra::data($d))
@php($situacoes = \App\Services\Compras\PainelPedidosCompra::SITUACOES)
@php($statusAprovacao = \App\Services\Compras\PainelPedidosCompra::STATUS_APROVACAO)
@php($primeiro = $itens->first())

<section class="cartao">
  <p class="trilha">Compras › <a href="{{ route('compras.pedidos.index') }}">Pedidos de compra</a></p>
  <div class="tl-topo">
    <h1>Pedido de compra {{ $numero }} <small class="suave">filial {{ $filial }}</small></h1>
    @if ($resumo)<span class="pc-situacao pc-{{ $resumo->situacao }}">{{ $situacoes[$resumo->situacao]['rotulo'] }}</span>@endif
  </div>
  <div class="pc-tags-pedido"><span class="suave">Tags do pedido</span>
    @include('compras._tags', ['filial' => $filial, 'numero' => $numero, 'tags' => $tags])</div>
  <div class="kpis">
    <div class="kpi"><div><span>Fornecedor</span><strong>{{ $fornecedor ? trim($fornecedor->a2_nome) : 'Fornecedor '.rtrim($primeiro->c7_fornece).' (sem cadastro)' }}</strong>
      <small>{{ rtrim($primeiro->c7_fornece) }} / {{ rtrim($primeiro->c7_loja) }}@if ($fornecedor && trim((string) $fornecedor->a2_nreduz) !== '') · {{ trim($fornecedor->a2_nreduz) }}@endif @if ($fornecedor?->a2_cgc) · CNPJ/CPF {{ $fornecedor->a2_cgc }}@endif @if ($fornecedor?->bloqueado()) · bloqueado no Protheus @endif</small></div></div>
    @php($ccOrigens = $itens->pluck('c7_cc')->map(fn ($c) => trim((string) $c))->filter()->unique()->values())
    @php($ccDestinos = $itens->pluck('c7_cc_des')->map(fn ($c) => trim((string) $c))->filter()->unique()->values())
    @php($ccOrigem = $ccOrigens->count() > 1 ? 'varios' : $ccOrigens->first())
    @php($ccDestino = $ccDestinos->count() > 1 ? 'varios' : $ccDestinos->first())
    <div class="kpi"><div><span>Centro de custo</span>
      <strong class="pc-cc">@include('compras.pedidos._cc', ['codigo' => $ccOrigem, 'nome' => $ccs[$ccOrigem ?? ''] ?? null])</strong>
      <small>origem (C7_CC) · destino (C7_CC_DES): @include('compras.pedidos._cc', ['codigo' => $ccDestino, 'nome' => $ccs[$ccDestino ?? ''] ?? null])</small></div></div>
    <div class="kpi"><div><span>Emissão</span><strong>{{ $data($primeiro->c7_emissao) }}</strong><small>entrega prevista {{ $data($resumo?->entrega) }}</small></div></div>
    <div class="kpi"><div><span>Total do pedido</span><strong>{{ $moeda($itens->sum('c7_total')) }}</strong>
      <small>a receber {{ $moeda($resumo?->saldo) }}</small></div></div>
    <div class="kpi"><div><span>Comprador</span><strong>{{ trim((string) $itens->pluck('comprador_nome')->filter()->first()) ?: (rtrim($primeiro->c7_user) ?: '—') }}</strong>
      <small>condição {{ rtrim($primeiro->c7_cond) ?: '—' }} · grupo de aprovação {{ rtrim($primeiro->c7_aprov) ?: '—' }}</small></div></div>
  </div>
</section>

{{-- Alçada de aprovação (SCR): cada aprovador, o nível e a situação. --}}
<section class="cartao">
  <h2 style="margin-top:0">Aprovação <small class="suave">alçada do Protheus (SCR)</small></h2>
  @if ($aprovacoes->isNotEmpty())
    <div class="rolagem" tabindex="0" role="region" aria-label="Aprovação do pedido">
    <table class="tabela">
      <thead><tr><th>Nível</th><th>Aprovador</th><th>Situação</th><th>Liberado em</th><th class="num">Valor</th></tr></thead>
      <tbody>
      @foreach ($aprovacoes as $a)
        @php($usuario = $usuarios[\App\Services\Compras\AprovadoresCompras::chave($a)] ?? null)
        <tr>
          <td>{{ $a->cr_nivel }}</td>
          <td class="quebra">{{ trim($a->aprovador_nome) ?: 'Aprovador '.trim($a->cr_aprov) }}
            <br><small class="suave">código {{ trim($a->cr_aprov) }}@if ($usuario) · no portal: {{ $usuario->nome }}@endif</small></td>
          <td><span class="pc-situacao pc-aprov-{{ trim($a->cr_status) }}">{{ $statusAprovacao[trim($a->cr_status)] ?? 'Situação '.trim($a->cr_status) }}</span></td>
          <td>{{ $data($a->cr_datalib) }}</td>
          <td class="num">{{ $moeda($a->cr_total) }}</td>
        </tr>
      @endforeach
      </tbody>
    </table>
    </div>
  @else
    <p class="suave">Sem alçada de aprovação no Protheus para este pedido.</p>
  @endif
</section>

<section class="cartao">
  <h2 style="margin-top:0">Itens</h2>
  <div class="rolagem" tabindex="0" role="region" aria-label="Itens do pedido">
  <table class="tabela">
    <thead><tr><th>Item</th><th>Produto</th><th class="num">Quantidade</th><th class="num">Entregue</th><th class="num">Preço</th><th class="num">Total</th><th>Entrega</th><th>CC origem</th><th>CC destino</th><th>Situação</th></tr></thead>
    <tbody>
    @foreach ($itens as $i)
      @php($s = \App\Services\Compras\PainelPedidosCompra::situacaoItem($i))
      <tr>
        <td>{{ $i->c7_item }}</td>
        <td class="quebra"><code>{{ rtrim($i->c7_produto) }}</code> {{ $i->c7_descri }}
          <br>@include('compras._apelido-item', ['id' => 'apelido-item-'.$loop->index, 'editar' => \App\Services\Compras\ApelidosCompras::itensParaEditar([$i], $apelidos)[0], 'titulo' => trim($i->c7_descri) ?: rtrim($i->c7_produto)])
          @if (trim($i->c7_numsc) !== '')<br><small class="suave">solicitação {{ $i->c7_numsc }}</small>@endif
          @if (trim($i->c7_obs) !== '')<br><small class="suave">{{ $i->c7_obs }}</small>@endif</td>
        <td class="num">{{ $qtd($i->c7_quant) }} {{ $i->c7_um }}</td>
        <td class="num">{{ $qtd($i->c7_quje) }}</td>
        <td class="num">{{ $moeda($i->c7_preco) }}</td>
        <td class="num">{{ $moeda($i->c7_total) }}</td>
        <td>{{ $data($i->c7_datprf) }}</td>

        <td class="quebra pc-cc">@include('compras.pedidos._cc', ['codigo' => trim((string) $i->c7_cc) ?: null, 'nome' => $ccs[trim((string) $i->c7_cc)] ?? null])</td>
        <td class="quebra pc-cc">@include('compras.pedidos._cc', ['codigo' => trim((string) $i->c7_cc_des) ?: null, 'nome' => $ccs[trim((string) $i->c7_cc_des)] ?? null])</td>
        <td><span class="pc-situacao pc-{{ $s }}">{{ $situacoes[$s]['rotulo'] }}</span>
          @if (trim($i->c7_residuo) !== '')<br><small class="suave">resíduo eliminado</small>@endif</td>
      </tr>
    @endforeach
    </tbody>
  </table>
  </div>
</section>
@include('compras._tags-sugestoes')
@endsection
