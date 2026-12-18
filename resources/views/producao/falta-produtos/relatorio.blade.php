@extends('layouts.portal')

@section('titulo', 'Falta de produtos — '.$nomeMes)

@section('conteudo')
@php($tempo = fn ($m) => \App\Services\FaltaProdutos\FaltaProdutos::tempo($m))
@php($qtd = fn ($v) => \App\Support\Formato::quantidade((float) $v))
@php($moeda = fn ($v) => \App\Support\Formato::moeda((float) $v))
@php($pct = fn ($v) => \App\Support\Formato::pct($v))
@php($r = $resumo)
@php($pl = fn ($n, $um, $varios) => \App\Support\Formato::inteiro($n).' '.($n == 1 ? $um : $varios))
<div class="frel">
  <section class="cartao frel-capa">
    <p class="trilha"><a href="{{ route('falta-produtos.index') }}">Produção › Falta de produtos</a> › Relatório do mês</p>
    <div class="frel-capa-topo">
      <div>
        <h1>Relatório de faltas · <span class="frel-mes">{{ $nomeMes }}</span></h1>
        <p class="suave">Visão comercial das faltas solicitadas no mês (ZB5): produtos, pedidos de clientes afetados e o tempo até a entrega.</p>
      </div>
      <div class="frel-acoes nao-imprimir">
        <form method="get" action="{{ route('falta-produtos.relatorio') }}" class="frel-mes-form">
          <label>Mês
            <select name="mes" data-auto-enviar aria-label="Mês do relatório">
              @foreach ($meses as $chave => $nome)
                <option value="{{ $chave }}" @selected($chave === $mes)>{{ ucfirst($nome) }}</option>
              @endforeach
            </select>
          </label>
          <noscript><button class="botao secundario pequeno">Ver</button></noscript>
        </form>
        <a class="botao" href="{{ route('falta-produtos.relatorio', ['mes' => $mes, 'formato' => 'xlsx']) }}" data-frel-exportar
           title="Baixa a planilha com os filtros das colunas aplicados">@include('layouts.partials.icone', ['nome' => 'baixar']) Exportar para Excel</a>
        <button type="button" class="botao secundario" data-imprimir>Imprimir</button>
      </div>
    </div>
    @if (! $meses)
      <p class="aviso">Ainda não há faltas registradas.</p>
    @endif
  </section>

  {{-- ===== Indicadores ===== --}}
  <div class="frel-kpis">
    <div class="frel-kpi destaque">
      <span>Valor dos pedidos afetados</span>
      <strong>{{ $moeda($r['valor_pedidos']) }}</strong>
      <small>{{ $pl($r['pedidos'], 'pedido', 'pedidos') }} de venda esperando produto</small>
    </div>
    <div class="frel-kpi">
      <span>Faltas no mês</span>
      <strong>{{ \App\Support\Formato::inteiro($r['faltas']) }}</strong>
      <small>{{ $r['abertas'] }} em aberto · {{ $pl($r['concluidas'], 'concluída', 'concluídas') }}{{ $r['canceladas'] ? ' · '.$pl($r['canceladas'], 'cancelada', 'canceladas') : '' }}</small>
    </div>
    <div class="frel-kpi">
      <span>Produtos em falta</span>
      <strong>{{ \App\Support\Formato::inteiro($r['produtos']) }}</strong>
      <small>{{ $pl($r['importados'], 'importado', 'importados') }} · {{ $r['produtos'] - $r['importados'] }} nacionais ou sem informação</small>
    </div>
    <div class="frel-kpi">
      <span>Tempo médio de entrega</span>
      <strong>{{ $tempo($r['tempo_medio']) }}</strong>
      <small>da solicitação ao atendimento · maior: {{ $tempo($r['tempo_maximo']) }}</small>
    </div>
    <div class="frel-kpi">
      <span>Quantidade atendida</span>
      <strong>{{ $pct($r['atendimento_pct']) }}</strong>
      <small>{{ $qtd($r['atendida']) }} de {{ $qtd($r['solicitada']) }} peças · saldo {{ $qtd($r['saldo']) }}</small>
      <i class="frel-medidor" aria-hidden="true"><b style="width:{{ \App\Support\Formato::pct100($r['atendimento_pct']) }}%"></b></i>
    </div>
    <div class="frel-kpi">
      <span>Valor dos itens em falta</span>
      <strong>{{ $moeda($r['valor_itens']) }}</strong>
      <small>valor do produto nos pedidos (pedidos de venda copiados no portal)</small>
    </div>
  </div>

  {{-- ===== Resumos ===== --}}
  @php($maxValor = fn ($lista) => max(1, collect($lista)->max('valor') ?? 1))
  <div class="frel-paineis">
    <section class="cartao frel-painel">
      <h2>Importado × nacional</h2>
      @if (! $tem_origem || collect($por_origem)->every(fn ($o) => $o['nome'] === 'sem'))
        <p class="suave"><small>A origem do produto (B1_IMPORT / B1_ORIGEM da SB1) passa a aparecer depois da próxima sincronização dos produtos.</small></p>
      @endif
      <ul class="frel-barras">
        @php($m = $maxValor($por_origem))
        @foreach ($por_origem as $o)
          <li>
            <span class="frel-rotulo"><i class="frel-origem {{ $o['nome'] }}">{{ $o['rotulo'] }}</i></span>
            <span class="frel-trilha"><i class="frel-cor-{{ $o['nome'] }}" style="width:{{ round($o['valor'] / $m * 100) }}%"></i></span>
            <strong>{{ $moeda($o['valor']) }}</strong>
            <small>{{ $pl($o['produtos'], 'produto', 'produtos') }} · {{ $pl($o['faltas'], 'falta', 'faltas') }} · entrega {{ $tempo($o['tempo_medio']) }}</small>
          </li>
        @endforeach
      </ul>
    </section>

    <section class="cartao frel-painel">
      <h2>Por tipo de produto</h2>
      <ul class="frel-barras">
        @php($m = $maxValor($por_tipo))
        @foreach ($por_tipo as $g)
          <li>
            <span class="frel-rotulo"><code>{{ $g['nome'] }}</code></span>
            <span class="frel-trilha"><i style="width:{{ round($g['valor'] / $m * 100) }}%"></i></span>
            <strong>{{ $moeda($g['valor']) }}</strong>
            <small>{{ $pl($g['produtos'], 'produto', 'produtos') }} · {{ $pl($g['faltas'], 'falta', 'faltas') }} · {{ $pl($g['pedidos'], 'pedido', 'pedidos') }} · entrega {{ $tempo($g['tempo_medio']) }}</small>
          </li>
        @endforeach
      </ul>
    </section>

    <section class="cartao frel-painel">
      <h2>Grupos com maior valor</h2>
      <ul class="frel-barras">
        @php($m = $maxValor($por_grupo))
        @foreach ($por_grupo as $g)
          @php([$gCod, $gNome] = array_pad(explode(' – ', $g['nome'], 2), 2, ''))
          <li>
            <span class="frel-rotulo" title="{{ $g['nome'] }}"><code>{{ $gCod }}</code> {{ $gNome }}</span>
            <span class="frel-trilha"><i style="width:{{ round($g['valor'] / $m * 100) }}%"></i></span>
            <strong>{{ $moeda($g['valor']) }}</strong>
            <small>{{ $pl($g['produtos'], 'produto', 'produtos') }} · {{ $pl($g['faltas'], 'falta', 'faltas') }} · {{ $pl($g['pedidos'], 'pedido', 'pedidos') }} · entrega {{ $tempo($g['tempo_medio']) }}</small>
          </li>
        @endforeach
      </ul>
    </section>

    <section class="cartao frel-painel">
      <h2>Clientes mais afetados</h2>
      @if ($clientes)
        <ul class="frel-barras">
          @php($m = $maxValor($clientes))
          @foreach ($clientes as $c)
            <li>
              <span class="frel-rotulo" title="{{ $c['nome'] }}">{{ $c['nome'] }}</span>
              <span class="frel-trilha"><i class="frel-cor-cliente" style="width:{{ round($c['valor'] / $m * 100) }}%"></i></span>
              <strong>{{ $moeda($c['valor']) }}</strong>
              <small>{{ $pl($c['pedidos'], 'pedido', 'pedidos') }} · {{ $pl($c['produtos'], 'produto', 'produtos') }} · {{ $pl($c['faltas'], 'falta', 'faltas') }}</small>
            </li>
          @endforeach
        </ul>
      @else
        <p class="suave"><small>Sem cliente nas faltas do mês: o cliente vem do pedido (SC5) pela sincronização das faltas e o nome do cadastro de clientes (SA1).</small></p>
      @endif
    </section>
  </div>

  {{-- ===== Tabela por produto ===== --}}
  <section class="cartao">
    <div class="frel-tabela-topo">
      <div>
        <h2 style="margin:0">Detalhe por produto</h2>
        <p class="suave" style="margin:.2rem 0 0"><small>Filtre pelas caixas abaixo dos títulos — texto contém; números aceitam <code>10</code> (a partir de),
          <code>&gt;10</code>, <code>&lt;5</code> ou <code>10-20</code>; tempos em horas, % de 0 a 100. Clique no título para ordenar. A planilha sai com os mesmos filtros.</small></p>
      </div>
      <div class="frel-contagem nao-imprimir">
        <span data-frel-contagem>{{ count($linhas) }} de {{ count($linhas) }} produtos</span>
        <button type="button" class="botao secundario pequeno" data-frel-limpar>Limpar filtros</button>
      </div>
    </div>
    <div class="rolagem frel-rolagem" tabindex="0" role="region" aria-label="Detalhe por produto">
      <table class="tabela frel-tabela" data-ordenavel data-frel-tabela>
        <thead>
          <tr>
            @foreach ($colunas as $chave => [$rotulo, $tipo])
              <th class="{{ in_array($tipo, ['texto', 'lista'], true) ? '' : 'num' }}">{{ $rotulo }}</th>
            @endforeach
          </tr>
          <tr class="frel-filtros nao-imprimir">
            @foreach ($colunas as $chave => [$rotulo, $tipo])
              <th data-sem-ordem>
                @if ($tipo === 'lista')
                  <select data-frel-filtro="{{ $chave }}" data-tipo="lista" aria-label="Filtrar {{ $rotulo }}">
                    <option value="">Todos</option>
                    @foreach ($opcoes[$chave] ?? [] as $op)
                      <option value="{{ $op }}" @selected(($filtros[$chave] ?? '') === $op)>{{ $chave === 'importado' ? $origens[$op] : $op }}</option>
                    @endforeach
                  </select>
                @else
                  <input type="search" data-frel-filtro="{{ $chave }}" data-tipo="{{ $tipo }}" value="{{ $filtros[$chave] ?? '' }}"
                         aria-label="Filtrar {{ $rotulo }}" placeholder="{{ $tipo === 'texto' ? 'contém…' : ($tipo === 'tempo' ? 'horas' : '≥ …') }}">
                @endif
              </th>
            @endforeach
          </tr>
        </thead>
        <tbody>
          @forelse ($linhas as $l)
            @php($horas = fn ($m) => $m === null ? '' : round($m / 60, 4))
            <tr data-linha
                data-codigo="{{ $l['codigo'] }}" data-descricao="{{ $l['descricao'] }}" data-tipo="{{ $l['tipo'] }}" data-grupo="{{ $l['grupo'] }}"
                data-importado="{{ $l['importado'] }}" data-faltas="{{ $l['faltas'] }}" data-abertas="{{ $l['abertas'] }}"
                data-solicitada="{{ $l['solicitada'] }}" data-atendida="{{ $l['atendida'] }}" data-saldo="{{ $l['saldo'] }}"
                data-atendimento_pct="{{ $l['atendimento_pct'] === null ? '' : round($l['atendimento_pct'] * 100, 2) }}"
                data-pedidos="{{ $l['pedidos'] }}" data-valor_pedidos="{{ round($l['valor_pedidos'], 2) }}" data-valor_itens="{{ round($l['valor_itens'], 2) }}"
                data-tempo_medio="{{ $horas($l['tempo_medio']) }}" data-tempo_maximo="{{ $horas($l['tempo_maximo']) }}" data-clientes="{{ $l['clientes'] }}" data-valores-pedidos="{{ json_encode($l['valores_pedidos'], JSON_FORCE_OBJECT) }}">
              <td><code>{{ $l['codigo'] }}</code></td>
              <td class="frel-desc">{{ $l['descricao'] ?: '—' }}</td>
              <td>{{ $l['tipo'] ?: '—' }}</td>
              @php([$gCod, $gNome] = array_pad(explode(' – ', $l['grupo'], 2), 2, ''))
              <td class="frel-grupo" title="{{ $l['grupo'] }}">@if ($gCod !== '')<code>{{ $gCod }}</code>@if ($gNome !== '') <span>{{ $gNome }}</span>@endif @else — @endif</td>
              <td data-valor="{{ $l['importado'] }}"><span class="frel-origem {{ $l['importado'] }}">{{ $origens[$l['importado']] }}</span></td>
              <td class="num">{{ $l['faltas'] }}</td>
              <td class="num">{{ $l['abertas'] ?: '—' }}</td>
              <td class="num" data-valor="{{ $l['solicitada'] }}">{{ $qtd($l['solicitada']) }}</td>
              <td class="num" data-valor="{{ $l['atendida'] }}">{{ $qtd($l['atendida']) }}</td>
              <td class="num" data-valor="{{ $l['saldo'] }}">{{ $qtd($l['saldo']) }}</td>
              <td class="num" data-valor="{{ $l['atendimento_pct'] ?? '' }}">
                @if ($l['atendimento_pct'] !== null)
                  <span class="frel-pct"><i style="width:{{ \App\Support\Formato::pct100($l['atendimento_pct']) }}%"></i></span>
                @endif
                {{ $pct($l['atendimento_pct']) }}
              </td>
              <td class="num">{{ $l['pedidos'] ?: '—' }}</td>
              <td class="num" data-valor="{{ round($l['valor_pedidos'], 2) }}"><strong>{{ $moeda($l['valor_pedidos']) }}</strong></td>
              <td class="num" data-valor="{{ round($l['valor_itens'], 2) }}">{{ $l['valor_itens'] > 0 ? $moeda($l['valor_itens']) : '—' }}</td>
              <td class="num" data-valor="{{ $l['tempo_medio'] ?? '' }}">{{ $tempo($l['tempo_medio']) }}</td>
              <td class="num" data-valor="{{ $l['tempo_maximo'] ?? '' }}">{{ $tempo($l['tempo_maximo']) }}</td>
              <td class="frel-clientes" title="{{ $l['clientes'] }}">{{ $l['clientes'] ?: '—' }}</td>
            </tr>
          @empty
            <tr><td colspan="{{ count($colunas) }}" class="suave">Nenhuma falta neste mês.</td></tr>
          @endforelse
        </tbody>
        <tfoot>
          <tr class="frel-total">
            <th colspan="5">Total dos produtos filtrados</th>
            <td class="num" data-frel-soma="faltas">{{ $r['faltas'] }}</td>
            <td class="num" data-frel-soma="abertas">{{ $r['abertas'] }}</td>
            <td class="num" data-frel-soma="solicitada" data-formato="qtd">{{ $qtd($r['solicitada']) }}</td>
            <td class="num" data-frel-soma="atendida" data-formato="qtd">{{ $qtd($r['atendida']) }}</td>
            <td class="num" data-frel-soma="saldo" data-formato="qtd">{{ $qtd($r['saldo']) }}</td>
            <td class="num" data-frel-pct>{{ $pct($r['atendimento_pct']) }}</td>
            <td class="num" data-frel-pedidos>{{ $r['pedidos'] }}</td>
            <td class="num" data-frel-valor-pedidos title="Cada pedido somado uma vez">{{ $moeda($r['valor_pedidos']) }}</td>
            <td class="num" data-frel-soma="valor_itens" data-formato="moeda">{{ $moeda($r['valor_itens']) }}</td>
            <td colspan="3"></td>
          </tr>
        </tfoot>
      </table>
    </div>
    <p class="suave"><small><strong>Valor dos pedidos</strong> = ZB5_VLPED, o valor TOTAL do pedido de venda, somado uma vez por pedido em cada linha
      e em cada resumo (um pedido com vários produtos em falta aparece em cada produto, mas conta uma vez no total).
      <strong>Valor do item</strong> = valor do produto no pedido, dos pedidos de venda copiados no portal. <strong>Entrega</strong> = da solicitação ao
      atendimento, só das faltas atendidas. <strong>Origem</strong>: importado = B1_IMPORT “S” ou origem estrangeira (B1_ORIGEM 1, 2, 6 ou 7).
      <strong>Tipo</strong>: o da SB1; produto BN mostra o B1_TIPOBN. <strong>Grupo</strong>: código da SB1 + nome da SBM. <strong>Clientes</strong>: do pedido (SC5) com o nome do cadastro de clientes (SA1).</small></p>
  </section>
</div>
<script src="{{ asset('oee/js/relatorio-faltas.js') }}?v={{ @filemtime(public_path('oee/js/relatorio-faltas.js')) }}" defer></script>
@endsection
