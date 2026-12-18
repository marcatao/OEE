@extends('layouts.portal')

@section('titulo', $grupo->exists ? 'Editar grupo' : 'Novo grupo')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Segurança › <a href="{{ route('cadastros.grupos.index') }}">Grupos</a></p>
  <h1>{{ $grupo->exists ? $grupo->nome : 'Novo grupo' }} @if ($grupo->doEntra())<span class="etiqueta">Entra ID</span>@endif</h1>
  @if ($grupo->doEntra())
    <p class="suave">Grupo de segurança do Entra ID: o nome, a descrição e os <strong>membros</strong> são mantidos no Entra
      (inclusão e exclusão lá). Aqui você escolhe as <strong>páginas</strong>, os <strong>perfis</strong> que o grupo dá e se ele vale.</p>
  @endif

  @if ($errors->any())<p class="aviso erro" role="alert">{{ $errors->first() }}</p>@endif

  <form method="post" class="formulario-vertical"
        action="{{ $grupo->exists ? route('cadastros.grupos.update', $grupo) : route('cadastros.grupos.store') }}">
    @csrf
    @if ($grupo->exists) @method('put') @endif

    <div class="campos">
      <label>Nome
        <input name="nome" required maxlength="80" value="{{ old('nome', $grupo->nome) }}" placeholder="Ex.: Supervisores da Linha 1" @readonly($grupo->doEntra())>
      </label>
      <label class="duplo">Descrição
        <input name="descricao" maxlength="300" value="{{ old('descricao', $grupo->descricao) }}" @readonly($grupo->doEntra())>
      </label>
    </div>

    <fieldset class="opcoes-linha">
      <legend>Situação</legend>
      <label class="opcao"><input type="radio" name="ativo" value="1" @checked(old('ativo', (int) $grupo->ativo) == 1)> <span>Ativo</span></label>
      <label class="opcao"><input type="radio" name="ativo" value="0" @checked(old('ativo', (int) $grupo->ativo) == 0)> <span>Inativo <small>os membros perdem as páginas e os perfis deste grupo</small></span></label>
    </fieldset>

    <fieldset>
      <legend>Perfis que o grupo dá</legend>
      <p class="suave">Quem está no grupo recebe estes perfis (além dos marcados no próprio usuário). Ex.: gp_portaria → Portaria.
        Sem perfil marcado, o grupo só soma páginas a quem já tem perfil.</p>
      @php($perfisMarcados = old('perfis', \App\Support\PerfisLegados::expandir($grupo->perfisDoGrupo())))
      <div class="grade-opcoes largas">
      @foreach ($perfis as $valor => $perfil)
        {{-- Perfil antigo (legado): nunca aparece (pedido do usuário em 18/12/2026); salvar o grupo tira a marca antiga. --}}
        @continue(! empty($perfil['legado']))
        <label class="opcao"><input type="checkbox" name="perfis[]" value="{{ $valor }}" @checked(in_array($valor, $perfisMarcados, true))>
          <span><strong>{{ $perfil['rotulo'] }}</strong>@if ($valor === 'admin_tecnologia') <small class="erro">dá acesso à Segurança</small>@endif<small>{{ $perfil['descricao'] }}</small></span></label>
      @endforeach
      </div>
    </fieldset>

    <fieldset>
      <legend>Permissões (páginas que os membros podem abrir)</legend>
      @php($marcadas = old('permissoes', $permissoes))
      <div class="grade-opcoes largas">
      @foreach ($catalogo as $chave => $rotulo)
        <label class="opcao"><input type="checkbox" name="permissoes[]" value="{{ $chave }}" @checked(in_array($chave, $marcadas))>
          <span>{{ $rotulo }} @include('partials.permissao-avisos')</span></label>
      @endforeach
      </div>
    </fieldset>

    <fieldset>
      <legend>Usuários do grupo</legend>
      @if ($grupo->doEntra())
        <p class="suave">Mantidos no Entra ID @if ($grupo->entra_sincronizado_em) (lidos @dataHora($grupo->entra_sincronizado_em))@endif.</p>
        <ul class="lista-simples">
        @forelse ($usuarios->whereIn('id', $membros) as $usuario)
          <li>{{ $usuario->nome }} <small class="suave">{{ $usuario->email }}@unless ($usuario->ativo) · bloqueado no portal @endunless</small></li>
        @empty
          <li class="suave">Nenhum membro com conta no portal.</li>
        @endforelse
        </ul>
      @else
        @php($marcados = array_map('intval', old('usuarios', $membros)))
        <div class="lista-marcar grade-opcoes">
        @forelse ($usuarios as $usuario)
          <label class="opcao">
            <input type="checkbox" name="usuarios[]" value="{{ $usuario->id }}" @checked(in_array($usuario->id, $marcados))>
            <span>{{ $usuario->nome }} <small>{{ $usuario->email }} · {{ $usuario->rotuloPerfilCurto() }}</small></span>
          </label>
        @empty
          <p class="suave">Nenhum usuário cadastrado ainda (eles aparecem após o primeiro login).</p>
        @endforelse
        </div>
      @endif
    </fieldset>

    <div class="acoes">
      <button class="botao" type="submit">Salvar</button>
      <a class="botao secundario" href="{{ route('cadastros.grupos.index') }}">Cancelar</a>
    </div>
  </form>
</section>
@endsection
