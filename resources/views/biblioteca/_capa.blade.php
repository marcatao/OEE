{{-- Capa do livro (biblioteca). Sem capa = capa "desenhada" com o título e o autor, na cor do tom do título.
     Parâmetros: $livro e, opcional, $classe (ex.: "grande"). --}}
@if ($livro->capa)
  <img class="bib-capa {{ $classe ?? '' }}" src="{{ route('biblioteca.capa', $livro) }}?v={{ $livro->atualizado_em?->timestamp }}"
       alt="Capa de {{ $livro->titulo }}" loading="lazy" decoding="async" @if (($classe ?? '') === 'grande') data-ampliar @endif>
@else
  <span class="bib-capa bib-capa-gerada tom-{{ (crc32((string) $livro->titulo) % 6) + 1 }} {{ $classe ?? '' }}" role="img"
        aria-label="Livro sem foto da capa: {{ $livro->titulo }}">
    <strong>{{ \Illuminate\Support\Str::limit($livro->titulo, 70) }}</strong>
    @if ($livro->autor)<small>{{ \Illuminate\Support\Str::limit($livro->autor->nome, 40) }}</small>@endif
  </span>
@endif
