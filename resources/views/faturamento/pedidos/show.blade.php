@extends('layouts.portal')

@section('titulo', 'Pedido '.$numero)

@section('conteudo')
@php($moeda = fn ($v) => \App\Support\Formato::moeda((float) $v))
@php($qtd = fn ($v) => \App\Support\Formato::quantidade((float) $v))
@php($data = fn ($d, $h = null) => \App\Services\Faturamento\PainelPedidosVenda::data($d, $h))
@php($duracao = fn ($m) => \App\Services\Faturamento\PainelPedidosVenda::duracao($m === null ? null : (int) $m))
@php($etapas = \App\Services\Faturamento\EtapasPedidoVenda::ETAPAS)
@php($statusD12 = \App\Services\Faturamento\EtapasPedidoVenda::STATUS_D12)
@php($primeiro = $itens->first())
@php($temposPedido = ($tempos[''] ?? collect())->sortBy(fn ($t) => \App\Services\Faturamento\EtapasPedidoVenda::ordem($t->etapa))->values())
@php($fuso = config('oee.fuso_exibicao'))
@php($quando = fn ($v) => $v ? \Carbon\CarbonImmutable::parse($v, 'UTC')->setTimezone($fuso)->format('d/m/Y H:i') : '-')

<section class="cartao">
  <p class="trilha">Faturamento › <a href="{{ route('faturamento.pedidos.index') }}">Pedidos de venda</a></p>
  <div class="tl-topo">
    <h1>Pedido {{ $numero }} <small class="suave">filial {{ rtrim($primeiro->c5_filial) }}</small></h1>
    @if ($cabecalho?->etapa)<span class="pv-etapa pv-{{ $cabecalho->etapa }}">{{ $etapas[$cabecalho->etapa]['rotulo'] ?? $cabecalho->etapa }}</span>@endif
  </div>
  <div class="kpis pv-kpis">
    <div class="kpi"><div><span>Cliente</span><strong>{{ trim($primeiro->cliente_nome) ?: $primeiro->c5_cliente }}</strong><small>{{ $primeiro->c5_cliente }} / {{ $primeiro->c5_lojacli }}</small></div></div>
    <div class="kpi"><div><span>Emissão</span><strong>{{ $data($primeiro->c5_emissao) }}</strong><small>entrega {{ $data($cabecalho?->entrega_prevista) }}</small></div></div>
    <div class="kpi"><div><span>Transportadora</span><strong>{{ trim((string) $primeiro->c5_transp) ?: 'não informada' }}</strong><small>C5_TRANSP</small></div></div>
    <div class="kpi"><div><span>Total do pedido</span><strong>{{ $moeda($cabecalho?->valor_total ?? $itens->sum('c6_valor')) }}</strong>
      <small>a faturar {{ $moeda($cabecalho?->valor_saldo) }} · faturado {{ $moeda($cabecalho?->valor_faturado) }}</small></div></div>
  </div>
</section>

{{-- Tempo em cada etapa (o pedido todo: do primeiro item que entrou ao último que saiu). --}}
<section class="cartao">
  <h2 style="margin-top:0">Tempo em cada etapa</h2>
  @if ($temposPedido->isNotEmpty())
    @php($maiorTempo = max(1, (int) $temposPedido->max('minutos')))
    <ul class="pv-tempos">
      @foreach ($temposPedido as $t)
        <li>
          <span class="pv-etapa pv-{{ $t->etapa }}">{{ $etapas[$t->etapa]['rotulo'] ?? $t->etapa }}</span>
          <span class="pv-tempo-trilha"><i class="pv-fundo-{{ $t->etapa }}" style="width: {{ max(2, round((int) $t->minutos / $maiorTempo * 100)) }}%"></i></span>
          <strong>{{ $t->etapa === 'faturado' ? $quando($t->inicio) : $duracao($t->minutos) }}</strong>
          <small class="suave">{{ $quando($t->inicio) }} → {{ $t->fim ? $quando($t->fim) : 'em andamento' }}@if ($t->origem === 'portal') · visto pelo portal @endif</small>
        </li>
      @endforeach
    </ul>
  @else
    <p class="suave">Ainda sem tempos: aparecem depois da próxima sincronização "Pedidos de venda".</p>
  @endif
