@extends('layouts.portal')

@section('titulo', $ss->exists ? 'Editar '.$ss->numeroFormatado() : 'Nova solicitação de serviço')

@use('App\Models\Manutencao\SolicitacaoServico')

@section('conteudo')
@php($autor = $ss->exists ? $ss->solicitante : auth()->user())
<section class="cartao">
  <p class="trilha">Ordens de serviço › <a href="{{ route('os.solicitacoes.index') }}">Solicitações</a></p>
  <div class="titulo-com-acao">
    <h1>{{ $ss->exists ? 'Editar '.$ss->numeroFormatado() : 'Nova solicitação de serviço' }}</h1>
    <span class="ss-autor">@if ($autor)@include('partials.avatar', ['usuario' => $autor])@endif
      <span><small class="suave">Solicitante</small><br><strong>{{ $autor?->nome }}</strong></span></span>
  </div>
  @include('manutencao._erros')

  <form method="post" class="formulario-vertical ss-form" action="{{ $ss->exists ? route('os.solicitacoes.update', $ss) : route('os.solicitacoes.store') }}" @unless ($ss->exists) enctype="multipart/form-data" @endunless>
    @csrf
    @if ($ss->exists) @method('put') @endif
    @include('manutencao.solicitacoes._campos')
    @unless ($ss->exists)
      {{-- Fotos e vídeos só na abertura (AnexosSolicitacao): na aprovação vão para as interações da OS. --}}
      <fieldset class="ss-etapa">
        <legend><span class="ss-passo" id="ss-passo-fotos">5</span> Fotos e vídeos (opcional)</legend>
        <p class="suave ss-ajuda">Até {{ \App\Services\Manutencao\AnexosSolicitacao::MAX_ARQUIVOS }} arquivos, somando no máximo
          {{ number_format(\App\Http\Controllers\Manutencao\InteracaoController::limiteKb() / 1024, 0, ',', '.') }} MB. As fotos são reduzidas no servidor para ocupar pouco espaço.</p>
        <input type="file" name="anexos[]" multiple accept="image/*,video/*" aria-label="Fotos e vídeos">
        @error('anexos')<p class="erro">{{ $message }}</p>@enderror
        @error('anexos.*')<p class="erro">{{ $message }}</p>@enderror
      </fieldset>
    @endunless

    <div class="acoes">
      <button class="botao" type="submit">{{ $ss->exists ? 'Salvar' : 'Enviar solicitação' }}</button>
      <a class="botao secundario" href="{{ $ss->exists ? route('os.solicitacoes.show', $ss) : route('os.solicitacoes.index') }}">Cancelar</a>
    </div>
  </form>
</section>
@endsection
