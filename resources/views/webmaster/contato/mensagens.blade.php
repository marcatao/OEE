@extends('layouts.portal')

@section('titulo', 'Webmaster › Contato')

@section('conteudo')
@use('App\Services\Site\ContatosSite', 'CS')
<div class="webmaster">
  @include('webmaster._abas-contato')
  @include('webmaster._aviso-smtp')

  <section class="cartao" aria-labelledby="wm-lista-titulo">
    <h2 id="wm-lista-titulo" class="wm-oculto">Mensagens recebidas</h2>
    <ul class="wm-contagens" aria-label="Mensagens por situação">
      @foreach (CS::SITUACOES as $valor => $rotulo)
        @php($ativo = ($filtros['situacao'] ?? '') === $valor)
        <li>
          <a href="{{ route('webmaster.contato.mensagens', array_filter(array_merge($filtros, ['situacao' => $ativo ? null : $valor, 'page' => null]))) }}"
             @class(['wm-contagem', 'wm-contagem-'.CS::SELOS[$valor], 'ativo' => $ativo])>
            <strong>{{ $contagens[$valor] ?? 0 }}</strong><span>{{ $rotulo }}</span>
          </a>
        </li>
      @endforeach
    </ul>

    <form method="get" action="{{ route('webmaster.contato.mensagens') }}" class="filtros wm-filtros" novalidate>
      @if (! empty($filtros['situacao']))<input type="hidden" name="situacao" value="{{ $filtros['situacao'] }}">@endif
      <label class="wm-filtro-busca">Buscar
        <input type="search" name="busca" value="{{ $filtros['busca'] ?? '' }}" maxlength="100" placeholder="Nome, e-mail, telefone, cidade ou texto"></label>
      <label>Assunto
        <select name="assunto">
          <option value="">Todos</option>
          @foreach ($assuntos as $a)
            <option value="{{ $a->id }}" @selected((string) ($filtros['assunto'] ?? '') === (string) $a->id)>{{ $a->nome }}{{ $a->excluido_em ? ' (excluído)' : '' }}</option>
          @endforeach
        </select></label>
      <label>Você é
        <select name="perfil">
          <option value="">Todos</option>
          @foreach (\App\Models\Site\ContatoSite::PERFIS as $valor => $rotulo)
            <option value="{{ $valor }}" @selected(($filtros['perfil'] ?? '') === $valor)>{{ \Illuminate\Support\Str::after($rotulo, 'Sou ') }}</option>
          @endforeach
        </select></label>
      <label>Responsável
        <select name="responsavel">
          <option value="">Todos</option>
          <option value="eu" @selected(($filtros['responsavel'] ?? '') === 'eu')>Comigo</option>
          <option value="sem" @selected(($filtros['responsavel'] ?? '') === 'sem')>Sem responsável</option>
        </select></label>
      <label>De <input type="date" name="de" value="{{ $filtros['de'] ?? '' }}"></label>
      <label>Até <input type="date" name="ate" value="{{ $filtros['ate'] ?? '' }}"></label>
      <div class="acoes">
        <button class="botao secundario" type="submit">@include('layouts.partials.icone', ['nome' => 'filtro']) Filtrar</button>
        @if (array_filter($filtros))<a class="botao secundario" href="{{ route('webmaster.contato.mensagens') }}">Limpar</a>@endif
      </div>
    </form>
    @if (empty($filtros['situacao']))<p class="suave wm-dica">Mostrando todas, menos as arquivadas. Clique numa situação acima para ver só ela.</p>@endif

    @if ($lista->isEmpty())
      <div class="vazio">
        @include('layouts.partials.icone', ['nome' => 'mensagem'])
        <p>{{ array_filter($filtros) ? 'Nenhuma mensagem com esses filtros.' : 'Nenhuma mensagem recebida pelo site ainda.' }}</p>
      </div>
    @else
      <ul class="wm-lista">
        @foreach ($lista as $c)
          <li>
            <a href="{{ route('webmaster.contato.mensagens.show', $c) }}" @class(['wm-item', 'wm-nao-lido' => ! $c->lido_em])>
              <span class="wm-item-principal">
                <span class="wm-item-nome">
                  @if (! $c->lido_em)<span class="wm-ponto-novo" title="Ainda não aberta"></span><span class="wm-oculto">Não lida:</span>@endif
                  <strong>{{ $c->nome }}</strong>
                  <span class="suave">{{ $c->email }}</span>
                </span>
                <span class="wm-item-resumo">{{ CS::resumoMensagem($c->mensagem) }}</span>
              </span>
              <span class="wm-item-meio">
                <span class="wm-chip">{{ $c->rotuloAssunto() }}</span>
                <small class="suave">{{ collect([$c->perfil ? \Illuminate\Support\Str::after($c->rotuloPerfil(), 'Sou ') : null, $c->cidade])->filter()->join(' · ') }}</small>
              </span>
              <span class="wm-item-fim">
                <span class="etiqueta wm-{{ CS::SELOS[$c->situacao] ?? 'neutro' }}">{{ CS::SITUACOES[$c->situacao] ?? $c->situacao }}</span>
                <small class="suave" title="@dataHora($c->criado_em)">{{ \App\Support\UnidadePadraoTela::ha($c->criado_em) }}</small>
                <small class="suave">{{ $c->responsavel?->nome ?? 'Sem responsável' }}</small>
                @if (! $c->aviso_enviado_em && $c->aviso_erro)<small class="wm-aviso-falha" title="{{ $c->aviso_erro }}">E-mail não enviado</small>@endif
              </span>
            </a>
          </li>
        @endforeach
      </ul>
      {{ $lista->links('partials.paginacao') }}
    @endif
  </section>
</div>
@endsection
