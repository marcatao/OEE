@extends('layouts.portal')

@section('titulo', $f->exists ? 'Ferramenta/molde '.$f->codigo : 'Nova ferramenta/molde')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Ferramentaria › <a href="{{ route('ferramentaria.ferramentas') }}">Ferramentas / moldes</a></p>
  <h1>{{ $f->exists ? $f->codigo.' — '.$f->descricao : 'Nova ferramenta/molde' }}</h1>
  @include('manutencao._erros')
  <form method="post" class="formulario-vertical" action="{{ $f->exists ? route('ferramentaria.ferramentas.update', $f) : route('ferramentaria.ferramentas.store') }}">
    @csrf
    @if ($f->exists) @method('put') @endif
    <div class="campos">
      @include('partials.campo-unidade', ['registro' => $f])
      <label>Código <input name="codigo" required maxlength="30" value="{{ old('codigo', $f->codigo) }}" style="text-transform:uppercase" placeholder="Ex.: MD-0142"></label>
      <label class="largo">Descrição <input name="descricao" required maxlength="150" value="{{ old('descricao', $f->descricao) }}" placeholder="Ex.: Molde tampa caixa 4x2"></label>
      <label class="largo">Observação <textarea name="observacao" rows="3" maxlength="500">{{ old('observacao', $f->observacao) }}</textarea></label>
    </div>
    <fieldset class="opcoes-linha">
      <legend>Situação</legend>
      <label class="opcao"><input type="radio" name="ativo" value="1" required @checked(old('ativo', (int) $f->ativo) == 1)> <span>Ativo</span></label>
      <label class="opcao"><input type="radio" name="ativo" value="0" @checked(old('ativo', (int) $f->ativo) == 0)> <span>Inativo <small>não aparece para abrir SS</small></span></label>
    </fieldset>
    <div class="acoes">
      <button class="botao" type="submit">Salvar</button>
      <a class="botao secundario" href="{{ route('ferramentaria.ferramentas') }}">Cancelar</a>
    </div>
  </form>
</section>

@if ($f->exists)
  <section class="cartao">
    <h2>OS desta ferramenta/molde</h2>
    <div class="rolagem" tabindex="0" role="region" aria-label="OS desta ferramenta/molde">
    <table class="tabela">
      <thead><tr><th>OS</th><th>Título</th><th>Situação</th><th>Prazo de entrega</th></tr></thead>
      <tbody>
      @forelse ($chamados as $os)
        <tr><td><a href="{{ route('os.ordens.show', $os) }}">{{ $os->numeroFormatado() }}</a></td><td>{{ $os->titulo }}</td>
          <td><span class="etiqueta os-{{ $os->status }}">{{ $os->rotuloStatusCurto() }}</span></td><td>{{ $os->prazo_entrega?->format('d/m/Y') ?? '—' }}</td></tr>
      @empty
        <tr><td colspan="4" class="suave">Nenhuma OS para esta ferramenta/molde.</td></tr>
      @endforelse
      </tbody>
    </table>
    </div>
  </section>
@endif
@endsection
