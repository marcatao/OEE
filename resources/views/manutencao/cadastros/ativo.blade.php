@extends('layouts.portal')

@section('titulo', $a->exists ? 'Ativo '.$a->codigo : 'Novo ativo')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Ordens de serviço › <a href="{{ route('os.cadastros.ativos') }}">Ativos</a></p>
  <div class="titulo-com-acao">
    <h1>{{ $a->exists ? $a->codigo.' — '.$a->descricao : 'Novo ativo' }}</h1>
    @if ($a->exists && $a->ativo && $podeAbrirSs && in_array($a->unidade, [...\App\Support\RecursosChamado::unidadesDo('ativo'), 'ambos'], true))
      <a class="botao secundario" href="{{ route('os.solicitacoes.create', ['ativo' => $a->id]) }}">Abrir SS para este ativo</a>
    @endif
  </div>
  @include('manutencao._erros')
  <form method="post" class="formulario-vertical" action="{{ $a->exists ? route('os.cadastros.ativos.update', $a) : route('os.cadastros.ativos.store') }}">
    @csrf
    @if ($a->exists) @method('put') @endif
    <div class="campos">
      @include('partials.campo-unidade', ['registro' => $a])
      <label>Código / patrimônio <input name="codigo" required maxlength="30" value="{{ old('codigo', $a->codigo) }}" style="text-transform:uppercase" placeholder="Ex.: AC-01"></label>
      <label class="largo">Descrição <input name="descricao" required maxlength="150" value="{{ old('descricao', $a->descricao) }}" placeholder="Ex.: Ar-condicionado da sala de reunião"></label>
      <label>Tipo <input name="tipo" required maxlength="60" list="tipos-ativo" value="{{ old('tipo', $a->tipo) }}" placeholder="Ex.: Ar-condicionado">
        <small>Escolha um da lista ou escreva um novo.</small></label>
      <datalist id="tipos-ativo">@foreach ($tipos as $t)<option value="{{ $t }}">@endforeach</datalist>
      <label>Local
        <select name="local_id" data-busca="Buscar local por código, nome ou tipo…" data-rotulo="Local">
          <option value="">Sem local específico</option>
          @foreach ($locais as $lo)
            <option value="{{ $lo->id }}" @selected((int) old('local_id', $a->local_id) === (int) $lo->id)>{{ $lo->rotulo() }}{{ $lo->ativo ? '' : ' (inativo)' }}</option>
          @endforeach
        </select>
        @if (trim((string) $a->local) !== '')<small>Local antigo: <strong>{{ $a->local }}</strong> (texto livre, mantido até escolher um local cadastrado).</small>@else<small>Cadastro em Ordens de serviço › Locais.</small>@endif
      </label>
      <label>Centro de custo
        <select name="centro_custo" data-busca="Buscar centro de custo por código ou nome…">
          <option value="">—</option>
          @foreach ($centros as $c)<option value="{{ $c->codigo() }}" @selected(old('centro_custo', trim((string) $a->centro_custo)) === $c->codigo())>{{ $c->codigo() }} — {{ $c->descricao() }}</option>@endforeach
        </select>
        <small>Sugerido na SS aberta para este ativo.</small></label>
      <label>Marca / modelo <input name="marca_modelo" maxlength="100" value="{{ old('marca_modelo', $a->marca_modelo) }}"></label>
      <label>Nº de série <input name="numero_serie" maxlength="60" value="{{ old('numero_serie', $a->numero_serie) }}"></label>
      <label class="largo">Observação <input name="observacao" maxlength="500" value="{{ old('observacao', $a->observacao) }}"></label>
    </div>
    <fieldset class="opcoes-linha">
      <legend>Situação</legend>
      <label class="opcao"><input type="radio" name="ativo" value="1" required @checked(old('ativo', (int) $a->ativo) == 1)> <span>Ativo</span></label>
      <label class="opcao"><input type="radio" name="ativo" value="0" @checked(old('ativo', (int) $a->ativo) == 0)> <span>Inativo <small>desativado, retirado ou descartado; não aparece na SS</small></span></label>
    </fieldset>
    <div class="acoes">
      <button class="botao" type="submit">Salvar</button>
      <a class="botao secundario" href="{{ route('os.cadastros.ativos') }}">Cancelar</a>
    </div>
  </form>
</section>

@if ($a->exists)
  <section class="cartao">
    <h2>Chamados deste ativo</h2>
    @if ($pendentes->isNotEmpty())
      <p>@foreach ($pendentes as $ss)<a href="{{ route('os.solicitacoes.show', $ss) }}">{{ $ss->numeroFormatado() }}</a> aguardando aprovação — {{ $ss->titulo }}@if (! $loop->last)<br>@endif @endforeach</p>
    @endif
    <div class="rolagem" tabindex="0" role="region" aria-label="Ordens de serviço do ativo">
    <table class="tabela">
      <thead><tr><th>OS</th><th>Título</th><th>Situação</th><th>Aberta em</th></tr></thead>
      <tbody>
      @forelse ($chamados as $os)
        <tr><td><a href="{{ route('os.ordens.show', $os) }}">{{ $os->numeroFormatado() }}</a></td><td>{{ $os->titulo }}</td>
          <td><span class="etiqueta os-{{ $os->status }}">{{ $os->rotuloStatus() }}</span></td><td>@dataHora($os->criado_em)</td></tr>
      @empty
        <tr><td colspan="4" class="suave">Nenhuma OS para este ativo ainda.</td></tr>
      @endforelse
      </tbody>
    </table>
    </div>
  </section>
@endif
@endsection
