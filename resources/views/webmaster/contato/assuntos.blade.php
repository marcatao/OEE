@extends('layouts.portal')

@section('titulo', 'Webmaster › Assuntos do contato')

@section('conteudo')
@php($ids = $assuntos->pluck('id')->map(fn ($i) => (int) $i)->values()->all())
<div class="webmaster">
  @include('webmaster._abas-contato')
  @include('webmaster._aviso-smtp')

  <section class="cartao" aria-labelledby="wm-assuntos-titulo">
    <div class="titulo-com-acao">
      <div>
        <h2 id="wm-assuntos-titulo">Assuntos do formulário</h2>
        <p class="suave">Aparecem no site na ordem abaixo, no campo "Qual é o objetivo do contato?". As mudanças chegam ao site em até 5 minutos.</p>
      </div>
      @unless ($novo)
        <a class="botao" href="{{ route('webmaster.contato.assuntos', ['novo' => 1]) }}">@include('layouts.partials.icone', ['nome' => 'mais']) Novo assunto</a>
      @endunless
    </div>

    @if ($semDestino > 0)
      <p class="aviso alerta wm-aviso-inline" role="status">@include('layouts.partials.icone', ['nome' => 'alerta'])
        <span>{{ $semDestino === 1 ? '1 assunto no site está' : $semDestino.' assuntos no site estão' }} sem destinatário: as mensagens deles ficam só aqui no portal, ninguém recebe e-mail.</span></p>
    @endif

    @if ($novo)
      <div class="wm-painel-form" id="novo">
        <h3>Novo assunto</h3>
        @include('webmaster.contato._form-assunto', ['assunto' => null])
      </div>
    @endif

    @if ($assuntos->isEmpty())
      <div class="vazio">@include('layouts.partials.icone', ['nome' => 'legenda'])<p>Nenhum assunto. Sem assunto, o formulário de contato do site não pode ser enviado.</p></div>
    @else
      <ol class="wm-assuntos">
        @foreach ($assuntos as $i => $a)
          @php($edita = (int) $editar === (int) $a->id)
          <li id="assunto-{{ $a->id }}" @class(['wm-assunto', 'fora' => ! $a->ativo, 'editando' => $edita])>
            <div class="wm-assunto-linha">
              <div class="wm-ordem" role="group" aria-label="Ordem de {{ $a->nome }}">
                @foreach ([-1 => ['anterior', 'Subir'], 1 => ['seta', 'Descer']] as $passo => [$icone, $rotulo])
                  @php($alvo = $i + $passo)
                  @if ($alvo >= 0 && $alvo < count($ids))
                    @php($nova = $ids)
                    @php([$nova[$i], $nova[$alvo]] = [$nova[$alvo], $nova[$i]])
                    <form method="post" action="{{ route('webmaster.contato.assuntos.ordem') }}">
                      @csrf
                      @foreach ($nova as $id)<input type="hidden" name="ids[]" value="{{ $id }}">@endforeach
                      <button type="submit" class="wm-ordem-botao wm-ordem-{{ $passo < 0 ? 'subir' : 'descer' }}" aria-label="{{ $rotulo }} {{ $a->nome }}" title="{{ $rotulo }}">@include('layouts.partials.icone', ['nome' => $icone])</button>
                    </form>
                  @else
                    <span class="wm-ordem-botao" aria-hidden="true"></span>
                  @endif
                @endforeach
              </div>
              <div class="wm-assunto-texto">
                <p class="wm-assunto-nome"><strong>{{ $a->nome }}</strong>
                  @if ($a->ativo)<span class="etiqueta wm-ok">No site</span>@else<span class="etiqueta wm-neutro">Fora do site</span>@endif</p>
                @if ($a->descricao)<p class="suave">{{ $a->descricao }}</p>@endif
                <p class="wm-assunto-destinos">
                  @include('layouts.partials.icone', ['nome' => 'envelope'])
                  @if ($a->destinatarios->isEmpty())
                    <span class="wm-aviso-falha">Sem destinatário</span>
                  @else
                    <span>{{ $destinatarios->resumo($a->destinatarios) }}</span>
                  @endif
                </p>
              </div>
              <a class="wm-assunto-contagem" href="{{ route('webmaster.contato.mensagens', ['assunto' => $a->id]) }}" title="Ver as mensagens deste assunto">
                <strong>{{ $a->contatos_count }}</strong><span>{{ $a->contatos_count === 1 ? 'mensagem' : 'mensagens' }}</span>
              </a>
              <div class="acoes wm-assunto-acoes">
                @unless ($edita)
                  <a class="botao secundario pequeno" href="{{ route('webmaster.contato.assuntos', ['editar' => $a->id]) }}#assunto-{{ $a->id }}">Editar</a>
                @endunless
                <form method="post" action="{{ route('webmaster.contato.assuntos.alternar', $a) }}">
                  @csrf @method('PATCH')
                  <button class="botao secundario pequeno" type="submit">{{ $a->ativo ? 'Tirar do site' : 'Voltar ao site' }}</button>
                </form>
                <form method="post" action="{{ route('webmaster.contato.assuntos.excluir', $a) }}"
                      onsubmit="return confirm('Excluir o assunto &quot;{{ addslashes($a->nome) }}&quot;? Ele sai do site e desta lista; as {{ $a->contatos_count }} mensagens já recebidas continuam guardadas.')">
                  @csrf @method('DELETE')
                  <button class="botao perigo pequeno" type="submit" aria-label="Excluir {{ $a->nome }}">@include('layouts.partials.icone', ['nome' => 'lixeira'])</button>
                </form>
              </div>
            </div>
            @if ($edita)
              <div class="wm-painel-form">
                @include('webmaster.contato._form-assunto', ['assunto' => $a])
              </div>
            @endif
          </li>
        @endforeach
      </ol>
    @endif
  </section>
</div>
@endsection
