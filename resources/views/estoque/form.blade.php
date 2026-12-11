@extends('layouts.portal')

@section('titulo', $p->exists ? $p->descricao : 'Novo produto')

@use('App\Models\Estoque\MovimentoEstoque')

@section('conteudo')
@php($ccAtual = trim((string) old('centro_custo', $p->centro_custo)))
<section class="cartao">
  <p class="trilha">Tecnologia › <a href="{{ route('estoque.index') }}">Estoque</a></p>
  <div class="titulo-com-acao">
    <h1>{{ $p->exists ? $p->descricao : 'Novo produto' }}</h1>
    @if ($p->exists)
      <span @class(['estoque-saldo', 'estoque-saldo-zero' => $p->quantidade === 0])>{{ $p->quantidade }} <small>em estoque</small></span>
    @endif
  </div>
  @include('manutencao._erros')
  <form method="post" class="formulario-vertical" action="{{ $p->exists ? route('estoque.update', $p) : route('estoque.store') }}">
    @csrf
    @if ($p->exists) @method('put') <input type="hidden" name="quantidade_lida" value="{{ $p->quantidade }}"> @endif
    <fieldset @disabled(! $podeEditar) class="estoque-campos">
    <div class="campos">
      <label class="largo">Produto / descrição <input name="descricao" required maxlength="200" value="{{ old('descricao', $p->descricao) }}" style="text-transform:uppercase" placeholder="Ex.: TONER IMPRESSORA BROTHER MODELO X"></label>
      <label>Quantidade <input type="number" name="quantidade" required min="0" step="1" inputmode="numeric" value="{{ old('quantidade', $p->quantidade ?? 0) }}">
        @if ($p->exists)<small>Mudar aqui grava um "ajuste manual" no histórico. Para somar o que chegou, use "Entrada" abaixo.</small>@endif</label>
      <label>Marca <input name="marca" maxlength="100" value="{{ old('marca', $p->marca) }}" placeholder="opcional"></label>
      <label>Valor unitário (R$) <input type="number" name="valor_unitario" min="0" step="0.01" value="{{ old('valor_unitario', $p->valor_unitario) }}" placeholder="opcional">
        <small>Com valor, o que for usado na OS soma no custo dela.</small></label>
      <label class="largo">Centro de custo
        <select name="centro_custo" required data-busca="Buscar centro de custo por código ou nome…" data-rotulo="Centro de custo">
          <option value="">Escolha o centro de custo…</option>
          @foreach ($centros as $c)<option value="{{ $c->codigo() }}" @selected($ccAtual === $c->codigo())>{{ $c->codigo() }} — {{ $c->descricao() }}</option>@endforeach
          @if ($ccAtual !== '' && ! $centros->contains(fn ($c) => $c->codigo() === $ccAtual))<option value="{{ $ccAtual }}" selected>{{ $ccAtual }}</option>@endif
        </select></label>
      @include('partials.campo-unidade', ['registro' => $p])
      <label class="largo">Observação <input name="observacao" maxlength="500" value="{{ old('observacao', $p->observacao) }}"></label>
    </div>
    <fieldset class="opcoes-linha">
      <legend>Situação</legend>
      <label class="opcao"><input type="radio" name="ativo" value="1" required @checked(old('ativo', (int) $p->ativo) == 1)> <span>Ativo</span></label>
      <label class="opcao"><input type="radio" name="ativo" value="0" @checked(old('ativo', (int) $p->ativo) == 0)> <span>Inativo <small>não aparece para usar nas OS</small></span></label>
    </fieldset>
    </fieldset>
    <div class="acoes">
      @if ($podeEditar)<button class="botao" type="submit">Salvar</button>@endif
      <a class="botao secundario" href="{{ route('estoque.index') }}">Voltar</a>
    </div>
  </form>
</section>

@if ($p->exists)
  @if ($podeEditar)
    <section class="cartao">
      <h2>Movimentar</h2>
      <form method="post" action="{{ route('estoque.movimentar', $p) }}" class="filtros">
        @csrf
        <label>Tipo
          <select name="tipo">
            <option value="entrada">Entrada (somar ao estoque)</option>
            <option value="ajuste">Ajuste (a quantidade passa a ser)</option>
          </select></label>
        <label>Quantidade <input type="number" name="quantidade" required min="0" step="1" inputmode="numeric"></label>
        <label class="largo">Observação <input name="observacao" maxlength="500" placeholder="Ex.: NF 1234, inventário de dezembro"></label>
        <button class="botao" type="submit">Gravar</button>
      </form>
    </section>
  @endif

  <section class="cartao">
    <h2>Histórico de movimentações</h2>
    <div class="rolagem" tabindex="0" role="region" aria-label="Histórico de movimentações">
    <table class="tabela">
      <thead><tr><th>Data</th><th>Tipo</th><th class="num">Quantidade</th><th class="num">Saldo</th><th>OS</th><th>Usuário</th><th>Observação</th></tr></thead>
      <tbody>
      @forelse ($movimentos as $m)
        <tr>
          <td>@dataHora($m->criado_em)</td>
          <td><span class="etiqueta estoque-mov-{{ $m->tipo }}">{{ $m->rotuloTipo() }}</span></td>
          <td class="num estoque-delta {{ $m->quantidade < 0 ? 'saida' : 'entrada' }}">{{ $m->quantidade > 0 ? '+' : '' }}{{ $m->quantidade }}</td>
          <td class="num">{{ $m->saldo }}</td>
          <td>@if ($m->ordem_servico_id)<a href="{{ route('os.ordens.show', $m->ordem_servico_id) }}">{{ $m->ordemServico?->numeroFormatado() ?? $m->ordem_servico_id }}</a>@else — @endif</td>
          <td>{{ $m->usuario?->nome ?? '—' }}</td>
          <td class="os-texto">{{ $m->observacao }}</td>
        </tr>
      @empty
        <tr><td colspan="7" class="suave">Nenhuma movimentação ainda.</td></tr>
      @endforelse
      </tbody>
    </table>
    </div>
    {{ $movimentos->links('partials.paginacao') }}
  </section>
@endif
@endsection
