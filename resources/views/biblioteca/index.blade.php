@extends('layouts.portal')

@section('titulo', 'Biblioteca')

@section('conteudo')
{{-- Biblioteca (pedido do usuário em 14/12/2026): acervo para todos com a busca inteligente (App\Services\Biblioteca\BuscaAcervo),
     situação de cada livro, reservas e "Meus livros". A gestão (perfil Gestão de RH) tem as abas do balcão. --}}
<div class="bib">
  @include('biblioteca._nav')

  <section class="cartao bib-topo" aria-labelledby="bib-titulo">
    <div class="bib-topo-texto">
      <p class="trilha">{{ config('biblioteca.nome') }}</p>
      <h1 id="bib-titulo">Que livro você quer ler hoje?</h1>
      <p class="suave">Busque por título, autor, assunto, editora ou pelo número do livro. Não precisa de acento e pode errar uma letra.</p>
    </div>

    <form method="get" action="{{ route('biblioteca.index') }}" class="bib-busca" role="search" data-bib-busca="{{ route('biblioteca.index') }}">
      <label class="bib-busca-campo">
        <span class="visualmente-oculto">Buscar livros</span>
        @include('layouts.partials.icone', ['nome' => 'lupa'])
        <input type="search" name="busca" value="{{ $filtros['busca'] }}" placeholder="Ex.: liderança, Augusto Cury, 0123…"
               autocomplete="off" enterkeyhint="search" data-bib-campo aria-describedby="bib-total" maxlength="120">
        <kbd class="bib-atalho" title="Aperte / para buscar">/</kbd>
      </label>
      <div class="bib-filtros">
        <div class="bib-chips" role="radiogroup" aria-label="Situação">
          @foreach (\App\Services\Biblioteca\BuscaAcervo::FILTROS_SITUACAO + ($gerencia ? ['indisponiveis' => 'Fora do acervo'] : []) as $valor => $rotulo)
            <label class="bib-chip"><input type="radio" name="situacao" value="{{ $valor }}" @checked($filtros['situacao'] === $valor) data-bib-auto>
              <span>{{ $rotulo }}</span></label>
          @endforeach
        </div>
        <label>Categoria
          <select name="categoria" data-bib-auto>
            <option value="">Todas</option>
            @foreach ($categorias as $c)
              <option value="{{ $c['id'] }}" @selected((int) $filtros['categoria'] === $c['id'])>{{ $c['nome'] }} ({{ $c['total'] }})</option>
            @endforeach
          </select>
        </label>
        <label>Ordenar
          <select name="ordem" data-bib-auto>
            <option value="">Automático</option>
            @foreach (\App\Services\Biblioteca\BuscaAcervo::ORDENS as $valor => $rotulo)
              <option value="{{ $valor }}" @selected($filtros['ordem'] === $valor)>{{ $rotulo }}</option>
            @endforeach
          </select>
        </label>
        <noscript><button class="botao" type="submit">Buscar</button></noscript>
      </div>
    </form>

    <dl class="bib-numeros">
      <div><dt>No acervo</dt><dd>{{ number_format($numeros['acervo'], 0, ',', '.') }}</dd></div>
      <div class="ok"><dt>Disponíveis</dt><dd>{{ number_format($numeros['disponiveis'], 0, ',', '.') }}</dd></div>
      <div><dt>Emprestados</dt><dd>{{ number_format($numeros['emprestados'], 0, ',', '.') }}</dd></div>
      @if ($lidos > 0)<div><dt>Você já leu</dt><dd>{{ $lidos }}</dd></div>@endif
    </dl>
  </section>

  @if ($meusEmprestimos->isNotEmpty() || $minhasReservas->isNotEmpty())
    <section class="cartao bib-meus" aria-labelledby="bib-meus-titulo">
      <h2 id="bib-meus-titulo">Meus livros</h2>
      <ul class="bib-meus-lista">
        @foreach ($meusEmprestimos as $e)
          @php($faltam = $e->diasParaDevolver())
          <li @class(['bib-meu', 'atrasado' => $faltam < 0, 'perto' => $faltam >= 0 && $faltam <= \App\Services\Biblioteca\RegrasBiblioteca::DIAS_AVISO_DEVOLUCAO])>
            <a href="{{ route('biblioteca.livro', $e->livro) }}">@include('biblioteca._capa', ['livro' => $e->livro, 'classe' => 'mini'])</a>
            <div>
              <a href="{{ route('biblioteca.livro', $e->livro) }}"><strong>{{ $e->livro->titulo }}</strong></a>
              <span class="bib-prazo">
                @if ($faltam < 0)
                  Atrasado há {{ -$faltam }} {{ -$faltam === 1 ? 'dia' : 'dias' }} — devolva ao RH
                @elseif ($faltam === 0)
                  Devolva hoje
                @else
                  Devolver até {{ $e->devolucao_prevista->format('d/m') }} (faltam {{ $faltam }} {{ $faltam === 1 ? 'dia' : 'dias' }})
                @endif
              </span>
            </div>
          </li>
        @endforeach
        @foreach ($minhasReservas as $r)
          <li class="bib-meu reserva">
            <a href="{{ route('biblioteca.livro', $r->livro) }}">@include('biblioteca._capa', ['livro' => $r->livro, 'classe' => 'mini'])</a>
            <div>
              <a href="{{ route('biblioteca.livro', $r->livro) }}"><strong>{{ $r->livro->titulo }}</strong></a>
              <span class="bib-prazo">Reservado · {{ $r->livro->disponivel() ? 'disponível: retire com o RH' : 'aguardando a devolução' }}</span>
            </div>
          </li>
        @endforeach
      </ul>
    </section>
  @endif

  @if ($novidades->isNotEmpty())
    <section class="bib-novidades" aria-labelledby="bib-novos-titulo">
      <h2 id="bib-novos-titulo">Chegaram por último</h2>
      <ul class="bib-faixa" tabindex="0" role="region" aria-label="Livros que chegaram por último">
        @foreach ($novidades as $livro)
          <li><a href="{{ route('biblioteca.livro', $livro) }}" title="{{ $livro->titulo }}">
            @include('biblioteca._capa', ['livro' => $livro])
            <span>{{ \Illuminate\Support\Str::limit($livro->titulo, 40) }}</span></a></li>
        @endforeach
      </ul>
    </section>
  @endif

  <section class="bib-resultados" data-bib-resultado aria-live="polite">
    @include('biblioteca._resultados')
  </section>

  <p class="suave bib-regras">@include('layouts.partials.icone', ['nome' => 'relogio']) {{ $regras }} Para pegar um livro, reserve aqui e retire com a Gestão de RH.</p>
</div>
<script src="{{ asset('oee/js/biblioteca.js') }}?v={{ @filemtime(public_path('oee/js/biblioteca.js')) }}" defer></script>
@endsection
