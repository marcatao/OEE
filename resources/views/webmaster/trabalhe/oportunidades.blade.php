@extends('layouts.portal')

@section('titulo', 'Webmaster › Oportunidades')

@section('conteudo')
@use('App\Models\Site\Oportunidade', 'Op')
<div class="webmaster">
  @include('webmaster._abas-trabalhe')

  <div class="grade wm-resumo">
    <div class="kpi"><span class="wm-kpi-icone wm-ok">@include('layouts.partials.icone', ['nome' => 'globo'])</span>
      <div><span>No site agora</span><strong>{{ $noSite }}</strong><small>vagas visíveis</small></div></div>
    <div class="kpi"><span class="wm-kpi-icone wm-alerta">@include('layouts.partials.icone', ['nome' => 'apontamento'])</span>
      <div><span>Rascunhos</span><strong>{{ $contagens['rascunho'] ?? 0 }}</strong><small>ainda não publicados</small></div></div>
    <div class="kpi"><span class="wm-kpi-icone wm-neutro">@include('layouts.partials.icone', ['nome' => 'check'])</span>
      <div><span>Encerradas</span><strong>{{ $contagens['encerrada'] ?? 0 }}</strong><small>fora do site</small></div></div>
  </div>

  <section class="cartao" aria-labelledby="wm-banco-titulo">
    <details class="wm-banco" @if ($abrirBanco || $errors->has('emails')) open @endif>
      <summary>
        <span class="wm-banco-texto">
          <strong id="wm-banco-titulo">Banco de talentos</strong>
          <span class="suave">Currículos sem vaga (e de vagas sem destinatário próprio) vão para:
            @if ($banco->isEmpty())<span class="wm-aviso-falha">ninguém ainda</span>@else<strong>{{ $destinatarios->resumo($banco) }}</strong>@endif</span>
        </span>
        <span class="botao secundario pequeno">Alterar</span>
      </summary>
      <form method="post" action="{{ route('webmaster.trabalhe.banco') }}" class="wm-banco-form">
        @csrf @method('PUT')
        <div class="wm-destinos-grade">
          @include('partials.escolha-multipla', ['nome' => 'usuarios[]', 'titulo' => 'Usuários do portal', 'vazio' => 'Nenhum usuário',
              'itens' => $bancoItens, 'busca' => 'Buscar por nome ou e-mail…', 'semItens' => 'Nenhum usuário ativo com e-mail.'])
          <label class="wm-emails">Outros e-mails
            <textarea name="emails" rows="3" maxlength="3000" placeholder="selecao@alumbra.com.br">{{ old('emails', $bancoEmails) }}</textarea>
            <small>Um por linha ou separados por vírgula.</small>
          </label>
        </div>
        <div class="acoes"><button class="botao" type="submit">Gravar destinatários</button></div>
      </form>
    </details>
  </section>

  <section class="cartao" aria-labelledby="wm-vagas-titulo">
    <div class="titulo-com-acao">
      <h2 id="wm-vagas-titulo">Oportunidades</h2>
      <nav class="wm-filtro-pilulas" aria-label="Filtrar por situação">
        <a href="{{ route('webmaster.trabalhe.oportunidades') }}" @if (! $situacao) aria-current="page" @endif>Todas</a>
        @foreach (Op::SITUACOES as $valor => $rotulo)
          <a href="{{ route('webmaster.trabalhe.oportunidades', ['situacao' => $valor]) }}" @if ($situacao === $valor) aria-current="page" @endif>{{ $rotulo }}s</a>
        @endforeach
      </nav>
    </div>

    @if ($lista->isEmpty())
      <div class="vazio">
        @include('layouts.partials.icone', ['nome' => 'maleta'])
        <p>{{ $situacao ? 'Nenhuma oportunidade nesta situação.' : 'Nenhuma oportunidade cadastrada. Sem vagas, o site convida a pessoa a deixar o currículo no banco de talentos.' }}</p>
        @unless ($situacao)<a class="botao" href="{{ route('webmaster.trabalhe.oportunidades.create') }}">@include('layouts.partials.icone', ['nome' => 'mais']) Cadastrar a primeira</a>@endunless
      </div>
    @else
      <ul class="wm-vagas">
        @foreach ($lista as $o)
          <li @class(['wm-vaga', 'fora' => ! $o->noSite()])>
            <div class="wm-vaga-texto">
              <p class="wm-vaga-topo">
                <a class="wm-vaga-nome" href="{{ route('webmaster.trabalhe.oportunidades.edit', $o) }}">{{ $o->titulo }}</a>
                @if ($o->noSite())
                  <span class="etiqueta wm-ok">No site</span>
                @elseif ($o->vencida())
                  <span class="etiqueta wm-alerta">Prazo vencido</span>
                @else
                  <span class="etiqueta wm-{{ $o->situacao === 'rascunho' ? 'alerta' : 'neutro' }}">{{ Op::SITUACOES[$o->situacao] }}</span>
                @endif
              </p>
              <p class="wm-chips">
                @if ($o->area)<span class="wm-chip">{{ $o->area }}</span>@endif
                <span class="wm-chip">{{ $o->local }}</span>
                <span class="wm-chip">{{ $o->rotuloTipo() }}</span>
                <span class="wm-chip">{{ $o->rotuloModalidade() }}</span>
              </p>
              <p class="suave wm-vaga-info">
                @if ($o->publicada_em)Publicada @dataHora($o->publicada_em)@else Criada @dataHora($o->criado_em)@endif
                @if ($o->publicar_ate) · inscrições até {{ $o->publicar_ate->format('d/m/Y') }}@endif
                · currículos para {{ $o->destinatarios->isEmpty() ? 'o banco de talentos' : $destinatarios->resumo($o->destinatarios) }}
              </p>
            </div>
            <a class="wm-assunto-contagem" href="{{ route('webmaster.trabalhe.curriculos', ['vaga' => $o->id]) }}" title="Ver os currículos desta vaga">
              <strong>{{ $o->curriculos_count }}</strong><span>{{ $o->curriculos_count === 1 ? 'currículo' : 'currículos' }}</span>
              @if ($o->novos_count)<em>{{ $o->novos_count }} {{ $o->novos_count === 1 ? 'novo' : 'novos' }}</em>@endif
            </a>
            <div class="acoes wm-vaga-acoes">
              <a class="botao secundario pequeno" href="{{ route('webmaster.trabalhe.oportunidades.edit', $o) }}">Editar</a>
              @if ($o->situacao !== 'publicada' || $o->vencida())
                <form method="post" action="{{ route('webmaster.trabalhe.oportunidades.situacao', $o) }}">
                  @csrf @method('PATCH')<input type="hidden" name="situacao" value="publicada">
                  <button class="botao pequeno" type="submit">Publicar</button>
                </form>
              @endif
              @if ($o->situacao === 'publicada')
                <form method="post" action="{{ route('webmaster.trabalhe.oportunidades.situacao', $o) }}"
                      onsubmit="return confirm('Encerrar &quot;{{ addslashes($o->titulo) }}&quot;? A vaga sai do site; os currículos recebidos continuam.')">
                  @csrf @method('PATCH')<input type="hidden" name="situacao" value="encerrada">
                  <button class="botao secundario pequeno" type="submit">Encerrar</button>
                </form>
              @endif
              <form method="post" action="{{ route('webmaster.trabalhe.oportunidades.excluir', $o) }}"
                    onsubmit="return confirm('Excluir &quot;{{ addslashes($o->titulo) }}&quot;? Ela sai do site e desta lista; os {{ $o->curriculos_count }} currículos recebidos continuam guardados.')">
                @csrf @method('DELETE')
                <button class="botao perigo pequeno" type="submit" aria-label="Excluir {{ $o->titulo }}">@include('layouts.partials.icone', ['nome' => 'lixeira'])</button>
              </form>
            </div>
          </li>
        @endforeach
      </ul>
    @endif
  </section>
</div>
@endsection
