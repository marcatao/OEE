@extends('layouts.portal')

@section('titulo', 'Importar Integra')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Segurança</p>
  <h1>Importar histórico do Integra</h1>
  <p class="suave">Copia as postagens do Integra da Intranet 4 — <strong>quem publicou, o texto com as imagens e a
    data</strong> — com o assunto e os grupos de cada uma (tabelas <code>REP001</code>, <code>REP002</code> e
    <code>REP001_</code>) para as tabelas de mesmo nome no portal. <strong>Curtidas, comentários e visualizações da Intranet
    não são importados.</strong> A Intranet só é <strong>lida</strong>: nada é alterado lá.</p>
  <ul class="suave">
    <li><strong>Não duplica:</strong> cada registro mantém o número (ID) da Intranet; o que já está no portal é pulado.
      Pode importar quantas vezes quiser.</li>
    <li><strong>Pessoas:</strong> o código do funcionário na Intranet vira o usuário do portal pelo <strong>mesmo De-Para da
      Portaria</strong>. Código sem De-Para fica sem a pessoa; ao incluir o código e importar de novo, os registros já
      importados ganham a pessoa.</li>
    <li><strong>Público das postagens:</strong> cada grupo da Intranet é ligado a um grupo do portal ou a "Todos" no
      <strong>De-Para dos grupos</strong> abaixo. Postagem sem nenhum grupo com De-Para fica visível <strong>só para os
      moderadores</strong> (nem o autor a vê) até o grupo ser ligado e a importação rodar de novo (ou "Aplicar nas
      postagens").</li>
    <li><strong>Como está no histórico:</strong> textos, tags e situação (rascunho ou publicada) vêm como foram gravados;
      horários convertidos para o padrão do portal.</li>
    <li><strong>Imagens:</strong> copiadas das pastas <code>{{ $pastaImagens }}</code> para o portal (o usuário do IIS precisa
      ler essa pasta) e as coladas dentro do texto viram arquivo; todas <strong>compactadas ao máximo sem perda
      visível</strong> (WebP, lado maior até {{ config('integra.imagem_lado_max') }} px; fica a original quando ela já é
      menor). A que não estiver lá só é contada.</li>
    <li><strong>Faça a última importação no dia da virada</strong>, depois de parar de publicar na Intranet: postagem nova
      da Intranet com um número já usado no portal não entra.</li>
  </ul>

  <dl class="dados-curtos">
    @foreach ($conexao as $rotulo => $valor)
      <div><dt>{{ $rotulo }}</dt><dd><code>{{ $valor }}</code></dd></div>
    @endforeach
  </dl>
  <p class="{{ $ok ? 'ok' : 'erro' }}"><strong>{{ $ok ? 'Intranet OK' : 'Sem acesso à Intranet' }}:</strong> {{ $mensagem }}
    @unless ($ok)<br><small>Confira as variáveis <code>INTRANET_DB_*</code> do <code>.env</code> e se o usuário do portal pode
      ler <code>REP001</code>, <code>REP002</code>, <code>REP001_</code> e <code>PRT016</code>.</small>@endunless</p>
</section>

<section class="cartao">
  <div class="titulo-com-acao">
    <h2>Importação</h2>
    <form method="post" action="{{ route('admin.integra.importar.etapa') }}" data-importar-integra>
      @csrf
      <button class="botao" type="submit" @disabled(! $ok || ! $temDePara)>
        @include('layouts.partials.icone', ['nome' => 'atualizar'])
        <span>{{ $emAndamento ? 'Continuar a importação' : 'Importar da Intranet' }}</span></button>
    </form>
  </div>
  @if (! $temDePara)
    <p class="texto-alerta"><strong>O De-Para das pessoas está vazio.</strong> Carregue-o em
      <a href="{{ route('admin.portaria.importar') }}">Segurança › Importar Portaria</a> (é o mesmo da Intranet).</p>
  @elseif ($emAndamento)
    <p class="texto-alerta">Há uma importação em andamento (começou @dataHora($emAndamento->iniciado_em)). O botão
      continua de onde ela parou.</p>
  @else
    <p class="suave">A importação roda em etapas curtas e mostra o andamento aqui: <strong>mantenha a página aberta até
      terminar</strong>. Se a página fechar, é só clicar de novo: continua sem duplicar.</p>
  @endif

  <div id="integra-progresso" class="sinc-progresso" aria-live="polite" hidden>
    <strong data-titulo>Importando da Intranet…</strong>
    <ul></ul>
  </div>

  @if ($erroConferencia)
    <p class="erro">{{ $erroConferencia }}</p>
  @endif
  @if ($conferencia)
    <h3>Conferência antes de importar</h3>
    <div class="rolagem" tabindex="0" role="region" aria-label="Conferência das tabelas do Integra">
    <table class="tabela">
      <thead><tr><th>Tabela</th><th class="num">Na Intranet</th><th class="num">No portal</th><th class="num">Faltam</th><th>Pessoas sem De-Para</th></tr></thead>
      <tbody>
      @foreach ($conferencia as $tabela => $c)
        <tr>
          <td><strong>{{ $c['descricao'] }}</strong><br><code class="suave">{{ $tabela }}</code></td>
          <td class="num">{{ number_format($c['origem'], 0, ',', '.') }}</td>
          <td class="num">{{ number_format($c['portal'], 0, ',', '.') }}</td>
          <td class="num">{{ number_format(max(0, $c['origem'] - $c['portal']), 0, ',', '.') }}</td>
          <td>
            @php($algum = false)
            @foreach ($c['sem_de_para'] as $campo => $codigos)
              @continue($codigos === [])
              @php($algum = true)
              <div><code>{{ $campo }}</code>: {{ count($codigos) }} {{ count($codigos) === 1 ? 'código' : 'códigos' }},
                {{ number_format(array_sum($codigos), 0, ',', '.') }} registros
                <details><summary class="suave">ver códigos</summary>
                  <small>@foreach (array_slice($codigos, 0, 200, true) as $codigo => $total){{ $codigo }} ({{ number_format($total, 0, ',', '.') }})@if (! $loop->last), @endif @endforeach
                    @if (count($codigos) > 200) … e mais {{ count($codigos) - 200 }}@endif</small>
                </details>
              </div>
            @endforeach
            @if ($c['sem_de_para'] === [])<span class="suave">—</span>@elseif (! $algum)<span class="ok">todas identificadas</span>@endif
          </td>
        </tr>
      @endforeach
      </tbody>
    </table>
    </div>
    <p class="suave"><small>Para incluir um código no De-Para das pessoas, use
      <a href="{{ route('admin.portaria.importar') }}">Segurança › Importar Portaria</a> (o mesmo De-Para vale para os dois).</small></p>
  @endif

  @if ($historico->isNotEmpty())
    <h3>Últimas importações</h3>
    <div class="rolagem" tabindex="0" role="region" aria-label="Últimas importações do Integra">
    <table class="tabela">
      <thead><tr><th>Início</th><th>Por</th><th>Situação</th><th class="num">Lidos</th><th class="num">Importados</th><th class="num">Já existiam</th><th>Resultado</th></tr></thead>
      <tbody>
      @foreach ($historico as $h)
        <tr>
          <td>@dataHora($h->iniciado_em)</td>
          <td>{{ $h->usuario?->nome ?? '-' }}</td>
          <td><span class="etiqueta sinc-{{ $h->situacao }}">{{ ['sucesso' => 'Concluída', 'erro' => 'Erro', 'executando' => 'Em andamento'][$h->situacao] ?? $h->situacao }}</span></td>
          <td class="num">{{ number_format($h->total('lidos'), 0, ',', '.') }}</td>
          <td class="num">{{ number_format($h->total('novos'), 0, ',', '.') }}</td>
          <td class="num">{{ number_format($h->total('ja_existiam'), 0, ',', '.') }}</td>
          <td><small class="{{ $h->situacao === 'erro' ? 'erro' : (str_contains((string) $h->mensagem, 'ATENÇÃO') ? 'texto-alerta' : '') }}">{{ $h->mensagem }}</small></td>
        </tr>
      @endforeach
      </tbody>
    </table>
    </div>
  @endif
</section>

<section class="cartao">
  <h2>De-Para pela planilha (grupos e usuários da Intranet → Entra ID)</h2>
  <p class="suave">O Integra no portal considera <strong>só os grupos do Entra ID</strong>. Baixe as planilhas, preencha e
    envie de volta:</p>
  <ol class="suave">
    <li><strong>Grupos da Intranet</strong>: cada grupo (<code>PRT016</code>) com membros, postagens e as páginas do Integra que
      ele liberava. Preencha a coluna <code>grupo_entra</code> com o <strong>nome</strong> (ou o id do Entra) do grupo do Entra ID,
      <code>TODOS</code> (para todo mundo) ou deixe em branco (não muda).</li>
    <li><strong>Usuários da Intranet</strong>: cada código de funcionário (<code>CD_FUNC</code>) com os grupos e as páginas do
      Integra liberadas direto para ele, o usuário do portal atual e os grupos do Entra ID dele. Preencha
      <code>usuario_portal</code> com o <strong>e-mail</strong> do usuário do portal (em branco = não muda). Vale também para a
      Portaria (é o mesmo De-Para). Nome e e-mail da Intranet aparecem só na planilha, para reconhecer o código.</li>
    <li><strong>Grupos do Entra ID</strong>: os nomes que valem na coluna <code>grupo_entra</code>, com as permissões de cada um
      no portal (quem publica e quem modera vem daqui: Segurança › Grupos).</li>
  </ol>
  <p class="texto-alerta"><small>Faça o De-Para dos <strong>usuários antes de importar</strong>: o autor da postagem e de cada assunto
    são trocados pelo usuário do portal na importação (importar de novo só completa quem ficou vazio). O dos grupos pode ser
    refeito a qualquer momento com "Aplicar nas postagens".</small></p>
  <div class="integra-planilhas">
    <a class="botao secundario" href="{{ route('admin.integra.de-para.planilha', ['tipo' => 'grupos']) }}">Baixar grupos da Intranet</a>
    <a class="botao secundario" href="{{ route('admin.integra.de-para.planilha', ['tipo' => 'usuarios']) }}">Baixar usuários da Intranet</a>
    <a class="botao secundario" href="{{ route('admin.integra.de-para.planilha', ['tipo' => 'entra']) }}">Baixar grupos do Entra ID</a>
  </div>
  <form method="post" action="{{ route('admin.integra.de-para.importar') }}" enctype="multipart/form-data" class="filtros">
    @csrf
    <label>Planilha preenchida (CSV)
      <input type="file" name="planilha" accept=".csv,text/csv" required data-rotulo="Planilha"></label>
    <button class="botao" type="submit">Enviar De-Para</button>
  </form>
  <form method="post" action="{{ route('admin.integra.de-para.aplicar') }}"
        onsubmit="return confirm('Trocar o público das postagens vindas da Intranet pelo De-Para dos grupos? As postagens editadas no portal ficam como estão.')">
    @csrf
    <button class="botao secundario" type="submit">Aplicar nas postagens já importadas</button>
    <small class="suave">O público de cada postagem da Intranet (não editada no portal) passa a ser exatamente o do De-Para; cada troca fica no histórico.</small>
  </form>
  <p><a class="botao secundario" href="{{ route('admin.integra.visibilidade') }}">Conferir quem vê o quê (Intranet × portal)</a>
    <small class="suave">Escolha uma pessoa e compare as postagens que ela vê hoje na Intranet com as que verá no portal.</small></p>
</section>

<section class="cartao">
  <h2>De-Para dos grupos (público das postagens)</h2>
  <p class="suave">Grupos da Intranet (<code>PRT016</code>) usados nas postagens → <strong>grupo do Entra ID</strong>,
    <strong>Todos</strong> (a postagem aparece para todo mundo) ou <strong>Nenhum</strong> (só os moderadores veem). O grupo
    {{ (int) config('integra.grupo_todos_intranet', 33) }} da Intranet já nasce como Todos; os outros vêm ligados ao grupo do
    Entra ID de mesmo nome, quando existe um só. Ajuste aqui um a um ou pela planilha acima.</p>

  @if ($deParaGrupos->isEmpty())
    <p class="suave">Nenhum grupo da Intranet encontrado ainda (aparecem aqui quando a Intranet é lida).</p>
  @else
    <div class="rolagem" tabindex="0" role="region" aria-label="De-Para dos grupos do Integra">
    <table class="tabela">
      <thead><tr><th class="num">Grupo na Intranet</th><th>Nome na Intranet</th><th>No portal</th><th></th></tr></thead>
      <tbody>
      @foreach ($deParaGrupos as $item)
        @php($atual = $item->todos ? 'todos' : (string) ($item->grupo_id ?? ''))
        <tr>
          <td class="num">{{ $item->id_grupo_intranet }}</td>
          <td>{{ $item->nome_intranet ?? '—' }}</td>
          <td>
            <form method="post" action="{{ route('admin.integra.de-para-grupos.salvar') }}" id="de-para-grupo-{{ $item->id_grupo_intranet }}">
              @csrf
              <input type="hidden" name="id_grupo_intranet" value="{{ $item->id_grupo_intranet }}">
              <select name="destino" data-busca aria-label="Grupo do portal para {{ $item->nome_intranet ?? $item->id_grupo_intranet }}">
                <option value="" @selected($atual === '')>Nenhum (só moderadores)</option>
                <option value="todos" @selected($atual === 'todos')>Todos</option>
                @foreach ($grupos as $grupo)
                  <option value="{{ $grupo->id }}" @selected($atual === (string) $grupo->id)>{{ $grupo->nome }}@unless ($grupo->ativo) (inativo)@endunless</option>
                @endforeach
              </select>
            </form>
          </td>
          <td>
            @if ($atual === '')<span class="texto-alerta">sem De-Para</span>@endif
            <button class="botao secundario" type="submit" form="de-para-grupo-{{ $item->id_grupo_intranet }}">Salvar</button>
          </td>
        </tr>
      @endforeach
      </tbody>
    </table>
    </div>
  @endif
</section>

<script>
(function () {
  var form = document.querySelector('form[data-importar-integra]');
  if (!form || !window.fetch) return;
  var painel = document.getElementById('integra-progresso');
  var titulo = painel.querySelector('[data-titulo]');
  var lista = painel.querySelector('ul');
  var rodando = false;
  var numero = function (n) { return Number(n || 0).toLocaleString('pt-BR'); };
  var espera = function (ms) { return new Promise(function (ok) { setTimeout(ok, ms); }); };

  window.addEventListener('beforeunload', function (e) { if (rodando) { e.preventDefault(); e.returnValue = ''; } });

  // Uma etapa no servidor; tenta de novo se a rede ou o servidor falharem (a seguinte continua do último registro lido).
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
    lista.innerHTML = '';
    Object.keys(r.tabelas || {}).forEach(function (t) {
      var x = r.tabelas[t];
      var li = document.createElement('li');
      li.textContent = (x.terminou ? '✓ ' : (t === r.tabela ? '… ' : '· ')) + x.descricao + ': ' + numero(x.lidos) + ' lidos, '
        + numero(x.novos) + ' importados, ' + numero(x.ja_existiam) + ' já existiam'
        + (x.sem_de_para ? ', ' + numero(x.sem_de_para) + ' sem De-Para' : '')
        + (x.faltando ? ', ' + numero(x.faltando) + ' não encontradas' : '');
      if (x.sem_de_para || x.faltando) li.className = 'texto-alerta';
      lista.appendChild(li);
    });
  }

  form.addEventListener('submit', async function (ev) {
    ev.preventDefault();
    if (rodando) return;
    if (!confirm('Importar o histórico do Integra da Intranet? Pode levar alguns minutos; mantenha a página aberta.')) return;
    rodando = true;
    form.querySelector('button').disabled = true;
    painel.hidden = false;
    titulo.textContent = 'Importando da Intranet…';
    var token = form.querySelector('input[name="_token"]').value;
    var falhou = false;
    try {
      var r = await etapa(null, token);
      if (r.retomada) titulo.textContent = 'Continuando a importação em andamento…';
      var anterior = -1;
      while (!r.terminou) {
        if (r.lidos === anterior) await espera(3000); // outra etapa ainda está rodando no servidor: aguarda
        anterior = r.lidos;
        r = await etapa(r.id, token);
        desenhar(r);
      }
      desenhar(r);
      titulo.textContent = r.situacao === 'sucesso' ? 'Importação concluída.' : 'A importação parou com erro.';
      var fim = document.createElement('li');
      fim.textContent = r.mensagem || '';
      fim.className = r.situacao === 'sucesso' ? (/ATENÇÃO/.test(r.mensagem || '') ? 'texto-alerta' : 'ok') : 'erro';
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
    await espera(falhou ? 12000 : 6000);
    location.reload();
  });
})();
</script>
@endsection
