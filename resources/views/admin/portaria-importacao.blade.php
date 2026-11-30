@extends('layouts.portal')

@section('titulo', 'Importar Portaria')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Segurança</p>
  <h1>Importar histórico da Portaria</h1>
  <p class="suave">Copia o histórico da Portaria da Intranet antiga (tabelas <code>PORT001</code> a <code>PORT007</code>:
    visitantes, empresas, visitas, veículos da frota, saídas da frota, gestores e notas fiscais) para as tabelas de mesmo
    nome no portal. A Intranet só é <strong>lida</strong>: nada é alterado lá.</p>
  <ul class="suave">
    <li><strong>Não duplica:</strong> cada registro mantém o número (ID) da Intranet; o que já está no portal é pulado.
      Pode importar quantas vezes quiser.</li>
    <li><strong>Pessoas:</strong> o código do funcionário na Intranet vira o usuário do portal pelo <strong>De-Para</strong>
      abaixo. Código sem De-Para fica sem a pessoa (a tela avisa); ao incluir o código e importar de novo, os registros já
      importados ganham a pessoa.</li>
    <li><strong>Como está no histórico:</strong> os dados vêm do jeito que foram gravados na Intranet (horários convertidos
      para o padrão do portal). Visita antiga sem saída (entrada antes de hoje) recebe a saída igual à entrada; as de hoje
      continuam na empresa até alguém dar a saída. Registro encerrado com a saída vazia na Intranet (1900-01-01) também
      recebe a saída igual à entrada.</li>
    <li><strong>Motoristas das notas fiscais:</strong> no fim, o cadastro de motoristas é montado a partir das notas
      (um motorista por RG, com os veículos e placas que ele usou). Só acrescenta o que ainda não existe.</li>
    <li><strong>Faça a última importação antes de começar a usar as telas novas da Portaria</strong>: depois disso, um
      registro novo da Intranet com um número já usado no portal não entra (a tela avisa).</li>
  </ul>

  <dl class="dados-curtos">
    @foreach ($conexao as $rotulo => $valor)
      <div><dt>{{ $rotulo }}</dt><dd><code>{{ $valor }}</code></dd></div>
    @endforeach
  </dl>
  <p class="{{ $ok ? 'ok' : 'erro' }}"><strong>{{ $ok ? 'Intranet OK' : 'Sem acesso à Intranet' }}:</strong> {{ $mensagem }}
    @unless ($ok)<br><small>Confira as variáveis <code>INTRANET_DB_*</code> do <code>.env</code> (sem elas, usa o mesmo
      servidor e usuário do portal, no banco <code>INTRANET</code>) e se o usuário do portal pode ler as tabelas
      <code>PORT001</code>–<code>PORT007</code>.</small>@endunless</p>
</section>

<section class="cartao">
  <div class="titulo-com-acao">
    <h2>Importação</h2>
    <form method="post" action="{{ route('admin.portaria.importar.etapa') }}" data-importar-portaria>
      @csrf
      <button class="botao" type="submit" @disabled(! $ok || $dePara->isEmpty())>
        @include('layouts.partials.icone', ['nome' => 'atualizar'])
        <span>{{ $emAndamento ? 'Continuar a importação' : 'Importar da Intranet' }}</span></button>
    </form>
  </div>
  @if ($dePara->isEmpty())
    <p class="texto-alerta"><strong>O De-Para está vazio.</strong> Carregue a planilha do De-Para (abaixo) antes de
      importar: sem ele nenhuma pessoa seria identificada.</p>
  @elseif ($emAndamento)
    <p class="texto-alerta">Há uma importação em andamento (começou @dataHora($emAndamento->iniciado_em)). O botão
      continua de onde ela parou.</p>
  @else
    <p class="suave">A importação roda em etapas curtas e mostra o andamento aqui: <strong>mantenha a página aberta até
      terminar</strong>. Se a página fechar, é só clicar de novo: continua sem duplicar.</p>
  @endif

  <div id="portaria-progresso" class="sinc-progresso" aria-live="polite" hidden>
    <strong data-titulo>Importando da Intranet…</strong>
    <ul></ul>
  </div>

  @if ($erroConferencia)
    <p class="erro">{{ $erroConferencia }}</p>
  @endif
  @if ($conferencia)
    <h3>Conferência antes de importar</h3>
    <div class="rolagem" tabindex="0" role="region" aria-label="Conferência das tabelas da Portaria">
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
            @unless ($algum)<span class="ok">todas identificadas</span>@endunless
          </td>
        </tr>
      @endforeach
      </tbody>
    </table>
    </div>
  @endif

  @if ($historico->isNotEmpty())
    <h3>Últimas importações</h3>
    <div class="rolagem" tabindex="0" role="region" aria-label="Últimas importações da Portaria">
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
          <td><small class="{{ $h->situacao === 'erro' ? 'erro' : ($h->total('sem_de_para') ? 'texto-alerta' : '') }}">{{ $h->mensagem }}</small></td>
        </tr>
      @endforeach
      </tbody>
    </table>
    </div>
  @endif
