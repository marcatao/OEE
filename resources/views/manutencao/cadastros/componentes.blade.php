@extends('layouts.portal')

@section('titulo', 'Componentes')

@section('conteudo')
{{-- Ferramentaria › Componentes (17/12/2026): a mesma tela, na unidade Ferramentaria; incluir/editar só o administrador dela. --}}
@php($ferr ??= false)
@php($podeCadastrar ??= true)
@php($rota = $ferr ? 'ferramentaria.componentes' : 'os.cadastros.componentes')
<section class="cartao">
  <p class="trilha">{{ $ferr ? 'Ferramentaria' : 'Ordens de serviço › Cadastros' }}</p>
  <div class="titulo-com-acao">
    <h1>Componentes</h1>
    @if ($podeCadastrar)<a class="botao" href="{{ route($rota.'.create') }}">@include('layouts.partials.icone', ['nome' => 'mais']) Novo componente</a>@endif
  </div>
  <p class="suave">Partes de um equipamento tratadas como uma <strong>submáquina</strong> — redutor, painel elétrico, cabeçote, bomba
    hidráulica… Na tela da OS, o box <strong>Componentes</strong> inclui os desta lista (da mesma unidade da OS), com prazo,
    prioridade, andamento e as horas de cada um.</p>

  <div class="os-totais">
    <a href="{{ route($rota, array_filter(['unidade' => $unidade, 'maquina' => $maquina])) }}" @class(['ativo' => $situacao !== 'inativos'])>Ativos <strong>{{ $totais['ativos'] }}</strong></a>
    <a href="{{ route($rota, ['situacao' => 'inativos'] + array_filter(['unidade' => $unidade, 'maquina' => $maquina])) }}" @class(['ativo' => $situacao === 'inativos'])>Inativos <strong>{{ $totais['inativos'] }}</strong></a>
  </div>

  <form method="get" class="filtros">
    <input type="hidden" name="situacao" value="{{ $situacao }}">
    @if (count($unidades) > 1)
      <label>Unidade
        <select name="unidade"><option value="">Todas as minhas</option>
          @foreach ($unidades as $un)<option value="{{ $un }}" @selected($unidade === $un)>{{ config('oee.unidades')[$un] ?? $un }}</option>@endforeach
        </select></label>
    @endif
    <label>Máquina
      <select name="maquina" data-busca="Buscar máquina pelo nome ou código…"><option value="">Todas</option>
        @foreach ($maquinas as $m)<option value="{{ $m->id }}" @selected($maquina === $m->id)>{{ $m->nome }} ({{ $m->codigo }})</option>@endforeach
      </select></label>
    <label>Buscar <input name="busca" value="{{ $busca }}" placeholder="Código ou descrição"></label>
    <button class="botao secundario" type="submit">Filtrar</button>
    @if ($busca !== '' || $maquina || $unidade !== '')<a href="{{ route($rota, array_filter(['situacao' => $situacao])) }}">Limpar</a>@endif
  </form>

  <div class="rolagem" tabindex="0" role="region" aria-label="Lista de componentes">
  <table class="tabela" data-ordenavel>
    <thead><tr><th>Código</th><th>Descrição</th><th>Máquina</th><th class="num">Em OS abertas</th><th>Unidade</th><th></th></tr></thead>
    <tbody>
    @forelse ($componentes as $c)
      <tr @class(['suave' => ! $c->ativo])>
        <td><strong>{{ $c->codigo }}</strong></td>
        <td>{{ $c->descricao }}@if (! $c->ativo) <small>(inativo)</small>@endif</td>
        <td>{{ $c->maquina ? $c->maquina->nome.' ('.$c->maquina->codigo.')' : '—' }}</td>
        <td class="num">{{ $c->em_os ?: '—' }}</td>
        <td><span class="etiqueta unidade-{{ $c->unidade }}">{{ $c->rotuloUnidade() }}</span></td>
        <td class="acoes-linha">@if ($podeCadastrar)<a class="botao pequeno secundario" href="{{ route($rota.'.edit', $c) }}">Editar</a>@endif</td>
      </tr>
    @empty
      <tr><td colspan="6" class="suave">Nenhum componente encontrado.</td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
  {{ $componentes->links('partials.paginacao') }}
</section>
@endsection
