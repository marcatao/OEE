{{-- Quadro "Estoque" da OS (pedido do usuário em 10/12/2026): consumíveis do estoque (Tecnologia › Estoque) usados na
     OS. Regra única App\Services\Estoque\EstoqueOrdemServico (a mesma do app): incluir baixa na hora (nunca mais que o
     disponível); remover, ou cancelar a OS, devolve; tudo no histórico do produto. Recolhido; com itens já abre. --}}
@php($totalEstoque = $itensEstoque->sum(fn ($i) => (float) $i->valorTotal()))
<details class="cartao os-quadro" id="estoque" @if ($itensEstoque->isNotEmpty() || $errors->hasAny(['produto_id', 'quantidade'])) open @endif>
  <summary class="os-quadro-resumo">
    <h2>Estoque</h2>
    <span class="suave">· {{ $itensEstoque->isEmpty() ? 'nenhum item' : $itensEstoque->count().' '.($itensEstoque->count() === 1 ? 'item' : 'itens') }}
      @if ($totalEstoque > 0) · {{ \App\Services\Manutencao\CustoOrdemServico::reais($totalEstoque) }}@endif</span>
  </summary>
  <div class="os-quadro-corpo">
    <p class="suave">Consumíveis do estoque (toner, cabos…) usados nesta OS. Incluir baixa do estoque na hora; remover devolve.
      Com valor, o item soma no custo da OS.</p>
    @if ($podeEstoque)
      <form method="post" action="{{ route('os.estoque-os.store', $os) }}" class="filtros">
        @csrf
        <label class="largo">Produto
          <select name="produto_id" required data-busca="Buscar produto do estoque…" data-rotulo="Produto">
            <option value="">Escolha o produto…</option>
            @foreach ($produtosEstoque as $pe)
              <option value="{{ $pe->id }}" @disabled($pe->quantidade < 1) @selected((int) old('produto_id') === (int) $pe->id)>{{ $pe->descricao }}{{ $pe->marca ? ' · '.$pe->marca : '' }} — {{ $pe->quantidade }} disponível(is){{ $pe->valor_unitario !== null ? ' · '.$pe->valorFormatado() : '' }}</option>
            @endforeach
          </select></label>
        <label>Quantidade <input type="number" name="quantidade" required min="1" step="1" inputmode="numeric" value="{{ old('quantidade', 1) }}"></label>
        <button class="botao" type="submit">Incluir</button>
      </form>
      @if ($produtosEstoque->isEmpty())<p class="suave">Nenhum produto ativo no estoque da unidade desta OS (Tecnologia › Estoque).</p>@endif
    @endif
    <div class="rolagem" tabindex="0" role="region" aria-label="Itens do estoque usados na OS">
    <table class="tabela">
      <thead><tr><th>Produto</th><th class="num">Qtde</th><th class="num">Valor</th><th>Lançado por</th><th>Data</th><th></th></tr></thead>
      <tbody>
      @forelse ($itensEstoque as $ie)
        <tr>
          <td>{{ $ie->produto?->descricao }}@if ($ie->produto?->marca)<br><small class="suave">{{ $ie->produto->marca }}</small>@endif</td>
          <td class="num">{{ $ie->quantidade }}</td>
          <td class="num">{{ $ie->valorTotal() === null ? '—' : \App\Services\Manutencao\CustoOrdemServico::reais($ie->valorTotal()) }}
            @if ($ie->valor_unitario !== null && $ie->quantidade > 1)<br><small class="suave">{{ $ie->quantidade }} × R$ {{ number_format((float) $ie->valor_unitario, 2, ',', '.') }}</small>@endif</td>
          <td>{{ $ie->criadoPor?->nome ?? '—' }}</td>
          <td>@dataHora($ie->criado_em)</td>
          <td class="acoes-linha">
            @if ($podeEstoque)
              <form method="post" action="{{ route('os.estoque-os.destroy', $ie->id) }}" style="margin:0"
                onsubmit="return confirm('Remover {{ e($ie->quantidade.' × '.$ie->produto?->descricao) }} da OS? A quantidade volta para o estoque.')">
                @csrf @method('delete')
                <button class="botao pequeno secundario" type="submit">Remover</button>
              </form>
            @endif
          </td>
        </tr>
      @empty
        <tr><td colspan="6" class="suave">Nenhum item do estoque usado nesta OS.</td></tr>
      @endforelse
      </tbody>
      @if ($itensEstoque->isNotEmpty())
        <tfoot><tr><th>Total</th><th class="num">{{ $itensEstoque->sum('quantidade') }}</th><th class="num">{{ \App\Services\Manutencao\CustoOrdemServico::reais($totalEstoque) }}</th><th colspan="3"></th></tr></tfoot>
      @endif
    </table>
    </div>
  </div>
</details>
