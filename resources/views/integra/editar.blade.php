@extends('layouts.portal')

@section('titulo', $post->rascunho() ? 'Nova postagem' : 'Editar postagem')

@section('conteudo')
@php
  $html = app(\App\Services\Integra\HtmlPostagem::class);
  $agendada = $post->agendada();
  $noAr = $post->noAr();
  $agora = now($fuso);
@endphp
<div class="integra-editor-tela">
  <p class="trilha"><a href="{{ route('integra.index') }}">Integra</a> › <a href="{{ route('integra.minhas') }}">Minhas postagens</a></p>
  <div class="titulo-com-acao">
    <h1>{{ $post->rascunho() ? 'Nova postagem' : 'Editar postagem' }}</h1>
    <span class="integra-salvo suave" data-salvo aria-live="polite">
      @if ($post->rascunho()) Rascunho: salvo automaticamente enquanto você escreve. @else Publicada: as alterações só valem ao clicar em "Salvar alterações". @endif
    </span>
  </div>
  @if ($agendada)
    <p class="texto-alerta"><strong>Agendada:</strong> entra no mural em @dataHora($post->portal->publicar_em). Até lá só você e os moderadores a veem.</p>
  @endif

  <form id="integra-editor" class="cartao integra-editor" method="post" action="{{ route('integra.salvar', $post->ID_POST) }}"
        data-editor data-rascunho="{{ $post->rascunho() ? '1' : '0' }}" data-csrf="{{ csrf_token() }}"
        data-imagens="{{ route('integra.imagens.enviar', $post->ID_POST) }}" data-previa="{{ route('integra.previa', $post->ID_POST) }}"
        data-publico="{{ route('integra.publico') }}" data-tags="{{ route('integra.tags.criar') }}">
    @csrf

    {{-- Tipo da postagem (21/12/2026): comum ou Cegonha (o antigo post da Intranet com a foto do bebê de um colaborador). --}}
    @php($ehCegonha = old('tipo', $cegonha ? 'cegonha' : 'comum') === 'cegonha')
    <fieldset class="integra-tipo">
      <legend>Tipo da postagem</legend>
      <label class="integra-tipo-opcao"><input type="radio" name="tipo" value="comum" @checked(! $ehCegonha) data-tipo-postagem>
        <span>@include('layouts.partials.icone', ['nome' => 'mensagem']) <strong>Postagem</strong><small>Texto, imagens e avisos</small></span></label>
      <label class="integra-tipo-opcao cegonha"><input type="radio" name="tipo" value="cegonha" @checked($ehCegonha) data-tipo-postagem>
        <span><span class="integra-tipo-emoji" aria-hidden="true">👶</span> <strong>Cegonha</strong><small>Chegou o bebê de um colaborador</small></span></label>
    </fieldset>

    <fieldset class="integra-cegonha-campos" data-cegonha-campos @unless ($ehCegonha) hidden @endunless>
      <legend>Dados da Cegonha</legend>
      <p class="suave integra-cegonha-ajuda">Vira o cartão animado da Cegonha no mural. A <strong>foto do bebê</strong> entra pelo botão
        <strong>Imagem</strong> do texto (a primeira imagem é a foto do cartão). O colaborador escolhido recebe no sino as
        curtidas e os comentários.</p>
      <div class="integra-cegonha-grade">
        <label>Nome do bebê
          <input type="text" name="cegonha_nome" maxlength="{{ \App\Services\Integra\CegonhaIntegra::NOME_MAX }}" data-rotulo="Nome do bebê"
                 value="{{ old('cegonha_nome', $cegonha?->nome_bebe) }}" placeholder="Ex.: Joaquim" @if ($ehCegonha) required @endif data-cegonha-obrigatorio></label>
        <label>Nascimento
          <input type="date" name="cegonha_nascimento" max="{{ $agora->format('Y-m-d') }}" data-rotulo="Nascimento"
                 value="{{ old('cegonha_nascimento', $cegonha?->nascimento?->format('Y-m-d')) }}" @if ($ehCegonha) required @endif data-cegonha-obrigatorio></label>
        <fieldset class="integra-cegonha-sexo">
          <legend>É</legend>
          @foreach (\App\Services\Integra\CegonhaIntegra::SEXOS as $valor => $rotulo)
            <label class="integra-opcao"><input type="radio" name="cegonha_sexo" value="{{ $valor }}" @checked(old('cegonha_sexo', $cegonha?->sexo ?? 'menino') === $valor)> {{ $rotulo }}</label>
          @endforeach
        </fieldset>
        <label class="integra-cegonha-colaborador">Colaborador (pai ou mãe)
          <select name="cegonha_usuario" data-busca data-rotulo="Colaborador" @if ($ehCegonha) required @endif data-cegonha-obrigatorio data-cegonha-colaborador>
            <option value="">Escolha…</option>
            @foreach ($colaboradores as $c)
              <option value="{{ $c->id }}" data-setor="{{ $c->setor ?: $c->departamento }}" @selected((int) old('cegonha_usuario', $cegonha?->usuario_id) === (int) $c->id)>
                {{ $c->nome }}{{ ($c->setor ?: $c->departamento) ? ' — '.($c->setor ?: $c->departamento) : '' }}</option>
            @endforeach
          </select></label>
        <fieldset class="integra-cegonha-sexo">
          <legend>O colaborador é</legend>
          @foreach (\App\Services\Integra\CegonhaIntegra::PARENTESCOS as $valor => $rotulo)
            <label class="integra-opcao"><input type="radio" name="cegonha_parentesco" value="{{ $valor }}" @checked(old('cegonha_parentesco', $cegonha?->parentesco ?? 'pai') === $valor)> {{ $rotulo }}</label>
          @endforeach
        </fieldset>
        <label>Setor <small class="suave">(vem do cadastro do colaborador)</small>
          <input type="text" name="cegonha_setor" maxlength="100" value="{{ old('cegonha_setor', $cegonha?->setor) }}" placeholder="Ex.: Vendas" data-cegonha-setor></label>
      </div>
    </fieldset>

    <label class="integra-campo">Título <small class="suave">(opcional, aparece em destaque no cartão)</small>
      <input type="text" name="titulo" maxlength="{{ \App\Services\Integra\PublicacaoIntegra::TITULO_MAX }}" value="{{ old('titulo', $post->portal?->titulo) }}"
             placeholder="Ex.: Confraternização de fim de ano"></label>

    <div class="integra-linha-campos">
      <div class="integra-campo">
        <label for="integra-tag">Assunto</label>
        <div class="integra-tag-linha">
          <select id="integra-tag" name="tag" required data-rotulo="Assunto">
            <option value="">Escolha…</option>
            @foreach ($tags as $tag)
              <option value="{{ $tag->ID_TAG }}" @selected((int) old('tag', $post->TAG) === (int) $tag->ID_TAG)>{{ trim($tag->NOME_TAG) }}</option>
            @endforeach
          </select>
          <details class="integra-nova-tag">
            <summary class="botao secundario">Novo assunto</summary>
            <div>
              <label class="visualmente-oculto" for="integra-nova-tag">Nome do novo assunto</label>
              <input id="integra-nova-tag" type="text" maxlength="{{ \App\Services\Integra\PublicacaoIntegra::TAG_MAX }}" placeholder="Nome do assunto" data-nova-tag>
              <button type="button" class="botao" data-criar-tag>Criar</button>
            </div>
          </details>
        </div>
      </div>

      <fieldset class="integra-campo integra-publico-campo">
        <legend>Quem vê</legend>
        <label class="integra-opcao"><input type="radio" name="publico" value="todos" @checked($todos) data-publico-modo> Todos</label>
        <label class="integra-opcao"><input type="radio" name="publico" value="grupos" @checked(! $todos) data-publico-modo> Só alguns grupos</label>
        <div data-publico-grupos @if ($todos) hidden @endif>
          @include('partials.escolha-multipla', [
            'nome' => 'grupos[]', 'titulo' => 'Grupos', 'vazio' => 'Nenhum grupo', 'busca' => 'Buscar grupo…',
            'semItens' => 'Nenhum grupo ativo.',
            'itens' => $grupos->map(fn ($g) => ['valor' => $g->id, 'nome' => $g->nome, 'detalhe' => $g->usuarios_count.' '.($g->usuarios_count === 1 ? 'pessoa' : 'pessoas'),
              'marcado' => in_array((int) $g->id, $marcados, true)])->all(),
          ])
        </div>
        <p class="suave integra-alcance" data-alcance>Vão ver: <strong data-alcance-total>{{ number_format($totalPublico, 0, ',', '.') }}</strong> <span data-alcance-rotulo>{{ $totalPublico === 1 ? 'pessoa' : 'pessoas' }}</span></p>
      </fieldset>
    </div>

    <div class="integra-campo">
      <span id="integra-texto-rotulo">Texto</span>
      <div class="integra-barra" role="toolbar" aria-label="Formatação do texto" aria-controls="integra-area">
        <button type="button" data-cmd="bold" title="Negrito (Ctrl+B)" aria-label="Negrito"><strong>N</strong></button>
        <button type="button" data-cmd="italic" title="Itálico (Ctrl+I)" aria-label="Itálico"><em>I</em></button>
        <button type="button" data-cmd="underline" title="Sublinhado (Ctrl+U)" aria-label="Sublinhado"><u>S</u></button>
        <span class="integra-barra-sep" aria-hidden="true"></span>
        <button type="button" data-bloco="h3" title="Subtítulo" aria-label="Subtítulo">T</button>
        <button type="button" data-bloco="p" title="Parágrafo normal" aria-label="Parágrafo normal">¶</button>
        <button type="button" data-cmd="insertUnorderedList" title="Lista com marcadores" aria-label="Lista com marcadores">•</button>
        <button type="button" data-cmd="insertOrderedList" title="Lista numerada" aria-label="Lista numerada">1.</button>
        <button type="button" data-bloco="blockquote" title="Citação" aria-label="Citação">“</button>
        <span class="integra-barra-sep" aria-hidden="true"></span>
        <button type="button" data-link title="Link" aria-label="Inserir link">Link</button>
        <button type="button" data-escolher-imagem title="Imagem (também dá para arrastar ou colar)" aria-label="Inserir imagem">Imagem</button>
        <button type="button" data-cmd="removeFormat" title="Limpar formatação" aria-label="Limpar formatação">Limpar</button>
        <input type="file" accept="image/jpeg,image/png,image/gif,image/webp" multiple hidden data-arquivo-imagem>
      </div>
      <div id="integra-area" class="integra-area integra-texto" contenteditable="true" role="textbox" aria-multiline="true"
           aria-labelledby="integra-texto-rotulo" data-area>{!! $html->limpar(old('mensagem', $post->MENSAGEM)) !!}</div>
      <input type="hidden" name="mensagem" value="" data-mensagem>
      <p class="suave"><small>Arraste ou cole imagens no texto. Elas são reduzidas automaticamente.</small></p>
    </div>

    <ul class="integra-pendencias texto-alerta" data-pendencias @if ($pendencias === []) hidden @endif>
      @foreach ($pendencias as $p)<li>{{ $p }}</li>@endforeach
    </ul>

    <div class="integra-acoes-editor">
      <button type="button" class="botao secundario" data-ver-previa>Pré-visualizar</button>
      @if ($noAr)
        <button type="submit" class="botao">Salvar alterações</button>
      @else
        <fieldset class="integra-quando">
          <legend class="visualmente-oculto">Quando publicar</legend>
          <label class="integra-opcao"><input type="radio" name="modo" value="agora" @checked(! $agendada)> Publicar agora</label>
          <label class="integra-opcao"><input type="radio" name="modo" value="agendar" @checked($agendada)> Agendar para</label>
          <input type="datetime-local" name="publicar_em" aria-label="Data e hora da publicação" min="{{ $agora->format('Y-m-d\TH:i') }}"
                 value="{{ $agendada ? $post->portal->publicar_em->setTimezone($fuso)->format('Y-m-d\TH:i') : '' }}" data-publicar-em>
        </fieldset>
        <button type="submit" class="botao" formaction="{{ route('integra.publicar', $post->ID_POST) }}" data-publicar>
          {{ $agendada ? 'Salvar agendamento' : 'Publicar' }}</button>
      @endif
    </div>
  </form>

  <section class="cartao integra-previa" data-previa-area hidden aria-label="Pré-visualização" tabindex="-1"></section>

  <div class="integra-acoes-extra">
    @if ($agendada)
      <form method="post" action="{{ route('integra.rascunho', $post->ID_POST) }}">
        @csrf
        <button class="botao secundario" type="submit">Cancelar agendamento (voltar para rascunho)</button>
      </form>
    @endif
    @if ($podeFixar)
      <form method="post" action="{{ route('integra.fixar', $post->ID_POST) }}" class="integra-fixar">
        @csrf
        <label>Fixar no topo do mural até
          <input type="date" name="fixado_ate" min="{{ $agora->format('Y-m-d') }}" value="{{ $post->fixada() ? $post->portal->fixado_ate->setTimezone($fuso)->format('Y-m-d') : '' }}"></label>
        <button class="botao secundario" type="submit">{{ $post->fixada() ? 'Alterar' : 'Fixar' }}</button>
        @if ($post->fixada())
          <button class="botao secundario" type="submit" name="fixado_ate" value="" formnovalidate>Desafixar</button>
        @endif
      </form>
    @endif
    <details class="integra-excluir-postagem">
      <summary class="botao secundario">@include('layouts.partials.icone', ['nome' => 'lixeira']) Excluir postagem</summary>
      <form method="post" action="{{ route('integra.excluir', $post->ID_POST) }}" onsubmit="return confirm('Excluir esta postagem? Ela sai do mural (fica guardada no histórico).')">
        @csrf
        @method('DELETE')
        <label>Motivo <small class="suave">(opcional)</small>
          <input type="text" name="motivo" maxlength="250"></label>
        <button class="botao perigo" type="submit">Excluir</button>
      </form>
    </details>
  </div>
</div>
<script src="{{ asset('oee/js/integra-editor.js') }}?v={{ @filemtime(public_path('js/integra-editor.js')) }}" defer></script>
@endsection
