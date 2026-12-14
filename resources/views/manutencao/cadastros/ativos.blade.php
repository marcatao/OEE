@extends('layouts.portal')

@section('titulo', 'Ativos')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Ordens de serviço › Cadastros</p>
  <div class="titulo-com-acao">
    <h1>Ativos</h1>
    <a class="botao" href="{{ route('os.cadastros.ativos.create') }}">@include('layouts.partials.icone', ['nome' => 'mais']) Novo ativo</a>
  </div>
  <p class="suave">Equipamentos <strong>não produtivos</strong> que a manutenção atende — ar-condicionado, compressor, empilhadeira,
    portão, iluminação… Na abertura da SS da Manutenção, escolha <strong>"Ativo (não produtivo)"</strong> em "O chamado é para".</p>

  <div class="os-totais">
    <a href="{{ route('os.cadastros.ativos', array_filter(['unidade' => $unidade, 'tipo' => $tipo])) }}" @class(['ativo' => $situacao !== 'inativos'])>Ativos <strong>{{ $totais['ativos'] }}</strong></a>
    <a href="{{ route('os.cadastros.ativos', ['situacao' => 'inativos'] + array_filter(['unidade' => $unidade, 'tipo' => $tipo])) }}" @class(['ativo' => $situacao === 'inativos'])>Inativos <strong>{{ $totais['inativos'] }}</strong></a>
  </div>

  <form method="get" class="filtros">
    <input type="hidden" name="situacao" value="{{ $situacao }}">
    @if (count($unidades) > 1)
      <label>Unidade
        <select name="unidade"><option value="">Todas as minhas</option>
          @foreach ($unidades as $un)<option value="{{ $un }}" @selected($unidade === $un)>{{ config('oee.unidades')[$un] ?? $un }}</option>@endforeach
        </select></label>
    @endif
    <label>Tipo
      <select name="tipo"><option value="">Todos</option>
        @foreach ($tipos as $t)<option value="{{ $t }}" @selected($tipo === $t)>{{ $t }}</option>@endforeach
      </select></label>
    <label>Buscar <input name="busca" value="{{ $busca }}" placeholder="Código, descrição, local, marca ou nº de série"></label>
    <button class="botao secundario" type="submit">Filtrar</button>
    @if ($busca !== '' || $tipo !== '' || $unidade !== '')<a href="{{ route('os.cadastros.ativos', array_filter(['situacao' => $situacao])) }}">Limpar</a>@endif
  </form>

  <div class="rolagem" tabindex="0" role="region" aria-label="Lista de ativos">
  <table class="tabela">
    <thead><tr><th>Código</th><th>Descrição</th><th>Tipo</th><th>Local</th><th>Centro de custo</th><th>Marca / modelo</th><th class="num">OS abertas</th><th>Unidade</th><th></th></tr></thead>
    <tbody>
    @forelse ($ativos as $a)
      <tr @class(['suave' => ! $a->ativo])>
        <td><strong>{{ $a->codigo }}</strong></td>
        <td>{{ $a->descricao }}@if (! $a->ativo) <small>(inativo)</small>@endif</td>
        <td>{{ $a->tipo }}</td>
        <td>@if ($a->localCadastrado){{ $a->localCadastrado->nome }}@elseif (trim((string) $a->local) !== '')<span title="Local antigo (texto livre)">{{ $a->local }}</span> <small class="suave">(antigo)</small>@endif</td>
        <td>{{ $a->centro_custo }}</td>
        <td>{{ $a->marca_modelo }}</td>
        <td class="num">{{ $a->os_abertas ?: '—' }}</td>
        <td><span class="etiqueta unidade-{{ $a->unidade }}">{{ $a->rotuloUnidade() }}</span></td>
        <td class="acoes-linha">
          <a class="botao pequeno secundario" href="{{ route('os.cadastros.ativos.edit', $a) }}">Editar</a>
          @if ($podeAbrirSs && $a->ativo && in_array($a->unidade, [...\App\Support\RecursosChamado::unidadesDo('ativo'), 'ambos'], true))
            <a class="botao pequeno secundario" href="{{ route('os.solicitacoes.create', ['ativo' => $a->id]) }}">Abrir SS</a>
          @endif
        </td>
      </tr>
    @empty
      <tr><td colspan="9" class="suave">Nenhum ativo encontrado.</td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
  {{ $ativos->links('partials.paginacao') }}
</section>
@endsection
