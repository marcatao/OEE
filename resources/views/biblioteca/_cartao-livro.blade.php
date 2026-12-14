{{-- Cartão do livro na lista do acervo. Parâmetro: $livro (com autor, categoria e emprestimoAberto). --}}
<li class="bib-cartao">
  <a href="{{ route('biblioteca.livro', $livro) }}" class="bib-cartao-link" aria-label="{{ $livro->titulo }}{{ $livro->autor ? ', de '.$livro->autor->nome : '' }} — {{ $livro->rotuloSituacao() }}">
    <span class="bib-cartao-capa">
      @include('biblioteca._capa', ['livro' => $livro])
      @include('biblioteca._situacao', ['livro' => $livro])
    </span>
    <span class="bib-cartao-texto">
      <strong class="bib-cartao-titulo">{{ $livro->tituloCompleto() }}</strong>
      <span class="bib-cartao-autor">{{ $livro->autor?->nome ?? 'Autor não informado' }}</span>
      <span class="bib-cartao-meta">
        @if ($livro->categoria)<span>{{ $livro->categoria->nome }}</span>@endif
        <span>Nº {{ $livro->codigoFormatado() }}</span>
        @if (($livro->fila ?? 0) > 0)<span class="bib-fila">{{ $livro->fila }} na fila</span>@endif
      </span>
    </span>
  </a>
</li>
