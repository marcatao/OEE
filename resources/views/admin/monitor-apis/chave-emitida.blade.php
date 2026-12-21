@extends('layouts.portal')

@section('titulo', 'Chave emitida')

@section('conteudo')
<section class="cartao">
  <p class="trilha"><a href="{{ route('admin.monitor-apis', ['aba' => 'chaves']) }}">Monitoramento de APIs</a></p>
  <h1>Chave emitida</h1>
  <p class="aviso" role="status"><strong>Copie agora.</strong> Este é o único momento em que a chave aparece: o portal guarda só o
    resumo (SHA-256). Se perder, revogue e emita outra.</p>
  <dl class="api-dados">
    <div><dt>API</dt><dd>{{ $api->nome }} ({{ $api->codigo }})</dd></div>
    <div><dt>Tipo</dt><dd>{{ $chave->tipo === 'consumo' ? 'Consumo' : 'Telemetria (da própria API)' }}</dd></div>
    <div><dt>Vale até</dt><dd>{{ $chave->expira_em ? $chave->expira_em->setTimezone(config('oee.fuso_exibicao'))->format('d/m/Y') : 'sem validade' }}</dd></div>
    <div><dt>Escopos</dt><dd>{{ $chave->escopos ?: 'todos' }}</dd></div>
  </dl>
  <label class="mon-chave">Chave
    <input type="text" readonly value="{{ $completa }}" onfocus="this.select()" spellcheck="false" aria-label="Chave completa"></label>
  <p><a class="botao" href="{{ route('admin.monitor-apis', ['aba' => 'chaves']) }}">Já copiei, voltar</a></p>
</section>
@endsection
