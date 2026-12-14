{{-- Abas da Biblioteca: o acervo para todos; a gestão só para quem gerencia (perfil Gestão de RH). --}}
@php($gere = app(\App\Services\Biblioteca\GestaoBiblioteca::class)->podeGerenciar(auth()->user()))
@if ($gere)
  <nav class="bib-abas" aria-label="Biblioteca">
    <a href="{{ route('biblioteca.index') }}" @class(['ativo' => request()->routeIs('biblioteca.index', 'biblioteca.livro')]) @if (request()->routeIs('biblioteca.index')) aria-current="page" @endif>
      @include('layouts.partials.icone', ['nome' => 'livro']) Acervo</a>
    <a href="{{ route('biblioteca.gestao.painel') }}" @class(['ativo' => request()->routeIs('biblioteca.gestao.painel')]) @if (request()->routeIs('biblioteca.gestao.painel')) aria-current="page" @endif>
      @include('layouts.partials.icone', ['nome' => 'painel']) Balcão</a>
    <a href="{{ route('biblioteca.gestao.emprestimos') }}" @class(['ativo' => request()->routeIs('biblioteca.gestao.emprestimos')]) @if (request()->routeIs('biblioteca.gestao.emprestimos')) aria-current="page" @endif>
      @include('layouts.partials.icone', ['nome' => 'historico']) Empréstimos</a>
    <a href="{{ route('biblioteca.gestao.livros.criar') }}" @class(['ativo' => request()->routeIs('biblioteca.gestao.livros.*')]) @if (request()->routeIs('biblioteca.gestao.livros.criar')) aria-current="page" @endif>
      @include('layouts.partials.icone', ['nome' => 'mais']) Novo livro</a>
    <a href="{{ route('biblioteca.gestao.cadastros', 'autores') }}" @class(['ativo' => request()->routeIs('biblioteca.gestao.cadastros*')]) @if (request()->routeIs('biblioteca.gestao.cadastros*')) aria-current="page" @endif>
      @include('layouts.partials.icone', ['nome' => 'engrenagem']) Cadastros</a>
  </nav>
@endif
