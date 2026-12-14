{{-- Resultado da busca do acervo (também devolvido sozinho em ?parcial=1, na busca ao digitar). --}}
@php($livros = $resultado['livros'])
<div class="bib-resultado-cabeca">
  <p id="bib-total" role="status">
    @if ($filtros['busca'] !== '')
      <strong>{{ number_format($resultado['total'], 0, ',', '.') }}</strong> {{ $resultado['total'] === 1 ? 'livro encontrado' : 'livros encontrados' }}
      para “{{ $filtros['busca'] }}”
    @else
      <strong>{{ number_format($resultado['total'], 0, ',', '.') }}</strong> {{ $resultado['total'] === 1 ? 'livro' : 'livros' }}
    @endif
  </p>
  @if ($filtros['busca'] !== '' || $filtros['categoria'] || $filtros['situacao'] !== 'todos')
    <a class="botao secundario pequeno" href="{{ route('biblioteca.index') }}" data-bib-limpar>Limpar busca</a>
  @endif
</div>

@if ($resultado['talvez'])
  <p class="bib-talvez">Nenhum livro tem todas as palavras. Mostrando os que têm <strong>alguma</strong> delas.</p>
@endif

@if ($livros->isEmpty())
  <div class="vazio">
    @include('layouts.partials.icone', ['nome' => 'livro'])
    <p><strong>Nenhum livro encontrado.</strong></p>
    <p>Tente outra palavra, só o sobrenome do autor ou tire os filtros.</p>
  </div>
@else
  <ul class="bib-grade">
    @foreach ($livros as $livro)
      @include('biblioteca._cartao-livro', ['livro' => $livro])
    @endforeach
  </ul>
  @include('partials.paginacao', ['paginator' => $livros])
@endif
