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
    <h2 style="margin-top:0">Pedidos do mês <small class="suave">{{ $centros[$centro] ?? $centro }} · {{ $rotuloMes }}</small></h2>
    <div class="pcc-legenda" role="note">
      <span><strong>Valor do pedido</strong> o que foi comprado</span>
      <span><strong>NF lançada</strong> notas de entrada já registradas para o pedido</span>
      <span><strong>Pago</strong> parte dos títulos dessas notas que já foi baixada</span>
      <span><strong>A pagar</strong> saldo dos títulos ainda em aberto</span>
    </div>

    @if ($dados['pedidos'] !== [])
      <div class="pcc-barra-lista">
        <label class="pcc-filtro">Procurar nos pedidos
          <input type="search" placeholder="Nº, fornecedor, item, apelido, tag, solicitante…" data-pcc-filtro autocomplete="off"></label>
        <span class="suave" data-pcc-contagem>{{ count($dados['pedidos']) }} {{ count($dados['pedidos']) === 1 ? 'pedido' : 'pedidos' }}, do maior para o menor valor</span>
      </div>
    @endif

    <div class="pcc-lista">
    @forelse ($dados['pedidos'] as $p)
      @php($idp = $p->c7_filial.'-'.$p->c7_num)
      @php($n = $p->notas)
      @php($temTitulos = $n && $n['titulos'] !== [])
      @php($pctPago = $p->valor > 0 && $temTitulos ? min(100, round($n['pago'] / $p->valor * 100)) : 0)
      <article class="pcc-ped" data-pcc-texto="{{ \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii(implode(' ', array_merge(
          [$p->c7_num, $p->fornecedor_nome, $p->comprador], collect($p->lista_itens)->flatMap(fn ($i) => [$i->produto, $i->descricao])->all(),
          collect($p->apelido_itens)->pluck('apelido')->all(), collect($p->tags)->pluck('tag')->all())))) }}">
        <header class="pcc-ped-cab">
          <div class="pcc-ped-id">
            <a class="pcc-ped-num" href="{{ route('compras.pedidos.show', ['numero' => $p->c7_num, 'filial' => $p->c7_filial]) }}">Pedido {{ $p->c7_num }}</a>
            <small class="suave">emitido em {{ $data($p->emissao) }}</small>
            <span class="pc-situacao pc-{{ $p->situacao }}">{{ $situacoes[$p->situacao]['rotulo'] }}</span>
          </div>
          <div class="pcc-ped-forn">
            <strong class="quebra">{{ $p->fornecedor_nome }}</strong>
            @include('compras._tags', ['filial' => $p->c7_filial, 'numero' => $p->c7_num, 'tags' => $p->tags])
          </div>
          <dl class="pcc-ped-dados">
            <div><dt>Solicitante</dt><dd>{{ $p->comprador ?: '—' }}</dd></div>
            <div><dt>Aprovado por</dt><dd>
              @forelse ($p->aprovado_por as $a)<span class="pcc-linha">{{ $a['nome'] }} <small class="suave">{{ $data($a['data']) }}</small></span>
              @empty <span class="suave">{{ $p->situacao === 'aprovacao' ? 'Aguardando aprovação' : 'Sem alçada' }}</span>@endforelse</dd></div>
            <div><dt>CC destino</dt><dd>
              @forelse ($p->cc_destino_nomes as $c)<span class="pcc-linha">{{ $c['nome'] !== '' ? $c['nome'] : 'CC '.$c['codigo'] }} <small class="suave">{{ $c['codigo'] }}</small></span>
              @empty <span class="suave">Não informado</span>@endforelse</dd></div>
          </dl>
        </header>

        <div class="pcc-ped-meio">
          <div class="pcc-ped-valores">
            <div><span>Valor do pedido</span><strong>{{ $moeda($p->valor) }}</strong></div>
            <div title="{{ $n ? count($n['notas']).' '.(count($n['notas']) === 1 ? 'nota' : 'notas') : 'Nenhuma nota lançada ainda' }}"><span>NF lançada</span>
              <strong>{{ $n ? $moeda($n['valor_nf']) : '—' }}</strong></div>
            <div title="{{ $temTitulos ? count($n['titulos']).' '.(count($n['titulos']) === 1 ? 'título' : 'títulos') : 'Sem título' }}"><span>Pago</span>
              <strong>{{ $temTitulos ? $moeda($n['pago']) : '—' }}</strong></div>
            <div class="{{ $temTitulos && $n['a_pagar'] > 0.005 ? 'pcc-ped-aberto' : '' }}"><span>A pagar</span>
              <strong>{{ $temTitulos ? $moeda($n['a_pagar']) : '—' }}</strong></div>
          </div>
          <div class="pcc-ped-progresso" role="img" aria-label="{{ $pctPago }}% do valor do pedido já pago">
            <small>{{ $pctPago }}% pago</small>
            <span class="pcc-trilha"><i style="width: {{ $pctPago }}%"></i></span>
          </div>
          <div class="pcc-ped-acoes">
            <button type="button" class="botao secundario pequeno" data-abrir-dialogo="obs-{{ $idp }}" @disabled($p->observacoes === [])>
              {{ $p->observacoes === [] ? 'Sem observação' : 'Observação' }}</button>
            <button type="button" class="botao secundario pequeno" data-abrir-dialogo="tit-{{ $idp }}" @disabled(! $n)>
              {{ $n ? 'Notas e títulos ('.count($n['titulos']).')' : 'Sem nota' }}</button>
            <a class="botao secundario pequeno" href="{{ route('compras.pedidos.show', ['numero' => $p->c7_num, 'filial' => $p->c7_filial]) }}">Abrir pedido</a>
          </div>
        </div>

        <div class="rolagem" tabindex="0" role="region" aria-label="Itens do pedido {{ $p->c7_num }}">
        <table class="tabela pcc-ped-itens">
          <thead><tr><th>{{ count($p->lista_itens) === 1 ? 'Item' : count($p->lista_itens).' itens' }}</th><th>Apelido do item</th><th class="num">Qtd.</th><th class="num">Valor</th><th>CC destino</th></tr></thead>
          <tbody>
          @foreach ($p->lista_itens as $i)
            <tr><td class="quebra">{{ $i->descricao !== '' ? $i->descricao : $i->produto }} <small class="suave">{{ $i->produto }}</small></td>
              <td>@include('compras._apelido-item', ['id' => 'apelido-'.$idp.'-'.$i->item, 'editar' => $i->editar, 'titulo' => $i->descricao !== '' ? $i->descricao : $i->produto])</td>
              <td class="num">{{ \App\Support\Formato::quantidade($i->quantidade) }} {{ $i->um }}</td>
              <td class="num">{{ $moeda($i->valor) }}</td>
              <td>{{ $i->cc_destino !== '' ? $i->cc_destino : '—' }}</td></tr>
          @endforeach
          </tbody>
        </table>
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
      </article>
    @empty
      <p class="suave">Nenhum pedido neste mês.</p>
    @endforelse
    <p class="suave" data-pcc-vazio hidden>Nenhum pedido encontrado com esse texto.</p>
    </div>
  </section>
  <script>
    (function () {
      var campo = document.querySelector('[data-pcc-filtro]');
      if (!campo) return;
      var pedidos = Array.prototype.slice.call(document.querySelectorAll('.pcc-ped'));
      var contagem = document.querySelector('[data-pcc-contagem]');
      var vazio = document.querySelector('[data-pcc-vazio]');
      var texto = contagem.textContent;
      campo.addEventListener('input', function () {
        var termos = campo.value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().split(/\s+/).filter(Boolean);
        var vistos = 0;
        pedidos.forEach(function (p) {
          var ok = termos.every(function (t) { return p.dataset.pccTexto.indexOf(t) !== -1; });
          p.hidden = !ok;
          if (ok) vistos++;
        });
        contagem.textContent = termos.length ? vistos + ' de ' + pedidos.length + ' pedidos' : texto;
        vazio.hidden = vistos !== 0;
      });
    })();
  </script>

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

  @if ($dados['tags'] !== [])
    <section class="cartao">
      <h2 style="margin-top:0">Por tag <small class="suave">{{ $rotuloMes }} · pedido com várias tags conta em cada uma</small></h2>
      @foreach ($dados['tags'] as $t)
        <div class="pcc-forn">
          <span class="quebra"><span class="pc-tag">{{ $t['tag'] }}</span>
            <small class="suave">{{ $t['pedidos'] }} {{ $t['pedidos'] === 1 ? 'pedido' : 'pedidos' }}</small></span>
          <strong>{{ $moeda($t['valor']) }}</strong>
          <span class="pcc-trilha"><i style="width: {{ $r['comprado'] > 0 ? max(2, min(100, round($t['valor'] / $r['comprado'] * 100))) : 0 }}%"></i></span>
        </div>
      @endforeach
    </section>
  @endif

  @if (collect($dados['apelidos'])->contains(fn ($a) => $a['apelido'] !== ''))
    <section class="cartao">
      <h2 style="margin-top:0">Por apelido dos itens <small class="suave">{{ $rotuloMes }}</small></h2>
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
@include('compras._tags-sugestoes')
@endsection
