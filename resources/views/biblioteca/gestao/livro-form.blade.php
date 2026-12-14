@extends('layouts.portal')

@section('titulo', ($livro->exists ? 'Editar livro' : 'Novo livro').' · Biblioteca')

@section('conteudo')
{{-- Cadastro do livro (Gestão de RH). Autor, editora, categoria, localização e doador: digite o nome (a lista sugere os
     cadastrados; nome novo é cadastrado ao salvar). Capa: foto enviada, escolhida na busca da web ou, sem nenhuma, o portal
     tenta achar sozinho. Livro novo vira postagem no Integra. --}}
<div class="bib">
  @include('biblioteca._nav')
  <section class="cartao">
    <p class="trilha"><a href="{{ route('biblioteca.index') }}">Biblioteca</a>
      @if ($livro->exists) › <a href="{{ route('biblioteca.livro', $livro) }}">{{ $livro->titulo }}</a>@endif</p>
    <h1>{{ $livro->exists ? 'Editar livro' : 'Novo livro' }}</h1>

    <form method="post" enctype="multipart/form-data" class="bib-form" data-bib-form
          action="{{ $livro->exists ? route('biblioteca.gestao.livros.update', $livro) : route('biblioteca.gestao.livros.store') }}">
      @csrf
      @if ($livro->exists) @method('PUT') @endif

      <div class="bib-form-capa">
        <div class="bib-form-capa-previa" data-bib-previa>
          @if ($livro->exists)
            @include('biblioteca._capa', ['livro' => $livro, 'classe' => 'grande'])
          @else
            <span class="bib-capa bib-capa-gerada tom-1 grande"><strong>Capa</strong><small>envie uma foto ou busque na web</small></span>
          @endif
        </div>
        <label>Foto da capa
          <input type="file" name="capa" accept="image/jpeg,image/png,image/gif,image/webp" data-bib-arquivo>
        </label>
        <input type="hidden" name="capa_url" value="{{ old('capa_url') }}" data-bib-capa-url>
        @if ($buscaWeb)
          <button type="button" class="botao secundario" data-bib-buscar-web="{{ route('biblioteca.gestao.web') }}">
            @include('layouts.partials.icone', ['nome' => 'globo']) Buscar capa e dados na web</button>
          <small class="suave">Pelo título, autor ou ISBN (Google Books e Open Library). Escolha a opção certa: a capa e os campos vazios são preenchidos.</small>
        @endif
      </div>

      <div class="bib-form-campos">
        <div class="bib-web" data-bib-web hidden aria-live="polite"></div>

        <div class="bib-form-linha">
          <label class="bib-form-largo">Título
            <input type="text" name="titulo" maxlength="300" required value="{{ old('titulo', $livro->titulo) }}" data-bib-titulo autofocus></label>
          <label>Número do livro
            <input type="number" name="codigo" min="1" value="{{ old('codigo', $livro->codigo) }}" inputmode="numeric">
            <small class="suave">O da etiqueta. Vazio = o próximo.</small></label>
        </div>
        <label>Subtítulo
          <input type="text" name="subtitulo" maxlength="300" value="{{ old('subtitulo', $livro->subtitulo) }}"></label>

        <div class="bib-form-linha">
          <label>Autor
            <input type="text" name="autor" maxlength="200" list="lista-autores" value="{{ old('autor', $livro->autor?->nome) }}" data-bib-autor autocomplete="off"></label>
          <label>Editora
            <input type="text" name="editora" maxlength="200" list="lista-editoras" value="{{ old('editora', $livro->editora?->nome) }}" data-bib-editora autocomplete="off"></label>
          <label>Categoria
            <input type="text" name="categoria" maxlength="200" list="lista-categorias" value="{{ old('categoria', $livro->categoria?->nome) }}" autocomplete="off"></label>
        </div>
        <div class="bib-form-linha">
          <label>ISBN
            <input type="text" name="isbn" maxlength="20" value="{{ old('isbn', $livro->isbn) }}" inputmode="numeric" data-bib-isbn></label>
          <label>Ano
            <input type="number" name="ano" min="1400" max="{{ now()->year + 1 }}" value="{{ old('ano', $livro->ano) }}" data-bib-ano></label>
          <label>Páginas
            <input type="number" name="paginas" min="1" max="20000" value="{{ old('paginas', $livro->paginas) }}" data-bib-paginas></label>
        </div>
        <div class="bib-form-linha">
          <label>Localização (estante)
            <input type="text" name="localizacao" maxlength="200" list="lista-localizacoes" value="{{ old('localizacao', $livro->localizacao?->nome) }}" autocomplete="off"></label>
          <label>Doado por
            <input type="text" name="doador" maxlength="200" list="lista-doadores" value="{{ old('doador', $livro->doador?->nome) }}" autocomplete="off"></label>
        </div>
        <label>Sinopse
          <textarea name="sinopse" rows="6" maxlength="8000" data-bib-sinopse>{{ old('sinopse', $livro->sinopse) }}</textarea></label>

        @unless ($livro->exists)
          <label class="opcao bib-integra">
            <input type="checkbox" name="publicar_integra" value="1" @checked(old('publicar_integra', true))>
            <span><strong>Publicar “Livro novo na biblioteca” no Integra</strong> (com a capa, para todos; o sino avisa).</span>
          </label>
        @endunless

        <div class="acoes">
          <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'check']) {{ $livro->exists ? 'Salvar alterações' : 'Cadastrar livro' }}</button>
          <a class="botao secundario" href="{{ $livro->exists ? route('biblioteca.livro', $livro) : route('biblioteca.index') }}">Cancelar</a>
        </div>
      </div>
    </form>

    @foreach (\App\Services\Biblioteca\GestaoBiblioteca::APOIO as $tipo => $_)
      <datalist id="lista-{{ $tipo }}">
        @foreach (${'lista_'.$tipo} as $nome)<option value="{{ $nome }}"></option>@endforeach
      </datalist>
    @endforeach
  </section>
</div>
<script src="{{ asset('oee/js/biblioteca.js') }}?v={{ @filemtime(public_path('oee/js/biblioteca.js')) }}" defer></script>
@endsection