</section>

<section class="cartao">
  <h2 style="margin-top:0">Itens <small class="suave">clique no item para ver as liberações (SC9), os serviços do WMS (D12) e as notas</small></h2>
  @foreach ($itens as $it)
    @php($item = trim($it->c6_item))
    @php($partesItem = ($partes[$item] ?? collect())->sortBy(fn ($p) => \App\Services\Faturamento\EtapasPedidoVenda::ordem($p->etapa)))
    <details class="pv-item">
      <summary>
        <span class="pv-item-cab"><code>{{ $item }}</code> <strong>{{ trim($it->c6_produto) }}</strong> <span class="suave">{{ trim($it->c6_descri) }}</span></span>
        <span class="pv-item-qtd">{{ $qtd($it->c6_qtdven) }} {{ $it->c6_um }} · {{ $moeda($it->c6_valor) }}@if ($it->c6_qtdent > 0) · entregue {{ $qtd($it->c6_qtdent) }}@endif</span>
        <span class="pv-chips">
          @forelse ($partesItem as $p)
            <span class="pv-etapa pv-{{ $p->etapa }}">{{ $etapas[$p->etapa]['rotulo'] ?? $p->etapa }} · {{ $qtd($p->quantidade) }}</span>
          @empty
            <span class="suave">{{ strtoupper(trim($it->c6_blq)) === 'R' ? 'resíduo eliminado' : 'sem partes' }}</span>
          @endforelse
        </span>
      </summary>

      <div class="pv-item-corpo">
        {{-- Divisão do item: SC6 → SC9 → D12 --}}
        <h3>Liberações (SC9)</h3>
        @php($libs = $liberacoes[$item] ?? collect())
        @if ($libs->isNotEmpty())
          <div class="rolagem"><table class="tabela compacta">
            <thead><tr><th>Seq.</th><th class="num">Qtd. liberada</th><th>Liberação</th><th>WMS</th><th>Id DCF</th><th>Carga</th><th>Nota</th></tr></thead>
            <tbody>
            @foreach ($libs as $l)
              <tr><td>{{ $l->c9_sequen }}</td><td class="num">{{ $qtd($l->c9_qtdlib) }}</td><td>{{ $data($l->c9_datalib) }}</td>
                <td>@if (trim($l->c9_blwms) !== '')<code>{{ $l->c9_blwms }}</code>@if (trim($l->c9_blwms) === '05') liberado @endif @else - @endif</td>
                <td><code>{{ trim($l->c9_iddcf) ?: '-' }}</code></td><td>{{ trim($l->c9_carga) ?: '-' }}</td>
                <td>{{ trim($l->c9_nfiscal) !== '' ? trim($l->c9_nfiscal).'/'.trim($l->c9_serienf) : '-' }}</td></tr>
            @endforeach
            </tbody>
          </table></div>
        @else
          <p class="suave">Sem liberação: o saldo está em carteira{{ ($partesItem->firstWhere('etapa', 'aguardando_faltas')) ? ', aguardando faltas' : '' }}.</p>
        @endif

        <h3>Serviços do WMS (D12)</h3>
        @php($movs = $wms[$item] ?? collect())
        @if ($movs->isNotEmpty())
          <div class="rolagem"><table class="tabela compacta">
            <thead><tr><th>Id DCF</th><th>Serviço / tarefa / atividade</th><th>Status</th><th class="num">Qtd.</th><th>Gerado</th><th>Início</th><th>Fim</th><th>Funcionário</th><th>Endereços</th></tr></thead>
            <tbody>
            @foreach ($movs as $m)
              <tr @if ($m->d12_status === '0') class="suave" @endif>
                <td><code>{{ $m->d12_iddcf }}</code></td>
                <td>{{ $m->d12_servic }} / {{ $m->d12_tarefa }} / {{ $m->d12_ativid }}</td>
                <td><span class="pv-status-d12 st-{{ $m->d12_status }}">{{ $statusD12[$m->d12_status] ?? $m->d12_status }}</span></td>
                <td class="num">{{ $qtd($m->d12_qtdmov) }}@if ((float) $m->d12_qtdori !== (float) $m->d12_qtdmov)<br><small class="suave">de {{ $qtd($m->d12_qtdori) }}</small>@endif</td>
                <td>{{ $data($m->d12_dtgera, $m->d12_hrgera) }}</td><td>{{ $data($m->d12_datini, $m->d12_horini) }}</td><td>{{ $data($m->d12_datfim, $m->d12_horfim) }}</td>
                <td>{{ trim($m->recurso_nome) ?: (trim($m->d12_rechum) ?: '-') }}</td>
                <td><small>{{ trim($m->d12_endori) }} → {{ trim($m->d12_enddes) }}</small></td>
              </tr>
            @endforeach
            </tbody>
          </table></div>
        @else
          <p class="suave">Nenhum serviço do WMS para este item.</p>
        @endif

        @php($nfs = $notas[$item] ?? collect())
        @if ($nfs->isNotEmpty())
          <h3>Notas (SD2)</h3>
          <div class="rolagem"><table class="tabela compacta">
            <thead><tr><th>Nota</th><th>Emissão</th><th class="num">Qtd.</th><th class="num">Valor</th></tr></thead>
            <tbody>
            @foreach ($nfs as $n)
              <tr><td>{{ trim($n->d2_doc) }}/{{ trim($n->d2_serie) }}</td><td>{{ $data($n->d2_emissao) }}</td><td class="num">{{ $qtd($n->d2_quant) }}</td><td class="num">{{ $moeda($n->d2_total) }}</td></tr>
            @endforeach
            </tbody>
          </table></div>
        @endif

        @php($temposItem = ($tempos[$item] ?? collect())->sortBy(fn ($t) => \App\Services\Faturamento\EtapasPedidoVenda::ordem($t->etapa)))
        @if ($temposItem->isNotEmpty())
          <h3>Tempo do item em cada etapa</h3>
          <p class="pv-chips">
            @foreach ($temposItem as $t)
              <span class="pv-etapa pv-{{ $t->etapa }}" title="{{ $quando($t->inicio) }} → {{ $t->fim ? $quando($t->fim) : 'em andamento' }}">{{ $etapas[$t->etapa]['rotulo'] ?? $t->etapa }} ·
                {{ $t->etapa === 'faturado' ? $quando($t->inicio) : $duracao($t->minutos) }}</span>
            @endforeach
          </p>
        @endif
      </div>
    </details>
  @endforeach
