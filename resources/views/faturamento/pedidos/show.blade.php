@extends('layouts.portal')

@section('titulo', 'Pedido '.$numero)

@section('conteudo')
@php($moeda = fn ($v) => \App\Support\Formato::moeda((float) $v))
@php($qtd = fn ($v) => \App\Support\Formato::quantidade((float) $v))
@php($data = fn ($d) => \App\Services\Faturamento\PainelPedidosVenda::data($d))
@php($etapas = \App\Services\Faturamento\EtapasPedidoVenda::ETAPAS)
@php($primeiro = $itens->first())

<section class="cartao">
  <p class="trilha">Faturamento › <a href="{{ route('faturamento.pedidos.index') }}">Pedidos de venda</a></p>
  <div class="tl-topo">
    <h1>Pedido {{ $numero }} <small class="suave">filial {{ rtrim($primeiro->c5_filial) }}</small></h1>
    @if ($cabecalho?->etapa)<span class="pv-etapa pv-{{ $cabecalho->etapa }}">{{ $cabecalho->rotuloEtapa() }}</span>@endif
  </div>
  <div class="kpis pv-kpis">
    <div class="kpi"><div><span>Cliente</span><strong>{{ trim($primeiro->cliente_nome) ?: $primeiro->c5_cliente }}</strong><small>{{ $primeiro->c5_cliente }} / {{ $primeiro->c5_lojacli }}</small></div></div>
    <div class="kpi"><div><span>Emissão</span><strong>{{ $data($primeiro->c5_emissao) }}</strong><small>entrega {{ $data($cabecalho?->entrega_prevista) }}</small></div></div>
    <div class="kpi"><div><span>Status no Protheus</span><strong>{{ trim((string) $cabecalho?->status_protheus) ?: 'em branco' }}</strong>
      <small>{{ $cabecalho?->etapa ? $cabecalho->rotuloEtapa() : '-' }}@if ($cabecalho?->emAberto() && $cabecalho->diasNaEtapa() !== null) · {{ $cabecalho->diasNaEtapa() === 0 ? 'desde hoje' : 'há '.$cabecalho->diasNaEtapa().' '.($cabecalho->diasNaEtapa() === 1 ? 'dia' : 'dias') }}@endif</small></div></div>
    <div class="kpi"><div><span>Total do pedido</span><strong>{{ $moeda($cabecalho?->valor_total ?? $itens->sum('c6_valor')) }}</strong>
      <small>a faturar {{ $moeda($cabecalho?->valor_saldo) }} · faturado {{ $moeda($cabecalho?->valor_faturado) }}</small></div></div>
  </div>
</section>

{{-- Linha do tempo: data de cada status no Protheus (C5_XDT..) e quantos dias o pedido ficou nele. --}}
<section class="cartao">
  <h2 style="margin-top:0">Tempo em cada etapa</h2>
  @if ($linhaDoTempo)
    @php($maior = max(1, (int) collect($linhaDoTempo)->max('dias')))
    <ul class="pv-tempos">
      @foreach ($linhaDoTempo as $m)
        <li @if ($m['atual']) aria-current="step" @endif>
          <span class="pv-etapa pv-{{ $m['etapa'] }}">{{ $etapas[$m['etapa']]['rotulo'] }}</span>
          <span class="pv-tempo-trilha"><i class="pv-fundo-{{ $m['etapa'] }}" style="width: {{ $m['dias'] === null ? 2 : max(2, round($m['dias'] / $maior * 100)) }}%"></i></span>
          <strong>{{ $m['dias'] === null ? $data($m['dia']) : $m['dias'].' '.($m['dias'] === 1 ? 'dia' : 'dias') }}</strong>
          <small class="suave">desde {{ $data($m['dia']) }} ({{ $etapas[$m['etapa']]['campo'] }})@if ($m['atual'] && $m['dias'] !== null) · etapa atual, até hoje @endif</small>
        </li>
      @endforeach
    </ul>
  @else
    <p class="suave">O Protheus ainda não tem datas de status para este pedido (<code>C5_XDTAX</code> … <code>C5_XDT996</code>).</p>
  @endif
</section>

<section class="cartao">
  <h2 style="margin-top:0">Itens</h2>
  <div class="rolagem" tabindex="0" role="region" aria-label="Itens do pedido">
  <table class="tabela">
    <thead><tr><th>Item</th><th>Produto</th><th class="num">Quantidade</th><th class="num">Entregue</th><th class="num">Preço</th><th class="num">Valor</th><th>Entrega</th><th>Faturado em</th><th>Nota</th></tr></thead>
    <tbody>
    @foreach ($itens as $it)
      <tr @if (strtoupper(trim((string) $it->c6_blq)) === 'R') class="suave" @endif>
        <td><code>{{ trim($it->c6_item) }}</code></td>
        <td class="quebra"><strong>{{ trim($it->c6_produto) }}</strong> <span class="suave">{{ trim($it->c6_descri) }}</span>
          @if (strtoupper(trim((string) $it->c6_blq)) === 'R')<br><small>resíduo eliminado</small>@endif</td>
        <td class="num">{{ $qtd($it->c6_qtdven) }} {{ $it->c6_um }}</td>
        <td class="num">{{ $qtd($it->c6_qtdent) }}</td>
        <td class="num">{{ $moeda($it->c6_prcven) }}</td>
        <td class="num">{{ $moeda($it->c6_valor) }}</td>
        <td>{{ $data($it->c6_entreg) }}</td>
        <td>{{ $data($it->c6_datfat) }}</td>
        <td>{{ trim((string) $it->c6_nota) !== '' ? trim($it->c6_nota).(trim((string) $it->c6_serie) !== '' ? '/'.trim($it->c6_serie) : '') : '-' }}</td>
      </tr>
    @endforeach
    </tbody>
  </table>
  </div>
</section>
@endsection