</section>

<section class="cartao">
  <div class="titulo-com-acao">
    <h2>De-Para das pessoas</h2>
    @if ($temPlanilha)
      <form method="post" action="{{ route('admin.portaria.de-para.planilha') }}">
        @csrf
        <button class="botao secundario" type="submit">Carregar da planilha</button>
      </form>
    @endif
  </div>
  <p class="suave">Código do funcionário na Intranet (<code>CD_FUNC</code>) → usuário do portal. A planilha é a do De-Para
    entregue (funcionários ativos casados pelo nome completo); carregar de novo não troca o que já foi ajustado aqui.
    Para os porteiros e os demais códigos da conferência, inclua o código e escolha o usuário.</p>

  <form method="post" action="{{ route('admin.portaria.de-para.salvar') }}" class="filtros">
    @csrf
    <label>Código na Intranet (CD_FUNC)
      <input type="number" name="cd_func" min="1" required value="{{ old('cd_func') }}" inputmode="numeric"></label>
    <label>Usuário do portal
      <select name="usuario_id" data-busca required>
        <option value="">Escolha…</option>
        @foreach ($usuarios as $usuario)
          <option value="{{ $usuario->id }}" @selected((int) old('usuario_id') === (int) $usuario->id)>{{ $usuario->nome }} — {{ $usuario->email }}@unless ($usuario->ativo) (inativo)@endunless</option>
        @endforeach
      </select></label>
    <button class="botao" type="submit">Salvar</button>
  </form>

  @if ($dePara->isNotEmpty())
    <div class="rolagem" tabindex="0" role="region" aria-label="De-Para das pessoas da Portaria">
    <table class="tabela">
      <thead><tr><th class="num">CD_FUNC</th><th>Usuário do portal</th><th>Origem</th></tr></thead>
      <tbody>
      @foreach ($dePara as $item)
        <tr>
          <td class="num">{{ $item->cd_func }}</td>
          <td>{{ $item->usuario?->nome ?? '—' }} <small class="suave">{{ $item->usuario?->email }}</small></td>
          <td>{{ $item->origem === 'planilha' ? 'Planilha' : 'Incluído aqui' }}</td>
        </tr>
      @endforeach
      </tbody>
    </table>
    </div>
  @else
    <p class="suave">Nenhum código no De-Para.</p>
  @endif
</section>

<script>
(function () {
  var form = document.querySelector('form[data-importar-portaria]');
  if (!form || !window.fetch) return;
  var painel = document.getElementById('portaria-progresso');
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
        + (x.sem_de_para ? ', ' + numero(x.sem_de_para) + ' sem De-Para' : '');
      if (x.sem_de_para) li.className = 'texto-alerta';
      lista.appendChild(li);
    });
  }

  form.addEventListener('submit', async function (ev) {
    ev.preventDefault();
    if (rodando) return;
    if (!confirm('Importar o histórico da Portaria da Intranet? Pode levar alguns minutos; mantenha a página aberta.')) return;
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
