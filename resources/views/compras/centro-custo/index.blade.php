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
    <h2 style="margin-top:0">Pedidos do mês <small class="suave">{{ $centros[$centro] ?? $centro }} · {{ $rotuloMes }} · {{ count($dados['pedidos']) }} {{ count($dados['pedidos']) === 1 ? 'pedido' : 'pedidos' }}</small></h2>
    <p class="suave"><small>Valor = valor do pedido · NF lançada = notas de entrada com este pedido (SD1) · Pago = baixas dos
      títulos que as notas geraram (SE2); nota com mais de um pedido = parte deste pedido.</small></p>
    <div class="rolagem" tabindex="0" role="region" aria-label="Pedidos do mês">
    <table class="tabela pcc-pedidos">
      <thead><tr><th>Pedido</th><th>Fornecedor</th><th>Emissão</th><th class="num">Valor</th><th class="num">NF lançada</th><th class="num">Pago</th><th>Situação</th></tr></thead>
      @forelse ($dados['pedidos'] as $p)
        @php($idp = $p->c7_filial.'-'.$p->c7_num)
        @php($n = $p->notas)
        <tbody class="pcc-pedido">
          <tr>
            <td><a href="{{ route('compras.pedidos.show', ['numero' => $p->c7_num, 'filial' => $p->c7_filial]) }}"><code>{{ $p->c7_num }}</code></a></td>
            <td class="quebra">{{ $p->fornecedor_nome }}
              <br>@include('compras._apelidos', ['id' => 'apelido-'.$idp, 'itens' => $p->apelido_itens, 'titulo' => 'pedido '.$p->c7_num.' · '.$p->fornecedor_nome])</td>
            <td>{{ $data($p->emissao) }}</td>
            <td class="num">{{ $moeda($p->valor) }}</td>
            <td class="num">{{ $n ? $moeda($n['valor_nf']) : '—' }}</td>
            <td class="num">@if ($n && $n['titulos'] !== []){{ $moeda($n['pago']) }}@if ($n['a_pagar'] > 0.005)<br><small class="suave">a pagar {{ $moeda($n['a_pagar']) }}</small>@endif @else — @endif</td>
            <td><span class="pc-situacao pc-{{ $p->situacao }}">{{ $situacoes[$p->situacao]['rotulo'] }}</span></td>
          </tr>
          <tr class="pcc-detalhe">
            <td colspan="7">
              <dl class="pcc-info">
                <div><dt>Solicitante</dt><dd>{{ $p->comprador ?: '—' }}</dd></div>
                <div class="pcc-info-itens"><dt>{{ count($p->lista_itens) === 1 ? 'Item' : 'Itens' }}</dt><dd>
                  @foreach ($p->lista_itens as $i)
                    <span class="pcc-item"><code>{{ $i->produto }}</code> {{ $i->descricao }}
                      <small class="suave">{{ \App\Support\Formato::quantidade($i->quantidade) }} {{ $i->um }} · {{ $moeda($i->valor) }}</small></span>
                  @endforeach</dd></div>
                <div><dt>Centro de custo destino</dt><dd>
                  @forelse ($p->cc_destino_nomes as $c){{ $c['codigo'] }}@if ($c['nome'] !== '') — {{ $c['nome'] }}@endif @if (! $loop->last)<br>@endif
                  @empty — @endforelse</dd></div>
                <div><dt>Aprovado por</dt><dd>
                  @forelse ($p->aprovado_por as $a){{ $a['nome'] }} <small class="suave">{{ $data($a['data']) }}</small>@if (! $loop->last)<br>@endif
                  @empty <span class="suave">{{ $p->situacao === 'aprovacao' ? 'aguardando aprovação' : 'sem alçada registrada' }}</span>@endforelse</dd></div>
              </dl>
              <div class="pcc-botoes">
                <button type="button" class="botao secundario pequeno" data-abrir-dialogo="obs-{{ $idp }}" @disabled($p->observacoes === [])>
                  Ver observação{{ $p->observacoes === [] ? ' (sem)' : '' }}</button>
                <button type="button" class="botao secundario pequeno" data-abrir-dialogo="tit-{{ $idp }}" @disabled(! $n)>
                  Ver títulos{{ $n ? ' ('.count($n['titulos']).')' : ' (sem NF)' }}</button>
              </div>
              @if ($p->observacoes !== [])
                <dialog class="dialogo" id="obs-{{ $idp }}">
                  <h2>Observação — pedido {{ $p->c7_num }}</h2>
                  @foreach ($p->observacoes as $o)
                    <p class="pcc-obs">@if (count($p->observacoes) > 1)<small class="suave">Item {{ $o['item'] }}</small><br>@endif{{ $o['texto'] }}</p>
                  @endforeach
                  <div class="acoes"><button class="botao secundario" type="button" data-fechar-dialogo>Fechar</button></div>
                </dialog>
              @endif
              @if ($n)
                <dialog class="dialogo pcc-dialogo-largo" id="tit-{{ $idp }}">
                  <h2>Notas e títulos — pedido {{ $p->c7_num }}</h2>
                  <p class="suave"><small>{{ $p->fornecedor_nome }} · NF lançada {{ $moeda($n['valor_nf']) }} · pago {{ $moeda($n['pago']) }}
                    @if ($n['a_pagar'] > 0.005) · a pagar {{ $moeda($n['a_pagar']) }}@endif</small></p>
                  <h3 class="pcc-sub">Notas de entrada</h3>
                  <div class="rolagem" tabindex="0" role="region" aria-label="Notas do pedido {{ $p->c7_num }}">
                  <table class="tabela">
                    <thead><tr><th>Nota</th><th>Emissão</th><th>Lançada</th><th class="num">Valor do pedido</th><th class="num">Total da nota</th></tr></thead>
                    <tbody>
                    @foreach ($n['notas'] as $nf)
                      <tr><td><code>{{ $nf['doc'] }}</code>@if ($nf['serie'] !== '')/{{ $nf['serie'] }}@endif
                          @if ($nf['sem_titulo'])<br><small class="suave">não gerou título</small>@endif</td>
                        <td>{{ $data($nf['emissao']) }}</td><td>{{ $data($nf['lancamento']) }}</td>
                        <td class="num">{{ $moeda($nf['valor']) }}</td>
                        <td class="num">{{ $moeda($nf['total_nota']) }}@if ($nf['compartilhada'])<br><small class="suave">nota com outros pedidos</small>@endif</td></tr>
                    @endforeach
                    </tbody>
                  </table>
                  </div>
                  <h3 class="pcc-sub">Títulos a pagar</h3>
                  @if ($n['titulos'] === [])
                    <p class="suave">Nenhum título encontrado para as notas deste pedido.</p>
                  @else
                  <div class="rolagem" tabindex="0" role="region" aria-label="Títulos do pedido {{ $p->c7_num }}">
                  <table class="tabela">
                    <thead><tr><th>Título</th><th>Nota</th><th>Vencimento</th><th>Baixa</th><th class="num">Valor</th><th class="num">Pago</th><th class="num">Saldo</th></tr></thead>
                    <tbody>
                    @foreach ($n['titulos'] as $t)
                      <tr><td><code>{{ $t['prefixo'] }} {{ $t['numero'] }}{{ $t['parcela'] !== '' ? ' / '.$t['parcela'] : '' }}</code> <small class="suave">{{ $t['tipo'] }}</small>
                          @if ($t['historico'] !== '')<br><small class="suave">{{ $t['historico'] }}</small>@endif</td>
                        <td>{{ $t['nota'] }}</td><td>{{ $data($t['vencimento']) }}</td><td>{{ $data($t['baixa']) }}</td>
                        <td class="num">{{ $moeda($t['valor']) }}</td><td class="num">{{ $moeda($t['pago']) }}</td>
                        <td class="num">@if ($t['saldo'] > 0.005)<strong>{{ $moeda($t['saldo']) }}</strong>@else<span class="pc-situacao pc-encerrado">Pago</span>@endif</td></tr>
                    @endforeach
                    </tbody>
                  </table>
                  </div>
                  @endif
                  <div class="acoes"><button class="botao secundario" type="button" data-fechar-dialogo>Fechar</button></div>
                </dialog>
              @endif
            </td>
          </tr>
        </tbody>
      @empty
        <tbody><tr><td colspan="7" class="suave">Nenhum pedido neste mês.</td></tr></tbody>
      @endforelse
    </table>
    </div>
  </section>

  <section class="cartao">
    <h2 style="margin-top:0">Resumo do mês <small class="suave">{{ $rotuloMes }}</small></h2>
    <div class="pc-cartoes">
      <div class="tempo-cartao pc-pendentes"><span class="pc-rotulo">Comprado no mês</span><strong>{{ $moeda($r['comprado']) }}</strong>
        <small>{{ $r['pedidos'] }} {{ $r['pedidos'] === 1 ? 'pedido' : 'pedidos' }}
          @if ($r['variacao'] !== null) · {{ $r['variacao'] >= 0 ? '+' : '' }}{{ number_format($r['variacao'] * 100, 0, ',', '.') }}% sobre a média @endif</small></div>
      <div class="tempo-cartao pc-aprovados"><span class="pc-rotulo">Média dos 12 meses anteriores</span><strong>{{ $r['media'] !== null ? $moeda($r['media']) : '—' }}</strong>
        <small>só os meses com compra</small></div>
      <div class="tempo-cartao pc-encerrados"><span class="pc-rotulo">NF lançada</span><strong>{{ $moeda($r['nf']) }}</strong><small>notas de entrada dos pedidos</small></div>
      <div class="tempo-cartao pc-aprovados"><span class="pc-rotulo">Pago</span><strong>{{ $moeda($r['pago']) }}</strong>
        <small>@if ($r['a_pagar'] > 0.005)a pagar {{ $moeda($r['a_pagar']) }}@else títulos das notas @endif</small></div>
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
  </section>

  @if (collect($dados['apelidos'])->contains(fn ($a) => $a['apelido'] !== ''))
    <section class="cartao">
      <h2 style="margin-top:0">Por apelido <small class="suave">{{ $rotuloMes }}</small></h2>
      @foreach ($dados['apelidos'] as $a)
        <div class="pcc-forn">
          <span class="quebra">@if ($a['apelido'] !== '')<span class="pc-apelido">{{ $a['apelido'] }}</span>@else<span class="suave">Sem apelido</span>@endif
            <small class="suave">{{ $a['pedidos'] }} {{ $a['pedidos'] === 1 ? 'pedido' : 'pedidos' }}</small></span>
          <strong>{{ $moeda($a['valor']) }}</strong>
          <span class="pcc-trilha"><i style="width: {{ $r['comprado'] > 0 ? max(2, round($a['valor'] / $r['comprado'] * 100)) : 0 }}%"></i></span>
        </div>
      @endforeach
    </section>
  @endif
@endif
@endsection
