{{-- Resultado da aba Etapas (trocado sem recarregar a página: ?parcial=1). Variáveis: $cartoes, $pedidos (paginados), $filtro. --}}
@php($moeda = fn ($v) => \App\Support\Formato::moeda((float) $v))
@php($qtd = fn ($v) => \App\Support\Formato::quantidade((float) $v))
@php($etapas = \App\Services\Faturamento\EtapasPedidoVenda::ETAPAS)
@php($linkEtapa = fn (?string $e) => route('faturamento.pedidos.index', $filtro->parametros(['etapas' => $e ? [$e] : null, 'page' => null])))
@php($agora = \Carbon\CarbonImmutable::now())

<section class="cartao">
  <h2 style="margin-top:0">Pedidos por etapa <small class="suave">em aberto agora · faturados em {{ $filtro->rotuloMes() }} · clique para ver os pedidos</small></h2>
  <div class="pv-cartoes">
    @foreach ($etapas as $chave => $e)
      @php($ativo = $filtro->etapas === [$chave])
      <a class="tempo-cartao pv-cartao pv-{{ $chave }} @if ($ativo) ativo @endif" href="{{ $linkEtapa($ativo ? null : $chave) }}"
         data-parcial data-etapa="{{ $ativo ? '' : $chave }}" @if ($ativo) aria-current="true" @endif>
        <span class="pv-etapa pv-{{ $chave }}">{{ $e['rotulo'] }}</span>
        <strong>{{ $moeda($cartoes[$chave]['valor']) }}</strong>
        <span class="pv-valor">{{ $cartoes[$chave]['pedidos'] }} {{ $cartoes[$chave]['pedidos'] === 1 ? 'pedido' : 'pedidos' }} ·
          {{ $cartoes[$chave]['itens'] }} {{ $cartoes[$chave]['itens'] === 1 ? 'item' : 'itens' }}</span>
        <small>{{ $qtd($cartoes[$chave]['quantidade']) }} peças · {{ $e['descricao'] }}</small>
      </a>
    @endforeach
  </div>
</section>

<section class="cartao">
  <h2 style="margin-top:0">Pedidos
    <small class="suave">{{ $pedidos->total() }} {{ $filtro->etapas ? 'em '.collect($filtro->etapas)->map(fn ($e) => mb_strtolower($etapas[$e]['rotulo']))->implode(', ') : 'no filtro' }}
      · clique no pedido para ver os itens</small></h2>
  <div class="rolagem" tabindex="0" role="region" aria-label="Pedidos">
  <table class="tabela">
    <thead><tr><th>Pedido</th><th>Cliente</th><th>Emissão</th><th>Entrega</th><th class="num">{{ $filtro->etapas ? 'Valor na etapa' : 'Valor' }}</th>
      <th>Partes do pedido</th><th class="num">Dias</th></tr></thead>
    <tbody>
    @forelse ($pedidos as $p)
      @php($c = $p->cabecalho)
      <tr>
        <td><a href="{{ route('faturamento.pedidos.show', ['numero' => rtrim($p->c5_num), 'filial' => rtrim($p->c5_filial)]) }}"><code>{{ rtrim($p->c5_num) }}</code></a>
          <br><small class="suave">filial {{ rtrim($p->c5_filial) }}</small></td>
        <td class="quebra">{{ trim((string) $c?->cliente_nome) ?: 'Cliente '.$c?->c5_cliente }}<br><small class="suave">{{ $c?->c5_cliente }}@if (trim((string) $c?->c5_lojacli) !== '') / {{ $c?->c5_lojacli }}@endif</small></td>
        <td>{{ \App\Services\Faturamento\PainelPedidosVenda::data($c?->c5_emissao) }}</td>
        <td>{{ \App\Services\Faturamento\PainelPedidosVenda::data($c?->entrega_prevista) }}</td>
        <td class="num">{{ $moeda($p->valor) }}<br><small class="suave">{{ $p->itens }} {{ (int) $p->itens === 1 ? 'item' : 'itens' }} · {{ $qtd($p->quantidade) }} pç</small></td>
        <td class="pv-chips">
          @foreach ($p->partes as $parte)
            <span class="pv-etapa pv-{{ $parte->etapa }}" title="{{ $etapas[$parte->etapa]['rotulo'] ?? $parte->etapa }}: {{ $qtd($parte->quantidade) }} peças">{{ $etapas[$parte->etapa]['rotulo'] ?? $parte->etapa }} · {{ $moeda($parte->valor) }}</span>
          @endforeach
        </td>
        <td class="num">{{ $p->desde ? (int) floor($p->desde->diffInMinutes($agora, true) / 1440) : '-' }}</td>
      </tr>
    @empty
      <tr><td colspan="7" class="suave">Nenhum pedido no filtro. Os pedidos vêm do Protheus pela procedure: sincronize "Pedidos de venda" em Segurança › Banco de dados.</td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
  <p class="suave"><small>Dias = desde a parte mais antiga nas etapas do filtro (ex.: há quantos dias está em separação).</small></p>
  @if ($pedidos->hasPages())
    <nav class="paginacao" aria-label="Paginação">
      @if ($pedidos->onFirstPage())<span>‹ Anterior</span>@else<a href="{{ $pedidos->previousPageUrl() }}" data-parcial>‹ Anterior</a>@endif
      <span>Página {{ $pedidos->currentPage() }} de {{ $pedidos->lastPage() }}</span>
      @if ($pedidos->hasMorePages())<a href="{{ $pedidos->nextPageUrl() }}" data-parcial>Próxima ›</a>@else<span>Próxima ›</span>@endif
    </nav>
  @endif
</section>
