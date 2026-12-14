@extends('layouts.portal')

@section('titulo', 'Currículo '.$c->numero())

@section('conteudo')
@use('App\Services\Site\TrabalheConosco', 'TC')
@php($fone = preg_replace('/\D/', '', (string) $c->telefone))
<div class="webmaster">
  <p class="trilha"><a href="{{ route('webmaster.trabalhe.curriculos') }}">Webmaster › Trabalhe conosco</a> › {{ $c->numero() }}</p>

  <div class="wm-detalhe">
    <div class="wm-detalhe-principal">
      <section class="cartao" aria-labelledby="wm-cv-titulo">
        <div class="wm-cabecalho">
          <div>
            <p class="suave wm-sobretitulo">{{ $c->numero() }} · {{ $c->vaga() }}@if ($c->area_interesse) · {{ $c->area_interesse }}@endif</p>
            <h1 id="wm-cv-titulo" class="wm-detalhe-titulo">{{ $c->nome }}</h1>
            <p class="suave">{{ $c->cidade }} · recebido @dataHora($c->recebido_em) ({{ \App\Support\UnidadePadraoTela::ha($c->recebido_em) }})</p>
          </div>
          <span class="etiqueta wm-{{ TC::SELOS[$c->situacao] ?? 'neutro' }}">{{ TC::SITUACOES[$c->situacao] ?? $c->situacao }}</span>
        </div>

        <ul class="wm-contatos-rapidos" aria-label="Falar com {{ $c->nome }}">
          <li><a class="botao secundario pequeno" href="mailto:{{ $c->email }}">@include('layouts.partials.icone', ['nome' => 'envelope']) {{ $c->email }}</a></li>
          <li><a class="botao secundario pequeno" href="tel:{{ $fone }}">@include('layouts.partials.icone', ['nome' => 'celular']) {{ $c->telefone }}</a></li>
          @if (strlen($fone) >= 10)
            <li><a class="botao secundario pequeno" href="https://wa.me/55{{ ltrim($fone, '0') }}" target="_blank" rel="noopener">@include('layouts.partials.icone', ['nome' => 'mensagem']) WhatsApp</a></li>
          @endif
          @if ($c->linkedin)
            <li><a class="botao secundario pequeno" href="{{ $c->linkedin }}" target="_blank" rel="noopener noreferrer">@include('layouts.partials.icone', ['nome' => 'perfil']) LinkedIn</a></li>
          @endif
        </ul>

        <div class="wm-arquivo">
          <span class="wm-arquivo-icone" aria-hidden="true">{{ strtoupper(pathinfo($c->arquivo_nome, PATHINFO_EXTENSION)) }}</span>
          <div class="wm-arquivo-texto">
            <strong>{{ $c->arquivo_nome }}</strong>
            <small class="suave">{{ TC::tamanho($c->arquivo_bytes) }}</small>
          </div>
          @if ($arquivoExiste)
            <div class="acoes">
              @if ($c->arquivo_tipo === 'application/pdf')
                <a class="botao secundario" href="{{ route('webmaster.trabalhe.curriculos.arquivo', ['curriculo' => $c, 'ver' => 1]) }}" target="_blank" rel="noopener">@include('layouts.partials.icone', ['nome' => 'olho']) Abrir</a>
              @endif
              <a class="botao" href="{{ route('webmaster.trabalhe.curriculos.arquivo', $c) }}">@include('layouts.partials.icone', ['nome' => 'movimento']) Baixar</a>
            </div>
          @else
            <span class="wm-aviso-falha">Arquivo não encontrado no servidor.</span>
          @endif
        </div>

        @if ($c->mensagem)
          <h2 class="wm-rotulo">Apresentação</h2>
          <div class="wm-mensagem">{!! nl2br(e($c->mensagem)) !!}</div>
        @endif
      </section>

      @include('webmaster._historico', ['eventos' => $c->eventos, 'rotaNota' => route('webmaster.trabalhe.curriculos.anotar', $c),
          'recebidoEm' => $c->recebido_em, 'aviso' => $c->aviso_enviado_em ? null : ($c->aviso_erro ?: 'Aviso por e-mail na fila.')])
    </div>

    <aside class="wm-detalhe-lado">
      <section class="cartao" aria-labelledby="wm-analise-titulo">
        <h2 id="wm-analise-titulo">Análise</h2>
        <form method="post" action="{{ route('webmaster.trabalhe.curriculos.atualizar', $c) }}" class="formulario-vertical wm-form-lado">
          @csrf @method('PATCH')
          <label>Situação
            <select name="situacao" required>
              @foreach (TC::SITUACOES as $valor => $rotulo)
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
          <dt>Vaga</dt>
          <dd>@if ($c->oportunidade && ! $c->oportunidade->excluido_em)<a href="{{ route('webmaster.trabalhe.oportunidades.edit', $c->oportunidade) }}">{{ $c->vaga() }}</a>@else{{ $c->vaga() }}@endif</dd>
          <dt>Aviso por e-mail</dt>
          <dd>@if ($c->aviso_enviado_em) Enviado @dataHora($c->aviso_enviado_em) @else <span class="wm-aviso-falha">{{ $c->aviso_erro ?: 'Na fila (sai em até 1 minuto)' }}</span> @endif</dd>
          <dt>Aberto pela 1ª vez</dt>
          <dd>@dataHora($c->lido_em)</dd>
          <dt>LGPD</dt>
          <dd>Consentimento para este processo e vagas futuras por até 90 dias (até {{ $c->recebido_em->copy()->addDays(90)->timezone(config('oee.fuso_exibicao'))->format('d/m/Y') }}).</dd>
          <dt>Origem</dt>
          <dd><span title="{{ $c->navegador }}">IP {{ $c->ip ?: '—' }}</span></dd>
        </dl>
      </section>
    </aside>
  </div>
</div>
@endsection
