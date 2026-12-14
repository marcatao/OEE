@extends('layouts.portal')

@section('titulo', 'Estoque')

@section('conteudo')
@php($nomesCc = $centros->mapWithKeys(fn ($c) => [$c->codigo() => $c->descricao()]))
@php($manter = array_filter(['unidade' => $unidade, 'busca' => $busca]))
<section class="cartao">
  <p class="trilha">Tecnologia</p>
  <div class="titulo-com-acao">
    <h1>Estoque</h1>
    <div class="estoque-acoes">
      @if ($podeCadastrar)
        <a class="botao" href="{{ route('estoque.create') }}">@include('layouts.partials.icone', ['nome' => 'mais']) Novo produto</a>
      @endif
      <a class="botao secundario" href="{{ route('estoque.relatorio', array_filter(['unidade' => $unidade])) }}" target="_blank">@include('layouts.partials.icone', ['nome' => 'imprimir']) Relatório PDF</a>
    </div>
  </div>
  <p class="suave">Estoque simples de <strong>consumíveis</strong> (toner, cabos, capinhas…), usado nas OS pelo quadro "Estoque".
    Não é o almoxarifado (Materiais) nem o patrimônio (Inventário de TI). Cada entrada, ajuste, saída por OS e devolução fica no histórico do produto.</p>

  <div class="os-totais">
    <a href="{{ route('estoque.index', $manter) }}" @class(['ativo' => $situacao === '' && ! $zerados])>Todos <strong>{{ $totais['ativos'] + $totais['inativos'] }}</strong></a>
    <a href="{{ route('estoque.index', ['situacao' => 'ativos'] + $manter) }}" @class(['ativo' => $situacao === 'ativos' && ! $zerados])>Ativos <strong>{{ $totais['ativos'] }}</strong></a>
    <a href="{{ route('estoque.index', ['situacao' => 'inativos'] + $manter) }}" @class(['ativo' => $situacao === 'inativos'])>Inativos <strong>{{ $totais['inativos'] }}</strong></a>
    <a href="{{ route('estoque.index', ['zerados' => 1, 'situacao' => 'ativos'] + $manter) }}" @class(['ativo' => $zerados, 'estoque-aba-zerados' => $totais['zerados'] > 0])>Sem estoque <strong>{{ $totais['zerados'] }}</strong></a>
  </div>

  <form method="get" class="filtros">
    @if ($zerados)<input type="hidden" name="zerados" value="1">@endif
    @if (count($unidades) > 1)
      <label>Unidade
        <select name="unidade"><option value="">Todas as minhas</option>
          @foreach ($unidades as $un)<option value="{{ $un }}" @selected($unidade === $un)>{{ config('oee.unidades')[$un] ?? $un }}</option>@endforeach
        </select></label>
    @endif
    <label>Buscar <input name="busca" value="{{ $busca }}" placeholder="Produto, marca ou centro de custo"></label>
    <label>Situação
      <select name="situacao">
        <option value="">Todos</option>
        <option value="ativos" @selected($situacao === 'ativos')>Ativos</option>
        <option value="inativos" @selected($situacao === 'inativos')>Inativos</option>
      </select></label>
    <button class="botao secundario" type="submit">Filtrar</button>
    @if ($busca !== '' || $unidade !== '')<a href="{{ route('estoque.index', array_filter(['situacao' => $situacao, 'zerados' => $zerados ? 1 : null])) }}">Limpar</a>@endif
  </form>

  <div class="rolagem" tabindex="0" role="region" aria-label="Produtos do estoque">
  <table class="tabela estoque-lista" data-ordenavel>
    <thead><tr><th>Produto</th><th>Marca</th><th class="num">Quantidade</th><th class="num">Valor unitário</th><th>Centro de custo</th><th>Unidade</th><th></th></tr></thead>
    <tbody>
    @forelse ($produtos as $p)
      <tr @class(['suave' => ! $p->ativo, 'estoque-zerado' => $p->ativo && $p->quantidade === 0])>
        <td><strong>{{ $p->descricao }}</strong>@if (! $p->ativo) <small>(inativo)</small>@endif</td>
        <td>{{ $p->marca ?: '—' }}</td>
        <td class="num" data-valor="{{ $p->quantidade }}">@if ($p->quantidade === 0)<span class="estoque-qtd-zero" title="Sem estoque">0</span>@else{{ $p->quantidade }}@endif</td>
        <td class="num" data-valor="{{ (float) $p->valor_unitario }}">{{ $p->valorFormatado() }}</td>
        <td>{{ $p->centro_custo }}@if ($nomesCc[$p->centro_custo] ?? null)<br><small class="suave">{{ $nomesCc[$p->centro_custo] }}</small>@endif</td>
        <td><span class="etiqueta unidade-{{ $p->unidade }}">{{ $p->rotuloUnidade() }}</span></td>
        <td class="acoes-linha">@if ($podeCadastrar)<a class="botao pequeno secundario" href="{{ route('estoque.edit', $p) }}">Editar</a>@endif</td>
      </tr>
    @empty
      <tr><td colspan="7" class="suave">Nenhum produto encontrado.</td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
  {{ $produtos->links('partials.paginacao') }}
</section>
@endsection
