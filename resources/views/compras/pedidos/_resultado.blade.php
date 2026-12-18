{{-- Resultado da tela Pedidos de compra (trocado sem recarregar: ?parcial=1). Variáveis: $filtro, $cartoes, $lista, $aprovadores. --}}
@php($moeda = fn ($v) => \App\Support\Formato::moeda((float) $v))
@php($data = fn ($d) => \App\Services\Compras\PainelPedidosCompra::data($d))
@php($situacoes = \App\Services\Compras\PainelPedidosCompra::SITUACOES)
@php($infoCartoes = \App\Services\Compras\PainelPedidosCompra::CARTOES)

<section class="cartao">
  <h2 style="margin-top:0">Painel <small class="suave">clique num cartão para ver os pedidos</small></h2>
  <div class="pc-cartoes">
    @foreach ($infoCartoes as $chave => $c)
      @php($ativo = $filtro->cartao === $chave)
      <a class="tempo-cartao pc-cartao pc-{{ $chave }} @if ($ativo) ativo @endif"
         href="{{ route('compras.pedidos.index', $filtro->parametros(['cartao' => $chave === 'pendentes' ? null : $chave, 'page' => null])) }}"
         data-parcial data-cartao="{{ $chave === 'pendentes' ? '' : $chave }}" @if ($ativo) aria-current="true" @endif>
        <span class="pc-rotulo">{{ $c['rotulo'] }}</span>
        <strong>{{ $cartoes[$chave]['pedidos'] }}</strong>
        <span class="pc-valor">{{ $moeda($cartoes[$chave]['valor']) }}</span>
        <small>{{ $c['texto'] }}</small>
      </a>
    @endforeach
  </div>
  <p class="suave"><small>Valor dos em aberto = saldo a receber (quantidade que falta entregar × preço); encerrados e rejeitados = total do pedido.</small></p>
</section>

{{-- Quem pode aprovar: aprovadores com a alçada pendente (SCR com CR_STATUS 02) dos pedidos que faltam aprovação. --}}
<section class="cartao">
  <h2 style="margin-top:0">Quem pode aprovar <small class="suave">pedidos que faltam aprovação, por aprovador da alçada</small></h2>
  @if ($aprovadores)
    <div class="rolagem" tabindex="0" role="region" aria-label="Quem pode aprovar">
    <table class="tabela">
      <thead><tr><th>Aprovador</th><th class="num">Pedidos</th><th class="num">Valor</th><th>Mais antigo</th><th>Pedidos aguardando</th></tr></thead>
      <tbody>
      @foreach ($aprovadores as $a)
        <tr>
          <td class="quebra"><strong>{{ $a['aprovador'] }}</strong>
            <br><small class="suave">código {{ $a['codigo'] }}@if ($a['usuario']) · no portal: {{ $a['usuario']->nome }}@endif</small></td>
          <td class="num">{{ $a['pedidos'] }}</td>
          <td class="num">{{ $moeda($a['valor']) }}</td>
          <td>{{ $data($a['desde']) }}</td>
          <td class="quebra">
            @foreach (array_slice($a['numeros'], 0, 12) as $n)
              <a href="{{ route('compras.pedidos.show', ['numero' => $n]) }}"><code>{{ $n }}</code></a>@if (! $loop->last), @endif
            @endforeach
            @if (count($a['numeros']) > 12) <small class="suave">e mais {{ count($a['numeros']) - 12 }}</small>@endif
          </td>
        </tr>
      @endforeach
      </tbody>
    </table>
    </div>
  @else
    <p class="suave">Nenhum pedido aguardando aprovação agora.</p>
  @endif
</section>

<section class="cartao">
  <h2 style="margin-top:0">{{ $infoCartoes[$filtro->cartao]['rotulo'] }}
    <small class="suave">{{ $lista->total() }} {{ $lista->total() === 1 ? 'pedido' : 'pedidos' }} · clique no pedido para ver os itens e a alçada</small></h2>
  <div class="rolagem" tabindex="0" role="region" aria-label="Pedidos de compra">
  <table class="tabela">
    <thead><tr><th>Pedido</th><th>Fornecedor</th><th>Centro de custo</th><th>Emissão</th><th>Entrega prevista</th><th class="num">Total</th><th class="num">A receber</th><th>Situação</th></tr></thead>
    <tbody>
    @forelse ($lista as $p)
      <tr>
        <td><a href="{{ route('compras.pedidos.show', ['numero' => $p->c7_num, 'filial' => $p->c7_filial]) }}"><code>{{ $p->c7_num }}</code></a>
          <br><small class="suave">filial {{ $p->c7_filial }} · {{ $p->itens }} {{ $p->itens === 1 ? 'item' : 'itens' }}</small>
          @if (trim((string) $p->comprador_nome) !== '' || trim((string) $p->comprador) !== '')<br><small class="suave">comprador {{ trim((string) $p->comprador_nome) ?: trim((string) $p->comprador) }}</small>@endif</td>
        <td class="quebra">{{ $p->fornecedor_nome }}
          @php($apelidosItens = collect($p->apelido_itens)->pluck('apelido')->filter()->unique())
          @if ($apelidosItens->isNotEmpty())<br><small class="suave">itens:</small> @foreach ($apelidosItens as $a)<span class="pc-apelido">{{ $a }}</span> @endforeach @endif
          @include('compras._tags', ['filial' => $p->c7_filial, 'numero' => $p->c7_num, 'tags' => $p->tags])
          <br><small class="suave">{{ rtrim((string) $p->fornece) }} / {{ rtrim((string) $p->loja) }}@if ($p->fornecedor && trim((string) $p->fornecedor->a2_nreduz) !== '' && trim((string) $p->fornecedor->a2_nreduz) !== trim((string) $p->fornecedor->a2_nome)) · {{ trim($p->fornecedor->a2_nreduz) }}@endif</small></td>
        <td class="quebra pc-cc"><small class="suave">Origem</small> @include('compras.pedidos._cc', ['codigo' => $p->cc_origem, 'nome' => $p->cc_origem_nome])
          <br><small class="suave">Destino</small> @include('compras.pedidos._cc', ['codigo' => $p->cc_destino, 'nome' => $p->cc_destino_nome])</td>
        <td>{{ $data($p->emissao) }}</td>
        <td>{{ $data($p->entrega) }}</td>
        <td class="num">{{ $moeda($p->total) }}</td>
        <td class="num">{{ $situacoes[$p->situacao]['aberto'] ? $moeda($p->saldo) : '—' }}</td>
        <td><span class="pc-situacao pc-{{ $p->situacao }}">{{ $situacoes[$p->situacao]['rotulo'] }}</span>
          @if ($p->aprovadores)<br><small class="suave">com {{ implode(', ', $p->aprovadores) }}</small>@endif</td>
      </tr>
    @empty
      <tr><td colspan="8" class="suave">Nenhum pedido neste cartão. Os pedidos vêm do Protheus pela procedure: sincronize "Pedidos de compra" em Segurança › Banco de dados.</td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
  @if ($lista->hasPages())
    <nav class="paginacao" aria-label="Paginação">
      @if ($lista->onFirstPage())<span>‹ Anterior</span>@else<a href="{{ $lista->previousPageUrl() }}" data-parcial>‹ Anterior</a>@endif
      <span>Página {{ $lista->currentPage() }} de {{ $lista->lastPage() }}</span>
      @if ($lista->hasMorePages())<a href="{{ $lista->nextPageUrl() }}" data-parcial>Próxima ›</a>@else<span>Próxima ›</span>@endif
    </nav>
  @endif
</section>
