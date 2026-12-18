@extends('layouts.portal')

@section('titulo', 'Visão por centro de custo')

@section('conteudo')
@php($moeda = fn ($v) => \App\Support\Formato::moeda((float) $v))
@php($data = fn ($d) => \App\Services\Compras\PainelPedidosCompra::data($d))
@php($situacoes = \App\Services\Compras\PainelPedidosCompra::SITUACOES)
@php($mesesNome = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'])
@php($rotuloMes = $mesesNome[$mes->month - 1].' de '.$mes->year)
<section class="cartao">
  <p class="trilha">Compras</p>
  <h1>Visão por centro de custo</h1>
  <p class="suave">Quanto foi comprado no centro de custo, pelos pedidos de compra do Protheus emitidos no mês (sem os rejeitados; resíduo
    eliminado conta só o que foi entregue).
    <small>@if ($ultimaSincronizacao)Sincronizado com o Protheus em @dataHora($ultimaSincronizacao).@endif</small></p>

  <form class="filtros" method="get" action="{{ route('compras.centro-custo') }}">
    <label class="pcc-centro">Centro de custo
      <select name="cc" data-busca data-auto-enviar @disabled($centros === [])>
        @foreach ($centros as $codigo => $rotulo)
          <option value="{{ $codigo }}" @selected((string) $codigo === (string) $centro)>{{ $rotulo }}</option>
        @endforeach
      </select></label>
    <label>Considerar o CC de
      <select name="lado" data-auto-enviar>
        @foreach (\App\Services\Compras\VisaoCentroCusto::LADOS as $chave => $l)
          <option value="{{ $chave }}" @selected($lado === $chave)>{{ $l['rotulo'] }}</option>
        @endforeach
      </select></label>
    <div class="pv-mes" role="group" aria-label="Mês">
      <a class="botao secundario pequeno" href="{{ route('compras.centro-custo', ['cc' => $centro, 'lado' => $lado, 'mes' => $mes->subMonthNoOverflow()->format('Y-m')]) }}" aria-label="Mês anterior">‹</a>
      <label>Mês <input type="month" name="mes" value="{{ $mes->format('Y-m') }}" data-auto-enviar required></label>
      <a class="botao secundario pequeno" href="{{ route('compras.centro-custo', ['cc' => $centro, 'lado' => $lado, 'mes' => $mes->addMonthNoOverflow()->format('Y-m')]) }}" aria-label="Próximo mês">›</a>
    </div>
    <noscript><button class="botao" type="submit">Ver</button></noscript>
  </form>
</section>

@if (! $dados)
  <section class="cartao"><p class="suave">Nenhum pedido de compra sincronizado ainda. Sincronize "Pedidos de compra" em Segurança › Banco de dados.</p></section>
@else
  @php($r = $dados['resumo'])
  <section class="cartao">
    <h2 style="margin-top:0">{{ $centros[$centro] ?? $centro }} <small class="suave">{{ $rotuloMes }}</small></h2>
    <div class="pc-cartoes">
      <div class="tempo-cartao pc-pendentes"><span class="pc-rotulo">Comprado no mês</span><strong>{{ $moeda($r['comprado']) }}</strong>
        <small>{{ $r['pedidos'] }} {{ $r['pedidos'] === 1 ? 'pedido' : 'pedidos' }}
          @if ($r['variacao'] !== null) · {{ $r['variacao'] >= 0 ? '+' : '' }}{{ number_format($r['variacao'] * 100, 0, ',', '.') }}% sobre a média @endif</small></div>
      <div class="tempo-cartao pc-aprovados"><span class="pc-rotulo">Média dos 12 meses anteriores</span><strong>{{ $r['media'] !== null ? $moeda($r['media']) : '—' }}</strong>
        <small>só os meses com compra</small></div>
      <div class="tempo-cartao pc-encerrados"><span class="pc-rotulo">Já recebido</span><strong>{{ $moeda($r['recebido']) }}</strong><small>entregue × preço</small></div>
      <div class="tempo-cartao pc-atrasados"><span class="pc-rotulo">A receber</span><strong>{{ $moeda($r['a_receber']) }}</strong><small>saldo dos itens em aberto</small></div>
      <div class="tempo-cartao pc-aprovacao"><span class="pc-rotulo">Aguardando aprovação</span><strong>{{ $moeda($r['aprovacao']) }}</strong><small>bloqueado na alçada</small></div>
      <div class="tempo-cartao pc-rejeitados"><span class="pc-rotulo">Total em 13 meses</span><strong>{{ $moeda($r['total_periodo']) }}</strong><small>{{ $rotuloMes }} e os 12 anteriores</small></div>
    </div>
  </section>

  <section class="cartao">
    <h2 style="margin-top:0">Mês a mês <small class="suave">clique numa barra para ver o mês</small></h2>
    <div class="rolagem" tabindex="0" role="region" aria-label="Gráfico mês a mês">
      @include('compras.centro-custo._grafico', ['meses' => $dados['meses'], 'centro' => $centro, 'lado' => $lado])
    </div>
  </section>

  <div class="pcc-duas">
    <section class="cartao">
      <h2 style="margin-top:0">Principais fornecedores <small class="suave">{{ $rotuloMes }}</small></h2>
      @forelse ($dados['fornecedores'] as $f)
        <div class="pcc-forn">
          <span class="quebra">{{ $f['nome'] }} <small class="suave">{{ $f['pedidos'] }} {{ $f['pedidos'] === 1 ? 'pedido' : 'pedidos' }}</small></span>
          <strong>{{ $moeda($f['valor']) }}</strong>
          <span class="pcc-trilha"><i style="width: {{ $r['comprado'] > 0 ? max(2, round($f['valor'] / $r['comprado'] * 100)) : 0 }}%"></i></span>
        </div>
      @empty
        <p class="suave">Nenhuma compra neste mês.</p>
      @endforelse

      @if (collect($dados['apelidos'])->contains(fn ($a) => $a['apelido'] !== ''))
        <h3 class="pcc-sub">Por apelido</h3>
        @foreach ($dados['apelidos'] as $a)
          <div class="pcc-forn">
            <span class="quebra">@if ($a['apelido'] !== '')<span class="pc-apelido">{{ $a['apelido'] }}</span>@else<span class="suave">Sem apelido</span>@endif
              <small class="suave">{{ $a['pedidos'] }} {{ $a['pedidos'] === 1 ? 'pedido' : 'pedidos' }}</small></span>
            <strong>{{ $moeda($a['valor']) }}</strong>
            <span class="pcc-trilha"><i style="width: {{ $r['comprado'] > 0 ? max(2, round($a['valor'] / $r['comprado'] * 100)) : 0 }}%"></i></span>
          </div>
        @endforeach
      @endif
    </section>

    <section class="cartao">
      <h2 style="margin-top:0">Pedidos do mês <small class="suave">{{ count($dados['pedidos']) }}</small></h2>
      <div class="rolagem" tabindex="0" role="region" aria-label="Pedidos do mês">
      <table class="tabela">
        <thead><tr><th>Pedido</th><th>Fornecedor</th><th>Emissão</th><th class="num">Valor</th><th>Situação</th></tr></thead>
        <tbody>
        @forelse ($dados['pedidos'] as $p)
          <tr>
            <td><a href="{{ route('compras.pedidos.show', ['numero' => $p->c7_num, 'filial' => $p->c7_filial]) }}"><code>{{ $p->c7_num }}</code></a>
              @if ($p->comprador)<br><small class="suave">{{ $p->comprador }}</small>@endif</td>
            <td class="quebra">{{ $p->fornecedor_nome }}
              <br>@include('compras._apelidos', ['id' => 'apelido-'.$p->c7_filial.'-'.$p->c7_num, 'itens' => $p->apelido_itens, 'titulo' => 'pedido '.$p->c7_num.' · '.$p->fornecedor_nome])</td>
            <td>{{ $data($p->emissao) }}</td>
            <td class="num">{{ $moeda($p->valor) }}</td>
            <td><span class="pc-situacao pc-{{ $p->situacao }}">{{ $situacoes[$p->situacao]['rotulo'] }}</span></td>
          </tr>
        @empty
          <tr><td colspan="5" class="suave">Nenhum pedido neste mês.</td></tr>
        @endforelse
        </tbody>
      </table>
      </div>
    </section>
  </div>
@endif
@endsection
