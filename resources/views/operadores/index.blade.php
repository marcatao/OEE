@extends('layouts.portal')

@section('titulo', 'Operadores')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Produção › Cadastros</p>
  <div class="titulo-com-acao">
    <h1>Operadores</h1>
    @if ($podeEditar)
      <a class="botao" href="{{ route('operadores.create') }}">@include('layouts.partials.icone', ['nome' => 'mais']) Novo operador</a>
    @endif
  </div>
  <p class="suave">Usuários do portal que operam as máquinas. Só os operadores <strong>ativos</strong> daqui aparecem como operador
    responsável no apontamento de produção, e a responsabilidade termina sozinha no <strong>fim do turno</strong> do operador.
    No aplicativo, fora do turno (com 2 h de tolerância antes e depois) o acesso é encerrado, a não ser em dia de
    <strong>Hora extra (dia todo)</strong> no calendário.</p>
  <form method="get" class="filtros">
    <label>Buscar <input type="search" name="q" value="{{ $busca }}" placeholder="Nome ou matrícula"></label>
    @if (count($unidades) > 1)
      <label>Unidade
        <select name="unidade">
          <option value="">Todas as minhas</option>
          @foreach ($unidades as $un)<option value="{{ $un }}" @selected($unidade === $un)>{{ config('oee.unidades')[$un] ?? $un }}</option>@endforeach
        </select></label>
    @endif
    <button class="botao pequeno" type="submit">Filtrar</button>
  </form>
  <div class="rolagem" tabindex="0" role="region" aria-label="Lista de operadores">
  <table class="tabela">
    <thead><tr><th>Operador</th><th>Unidade</th><th>Matrícula</th><th>Calendário</th><th>Turnos</th><th>Situação</th>@if ($podeEditar)<th></th>@endif</tr></thead>
    <tbody>
    @forelse ($operadores as $o)
      <tr>
        <td>
          <span class="pessoa-linha">
            @if ($o->usuario)@include('partials.avatar', ['usuario' => $o->usuario])@endif
            <span><strong>{{ $o->nomeExibicao() }}</strong><br><small class="suave">{{ $o->usuario?->email }}{{ $o->usuario?->departamento ? ' · '.$o->usuario->departamento : '' }}</small>
              @if ($o->usuario && ! $o->usuario->temPerfil('operador'))<br><small class="aviso-texto">Sem o perfil Operador: não usa a função Máquinas do app.</small>@endif
            </span>
          </span>
        </td>
        <td><span class="etiqueta unidade-{{ $o->unidade }}">{{ $o->rotuloUnidade() }}</span></td>
        <td>{{ $o->matricula ?: '—' }}</td>
        <td>{{ $o->calendario ? $o->calendario->nome.' '.$o->calendario->ano : '—' }}</td>
        <td><small>{{ \App\Support\JornadaSemanal::textoTurnos(\App\Support\JornadaSemanal::turnos($o)) }}</small></td>
        <td><span class="etiqueta {{ $o->ativo ? 'situacao-online' : 'situacao-inativo' }}">{{ $o->ativo ? 'Ativo' : 'Inativo' }}</span></td>
        @if ($podeEditar)<td><a class="botao pequeno secundario" href="{{ route('operadores.edit', $o) }}">Editar</a></td>@endif
      </tr>
    @empty
      <tr><td colspan="7" class="suave">Nenhum operador cadastrado.</td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
</section>
@endsection
