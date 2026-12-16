{{-- Resultado da aba Etapas (trocado sem recarregar a página: ?parcial=1). Variáveis: $cartoes, $pedidos (paginados), $filtro. --}}
@php($moeda = fn ($v) => \App\Support\Formato::moeda((float) $v))
@php($etapas = \App\Services\Faturamento\EtapasPedidoVenda::ETAPAS)
@php($linkEtapa = fn (?string $e) => route('faturamento.pedidos.index', $filtro->parametros(['etapas' => $e ? [$e] : null, 'page' => null])))
@php($agora = \Carbon\CarbonImmutable::now())

<section class="cartao">
  <h2 style="margin-top:0">Pedidos por etapa <small class="suave">em aberto agora · faturados e cancelados em {{ $filtro->rotuloMes() }} · clique para ver os pedidos</small></h2>
  <div class="pv-cartoes">
    @foreach ($etapas as $chave => $e)
      @php($ativo = $filtro->etapas === [$chave])
      <a class="tempo-cartao pv-cartao pv-{{ $chave }} @if ($ativo) ativo @endif" href="{{ $linkEtapa($ativo ? null : $chave) }}"
         data-parcial data-etapa="{{ $ativo ? '' : $chave }}" @if ($ativo) aria-current="true" @endif>
        <span class="pv-etapa pv-{{ $chave }}">{{ $e['rotulo'] }}</span>
        <strong>{{ $moeda($cartoes[$chave]['valor']) }}</strong>
        <span class="pv-valor">{{ $cartoes[$chave]['pedidos'] }} {{ $cartoes[$chave]['pedidos'] === 1 ? 'pedido' : 'pedidos' }}</span>
        <small>status {{ $e['codigo'] }}</small>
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
    <thead><tr><th>Pedido</th><th>Cliente</th><th>Emissão</th><th>Entrega</th><th class="num">Valor</th><th>Etapa</th><th class="num">Dias na etapa</th></tr></thead>
    <tbody>
    @forelse ($pedidos as $p)
      <tr>
        <td><a href="{{ route('faturamento.pedidos.show', ['numero' => $p->numero(), 'filial' => rtrim($p->c5_filial)]) }}"><code>{{ $p->numero() }}</code></a>
          <br><small class="suave">filial {{ rtrim($p->c5_filial) }}</small></td>
        <td class="quebra">{{ trim((string) $p->cliente_nome) ?: 'Cliente '.$p->c5_cliente }}<br><small class="suave">{{ $p->c5_cliente }}@if (trim((string) $p->c5_lojacli) !== '') / {{ $p->c5_lojacli }}@endif</small></td>
        <td>{{ $p::data($p->c5_emissao) }}</td>
        <td>{{ $p::data($p->entrega_prevista) }}</td>
        <td class="num">{{ $moeda($p->valor()) }}@if ($p->parcial)<br><small class="suave">parte já faturada</small>@endif</td>
        <td><span class="pv-etapa pv-{{ $p->etapa }}">{{ $p->rotuloEtapa() }}</span>
          @if (trim((string) $p->status_protheus) === '')<br><small class="suave">sem status no Protheus</small>@endif</td>
        <td class="num">{{ $p->emAberto() ? ($p->diasNaEtapa($agora) ?? '-') : $p::data($p->{$etapas[$p->etapa]['coluna']} ?: $p->faturado_em) }}</td>
      </tr>
    @empty
      <tr><td colspan="7" class="suave">Nenhum pedido no filtro. Os pedidos vêm do Protheus pela procedure: sincronize "Pedidos de venda" em Segurança › Banco de dados.</td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
  <p class="suave"><small>Dias na etapa = desde a data do status atual no Protheus (<code>C5_XDT..</code>). Faturados e cancelados mostram a data do status.</small></p>
  @if ($pedidos->hasPages())
    <nav class="paginacao" aria-label="Paginação">
      @if ($pedidos->onFirstPage())<span>‹ Anterior</span>@else<a href="{{ $pedidos->previousPageUrl() }}" data-parcial>‹ Anterior</a>@endif
      <span>Página {{ $pedidos->currentPage() }} de {{ $pedidos->lastPage() }}</span>
      @if ($pedidos->hasMorePages())<a href="{{ $pedidos->nextPageUrl() }}" data-parcial>Próxima ›</a>@else<span>Próxima ›</span>@endif
    </nav>
  @endif
</section>
