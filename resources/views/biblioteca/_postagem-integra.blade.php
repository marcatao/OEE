{{-- Cartão da postagem automática "Livro novo na biblioteca" no Integra (16/12/2026, no molde do cartão dos
     aniversariantes): estante ao fundo, a luz de uma luminária sobre a capa — a referência sutil à Alumbra, que é luz e
     energia — e o símbolo da Alumbra discreto na assinatura. Poeira de luz animada, parada com prefers-reduced-motion.
     Parâmetros: $livro (com autor, editora, categoria) e $post. --}}
@php
  $bonito = app(\App\Services\Biblioteca\PostagensLivro::class);
  $disponivel = $livro->disponivel();
  $detalhes = collect([$bonito->bonito($livro->categoria?->nome), $bonito->bonito($livro->editora?->nome), $livro->ano])->filter();
  $tituloLivro = $bonito->bonito($livro->titulo);
  $subtitulo = $bonito->bonito($livro->subtitulo);
  $autor = $bonito->bonito($livro->autor?->nome);
@endphp
<div class="bib-post">
  {{-- Fundo: estante com lombadas (decorativa) --}}
  <svg class="bib-post-estante" viewBox="0 0 600 120" preserveAspectRatio="xMidYMax slice" aria-hidden="true" focusable="false">
    @php($larguras = [18, 12, 22, 14, 10, 20, 16, 12, 24, 14, 18, 10, 22, 16])
    @php($alturas = [92, 80, 100, 74, 88, 96, 70, 84, 98, 78, 90, 72, 94, 86, 76])
    @for ($i = 0, $x = 0; $x < 600; $i++)
      @php($l = $larguras[$i % 14])
      @php($a = $alturas[($i * 7) % 15])
      <rect class="t{{ ($i * 3) % 5 + 1 }}" x="{{ $x }}" y="{{ 116 - $a }}" width="{{ $l - 2 }}" height="{{ $a }}" rx="1.5"/>
      @php($x += $l)
    @endfor
    <rect class="prateleira" x="0" y="116" width="600" height="4"/>
  </svg>
  <span class="bib-post-luz" aria-hidden="true"></span>
  <span class="bib-post-poeira" aria-hidden="true">@for ($i = 1; $i <= 12; $i++)<i></i>@endfor</span>

  <div class="bib-post-conteudo">
    <a class="bib-post-capa" href="{{ route('biblioteca.livro', $livro) }}" title="Abrir {{ $livro->titulo }} na Biblioteca">
      <span class="bib-post-luminaria" aria-hidden="true"><i></i></span>
      @include('biblioteca._capa', ['livro' => $livro])
    </a>
    <div class="bib-post-texto">
      <p class="bib-post-chamada"><span aria-hidden="true">✦</span> Novidade na biblioteca</p>
      <p class="bib-post-titulo">{{ $tituloLivro }}</p>
      @if ($subtitulo)<p class="bib-post-subtitulo">{{ \Illuminate\Support\Str::limit($subtitulo, 110) }}</p>@endif
      @if ($autor)<p class="bib-post-autor">de <strong>{{ $autor }}</strong></p>@endif
      @if ($detalhes->isNotEmpty())
        <ul class="bib-post-detalhes">
          @foreach ($detalhes as $d)<li>{{ $d }}</li>@endforeach
        </ul>
      @endif
      <div class="bib-post-acoes">
        <a class="bib-post-botao" href="{{ route('biblioteca.livro', $livro) }}">{{ $disponivel ? 'Quero ler' : 'Entrar na fila' }}</a>
        <span @class(['bib-post-situacao', 'livre' => $disponivel])>{{ $disponivel ? 'Disponível agora' : $livro->rotuloSituacao() }}</span>
      </div>
    </div>
  </div>

  <p class="bib-post-assinatura">
    <img src="{{ asset('oee/img/alumbra-icone.svg') }}" alt="" width="18" height="18">
    Biblioteca Claudio Barberini · Livro nº {{ $livro->codigoFormatado() }}
  </p>
</div>
