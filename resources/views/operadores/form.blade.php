@extends('layouts.portal')

@section('titulo', $o->exists ? $o->nomeExibicao() : 'Novo operador')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Produção › <a href="{{ route('operadores.index') }}">Operadores</a></p>
  <h1>{{ $o->exists ? $o->nomeExibicao() : 'Novo operador' }}</h1>
  <p class="suave">O operador é um usuário do portal: nome, foto, e-mail e departamento vêm do login (Segurança › Usuários). Aqui
    ficam a unidade, o calendário e os turnos: a responsabilidade pela máquina acaba no fim do turno dele, e o aplicativo só abre
    dentro do turno (2 h antes e depois), a não ser em dia de <strong>Hora extra (dia todo)</strong> no calendário.</p>
  @include('manutencao._erros')

  <form method="post" class="formulario-vertical" action="{{ $o->exists ? route('operadores.update', $o) : route('operadores.store') }}">
    @csrf
    @if ($o->exists) @method('put') @endif

    <label>Usuário (login)
      <select name="usuario_id" data-busca="Buscar usuário por nome ou e-mail…" required data-rotulo="Usuário">
        <option value="">Escolha o usuário…</option>
        @foreach ($usuarios as $u)
          <option value="{{ $u->id }}" @selected((int) old('usuario_id', $o->usuario_id) === (int) $u->id)>{{ $u->nome }} — {{ $u->email }}{{ $u->departamento ? ' · '.$u->departamento : '' }}</option>
        @endforeach
      </select>
      <small>Não achou? A pessoa precisa entrar no portal uma vez com a conta Microsoft (ou ser importada do Entra ID).</small>
    </label>

    <div class="campos">
      @include('partials.campo-unidade', ['registro' => $o])
      <label>Matrícula <input name="matricula" maxlength="20" value="{{ old('matricula', $o->matricula) }}"></label>
      <label>Centro de custo
        <select name="centro_custo" data-busca><option value="">—</option>
          @foreach ($centros as $c)<option value="{{ $c->codigo() }}" @selected(old('centro_custo', trim((string) $o->centro_custo)) === $c->codigo())>{{ $c->codigo() }} — {{ $c->descricao() }}</option>@endforeach
        </select></label>
      <label>Calendário
        <select name="calendario_id" data-busca="Buscar calendário…">
          <option value="">— escolha —</option>
          @foreach ($calendarios as $c)<option value="{{ $c->id }}" @selected((int) old('calendario_id', $o->calendario_id) === (int) $c->id)>{{ $c->nome }} {{ $c->ano }} · {{ $c->rotuloUnidade() }}</option>@endforeach
        </select>
        <small>Obrigatório para ativar: dias úteis, feriados e dias de hora extra (Calendários).</small></label>
      <label>Intervalo (min) <input type="number" name="intervalo_min" min="0" max="600" required value="{{ old('intervalo_min', $o->intervalo_min) }}"></label>
    </div>
    @include('partials.turnos-semana', ['registro' => $o, 'rotuloHoras' => 'Horas de trabalho',
      'ajuda' => 'Turno 1 obrigatório no dia marcado; turnos 2 e 3 só se o operador trabalhar neles. Termina antes de começar = vira o dia (ex.: turno das 22:00 às 06:00). No fim do turno ele deixa de ser o operador responsável da máquina.'])
    <fieldset class="opcoes-linha">
      <legend>Situação</legend>
      <label class="opcao"><input type="radio" name="ativo" value="1" @checked(old('ativo', (int) $o->ativo) == 1)> <span>Ativo</span></label>
      <label class="opcao"><input type="radio" name="ativo" value="0" @checked(old('ativo', (int) $o->ativo) == 0)> <span>Inativo</span></label>
    </fieldset>
    <div class="acoes">
      <button class="botao" type="submit">Salvar</button>
      <a class="botao secundario" href="{{ route('operadores.index') }}">Cancelar</a>
    </div>
  </form>
</section>
@endsection
