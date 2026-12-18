@extends('layouts.portal')

@section('titulo', 'Grupos')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Segurança</p>
  <div class="titulo-com-acao">
    <h1>Grupos</h1>
    <div class="acoes">
      <form method="post" action="{{ route('cadastros.grupos.importar-entra') }}" data-importar-grupos-entra>
        @csrf
        <button class="botao secundario" type="submit">@include('layouts.partials.icone', ['nome' => 'atualizar'])
          <span>{{ $emAndamento ? 'Continuar a importação do Entra ID' : 'Importar grupos do Entra ID' }}</span></button>
      </form>
      <a class="botao" href="{{ route('cadastros.grupos.create') }}">Novo grupo</a>
    </div>
  </div>
  <p>Os grupos definem quais páginas e, se marcado, quais <strong>perfis</strong> os usuários recebem. Um usuário pode estar
    em vários grupos e recebe a soma deles.</p>
  <p class="suave">Grupos <strong>Entra ID</strong>: só grupos de segurança. Quem está no grupo é mantido no Entra ID
    (inclusão e exclusão lá); o portal copia ao clicar em "Importar grupos do Entra ID" e nos dias e horários da Sincronização Entra ID. Aqui você
    escolhe as páginas, os perfis e se o grupo vale. Quem entra num grupo que dá perfil é desbloqueado no portal.</p>
  @include('cadastros._ultima-sincronizacao-entra')
  @if ($emAndamento)
    <p class="texto-alerta">Há uma importação do Entra ID que não terminou (começou @dataHora($emAndamento['iniciado_em'])).
      O botão continua de onde ela parou; os grupos ainda não lidos ficaram como estavam.</p>
  @endif

  <div id="grupos-entra-progresso" class="sinc-progresso" aria-live="polite" hidden>
    <strong data-titulo>Importando do Entra ID…</strong>
    <progress max="1" value="0" style="display:block;width:100%;margin-top:.5rem" aria-label="Andamento da importação"></progress>
    <ul></ul>
  </div>

  <form method="get" class="filtros" role="search">
    <label>Buscar<input type="search" name="busca" value="{{ request('busca') }}" placeholder="Nome ou descrição do grupo"></label>
    @foreach ([
      'origem' => ['Origem', 'Todas'],
      'situacao' => ['Situação', 'Todas'],
      'perfis' => ['Perfis', 'Todos'],
      'permissoes' => ['Permissões', 'Todas'],
      'usuarios' => ['Usuários', 'Todos'],
    ] as $campo => [$rotulo, $todos])
      <label>{{ $rotulo }}
        <select name="{{ $campo }}">
          <option value="">{{ $todos }}</option>
          @foreach ($filtros[$campo] as $valor => $texto)
            <option value="{{ $valor }}" @selected(request($campo) === $valor)>{{ $texto }}</option>
          @endforeach
        </select>
      </label>
    @endforeach
    <button class="botao" type="submit">Filtrar</button>
    @if ($filtrando)<a class="botao secundario" href="{{ route('cadastros.grupos.index') }}">Limpar</a>@endif
  </form>
  <p class="suave">{{ $grupos->total() }} {{ $grupos->total() === 1 ? 'grupo' : 'grupos' }}{{ $filtrando ? ' encontrados' : '' }}.</p>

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
        <td class="quebra">{{ collect($permissoesDosGrupos[(int) $grupo->id] ?? [])->map(fn ($p) => $catalogo[$p] ?? $p)->join(', ') ?: 'Nenhuma' }}</td>
        <td class="num">{{ $grupo->usuarios_count }}</td>
        <td>{{ $grupo->ativo ? 'Ativo' : 'Inativo' }}</td>
        <td><a class="botao pequeno" href="{{ route('cadastros.grupos.edit', $grupo) }}">Editar</a></td>
      </tr>
    @empty
      <tr><td colspan="7">{{ $filtrando ? 'Nenhum grupo encontrado com esses filtros.' : 'Nenhum grupo cadastrado ainda. Clique em "Importar grupos do Entra ID".' }}</td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
  {{ $grupos->links('partials.paginacao') }}
</section>

