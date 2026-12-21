@extends('layouts.portal')

@section('titulo', 'Usuários')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Segurança</p>
  <h1>Usuários</h1>
  <p>Os usuários são cadastrados automaticamente no primeiro login pelo Entra ID e nascem <strong>sem acesso</strong>.
    Aqui você define o perfil, a situação e os grupos de cada um. Contas trazidas pelo botão abaixo (e pela agenda da
    Sincronização Entra ID) chegam <strong>inativas (bloqueadas)</strong>: para liberar, edite, marque <em>Ativo</em> e escolha os perfis
    — com "Espelhar a situação" ligado na Sincronização Entra ID, a situação segue a conta do Entra ID.</p>
  @include('cadastros._ultima-sincronizacao-entra')
  <form method="post" action="{{ route('cadastros.usuarios.importar-entra') }}" onsubmit="return confirm('Cadastrar, bloqueadas, todas as contas do Entra ID que ainda não estão no portal?')">
    @csrf
    <button class="botao secundario" type="submit">Importar usuários do Entra ID</button>
  </form>

  {{-- 18/12/2026 (pedido do usuário): informativo, não pendência — quem está sem perfil (nem próprio nem por grupo) usa
       as páginas públicas; só precisa de perfil quem vai usar um módulo de trabalho. --}}
  @if ($semPerfil)
    <p class="aviso info">
      <strong>{{ $semPerfil }} {{ $semPerfil == 1 ? 'usuário ativo está' : 'usuários ativos estão' }} sem perfil</strong>
      (nem próprio nem por grupo): {{ $semPerfil == 1 ? 'vê' : 'veem' }} só as páginas públicas, como Integra, Cardápio e
      Biblioteca. Dê um perfil apenas a quem precisa de um módulo de trabalho.
      <a href="{{ route('cadastros.usuarios.index', ['perfil' => 'sem_acesso', 'situacao' => 'ativo']) }}">Ver a lista</a>
    </p>
  @endif

  <form method="get" class="filtros" role="search">
    <label>Buscar<input type="search" name="busca" value="{{ request('busca') }}" placeholder="Nome, e-mail, centro de custo ou departamento"></label>
    <label>Perfil
      <select name="perfil">
        <option value="">Todos</option>
        @foreach ($perfis as $valor => $rotulo)
          <option value="{{ $valor }}" @selected(request('perfil') === $valor)>{{ $rotulo }}</option>
        @endforeach
      </select>
    </label>
    <label>Situação
      <select name="situacao">
        <option value="">Todas</option>
        <option value="ativo" @selected(request('situacao') === 'ativo')>Ativos</option>
        <option value="bloqueado" @selected(request('situacao') === 'bloqueado')>Inativos (bloqueados)</option>
      </select>
    </label>
    <label>Aplicativo
      <select name="app">
        <option value="">Todos</option>
        <option value="sim" @selected(request('app') === 'sim')>Permite mobile</option>
        <option value="nao" @selected(request('app') === 'nao')>Sem o aplicativo</option>
      </select>
    </label>
    <button class="botao" type="submit">Filtrar</button>
  </form>

  <div class="rolagem">
  <table class="tabela">
    <thead><tr><th>Nome</th><th>E-mail</th><th>Centro de custo</th><th>Departamento</th><th>Situação</th><th>Último login</th><th></th></tr></thead>
    <tbody>
    @forelse ($usuarios as $usuario)
      <tr>
        <td><span style="display:inline-flex;align-items:center;gap:.6rem">@include('partials.avatar', ['usuario' => $usuario]) <span>{{ $usuario->nome }}@if ($usuario->cargo)<br><small class="suave">{{ $usuario->cargo }}</small>@endif</span></span></td>
        <td>{{ $usuario->email }}@if ($usuario->usuario_protheus || $usuario->id_protheus)<br><small class="suave">Protheus: {{ $usuario->usuario_protheus ?? '-' }}@if ($usuario->id_protheus) (ID {{ $usuario->id_protheus }})@endif</small>@endif</td>
        <td class="quebra">{{ $usuario->centroCustoTexto() ?? '-' }}@if ($usuario->temCentroCustoManual()) <small class="suave">(manual)</small>@endif</td>
        <td class="quebra">{{ $usuario->departamento ?? '-' }}</td>
        <td>{{ $usuario->ativo ? 'Ativo' : 'Inativo' }}@if ($usuario->permite_app)<br><span class="etiqueta">Mobile</span>@endif</td>
        <td>@dataHora($usuario->ultimo_login_em)</td>
        <td><a class="botao pequeno" href="{{ route('cadastros.usuarios.edit', $usuario) }}">Editar</a></td>
      </tr>
    @empty
      <tr><td colspan="7">Nenhum usuário encontrado.</td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
  {{ $usuarios->links('partials.paginacao') }}
</section>
@endsection
