@extends('layouts.portal')

@section('titulo', 'Banco de dados')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Segurança</p>
  <h1>Banco de dados</h1>
  <p class="suave">A conexão é configurada no arquivo <code>.env</code> do servidor (seção "Banco de dados"). Depois de
    alterar, rode <code>php artisan config:clear</code> e confira aqui.</p>
  <dl class="dados-curtos">
    @foreach ($conexao as $rotulo => $valor)
      <div><dt>{{ $rotulo }}</dt><dd><code>{{ $valor }}</code></dd></div>
    @endforeach
  </dl>
  <p class="{{ $ok ? 'ok' : 'erro' }}"><strong>{{ $ok ? 'Conexão OK' : 'Falha na conexão' }}:</strong> {{ $mensagem }}</p>

  <h3>PHP do servidor</h3>
  <dl class="dados-curtos">
    @foreach ($php as $rotulo => $valor)
      <div><dt>{{ $rotulo }}</dt><dd><code>{{ $valor }}</code></dd></div>
    @endforeach
  </dl>
</section>

<section class="cartao bloco-protheus">
  <div class="titulo-com-acao">
    <h2>Integração com o Protheus</h2>
    @if ($sincronizacoes)
      <form method="post" action="{{ route('admin.banco.sincronizar') }}" data-sincronizar>
        @csrf
        <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'atualizar']) <span>Sincronizar com o Protheus</span></button>
      </form>
    @endif
  </div>
  <p class="suave">Os dados do Protheus são só <strong>lidos</strong>: a sincronização copia para o portal e nunca
    altera nada no Protheus. Pode rodar quantas vezes quiser; ela só grava o que mudou. Pelo botão, ela roda em
    etapas curtas e mostra o andamento aqui: mantenha a página aberta até terminar.</p>

  <div id="sinc-progresso" class="sinc-progresso" aria-live="polite" hidden>
    <strong>Sincronizando com o Protheus…</strong>
    <ul></ul>
  </div>

  <dl class="dados-curtos">
    <div><dt>Servidor</dt><dd><code>{{ $conexaoProtheus['Servidor'] ?? '-' }}</code></dd></div>
    <div><dt>Banco</dt><dd><code>{{ $conexaoProtheus['Banco'] ?? '-' }}</code></dd></div>
    <div><dt>Usuário</dt><dd><code>{{ $conexaoProtheus['Usuário'] ?? '-' }}</code></dd></div>
    <div><dt>Agendador do Laravel (serviço)</dt>
      <dd>@if ($sinalAgendador && $sinalAgendador->gt(now()->subMinutes(3)))
          <span class="etiqueta sinc-sucesso">Rodando</span> <small class="suave">último sinal @dataHora($sinalAgendador)</small>
        @elseif ($sinalAgendador)
          <span class="etiqueta sinc-erro">Parado</span> <small class="suave">último sinal @dataHora($sinalAgendador) — a periodicidade não roda</small>
        @else
          <span class="etiqueta sinc-erro">Nunca rodou</span> <small class="suave">instale com <code>scripts\windows\instalar-agendador.ps1</code> (README)</small>
        @endif</dd></div>
    <div><dt>Sincronização automática</dt>
      <dd>pela coluna <strong>Periodicidade</strong> de cada tabela (precisa do agendador do Laravel rodando no servidor)
        @if ($agenda)<br><small>e todas as tabelas em <code>{{ $agenda }}</code> (PROTHEUS_SINCRONIZAR_CRON do .env)</small>@endif</dd></div>
  </dl>

  {{-- Sem rolagem lateral: a tabela ocupa a largura da tela e quebra os nomes longos (procedure, servidor vinculado). --}}
  <style>
    .tabela-sinc { width:100%; table-layout:fixed; }
    .tabela-sinc th, .tabela-sinc td { white-space:normal; overflow-wrap:anywhere; vertical-align:top; }
    .tabela-sinc col.c-tabela { width:28%; } .tabela-sinc col.c-via { width:16%; } .tabela-sinc col.c-agenda { width:19%; }
    .tabela-sinc col.c-ultima { width:24%; } .tabela-sinc col.c-acao { width:13%; }
    .tabela-sinc .sinc-agenda, .tabela-sinc td.resultado { min-width:0; max-width:none; }
    .tabela-sinc .sinc-agenda-editar form { min-width:0; }
    .tabela-sinc .sinc-origem { display:block; margin-top:.35rem; padding-top:.35rem; border-top:1px dashed var(--borda); }
    .tabela-sinc .sinc-rotulo { display:block; font-size:.72rem; text-transform:uppercase; letter-spacing:.03em; color:var(--suave); }
    .tabela-sinc .sinc-quando { display:flex; flex-wrap:wrap; gap:.25rem .5rem; align-items:center; }
    .tabela-sinc .botao { white-space:normal; overflow-wrap:normal; text-align:center; }
    .tabela-sinc .sr-only { position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0,0,0,0); white-space:nowrap; }
  </style>
  <table class="tabela tabela-sinc">
    <colgroup><col class="c-tabela"><col class="c-via"><col class="c-agenda"><col class="c-ultima"><col class="c-acao"></colgroup>
    <thead><tr><th>Tabela</th><th>Sincronização</th><th>Periodicidade</th><th>Última sincronização</th><th><span class="sr-only">Ação</span></th></tr></thead>
    <tbody>
    @foreach ($sincronizacoes as $chave => $item)
      @php($u = $ultimas[$chave] ?? null)
      <tr>
        <td><span class="sinc-rotulo">Portal</span>
          <strong>{{ $item['descricao'] }}</strong>
          @if (($item['modo'] ?? 'espelho') === 'mista')<span class="etiqueta origem-mista">Mista</span>@endif
          <br><code class="suave">{{ $item['tabela_destino'] }}</code>
          <span class="sinc-origem"><span class="sinc-rotulo">Protheus</span>
            @if (($vias[$chave] ?? 'php') === 'procedure' && ! empty($item['origem_procedure']))<code>{{ $item['origem_procedure'] }}</code>
            @else<code>{{ $conexaoProtheus['Banco'] ?? '' }}.{{ $item['tabela_origem'] }}</code>@endif</span></td>
        <td>
          @if (($vias[$chave] ?? 'php') === 'procedure')
            <span class="etiqueta">Procedure</span><br><code class="suave">{{ $item['procedure'] }}</code>
          @else
            <span class="etiqueta">PHP</span>
            @if (($item['via'] ?? 'php') === 'procedure')<br><small class="suave">procedure só no SQL Server</small>@endif
          @endif
        </td>
        <td class="sinc-agenda">
          @php($ag = $agendas[$chave] ?? null)
          @if ($ag)
            @if ($ag->ativo)
              <span class="etiqueta sinc-sucesso">A cada {{ $ag->intervaloTexto() }}</span>
              <br><small>{{ $servicoAgendas::descrever($ag) }}</small>
              <br><small class="suave">próxima: @dataHora($servicoAgendas->proximoHorario($ag))</small>
            @else
              <span class="suave">Desligada</span>
            @endif
            <details class="sinc-agenda-editar">
              <summary class="botao secundario pequeno">Alterar</summary>
              <form method="post" action="{{ route('admin.banco.agenda', $chave) }}">
                @csrf @method('put')
                <label class="opcao"><input type="checkbox" name="ativo" value="1" @checked($ag->ativo)> <span>Sincronizar automaticamente</span></label>
                <label>A cada <small class="suave">(HH:MM, de 00:05 a 24:00)</small>
                  <input name="intervalo" value="{{ $ag->intervaloTexto() }}" required pattern="\d{1,2}:[0-5]\d" placeholder="01:00" inputmode="numeric" size="6"></label>
                <label>A partir das <small class="suave">(cada dia recomeça aqui)</small>
                  <input type="time" name="inicio" value="{{ $ag->inicio }}" required></label>
                <button class="botao pequeno" type="submit">Salvar</button>
                <small class="suave">Ex.: a cada 01:00 a partir das 00:00 = 24x ao dia; a cada 23:59 = 1x ao dia.</small>
              </form>
            </details>
          @else
            <span class="suave">rode php artisan migrate</span>
          @endif
        </td>
        <td class="resultado">
          @if ($u)
            <span class="sinc-quando">
              <span class="etiqueta sinc-{{ $u->situacao }}">{{ ['sucesso' => 'Sucesso', 'erro' => 'Erro', 'executando' => 'Em andamento'][$u->situacao] ?? $u->situacao }}</span>
              <span>@dataHora($u->iniciado_em)</span>
            </span>
            <small class="suave">Duração: <strong>{{ $u->duracaoTexto() ?? ($u->situacao === 'executando' ? 'em andamento' : '-') }}</strong></small>
            @if ($u->situacao === 'sucesso')
              <br><small class="suave">{{ number_format($u->lidos, 0, ',', '.') }} lidos · {{ number_format($u->novos, 0, ',', '.') }} novos · {{ number_format($u->atualizados, 0, ',', '.') }} atualizados @if ($u->excluidos) · {{ number_format($u->excluidos, 0, ',', '.') }} excluídos @endif</small>
              @if ($u->mensagem)<br><small class="texto-alerta">{{ $u->mensagem }}</small>@endif
            @elseif ($u->mensagem)
              <br><small class="erro">{{ \Illuminate\Support\Str::limit($u->mensagem, 160) }}</small>
            @endif
          @else
            <span class="suave">nunca</span>
          @endif
        </td>
        <td>
          <form method="post" action="{{ route('admin.banco.sincronizar') }}" data-sincronizar data-tabela="{{ $chave }}">
            @csrf
            <input type="hidden" name="tabela" value="{{ $chave }}">
            <button class="botao secundario pequeno" type="submit">Sincronizar só esta</button>
          </form>
        </td>
      </tr>
    @endforeach
    </tbody>
  </table>

  <p class="suave"><small><strong>Centros de custo</strong>: cópia da CTT, atualizada a cada sincronização.
    <strong>Máquinas</strong> (mista): código, nome e centro de custo vêm da SHB só na primeira vez e a máquina chega
    <strong>inativa</strong> — complete o cadastro em Máquinas e ative. Depois disso a sincronização só mexe na máquina se
    ela for excluída no Protheus (aí ela é desativada). <strong>Ferramentas</strong> (mista): os campos da SH4 são atualizados a
    cada sincronização; as cavidades ativas e a unidade são do portal e não são sobrepostas.
    <strong>Sincronização</strong>: <em>PHP</em> = o portal lê o Protheus e grava em lotes; <em>Procedure</em> = o portal só
    chama a procedure do banco, que lê o Protheus e grava com MERGE pelo R_E_C_N_O_ (mais rápido).</small></p>

  @if ($historico->isNotEmpty())
    <h3>Últimas sincronizações</h3>
    <div class="rolagem">
    <table class="tabela">
      <thead><tr><th>Início</th><th>Tabela</th><th>Disparo</th><th>Resultado</th><th class="num">Lidos</th><th class="num">Novos</th><th class="num">Atualizados</th><th class="num">Excluídos</th><th class="num">Duração</th></tr></thead>
      <tbody>
      @foreach ($historico as $h)
        <tr>
          <td>@dataHora($h->iniciado_em)</td>
          <td>{{ $sincronizacoes[$h->chave]['descricao'] ?? $h->chave }}</td>
          <td>{{ ['manual' => 'Botão', 'agendado' => 'Automática', 'comando' => 'Comando'][$h->disparo] ?? $h->disparo }}@if ($h->usuario) <small class="suave">({{ $h->usuario->nome }})</small>@endif</td>
          <td class="resultado">
            <span class="etiqueta sinc-{{ $h->situacao }}">{{ ['sucesso' => 'Sucesso', 'erro' => 'Erro', 'executando' => 'Em andamento'][$h->situacao] ?? $h->situacao }}</span>
            @if ($h->situacao === 'erro' && $h->mensagem)<br><small class="erro">{{ \Illuminate\Support\Str::limit($h->mensagem, 120) }}</small>@endif
          </td>
          <td class="num">{{ number_format($h->lidos, 0, ',', '.') }}</td>
          <td class="num">{{ number_format($h->novos, 0, ',', '.') }}</td>
          <td class="num">{{ number_format($h->atualizados, 0, ',', '.') }}</td>
          <td class="num">{{ number_format($h->excluidos ?? 0, 0, ',', '.') }}</td>
          <td class="num">{{ $h->duracaoTexto() ?? '-' }}</td>
        </tr>
      @endforeach
      </tbody>
    </table>
    </div>
  @endif