<script>
(function () {
  var form = document.querySelector('form[data-importar-grupos-entra]');
  if (!form || !window.fetch) return;
  var painel = document.getElementById('grupos-entra-progresso');
  var titulo = painel.querySelector('[data-titulo]');
  var barra = painel.querySelector('progress');
  var lista = painel.querySelector('ul');
  var rodando = false;
  var numero = function (n) { return Number(n || 0).toLocaleString('pt-BR'); };
  var espera = function (ms) { return new Promise(function (ok) { setTimeout(ok, ms); }); };

  window.addEventListener('beforeunload', function (e) { if (rodando) { e.preventDefault(); e.returnValue = ''; } });

  // Uma etapa no servidor; tenta de novo se a rede ou o servidor falharem (a seguinte continua de onde parou).
  async function etapa(id, token) {
    for (var tentativa = 1; ; tentativa++) {
      try {
        var corpo = new FormData();
        corpo.append('_token', token);
        if (id) corpo.append('id', id);
        var r = await fetch(form.action, { method: 'POST', body: corpo, credentials: 'same-origin',
          headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        if (r.ok) return await r.json();
        if (r.status === 422) { var d = await r.json(); throw new Error(d.erro || 'A importação não pôde começar.'); }
        if (r.status === 419) throw new Error('A sessão expirou. Atualize a página e clique de novo (a importação continua de onde parou).');
        if (tentativa >= 4) throw new Error('O servidor respondeu ' + r.status + '. Clique de novo para continuar de onde parou.');
      } catch (e) {
        if (tentativa >= 4 || !/fetch|network|rede/i.test(e.message)) throw e;
      }
      await espera(3000 * tentativa);
    }
  }

  function desenhar(r) {
    var s = r.resumo || {};
    barra.max = Math.max(1, r.total || 1);
    barra.value = r.fase === 'membros' || r.terminou ? (r.posicao || 0) : 0;
    lista.innerHTML = '';
    var itens = ['Fase: ' + (r.fase_texto || r.fase) + (r.total ? ' — ' + numero(r.posicao) + ' de ' + numero(r.total) + ' grupos' : '')];
    if (r.total) {
      itens.push(numero(s.novos) + ' grupo(s) novo(s), ' + numero(s.incluidos) + ' membro(s) incluído(s), '
        + numero(s.removidos) + ' removido(s), ' + numero(s.ativados) + ' usuário(s) desbloqueado(s)');
    }
    itens.forEach(function (t) { var li = document.createElement('li'); li.textContent = t; lista.appendChild(li); });
  }

  form.addEventListener('submit', async function (ev) {
    ev.preventDefault();
    if (rodando) return;
    rodando = true;
    form.querySelector('button').disabled = true;
    painel.hidden = false;
    titulo.textContent = 'Importando do Entra ID… mantenha a página aberta.';
    var token = form.querySelector('input[name="_token"]').value;
    var falhou = false;
    try {
      var r = await etapa(null, token);
      if (r.retomada) titulo.textContent = 'Continuando a importação em andamento… mantenha a página aberta.';
      desenhar(r);
      while (!r.terminou) {
        if (r.ocupado) await espera(3000); // outra etapa ainda está rodando no servidor: aguarda
        r = await etapa(r.id, token);
        desenhar(r);
      }
      titulo.textContent = r.situacao === 'sucesso' ? 'Importação concluída.' : 'A importação parou com erro.';
      var fim = document.createElement('li');
      fim.textContent = r.mensagem || '';
      fim.className = r.situacao === 'sucesso' ? 'ok' : 'erro';
      lista.appendChild(fim);
      falhou = r.situacao !== 'sucesso';
    } catch (e) {
      falhou = true;
      titulo.textContent = 'A importação não terminou.';
      var li = document.createElement('li'); li.className = 'erro'; li.textContent = '✗ ' + e.message; lista.appendChild(li);
    }
    rodando = false;
    var aviso = document.createElement('li');
    aviso.innerHTML = '<strong>Atualizando a página em alguns segundos…</strong>';
    lista.appendChild(aviso);
    await espera(falhou ? 15000 : 8000);
    location.reload();
  });
})();
</script>
@endsection