</section>

<section class="cartao">
  <h2 style="margin-top:0">Volumes e conferência (DCU)</h2>
  @if ($volumes->isNotEmpty())
    <div class="rolagem"><table class="tabela">
      <thead><tr><th>Volume</th><th>Montagem</th><th>Embalador</th><th>Início</th><th>Fim</th><th>Tempo</th><th>Conferência</th></tr></thead>
      <tbody>
      @foreach ($volumes as $v)
        <tr><td><code>{{ trim($v->dcu_codvol) }}</code>@if (trim($v->dcu_carga) !== '')<br><small class="suave">carga {{ trim($v->dcu_carga) }}</small>@endif</td>
          <td>{{ trim($v->dcu_codmnt) }}</td><td>{{ trim($v->dcu_nomope) ?: (trim($v->dcu_operad) ?: '-') }}</td>
          <td>{{ $data($v->dcu_datini, $v->dcu_horini) }}</td><td>{{ $data($v->dcu_datfim, $v->dcu_horfim) }}</td>
          <td>@php($ini = trim($v->dcu_datini) !== '' ? \Carbon\CarbonImmutable::createFromFormat('Ymd H:i', trim($v->dcu_datini).' '.(substr(trim($v->dcu_horini), 0, 5) ?: '00:00')) : null)
            @php($fim = trim($v->dcu_datfim) !== '' ? \Carbon\CarbonImmutable::createFromFormat('Ymd H:i', trim($v->dcu_datfim).' '.(substr(trim($v->dcu_horfim), 0, 5) ?: '00:00')) : null)
            {{ $ini && $fim ? $duracao((int) $ini->diffInMinutes($fim, true)) : '-' }}</td>
          <td>{{ $v->dcu_stconf === '2' ? 'Conferido' : 'Não conferido' }}</td></tr>
      @endforeach
      </tbody>
    </table></div>
  @else
    <p class="suave">Nenhum volume na DCU para este pedido.</p>
  @endif
</section>
@endsection
