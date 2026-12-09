@extends('layouts.portal')

@section('titulo', $l->exists ? 'Local '.$l->codigo : 'Novo local')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Ordens de serviço › <a href="{{ route('os.cadastros.locais') }}">Locais</a></p>
  <div class="titulo-com-acao">
    <h1>{{ $l->exists ? $l->codigo.' — '.$l->nome : 'Novo local' }}</h1>
    @if ($l->exists && $l->ativo && $podeAbrirSs)
      <a class="botao secundario" href="{{ route('os.solicitacoes.create', ['local' => $l->id]) }}">Abrir SS para este local</a>
    @endif
  </div>
  @include('manutencao._erros')
  <form method="post" class="formulario-vertical" action="{{ $l->exists ? route('os.cadastros.locais.update', $l) : route('os.cadastros.locais.store') }}">
    @csrf
    @if ($l->exists) @method('put') @endif
    <div class="campos">
      @include('partials.campo-unidade', ['registro' => $l])
      <label>Código <input name="codigo" required maxlength="30" value="{{ old('codigo', $l->codigo) }}" style="text-transform:uppercase" placeholder="Ex.: BAN-RH"></label>
      <label class="largo">Nome <input name="nome" required maxlength="120" value="{{ old('nome', $l->nome) }}" placeholder="Ex.: Banheiro do RH"></label>
      <label>Tipo <input name="tipo" required maxlength="60" list="tipos-local" value="{{ old('tipo', $l->tipo) }}" placeholder="Ex.: Banheiro">
        <small>Escolha um da lista ou escreva um novo.</small></label>
      <datalist id="tipos-local">@foreach ($tipos as $t)<option value="{{ $t }}">@endforeach</datalist>
      <label>Edificação
        <select name="edificacao_id" data-busca="Buscar edificação…">
          <option value="">— sem edificação —</option>
          @foreach ($edificacoes as $e)
            <option value="{{ $e->id }}" @selected((int) old('edificacao_id', $l->edificacao_id) === (int) $e->id)>{{ $e->nome }}{{ $e->planta ? ' · '.$e->planta->nome : '' }}{{ $e->ativo ? '' : ' (inativa)' }}</option>
          @endforeach
        </select>
        <small>Planta › Edificação (cadastro de Plantas e linhas).</small></label>
      <label>Andar / piso <input name="andar" maxlength="30" value="{{ old('andar', $l->andar) }}" placeholder="Ex.: Térreo, 1º andar"></label>
      <label>Centro de custo
        <select name="centro_custo" data-busca="Buscar centro de custo por código ou nome…">
          <option value="">—</option>
          @foreach ($centros as $c)<option value="{{ $c->codigo() }}" @selected(old('centro_custo', trim((string) $l->centro_custo)) === $c->codigo())>{{ $c->codigo() }} — {{ $c->descricao() }}</option>@endforeach
        </select>
        <small>Sugerido na SS aberta para este local (quando não vem da máquina ou do ativo).</small></label>
      <label class="largo">Observação <input name="observacao" maxlength="500" value="{{ old('observacao', $l->observacao) }}"></label>
    </div>
    <fieldset class="opcoes-linha">
      <legend>Situação</legend>
      <label class="opcao"><input type="radio" name="ativo" value="1" required @checked(old('ativo', (int) $l->ativo) == 1)> <span>Ativo</span></label>
      <label class="opcao"><input type="radio" name="ativo" value="0" @checked(old('ativo', (int) $l->ativo) == 0)> <span>Inativo <small>desativado ou não existe mais; não aparece na SS</small></span></label>
    </fieldset>
    <div class="acoes">
      <button class="botao" type="submit">Salvar</button>
      <a class="botao secundario" href="{{ route('os.cadastros.locais') }}">Cancelar</a>
    </div>
  </form>
</section>

@if ($l->exists)
  <section class="cartao">
    <h2>Chamados deste local</h2>
    @if ($pendentes->isNotEmpty())
      <p>@foreach ($pendentes as $ss)<a href="{{ route('os.solicitacoes.show', $ss) }}">{{ $ss->numeroFormatado() }}</a> aguardando aprovação — {{ $ss->titulo }}@if (! $loop->last)<br>@endif @endforeach</p>
    @endif
    <div class="rolagem" tabindex="0" role="region" aria-label="Ordens de serviço do local">
    <table class="tabela">
      <thead><tr><th>OS</th><th>Título</th><th>Situação</th><th>Aberta em</th></tr></thead>
      <tbody>
      @forelse ($chamados as $os)
        <tr><td><a href="{{ route('os.ordens.show', $os) }}">{{ $os->numeroFormatado() }}</a></td><td>{{ $os->titulo }}</td>
          <td><span class="etiqueta os-{{ $os->status }}">{{ $os->rotuloStatus() }}</span></td><td>@dataHora($os->criado_em)</td></tr>
      @empty
        <tr><td colspan="4" class="suave">Nenhuma OS para este local ainda.</td></tr>
      @endforelse
      </tbody>
    </table>
    </div>
  </section>
@endif
@endsection
