@extends('layouts.portal')

@section('titulo', 'Contato '.$c->numero())

@section('conteudo')
@use('App\Services\Site\ContatosSite', 'CS')
@php($fone = preg_replace('/\D/', '', (string) $c->telefone))
<div class="webmaster">
  <p class="trilha"><a href="{{ route('webmaster.contato.mensagens') }}">Webmaster › Contato</a> › {{ $c->numero() }}</p>

  <div class="wm-detalhe">
    <div class="wm-detalhe-principal">
      <section class="cartao" aria-labelledby="wm-msg-titulo">
        <div class="wm-cabecalho">
          <div>
            <p class="suave wm-sobretitulo">{{ $c->numero() }} · {{ $c->rotuloAssunto() }}@if ($c->perfil) · {{ $c->rotuloPerfil() }}@endif</p>
            <h1 id="wm-msg-titulo" class="wm-detalhe-titulo">{{ $c->nome }}</h1>
            <p class="suave">Recebida @dataHora($c->criado_em) ({{ \App\Support\UnidadePadraoTela::ha($c->criado_em) }})@if ($c->cidade) · {{ $c->cidade }}@endif</p>
          </div>
          <span class="etiqueta wm-{{ CS::SELOS[$c->situacao] ?? 'neutro' }}">{{ CS::SITUACOES[$c->situacao] ?? $c->situacao }}</span>
        </div>

        <ul class="wm-contatos-rapidos" aria-label="Falar com {{ $c->nome }}">
          <li><a class="botao secundario pequeno" href="mailto:{{ $c->email }}?subject={{ rawurlencode('Re: '.$c->rotuloAssunto().' — Alumbra') }}">@include('layouts.partials.icone', ['nome' => 'envelope']) {{ $c->email }}</a></li>
          @if ($c->telefone)
            <li><a class="botao secundario pequeno" href="tel:{{ $fone }}">@include('layouts.partials.icone', ['nome' => 'celular']) {{ $c->telefone }}</a></li>
            @if (strlen($fone) >= 10)
              <li><a class="botao secundario pequeno" href="https://wa.me/55{{ ltrim($fone, '0') }}" target="_blank" rel="noopener">@include('layouts.partials.icone', ['nome' => 'mensagem']) WhatsApp</a></li>
            @endif
          @endif
        </ul>

        <h2 class="wm-rotulo">Mensagem</h2>
        <div class="wm-mensagem">{!! nl2br(e($c->mensagem)) !!}</div>
      </section>

      <section class="cartao" aria-labelledby="wm-responder-titulo">
        <h2 id="wm-responder-titulo">Responder por e-mail</h2>
        @if ($smtpPronto)
          <p class="suave">Vai para <strong>{{ $c->email }}</strong> em nome da Alumbra, com a sua assinatura; a resposta do cliente
            chega no seu e-mail ({{ auth()->user()->email }}). O contato passa para "Respondido".</p>
          <form method="post" action="{{ route('webmaster.contato.mensagens.responder', $c) }}" class="wm-form-resposta"
                onsubmit="this.querySelector('[type=submit]').disabled = true">
            @csrf
            <textarea name="resposta" rows="7" maxlength="{{ CS::RESPOSTA_MAX }}" required data-rotulo="Resposta"
                      placeholder="Escreva a resposta para {{ $c->nome }}…">{{ old('resposta') }}</textarea>
            <div class="acoes"><button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'envelope']) Enviar resposta</button></div>
          </form>
        @else
          <p class="suave">O envio de e-mail ainda não está configurado (Segurança › SMTP). Responda pelo seu e-mail ou telefone e
            registre aqui no histórico.</p>
        @endif
      </section>

      @include('webmaster._historico', ['eventos' => $c->eventos, 'rotaNota' => route('webmaster.contato.mensagens.anotar', $c),
          'recebidoEm' => $c->criado_em, 'aviso' => $c->aviso_enviado_em ? null : ($c->aviso_erro ?: 'Aviso por e-mail na fila.')])
    </div>

    <aside class="wm-detalhe-lado">
      <section class="cartao" aria-labelledby="wm-atend-titulo">
        <h2 id="wm-atend-titulo">Atendimento</h2>
        <form method="post" action="{{ route('webmaster.contato.mensagens.atualizar', $c) }}" class="formulario-vertical wm-form-lado">
          @csrf @method('PATCH')
          <label>Situação
            <select name="situacao" required>
              @foreach (CS::SITUACOES as $valor => $rotulo)
                <option value="{{ $valor }}" @selected($c->situacao === $valor)>{{ $rotulo }}</option>
              @endforeach
            </select></label>
          <label>Responsável
            <select name="responsavel_id" data-busca="Buscar usuário…">
              <option value="">Sem responsável</option>
              @foreach ($usuarios as $u)
                <option value="{{ $u->id }}" @selected((int) $c->responsavel_id === (int) $u->id)>{{ $u->nome }}{{ (int) $u->id === (int) auth()->id() ? ' (eu)' : '' }}</option>
              @endforeach
            </select></label>
          <div class="acoes"><button class="botao" type="submit">Gravar</button></div>
        </form>
      </section>

      <section class="cartao wm-info" aria-labelledby="wm-info-titulo">
        <h2 id="wm-info-titulo">Detalhes</h2>
        <dl>
          <dt>Aviso por e-mail</dt>
          <dd>@if ($c->aviso_enviado_em) Enviado @dataHora($c->aviso_enviado_em) @else <span class="wm-aviso-falha">{{ $c->aviso_erro ?: 'Na fila (sai em até 1 minuto)' }}</span> @endif</dd>
          <dt>Destinatários do assunto</dt>
          <dd>{{ $destinos ?: 'Nenhum' }} @if ($c->assuntoCadastro && ! $c->assuntoCadastro->excluido_em)<a href="{{ route('webmaster.contato.assuntos', ['editar' => $c->assunto_id]) }}#assunto-{{ $c->assunto_id }}">alterar</a>@endif</dd>
          <dt>Aberta pela 1ª vez</dt>
          <dd>@dataHora($c->lido_em)</dd>
          @if ($c->pagina)<dt>Enviada da página</dt>
          <dd>{{ $c->pagina }}</dd>@endif
          <dt>Origem</dt>
          <dd><span title="{{ $c->navegador }}">IP {{ $c->ip ?: '—' }}</span></dd>
        </dl>
      </section>
    </aside>
  </div>
</div>
@endsection
