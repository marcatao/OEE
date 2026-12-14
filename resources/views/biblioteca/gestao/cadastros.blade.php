@extends('layouts.portal')

@section('titulo', $plural.' · Biblioteca')

@section('conteudo')
{{-- Cadastros de apoio da biblioteca (autores, editoras, categorias, localizações, doadores): só o nome; desativados, nunca excluídos.
     No cadastro do livro eles também nascem sozinhos ao digitar um nome novo. --}}
<div class="bib">
  @include('biblioteca._nav')
  <nav class="bib-subabas" aria-label="Cadastros">
    @foreach (\App\Services\Biblioteca\GestaoBiblioteca::APOIO as $chave => [, , $nomePlural])
      <a href="{{ route('biblioteca.gestao.cadastros', $chave) }}" @class(['ativo' => $chave === $tipo]) @if ($chave === $tipo) aria-current="page" @endif>{{ $nomePlural }}</a>
    @endforeach
  </nav>

  <section class="cartao">
    <div class="titulo-com-acao">
      <h1>{{ $plural }}</h1>
      <form method="get" class="filtros" role="search">
        <label>Buscar<input type="search" name="busca" value="{{ $busca }}"></label>
        <button class="botao secundario" type="submit">Buscar</button>
      </form>
    </div>

    <form method="post" action="{{ route('biblioteca.gestao.cadastros.salvar', $tipo) }}" class="filtros">
      @csrf
      <label>{{ $singular }} novo(a)
        <input type="text" name="nome" maxlength="200" required data-rotulo="Nome"></label>
      <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'mais']) Incluir</button>
    </form>

    <div class="rolagem" tabindex="0" role="region" aria-label="{{ $plural }}">
      <table class="tabela">
        <thead><tr><th>Nome</th><th class="num">Livros</th><th>Situação</th><th></th></tr></thead>
        <tbody>
          @forelse ($itens as $item)
            <tr>
              <td>
                <form method="post" action="{{ route('biblioteca.gestao.cadastros.salvar', $tipo) }}" class="bib-renomear">
                  @csrf
                  <input type="hidden" name="id" value="{{ $item->id }}">
                  <input type="hidden" name="ativo" value="{{ $item->ativo ? 1 : 0 }}">
                  <input type="text" name="nome" value="{{ $item->nome }}" maxlength="200" required aria-label="Nome de {{ $item->nome }}">
                  <button class="botao secundario pequeno" type="submit">Salvar</button>
                </form>
              </td>
              <td class="num">@if ($item->livros_count)<a href="{{ route('biblioteca.index', ['busca' => $item->nome]) }}">{{ $item->livros_count }}</a>@else 0 @endif</td>
              <td><span @class(['etiqueta', 'ok' => $item->ativo, 'suave' => ! $item->ativo])>{{ $item->ativo ? 'Ativo' : 'Desativado' }}</span></td>
              <td>
                <form method="post" action="{{ route('biblioteca.gestao.cadastros.salvar', $tipo) }}">
                  @csrf
                  <input type="hidden" name="id" value="{{ $item->id }}">
                  <input type="hidden" name="nome" value="{{ $item->nome }}">
                  <input type="hidden" name="ativo" value="{{ $item->ativo ? 0 : 1 }}">
                  <button class="botao secundario pequeno" type="submit">{{ $item->ativo ? 'Desativar' : 'Reativar' }}</button>
                </form>
              </td>
            </tr>
          @empty
            <tr><td colspan="4" class="suave">Nenhum cadastro.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
    @include('partials.paginacao', ['paginator' => $itens])
  </section>
</div>
@endsection
