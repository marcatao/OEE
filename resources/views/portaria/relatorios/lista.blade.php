@extends('layouts.portal')

@section('titulo', $titulo)

@section('conteudo')
<section class="cartao">
  <p class="trilha">Portaria › Relatórios</p>
  <h1>{{ $titulo }}</h1>

  <form method="get" action="{{ route($rota) }}" class="filtros">
    <label>De <input type="date" name="de" value="{{ $de }}" required></label>
    <label>Até <input type="date" name="ate" value="{{ $ate }}" required></label>
    <label class="portaria-busca">Busca <input type="search" name="busca" value="{{ $busca }}" maxlength="50" placeholder="Nome, documento, placa, empresa…"></label>
    <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'filtro']) Filtrar</button>
    <a class="botao secundario" href="{{ route($rota, ['de' => $de, 'ate' => $ate, 'busca' => $busca, 'csv' => 1]) }}">Exportar CSV</a>
  </form>

  <p><strong>{{ number_format($registros->total(), 0, ',', '.') }}</strong> {{ $registros->total() === 1 ? 'registro' : 'registros' }}
    de {{ \Illuminate\Support\Carbon::parse($de)->format('d/m/Y') }} a {{ \Illuminate\Support\Carbon::parse($ate)->format('d/m/Y') }}.</p>

  @if ($linhas->isEmpty())
    <p class="suave">Nenhum registro no período.</p>
  @else
    <div class="rolagem" tabindex="0" role="region" aria-label="{{ $titulo }}">
    <table class="tabela">
      <thead><tr>@foreach ($colunas as $c)<th>{{ $c }}</th>@endforeach @if ($podeExcluirNota)<th></th>@endif</tr></thead>
      <tbody>
      @foreach ($linhas as $l)
        <tr>
          @foreach ($l['celulas'] as $celula)<td>{{ $celula }}</td>@endforeach
          @if ($podeExcluirNota)
            <td>
              @if ((int) $l['modelo']->STATUS !== 9)
                <form method="post" action="{{ route('portaria.notas.excluir', $l['modelo']->ID) }}" data-excluir-nota>
                  @csrf
                  <input type="hidden" name="motivo" value="">
                  <button class="botao perigo pequeno" type="submit">Excluir</button>
                </form>
              @endif
            </td>
          @endif
        </tr>
      @endforeach
      </tbody>
    </table>
    </div>
    {{ $registros->links('partials.paginacao') }}
  @endif
</section>

@if ($podeExcluirNota)
<script>
  // Excluir NF (só Administrador de Tecnologia): pede o motivo; a nota fica como "Excluída", nada é apagado.
  document.querySelectorAll('form[data-excluir-nota]').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      var motivo = prompt('Motivo da exclusão desta nota (ela fica como "Excluída"; nada é apagado):');
      if (!motivo || !motivo.trim()) { e.preventDefault(); return; }
      f.querySelector('input[name=motivo]').value = motivo.trim();
    });
  });
</script>
@endif
@endsection
