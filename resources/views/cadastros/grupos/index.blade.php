@extends('layouts.portal')

@section('titulo', 'Grupos')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Segurança</p>
  <div class="titulo-com-acao">
    <h1>Grupos</h1>
    <div class="acoes">
      <form method="post" action="{{ route('cadastros.grupos.importar-entra') }}" onsubmit="this.querySelector('button').disabled = true">
        @csrf
        <button class="botao secundario" type="submit">@include('layouts.partials.icone', ['nome' => 'atualizar']) <span>Importar grupos do Entra ID</span></button>
      </form>
      <a class="botao" href="{{ route('cadastros.grupos.create') }}">Novo grupo</a>
    </div>
  </div>
  <p>Os grupos definem quais páginas e, se marcado, quais <strong>perfis</strong> os usuários recebem. Um usuário pode estar
    em vários grupos e recebe a soma deles.</p>
  <p class="suave">Grupos <strong>Entra ID</strong>: só grupos de segurança. Quem está no grupo é mantido no Entra ID
    (inclusão e exclusão lá); o portal copia ao clicar em "Importar grupos do Entra ID" e todo dia de madrugada. Aqui você
    escolhe as páginas, os perfis e se o grupo vale. Quem entra num grupo que dá perfil é desbloqueado no portal.</p>

  <div class="rolagem" tabindex="0" role="region" aria-label="Grupos">
  <table class="tabela">
    <thead><tr><th>Nome</th><th>Origem</th><th>Perfis que dá</th><th>Permissões</th><th class="num">Usuários</th><th>Situação</th><th></th></tr></thead>
    <tbody>
    @forelse ($grupos as $grupo)
      <tr>
        <td>{{ $grupo->nome }}@if ($grupo->descricao)<br><small class="suave">{{ $grupo->descricao }}</small>@endif</td>
        <td>@if ($grupo->doEntra())<span class="etiqueta">Entra ID</span>@if ($grupo->entra_sincronizado_em)<br><small class="suave">lido @dataHora($grupo->entra_sincronizado_em)</small>@endif
          @else Portal @endif</td>
        <td class="quebra">{{ collect($grupo->perfisDoGrupo())->map(fn ($p) => $perfis[$p]['rotulo'] ?? $p)->join(', ') ?: '—' }}</td>
        <td class="quebra">{{ collect($grupo->permissoes())->map(fn ($p) => $catalogo[$p] ?? $p)->join(', ') ?: 'Nenhuma' }}</td>
        <td class="num">{{ $grupo->usuarios_count }}</td>
        <td>{{ $grupo->ativo ? 'Ativo' : 'Inativo' }}</td>
        <td><a class="botao pequeno" href="{{ route('cadastros.grupos.edit', $grupo) }}">Editar</a></td>
      </tr>
    @empty
      <tr><td colspan="7">Nenhum grupo cadastrado ainda. Clique em "Importar grupos do Entra ID".</td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
</section>
@endsection