</section>

@if ($tabelas)
<section class="cartao">
  <h2>Tabelas</h2>
  <div class="legenda-origens">
    <span class="etiqueta origem-sistema">Sistema OEE</span><small class="suave">criada e mantida pelo portal</small>
    <span class="etiqueta origem-protheus">Protheus</span><small class="suave">cópia de uma tabela do Protheus</small>
    <span class="etiqueta origem-mista">Mista</span><small class="suave">alguns campos vêm do Protheus, o resto é do portal</small>
  </div>
  <div class="rolagem">
  <table class="tabela">
    <thead><tr><th>Tabela</th><th>Origem</th><th class="num">Registros</th></tr></thead>
    <tbody>
    @foreach ($tabelas as $nome => $qtd)
      @php($o = $origens[$nome] ?? ['tipo' => 'sistema', 'origem' => null])
      <tr>
        <td><code>{{ $nome }}</code></td>
        <td>
          @if ($o['tipo'] === 'protheus')
            <span class="etiqueta origem-protheus">Protheus</span> <small class="suave">de <code>{{ $o['origem'] }}</code></small>
          @elseif ($o['tipo'] === 'mista')
            <span class="etiqueta origem-mista">Mista</span> <small class="suave">{{ $nome === 'ferramentas' ? 'campos h4_* de' : 'código, nome e centro de custo de' }} <code>{{ $o['origem'] }}</code></small>
          @else
            <span class="etiqueta origem-sistema">Sistema OEE</span>
          @endif
        </td>
        <td class="num">{{ $qtd === null ? 'não criada' : number_format($qtd, 0, ',', '.') }}</td>
      </tr>
    @endforeach
    </tbody>
  </table>
  </div>
  @if (in_array(null, $tabelas, true))
    <p class="erro">Há tabelas não criadas: rode <code>php artisan migrate</code> no servidor.</p>
  @endif
