@extends('layouts.portal')

@section('titulo', $c->exists ? 'Componente '.$c->codigo : 'Novo componente')

@section('conteudo')
@php($ferr ??= false)
@php($rota = $ferr ? 'ferramentaria.componentes' : 'os.cadastros.componentes')
<section class="cartao">
  <p class="trilha">{{ $ferr ? 'Ferramentaria' : 'Ordens de serviço' }} › <a href="{{ route($rota) }}">Componentes</a></p>
  <h1>{{ $c->exists ? $c->codigo.' — '.$c->descricao : 'Novo componente' }}</h1>
  @include('manutencao._erros')
  <form method="post" class="formulario-vertical" action="{{ $c->exists ? route($rota.'.update', $c) : route($rota.'.store') }}">
    @csrf
    @if ($c->exists) @method('put') @endif
    <div class="campos">
      @include('partials.campo-unidade', ['registro' => $c])
      <label>Código <input name="codigo" required maxlength="30" value="{{ old('codigo', $c->codigo) }}" style="text-transform:uppercase" placeholder="Ex.: RED-INJ01"></label>
      <label class="largo">Descrição <input name="descricao" required maxlength="150" value="{{ old('descricao', $c->descricao) }}" placeholder="Ex.: Redutor da rosca da injetora 01"></label>
      <label>Máquina (opcional)
        <select name="maquina_id" data-busca="Buscar máquina pelo nome ou código…">
          <option value="">— nenhuma —</option>
          @foreach ($maquinas as $m)<option value="{{ $m->id }}" @selected((int) old('maquina_id', $c->maquina_id) === $m->id)>{{ $m->nome }} ({{ $m->codigo }}) {{ $m->ativo ? '(ativa)' : '(inativa)' }}</option>@endforeach
        </select>
        <small>A máquina de que este componente faz parte (da mesma unidade).</small></label>
      <label class="largo">Observação <input name="observacao" maxlength="500" value="{{ old('observacao', $c->observacao) }}"></label>
    </div>
    <fieldset class="opcoes-linha">
      <legend>Situação</legend>
      <label class="opcao"><input type="radio" name="ativo" value="1" required @checked(old('ativo', (int) $c->ativo) == 1)> <span>Ativo</span></label>
      <label class="opcao"><input type="radio" name="ativo" value="0" @checked(old('ativo', (int) $c->ativo) == 0)> <span>Inativo <small>não aparece para incluir nas OS</small></span></label>
    </fieldset>
    <div class="acoes">
      <button class="botao" type="submit">Salvar</button>
      <a class="botao secundario" href="{{ route($rota) }}">Cancelar</a>
    </div>
  </form>
</section>

@if ($c->exists)
  <section class="cartao">
    <h2>OS com este componente</h2>
    <div class="rolagem" tabindex="0" role="region" aria-label="OS com este componente">
    <table class="tabela">
      <thead><tr><th>OS</th><th>Título</th><th>Andamento</th><th>Situação</th><th>Prazo</th></tr></thead>
      <tbody>
      @forelse ($usos as $uso)
        <tr><td><a href="{{ route('os.ordens.show', $uso->ordem_servico_id) }}#componentes">{{ $uso->ordemServico?->numeroFormatado() }}</a></td>
          <td>{{ $uso->ordemServico?->titulo }}</td><td>{{ $uso->percentual }}%</td>
          <td><span class="etiqueta comp-{{ $uso->situacao }}">{{ $uso->rotuloSituacao() }}</span></td>
          <td>{{ $uso->prazo?->format('d/m/Y') ?? '—' }}</td></tr>
      @empty
        <tr><td colspan="5" class="suave">Este componente ainda não entrou em nenhuma OS.</td></tr>
      @endforelse
      </tbody>
    </table>
    </div>
  </section>
@endif
@endsection
