@extends('layouts.portal')

@section('titulo', 'Minhas postagens')

@section('conteudo')
@php
  $rotulos = \App\Http\Controllers\PublicacaoIntegraController::SITUACOES;
@endphp
<section class="cartao">
  <p class="trilha"><a href="{{ route('integra.index') }}">Integra</a></p>
  <div class="titulo-com-acao">
    <h1>{{ $todas ? 'Postagens do mural' : 'Minhas postagens' }}</h1>
    <form method="post" action="{{ route('integra.criar') }}">
      @csrf
      <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'mais']) Nova postagem</button>
    </form>
  </div>

  <form method="get" action="{{ route('integra.minhas') }}" class="filtros" novalidate>
    @if ($moderador)
      <label>Postagens
        <select name="de">
          <option value="minhas" @selected(! $todas)>Só as minhas</option>
          <option value="todos" @selected($todas)>De todos (moderação)</option>
        </select></label>
    @endif
    <label>Situação
      <select name="situacao">
        @foreach ($rotulos as $valor => $rotulo)
          <option value="{{ $valor }}" @selected($situacao === $valor)>{{ $rotulo }}</option>
        @endforeach
      </select></label>
    <label>Buscar
      <input type="search" name="q" value="{{ $busca }}" maxlength="100" placeholder="Texto, título ou assunto"></label>
    <button class="botao secundario" type="submit">Filtrar</button>
    @if ($moderador)<a class="botao secundario" href="{{ route('integra.tags') }}">Assuntos (tags)</a>@endif
  </form>

  @if ($postagens->isEmpty())
    <p class="suave">Nenhuma postagem encontrada. @if (! $todas) Clique em "Nova postagem" para escrever a primeira. @endif</p>
  @else
    <div class="rolagem" tabindex="0" role="region" aria-label="Postagens">
    <table class="tabela integra-tabela">
      <thead><tr><th>Postagem</th>@if ($todas)<th>Autor</th>@endif<th>Situação</th><th>Assunto</th><th>Quem vê</th><th class="num">Curtidas</th><th class="num">Comentários</th><th class="num">Visualizações</th><th></th></tr></thead>
      <tbody>
      @foreach ($postagens as $post)
        @php
          $situacaoPost = $post->rascunho() ? 'Rascunho' : ($post->agendada() ? 'Agendada' : 'Publicada');
          $publico = $post->publicos->isEmpty() ? '—' : ($post->publicos->contains(fn ($p) => $p->grupo_id === null) ? 'Todos' : $post->publicos->map(fn ($p) => $p->grupo?->nome)->filter()->join(', '));
        @endphp
        <tr>
          <td>
            <a href="{{ $post->rascunho() ? route('integra.editar', $post->ID_POST) : route('integra.show', $post->ID_POST) }}">
              <strong>{{ $post->portal?->titulo ?: (\Illuminate\Support\Str::limit($texto->texto($post->MENSAGEM, 120), 80) ?: 'Sem texto') }}</strong></a>
            <br><small class="suave">
              @if ($post->agendada()) entra em @dataHora($post->portal->publicar_em)
              @elseif ($post->rascunho()) editado em @dataHora($post->DT_POST)
              @else publicada em @dataHora($post->DT_POST) @endif
              @if ($post->fixada()) · fixada @endif
              @if ($post->portal?->editado_em) · editada @endif
            </small>
          </td>
          @if ($todas)<td>{{ $post->autor?->nome ?? '—' }}</td>@endif
          <td><span @class(['etiqueta', 'integra-fixada' => $situacaoPost === 'Publicada'])>{{ $situacaoPost }}</span></td>
          <td>{{ $post->tag ? trim($post->tag->NOME_TAG) : '—' }}</td>
          <td>{{ $publico }}</td>
          <td class="num">{{ number_format($post->curtidas_count, 0, ',', '.') }}</td>
          <td class="num">{{ number_format($post->comentarios_count, 0, ',', '.') }}</td>
          <td class="num">{{ number_format($post->visualizacoes_count, 0, ',', '.') }}</td>
          <td><a class="botao secundario" href="{{ route('integra.editar', $post->ID_POST) }}">Editar</a></td>
        </tr>
      @endforeach
      </tbody>
    </table>
    </div>
    {{ $postagens->links('partials.paginacao') }}
  @endif
</section>
@endsection