</section>
@endif

@if ($sincronizacoes)
<script>
(function () {
  var url = @json(route('admin.banco.sincronizar.etapa'));
  var tabelas = @json(array_keys($sincronizacoes));
  var nomes = @json(collect($sincronizacoes)->map(fn ($i) => $i['descricao']));
  var painel = document.getElementById('sinc-progresso');
  var lista = painel.querySelector('ul');
  var rodando = false;
  var numero = function (n) { return Number(n || 0).toLocaleString('pt-BR'); };
  var espera = function (ms) { return new Promise(function (ok) { setTimeout(ok, ms); }); };

  window.addEventListener('beforeunload', function (e) { if (rodando) { e.preventDefault(); e.returnValue = ''; } });

  document.querySelectorAll('form[data-sincronizar]').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      if (!window.fetch) return; // sem fetch: envia o formulário do jeito antigo
      ev.preventDefault();
      if (rodando) return;
      rodando = true;
      document.querySelectorAll('form[data-sincronizar] button').forEach(function (b) { b.disabled = true; });
      var token = form.querySelector('input[name="_token"]').value;
      executar(form.dataset.tabela ? [form.dataset.tabela] : tabelas, token);
    });
  });

  // Uma etapa no servidor; tenta de novo se a rede ou o servidor falharem (a etapa seguinte continua de onde parou).
  async function etapa(tabela, id, token) {
    for (var tentativa = 1; ; tentativa++) {
      try {
        var corpo = new FormData();
        corpo.append('_token', token);
        corpo.append('tabela', tabela);
        if (id) corpo.append('id', id);
        var r = await fetch(url, { method: 'POST', body: corpo, credentials: 'same-origin',
          headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        if (r.ok) return await r.json();
        if (r.status === 419) throw new Error('A sessão expirou. Atualize a página e tente de novo.');
        if (tentativa >= 4) throw new Error('O servidor respondeu ' + r.status + '.');
      } catch (e) {
        if (tentativa >= 4 || /sessão/.test(e.message)) throw e;
      }
      await espera(3000 * tentativa);
    }
  }

  // "· última etapa 22 s: SB9 12 s, portal 5 s, Protheus 3 s"
  function tempos(r) {
    var partes = Object.keys(r.tempos || {}).map(function (k) { return k + ' ' + String(r.tempos[k]).replace('.', ',') + ' s'; });
    return r.segundos ? ' · última etapa ' + String(r.segundos).replace('.', ',') + ' s' + (partes.length ? ': ' + partes.join(', ') : '') : '';
  }

  async function executar(chaves, token) {
    painel.hidden = false;
    lista.innerHTML = '';
    var falhou = false, aviso = false;
    for (var i = 0; i < chaves.length; i++) {
      var item = document.createElement('li');
      item.textContent = nomes[chaves[i]] + ': começando…';
      lista.appendChild(item);
      try {
        // 1ª chamada: abre a execução (ou retoma a que já está em andamento) e devolve o id; as outras continuam pelo id.
        var r = await etapa(chaves[i], null, token);
        var anterior = -1;
        if (r.retomada) item.textContent = r.descricao + ': continuando a sincronização em andamento…';
        while (!r.terminou) {
          if (r.lidos === anterior) await espera(3000); // outra etapa ainda está rodando no servidor: aguarda
          anterior = r.lidos;
          r = await etapa(chaves[i], r.id, token);
          if (!r.terminou) item.textContent = r.descricao + ': ' + numero(r.lidos) + ' lidos, ' + numero(r.novos) + ' novos, '
            + numero(r.atualizados) + ' atualizados… (em andamento)' + tempos(r);
        }
        var texto = r.descricao + ': ' + numero(r.lidos) + ' lidos, ' + numero(r.novos) + ' novos, ' + numero(r.atualizados) + ' atualizados'
          + (r.excluidos ? ', ' + numero(r.excluidos) + ' excluídos' : '') + tempos(r);
        if (r.situacao === 'sucesso') {
          item.textContent = '✓ ' + texto + '.' + (r.mensagem ? ' ' + r.mensagem : '');
          item.className = r.mensagem ? 'texto-alerta' : 'ok';
          if (r.mensagem) aviso = true;
        } else { item.textContent = '✗ ' + r.descricao + ': ' + (r.mensagem || 'falhou'); item.className = 'erro'; falhou = true; }
      } catch (e) {
        item.textContent = '✗ ' + nomes[chaves[i]] + ': ' + e.message; item.className = 'erro'; falhou = true;
      }
    }
    rodando = false;
    var fim = document.createElement('li');
    fim.innerHTML = '<strong>' + (falhou ? 'Terminou com erros.' : 'Sincronização concluída.') + '</strong> Atualizando a página…';
    lista.appendChild(fim);
    await espera(falhou || aviso ? 8000 : 2500);
    location.reload();
  }
})();
</script>
@endif
@endsection
