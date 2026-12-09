@extends('layouts.portal')

@section('titulo', 'Locais')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Ordens de serviço › Cadastros</p>
  <div class="titulo-com-acao">
    <h1>Locais</h1>
    <a class="botao" href="{{ route('os.cadastros.locais.create') }}">@include('layouts.partials.icone', ['nome' => 'mais']) Novo local</a>
  </div>
  <p class="suave">Salas, banheiros, escritórios, refeitório… Na abertura da SS, o campo <strong>"Local"</strong> diz onde é o
    serviço — sozinho (ex.: descarga do banheiro) ou junto da máquina, do ativo, da ferramenta ou do item de TI (ex.: projetor da sala de reunião).</p>

  <div class="os-totais">
    <a href="{{ route('os.cadastros.locais', array_filter(['unidade' => $unidade, 'tipo' => $tipo])) }}" @class(['ativo' => $situacao !== 'inativos'])>Ativos <strong>{{ $totais['ativos'] }}</strong></a>
    <a href="{{ route('os.cadastros.locais', ['situacao' => 'inativos'] + array_filter(['unidade' => $unidade, 'tipo' => $tipo])) }}" @class(['ativo' => $situacao === 'inativos'])>Inativos <strong>{{ $totais['inativos'] }}</strong></a>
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
    <label>Buscar <input name="busca" value="{{ $busca }}" placeholder="Código, nome, andar ou observação"></label>
    <button class="botao secundario" type="submit">Filtrar</button>
    @if ($busca !== '' || $tipo !== '' || $unidade !== '')<a href="{{ route('os.cadastros.locais', array_filter(['situacao' => $situacao])) }}">Limpar</a>@endif
  </form>

  <div class="rolagem" tabindex="0" role="region" aria-label="Lista de locais">
  <table class="tabela">
    <thead><tr><th>Código</th><th>Nome</th><th>Tipo</th><th>Edificação</th><th>Andar / piso</th><th>Centro de custo</th><th class="num">OS abertas</th><th>Unidade</th><th></th></tr></thead>
    <tbody>
    @forelse ($locais as $l)
      <tr @class(['suave' => ! $l->ativo])>
        <td><strong>{{ $l->codigo }}</strong></td>
        <td>{{ $l->nome }}@if (! $l->ativo) <small>(inativo)</small>@endif</td>
        <td>{{ $l->tipo }}</td>
        <td>{{ $l->edificacao?->nome }}@if ($l->edificacao?->planta) <small class="suave">· {{ $l->edificacao->planta->nome }}</small>@endif</td>
        <td>{{ $l->andar }}</td>
        <td>{{ $l->centro_custo }}</td>
        <td class="num">{{ $l->os_abertas ?: '—' }}</td>
        <td><span class="etiqueta unidade-{{ $l->unidade }}">{{ $l->rotuloUnidade() }}</span></td>
        <td class="acoes-linha">
          <a class="botao pequeno secundario" href="{{ route('os.cadastros.locais.edit', $l) }}">Editar</a>
          @if ($podeAbrirSs && $l->ativo)
            <a class="botao pequeno secundario" href="{{ route('os.solicitacoes.create', ['local' => $l->id]) }}">Abrir SS</a>
          @endif
        </td>
      </tr>
    @empty
      <tr><td colspan="9" class="suave">Nenhum local encontrado.</td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
  {{ $locais->links('partials.paginacao') }}
</section>
@endsection
