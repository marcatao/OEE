@extends('layouts.portal')

@section('titulo', 'Sugestões e melhorias')

@section('conteudo')
@use('App\Services\Sugestoes\SugestoesMelhorias', 'S')
@php($eu = auth()->user())
{{-- Sugestões e melhorias (pedido do usuário em 12/12/2026): qualquer pessoa envia e acompanha as suas; quem gerencia vê
     todas e responde (App\Services\Sugestoes\SugestoesMelhorias). --}}
<div class="sugestoes">
  <section class="cartao sug-topo" aria-labelledby="sug-titulo">
    <div class="sug-topo-texto">
      <span class="sug-topo-icone">@include('layouts.partials.icone', ['nome' => 'lampada'])</span>
      <div>
        <h1 id="sug-titulo">Sugestões e melhorias</h1>
        <p class="suave">Teve uma ideia, viu algo que pode ficar melhor ou encontrou um erro? Conte para a gente. Cada envio
          é lido pela equipe de Tecnologia e você recebe a resposta no sino.</p>
      </div>
    </div>

    <details class="sug-nova" @if ($abrirFormulario || $errors->any() || $lista->isEmpty() && ! $todas) open @endif>
      <summary class="botao">@include('layouts.partials.icone', ['nome' => 'mais']) Nova sugestão</summary>
      <form method="post" action="{{ route('sugestoes.store') }}" enctype="multipart/form-data" class="sug-form">
        @csrf
        <input type="hidden" name="pagina" value="{{ old('pagina', $pagina) }}">
        <fieldset class="sug-tipos sug-form-largo">
          <legend>O que você quer enviar?</legend>
          @foreach (S::TIPOS as $valor => $rotulo)
            <label class="sug-tipo">
              <input type="radio" name="tipo" value="{{ $valor }}" required data-rotulo="Tipo" @checked(old('tipo', 'sugestao') === $valor)>
              <span>{{ $rotulo }}</span>
            </label>
          @endforeach
        </fieldset>
        <label>Módulo
          <select name="modulo">
            <option value="">Escolha (opcional)</option>
            @foreach ($modulos as $chave => $nome)
              <option value="{{ $chave }}" @selected(old('modulo', $moduloPadrao) === $chave)>{{ $nome }}</option>
            @endforeach
          </select>
        </label>
        <label>Título
          <input type="text" name="titulo" maxlength="{{ S::TITULO_MAX }}" required value="{{ old('titulo') }}"
                 placeholder="Ex.: filtro por turno na Timeline">
        </label>
        <label class="sug-form-largo">Descreva a sua ideia
          <textarea name="descricao" rows="5" maxlength="{{ S::DESCRICAO_MAX }}" required data-rotulo="Descrição"
                    placeholder="O que acontece hoje, o que poderia ser diferente e como isso ajudaria no seu dia a dia.">{{ old('descricao') }}</textarea>
        </label>
        <label class="sug-form-largo">Imagem (opcional: um print da tela ajuda muito)
          <input type="file" name="imagem" accept="image/jpeg,image/png,image/gif,image/webp">
        </label>
        <div class="acoes sug-form-largo"><button class="botao" type="submit">Enviar</button></div>
      </form>
    </details>
  </section>

  <section class="cartao" aria-labelledby="sug-lista-titulo">
    <div class="titulo-com-acao">
      <h2 id="sug-lista-titulo">{{ $todas ? 'Todas as sugestões' : 'Minhas sugestões' }}</h2>
      @if ($gerencia)
        <nav class="sug-abas" aria-label="Quais sugestões">
          <a href="{{ route('sugestoes.index') }}" @if (! $todas) aria-current="page" @endif>Minhas</a>
          <a href="{{ route('sugestoes.index', ['ver' => 'todas']) }}" @if ($todas) aria-current="page" @endif>Todas</a>
        </nav>
      @endif
    </div>

    <ul class="sug-contagens" aria-label="Por situação">
      @foreach (S::SITUACOES as $valor => $rotulo)
        <li>
          <a href="{{ route('sugestoes.index', array_filter(['ver' => $todas ? 'todas' : null, 'situacao' => ($filtros['situacao'] ?? null) === $valor ? null : $valor])) }}"
             @class(['sug-contagem', 'ativo' => ($filtros['situacao'] ?? null) === $valor])>
            <strong>{{ $contagens[$valor] ?? 0 }}</strong><span>{{ $rotulo }}</span>
          </a>
        </li>
      @endforeach
    </ul>

    @if ($todas || $lista->total() > 5 || array_filter($filtros))
      <form method="get" action="{{ route('sugestoes.index') }}" class="filtros" novalidate>
        @if ($todas)<input type="hidden" name="ver" value="todas">@endif
        <label>Situação
          <select name="situacao">
            <option value="">Todas</option>
            @foreach (S::SITUACOES as $valor => $rotulo)
              <option value="{{ $valor }}" @selected(($filtros['situacao'] ?? '') === $valor)>{{ $rotulo }}</option>
            @endforeach
          </select></label>
        <label>Tipo
          <select name="tipo">
            <option value="">Todos</option>
            @foreach (S::TIPOS as $valor => $rotulo)
              <option value="{{ $valor }}" @selected(($filtros['tipo'] ?? '') === $valor)>{{ $rotulo }}</option>
            @endforeach
          </select></label>
        <label>Buscar
          <input type="search" name="busca" value="{{ $filtros['busca'] ?? '' }}" maxlength="100" placeholder="{{ $todas ? 'Título, texto ou pessoa' : 'Título ou texto' }}"></label>
        <button class="botao secundario" type="submit">Filtrar</button>
      </form>
    @endif

    @if ($lista->isEmpty())
      <p class="suave">{{ array_filter($filtros) ? 'Nenhuma sugestão com esses filtros.' : ($todas ? 'Ninguém enviou sugestões ainda.' : 'Você ainda não enviou sugestões. Clique em "Nova sugestão" para enviar a primeira.') }}</p>
    @else
      <ul class="sug-lista">
        @foreach ($lista as $s)
          @php($naoLida = (int) $s->usuario_id === (int) $eu->id && $s->respondido_em && (! $s->autor_leu_em || $s->autor_leu_em->lt($s->respondido_em)))
          <li>
            <a class="sug-item" href="{{ route('sugestoes.show', $s) }}">
              <span class="sug-item-topo">
                <span class="suave">{{ $s->numero() }} · {{ S::TIPOS[$s->tipo] ?? $s->tipo }}@if ($s->modulo) · {{ $modulos[$s->modulo] ?? $s->modulo }}@endif</span>
                <span class="etiqueta sug-{{ S::SELOS[$s->situacao] ?? 'neutro' }}">{{ S::SITUACOES[$s->situacao] ?? $s->situacao }}</span>
              </span>
              <strong class="sug-item-titulo">{{ $s->titulo }}</strong>
              <small class="suave">
                @if ($todas){{ $s->autor?->nome ?? '—' }} · @endif
                enviada @dataHora($s->criado_em)
                @if ($s->respondido_em) · respondida @dataHora($s->respondido_em) @endif
                @if ($naoLida)<span class="sug-nova-resposta">Nova resposta</span>@endif
              </small>
            </a>
          </li>
        @endforeach
      </ul>
      {{ $lista->links('partials.paginacao') }}
    @endif
  </section>
</div>
@endsection
