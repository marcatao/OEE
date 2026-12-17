@extends('layouts.portal')

@section('titulo', 'Etapas da Ferramentaria')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Ferramentaria</p>
  <h1>Etapas</h1>
  <p class="suave">Etapas por onde passam os componentes das OS da Ferramentaria. Só as <strong>ativas</strong> aparecem na 2ª aprovação
    da SS e viram colunas no Painel TV, nesta ordem. A etapa desativada continua nos componentes que já a têm.</p>
  @include('manutencao._erros')

  <div class="rolagem" tabindex="0" role="region" aria-label="Etapas">
  <table class="tabela ferr-etapas">
    <thead><tr><th>Ordem</th><th>Nome</th><th>Situação</th><th class="num">Componentes nela</th>@if ($podeCadastrar)<th></th>@endif</tr></thead>
    <tbody>
    @forelse ($etapas as $e)
      <tr @class(['suave' => ! $e->ativo])>
        @if ($podeCadastrar)
          <td><input form="etapa-{{ $e->id }}" type="number" name="ordem" min="1" max="999" required value="{{ $e->ordem }}" class="ferr-ordem" aria-label="Ordem de {{ $e->nome }}"></td>
          <td><input form="etapa-{{ $e->id }}" name="nome" maxlength="60" required value="{{ $e->nome }}" style="text-transform:uppercase" aria-label="Nome da etapa"></td>
          <td><select form="etapa-{{ $e->id }}" name="ativo" aria-label="Situação de {{ $e->nome }}"><option value="1" @selected($e->ativo)>Ativa</option><option value="0" @selected(! $e->ativo)>Inativa</option></select></td>
        @else
          <td>{{ $e->ordem }}</td><td><strong>{{ $e->nome }}</strong></td>
          <td><span @class(['etiqueta', 'sinc-sucesso' => $e->ativo])>{{ $e->ativo ? 'Ativa' : 'Inativa' }}</span></td>
        @endif
        <td class="num">{{ $e->em_uso ?: '—' }}</td>
        @if ($podeCadastrar)
          <td class="acoes-linha"><form method="post" id="etapa-{{ $e->id }}" action="{{ route('ferramentaria.etapas.update', $e) }}">@csrf @method('put')
            <input type="hidden" name="unidade" value="{{ $e->unidade }}"><button class="botao pequeno secundario" type="submit">Salvar</button></form></td>
        @endif
      </tr>
    @empty
      <tr><td colspan="5" class="suave">Nenhuma etapa cadastrada.</td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
</section>

@if ($podeCadastrar)
<section class="cartao">
  <h2>Nova etapa</h2>
  <form method="post" action="{{ route('ferramentaria.etapas.store') }}" class="formulario-vertical">
    @csrf
    <div class="campos">
      <label>Ordem <input type="number" name="ordem" min="1" max="999" required value="{{ old('ordem', $proximaOrdem) }}"></label>
      <label class="largo">Nome <input name="nome" maxlength="60" required value="{{ old('nome') }}" style="text-transform:uppercase" placeholder="Ex.: POLIMENTO"></label>
      <label>Situação <select name="ativo"><option value="1">Ativa</option><option value="0">Inativa</option></select></label>
    </div>
    <div class="acoes"><button class="botao" type="submit">Incluir etapa</button></div>
  </form>
</section>
@endif
@endsection
