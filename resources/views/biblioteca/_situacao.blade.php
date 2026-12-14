{{-- Etiqueta da situação do livro (com `emprestimoAberto` carregado). --}}
@php($sit = $livro->situacao())
<span class="etiqueta bib-sit bib-sit-{{ $sit }}">
  @if ($sit === 'disponivel')
    Disponível
  @elseif ($sit === 'emprestado')
    Emprestado · volta {{ $livro->emprestimoAberto->devolucao_prevista->format('d/m') }}
  @elseif ($sit === 'atrasado')
    Emprestado · atrasado
  @else
    Indisponível
  @endif
</span>
