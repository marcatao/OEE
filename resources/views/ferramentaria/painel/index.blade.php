<!DOCTYPE html>
{{-- Painel TV - Ferramentaria (TV de 55", 1920×1080 ou 4K): tela inteira, sempre escura, sem menu. Atualiza a cada 30 s. --}}
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title>Painel TV - Ferramentaria · {{ config('oee.nome') }}</title>
  <link rel="icon" type="image/svg+xml" href="{{ asset('oee/img/alumbra-icone.svg') }}">
  <link rel="stylesheet" href="{{ asset('oee/css/portal.css') }}?v={{ @filemtime(public_path('oee/css/portal.css')) }}">
</head>
<body class="tv-ti tv-ferr">
  <header class="tv-topo">
    <div class="tv-marca">
      <img src="{{ asset('oee/img/alumbra-icone.svg') }}" alt="">
      <div>
        <h1>SISTEMA DE APONTAMENTOS KANBAN</h1>
        <p>{{ config('oee.nome') }} · Ferramentaria</p>
      </div>
    </div>
    <div class="tv-vivo" data-tv-vivo>
      <span class="tv-ponto" aria-hidden="true"></span>
      <span>Ao vivo · atualizado às <strong data-tv-atualizado>{{ $agora->format('H:i:s') }}</strong></span>
    </div>
    <div class="tv-relogio" aria-live="off">
      <strong data-tv-hora>{{ $agora->format('H:i') }}</strong>
      <span data-tv-data>{{ ucfirst($agora->locale('pt_BR')->translatedFormat('l, d \d\e F')) }}</span>
    </div>
    <div class="tv-acoes">
      <button type="button" class="tv-botao" data-tv-tela-cheia title="Tela cheia (F11)">⛶ Tela cheia</button>
      <a class="tv-botao" href="{{ route('inicio') }}">Voltar ao portal</a>
    </div>
  </header>

  @if (session('painel_ok') || $errors->any())
    <p class="ferr-tv-aviso {{ $errors->any() ? 'erro' : '' }}" role="status">{{ $errors->first() ?: session('painel_ok') }}</p>
  @endif
  <main class="tv-conteudo ferr-tv-conteudo" data-tv-conteudo data-url="{{ route('ferramentaria.painel', ['parcial' => 1]) }}">
    @include('ferramentaria.painel._conteudo')
  </main>

  {{-- Prioridade pelo painel (17/12/2026; só Gestores e Administrador de Ferramentaria): seletor 1–50 com as "em uso";
       escolher uma em uso desce 1 o que estava nela e os seguintes (regra única ComponentesFerramentaria). --}}
  <dialog class="ferr-prio-dialogo" data-ferr-prio-dialogo aria-labelledby="ferr-prio-titulo">
    <form method="post" action="" data-ferr-prio-form>
      @csrf
      <input type="hidden" name="voltar" value="painel">
      <h2 id="ferr-prio-titulo">Prioridade</h2>
      <p class="ferr-prio-nome" data-ferr-prio-nome></p>
      <div class="ferr-prio-lista" data-ferr-prio-lista role="radiogroup" aria-label="Prioridade de 1 a 50" tabindex="0"></div>
      <p class="ferr-prio-dica">Escolher uma prioridade <strong>em uso</strong> desce 1 o componente que estava nela e os seguintes.</p>
      <div class="ferr-prio-acoes">
        <button type="submit" class="tv-botao ferr-prio-salvar">Salvar</button>
        <button type="button" class="tv-botao" data-ferr-prio-fechar>Cancelar</button>
      </div>
    </form>
  </dialog>

  {{-- Pop-ups do card (18/12/2026, prévia aprovada): preenchidos pelo JS com os dados do card (data-ferr-lote). START =
       Tela 1 (OS, descrição, componente + foto, "Quem vai apontar") → Tela 2 (lote + "Apontar horas" =
       os.apontamentos.iniciar). Encerramento (card com apontamento aberto) = Tela 1 (dados, quem) → "Encerrar horas"
       (descrição + estado do lote → os.apontamentos.encerrar) ou "Passar peças para outra etapa" (quantidade + etapa →
       ferramentaria.lotes.passar). Tudo volta para o painel (voltar=painel). --}}
  <script type="application/json" data-ferr-quem>@json(['opcoes' => $quem, 'eu' => $meuMantenedorId])</script>
  <dialog class="ferr-pop" data-ferr-start-dlg aria-labelledby="ferr-start-titulo">
    <form method="post" action="" data-ferr-start-form>
      @csrf
      <input type="hidden" name="voltar" value="painel"><input type="hidden" name="lote_id" value="" data-campo="lote">
      <div data-passo="1">
        <p class="ferr-pop-passos"><b class="atual">1 Quem</b><b>2 Lote</b></p>
        <h2 id="ferr-start-titulo">Iniciar apontamento</h2>
        <div class="ferr-pop-dados">
          <dl><dt>OS</dt><dd data-campo="os"></dd><dt>Descrição</dt><dd data-campo="descricao"></dd>
            <dt>Componente</dt><dd data-campo="componente"></dd><dt>Etapa</dt><dd data-campo="etapa"></dd></dl>
          <div class="ferr-pop-foto" data-campo="foto"></div>
        </div>
        <label class="ferr-pop-campo">Quem vai apontar
          <select name="mantenedor_id" data-campo="quem"></select>
          <small>Padrão = quem está logado. Para outra pessoa, só quem aponta pelos outros (aprova OS) na Ferramentaria.</small></label>
        <p class="ferr-pop-aviso" data-campo="aviso" hidden></p>
        <div class="ferr-pop-acoes"><button type="button" class="tv-botao" data-fechar>Cancelar</button>
          <button type="button" class="tv-botao ferr-pop-prim" data-ir="2">Avançar →</button></div>
      </div>
      <div data-passo="2" hidden>
        <p class="ferr-pop-passos"><b>1 Quem</b><b class="atual">2 Lote</b></p>
        <h2><span data-campo="componente"></span> · OS <span data-campo="os"></span></h2>
        <p class="ferr-pop-linha">Apontando: <strong data-campo="quem-nome"></strong> · Etapa <strong data-campo="etapa"></strong></p>
        <div class="ferr-pop-campo">Lote — peças nesta etapa
          <span class="ferr-pop-lote"><strong data-campo="pecas"></strong> pç <small data-campo="pecas-total"></small></span></div>
        <div class="ferr-pop-acoes"><button type="button" class="tv-botao" data-ir="1">← Voltar</button>
          <button type="submit" class="tv-botao ferr-pop-prim ferr-pop-grande">▶ Apontar horas</button></div>
      </div>
    </form>
  </dialog>

  <dialog class="ferr-pop" data-ferr-fim-dlg aria-labelledby="ferr-fim-titulo">
    <div data-passo="1">
      <h2 id="ferr-fim-titulo">Apontamento em andamento</h2>
      <div class="ferr-pop-dados">
        <dl><dt>OS</dt><dd data-campo="os"></dd><dt>Descrição</dt><dd data-campo="descricao"></dd>
          <dt>Componente</dt><dd data-campo="componente"></dd><dt>Lote</dt><dd data-campo="lote-texto"></dd></dl>
        <div class="ferr-pop-foto" data-campo="foto"></div>
      </div>
      <p class="ferr-pop-cron">⏱ <strong data-campo="tempo">00:00:00</strong> <span data-campo="desde"></span></p>
      <label class="ferr-pop-campo">Quem
        <select data-campo="quem-fim"></select>
        <small>Padrão = quem está logado (se estiver apontando neste lote).</small></label>
      <div class="ferr-pop-acoes">
        <button type="button" class="tv-botao ferr-pop-perigo ferr-pop-grande" data-ir="encerrar">■ Encerrar horas</button>
        <button type="button" class="tv-botao ferr-pop-prim ferr-pop-grande" data-ir="passar" data-campo="botao-passar">⇢ Passar peças para outra etapa</button>
      </div>
      <div class="ferr-pop-acoes"><button type="button" class="tv-botao" data-fechar>Fechar</button></div>
    </div>
    <form method="post" action="" data-passo="encerrar" data-ferr-encerrar-form hidden>
      @csrf
      <input type="hidden" name="voltar" value="painel">
      <h2>Encerrar horas</h2>
      <p class="ferr-pop-linha"><strong data-campo="quem-nome"></strong> · <span data-campo="componente"></span> (<span data-campo="lote-texto"></span>)</p>
      <label class="ferr-pop-campo">O que foi feito
        <textarea name="descricao" rows="3" maxlength="1000" required placeholder="Ex.: eletroerosão do alojamento do extrator"></textarea></label>
      <label class="ferr-pop-campo">Estado do lote depois
        <select name="estado_lote" data-campo="estado">
          @foreach (\App\Models\Ferramentaria\LoteFerramentaria::ESTADOS as $chave => $rotulo)<option value="{{ $chave }}">{{ $rotulo }}</option>@endforeach
        </select></label>
      <div class="ferr-pop-acoes"><button type="button" class="tv-botao" data-ir="1">← Voltar</button>
        <button type="submit" class="tv-botao ferr-pop-perigo">Encerrar</button></div>
    </form>
    <form method="post" action="" data-passo="passar" data-ferr-passar-form hidden>
      @csrf
      <input type="hidden" name="voltar" value="painel"><input type="hidden" name="mantenedor_id" value="" data-campo="passar-quem">
      <p class="ferr-pop-passos"><b>1 Encerrar</b><b class="atual">2 Para onde</b></p>
      <h2><span data-campo="componente"></span> · <span data-campo="lote-texto"></span></h2>
      <label class="ferr-pop-campo">Quantas peças passam
        <span class="ferr-pop-lote"><input type="number" name="quantidade" min="1" required data-campo="quantidade"> <small data-campo="de-pecas"></small></span>
        <small>Todas = o lote inteiro avança. Menos = só essas peças concluem a etapa e vão; o resto fica.</small></label>
      <fieldset class="ferr-pop-campo ferr-pop-etapas" data-campo="destinos"><legend>Para qual etapa</legend></fieldset>
      <p class="ferr-pop-aviso" data-campo="ultima" hidden>É a última etapa do roteiro para estas peças: elas concluem o roteiro.</p>
      <label class="ferr-pop-campo">O que foi feito <small>(opcional; vai no apontamento encerrado)</small>
        <textarea name="descricao" rows="2" maxlength="1000"></textarea></label>
      <div class="ferr-pop-acoes"><button type="button" class="tv-botao" data-ir="1">← Voltar</button>
        <button type="submit" class="tv-botao ferr-pop-prim">Confirmar</button></div>
    </form>
  </dialog>

  <script>
  (function () {
    'use strict';
    var conteudo = document.querySelector('[data-tv-conteudo]');
    var hora = document.querySelector('[data-tv-hora]'), data = document.querySelector('[data-tv-data]');
    var atualizado = document.querySelector('[data-tv-atualizado]'), vivo = document.querySelector('[data-tv-vivo]');
    var calma = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var falhas = 0, abertoEm = Date.now();
    var fmtData = new Intl.DateTimeFormat('pt-BR', { weekday: 'long', day: '2-digit', month: 'long' });
    function relogio() {
      var d = new Date();
      hora.textContent = String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
      var t = fmtData.format(d);
      data.textContent = t.charAt(0).toUpperCase() + t.slice(1);
    }
    relogio();
    setInterval(relogio, 1000);

    // Colunas com mais cards que a altura: rolam sozinhas (descem devagar, param no fim e voltam ao topo).
    var rolagens = [];
    function iniciarRolagens() {
      rolagens.forEach(clearInterval);
      rolagens = [];
      if (calma) { return; }
      conteudo.querySelectorAll('[data-tv-rolar]').forEach(function (el) {
        var pausa = 60;
        rolagens.push(setInterval(function () {
          if (el.scrollHeight <= el.clientHeight + 4 || el.matches(':hover')) { return; }
          if (pausa > 0) { pausa--; return; }
          if (el.scrollTop + el.clientHeight >= el.scrollHeight - 2) { pausa = 80; el.scrollTo({ top: 0, behavior: 'smooth' }); return; }
          el.scrollTop += 1;
        }, 50));
      });
    }
    iniciarRolagens();

    function atualizar() {
      fetch(conteudo.dataset.url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', redirect: 'manual' })
        .then(function (r) {
          if (r.type === 'opaqueredirect' || r.status === 401 || r.status === 419) { location.reload(); throw new Error('sessão'); }
          if (!r.ok) { throw new Error('HTTP ' + r.status); }
          return r.text();
        })
        .then(function (html) {
          conteudo.innerHTML = html;
          falhas = 0;
          vivo.classList.remove('tv-vivo-falha');
          var d = new Date();
          atualizado.textContent = [d.getHours(), d.getMinutes(), d.getSeconds()].map(function (n) { return String(n).padStart(2, '0'); }).join(':');
          iniciarRolagens();
        })
        .catch(function () { falhas++; vivo.classList.add('tv-vivo-falha'); if (falhas >= 6) { location.reload(); } });
      if (Date.now() - abertoEm > 6 * 3600 * 1000) { location.reload(); }
    }
    setInterval(atualizar, 30000);

    // Botão de prioridade do card: monta a lista 1–50 com a situação mais recente (vem em cada atualização do conteúdo).
    var dlgPrio = document.querySelector('[data-ferr-prio-dialogo]');
    conteudo.addEventListener('click', function (e) {
      var b = e.target.closest('[data-prioridade-url]');
      if (!b || !dlgPrio) { return; }
      var dados = {};
      try { dados = JSON.parse((conteudo.querySelector('[data-ferr-prioridades]') || {}).textContent || '{}'); } catch (x) { dados = {}; }
      var atual = parseInt(b.dataset.prioridadeAtual, 10);
      var lista = dlgPrio.querySelector('[data-ferr-prio-lista]');
      lista.textContent = '';
      Object.keys(dados).forEach(function (n) {
        var num = parseInt(n, 10), uso = dados[n];
        var rotulo = document.createElement('label');
        rotulo.className = 'ferr-prio-opcao' + (num === atual ? ' este' : (uso ? ' em-uso' : ''));
        var r = document.createElement('input');
        r.type = 'radio'; r.name = 'prioridade'; r.value = String(num); r.checked = num === atual;
        var t = document.createElement('span');
        t.textContent = num + (num === atual ? ' — este' : (uso ? ' — em uso · ' + uso : ' — livre'));
        rotulo.appendChild(r); rotulo.appendChild(t);
        lista.appendChild(rotulo);
      });
      dlgPrio.querySelector('[data-ferr-prio-form]').action = b.dataset.prioridadeUrl;
      dlgPrio.querySelector('[data-ferr-prio-nome]').textContent = b.dataset.prioridadeNome || '';
      dlgPrio.showModal();
      var marcado = lista.querySelector('input:checked');
      if (marcado) { marcado.focus(); marcado.closest('label').scrollIntoView({ block: 'center' }); }
    });
    if (dlgPrio) { dlgPrio.querySelector('[data-ferr-prio-fechar]').addEventListener('click', function () { dlgPrio.close(); }); }

    // ===== Pop-ups do card (18/12/2026): START e encerramento, sem sair do painel. =====
    var quemDados = { opcoes: [], eu: null };
    try { quemDados = JSON.parse(document.querySelector('[data-ferr-quem]').textContent); } catch (x) { /* sem lista */ }
    var dlgStart = document.querySelector('[data-ferr-start-dlg]'), dlgFim = document.querySelector('[data-ferr-fim-dlg]');
    var relogioPop = null;
    function campos(raiz, nome) { return raiz.querySelectorAll('[data-campo="' + nome + '"]'); }
    function texto(raiz, nome, valor) { campos(raiz, nome).forEach(function (el) { el.textContent = valor == null ? '' : String(valor); }); }
    function foto(raiz, url) {
      campos(raiz, 'foto').forEach(function (el) {
        el.textContent = '';
        if (url) { var img = document.createElement('img'); img.src = url; img.alt = ''; el.appendChild(img); }
        else { var s = document.createElement('span'); s.className = 'ferr-card-sem-foto'; s.textContent = '⚙'; el.appendChild(s); }
      });
    }
    function passo(dlg, qual) {
      dlg.querySelectorAll('[data-passo]').forEach(function (p) { p.hidden = p.dataset.passo !== String(qual); });
      var alvo = dlg.querySelector('[data-passo="' + qual + '"] select, [data-passo="' + qual + '"] input:not([type=hidden]), [data-passo="' + qual + '"] textarea, [data-passo="' + qual + '"] button');
      if (alvo) { alvo.focus(); }
    }
    function opcao(sel, valor, rotulo, marcado) {
      var o = document.createElement('option'); o.value = valor; o.textContent = rotulo; o.selected = !!marcado; sel.appendChild(o);
    }
    function hms(seg) { seg = Math.max(0, seg); return [Math.floor(seg / 3600), Math.floor(seg / 60) % 60, seg % 60].map(function (n) { return String(n).padStart(2, '0'); }).join(':'); }

    function abrirStart(d) {
      var form = dlgStart.querySelector('[data-ferr-start-form]');
      form.action = d.iniciar;
      form.reset();
      texto(dlgStart, 'os', d.os); texto(dlgStart, 'descricao', d.descricao); texto(dlgStart, 'componente', d.componente);
      texto(dlgStart, 'etapa', d.etapa); texto(dlgStart, 'pecas', d.pecas);
      texto(dlgStart, 'pecas-total', d.pecasTotal > d.pecas ? 'de ' + d.pecasTotal + ' pç do componente' : '');
      campos(dlgStart, 'lote')[0].value = d.lote;
      foto(dlgStart, d.foto);
      var sel = campos(dlgStart, 'quem')[0];
      sel.textContent = '';
      var lista = quemDados.opcoes.filter(function (m) { return d.outros || m.id === quemDados.eu; });
      lista.forEach(function (m) { opcao(sel, m.id, m.nome + (m.id === quemDados.eu ? ' (você)' : ''), m.id === quemDados.eu); });
      var aviso = campos(dlgStart, 'aviso')[0], avancar = dlgStart.querySelector('[data-ir="2"]');
      var problema = !d.executa ? 'Esta OS não é de uma área executante que você atende.'
        : (lista.length ? '' : 'Seu login não está ligado a um mantenedor da Ferramentaria.');
      aviso.hidden = !problema; aviso.textContent = problema; avancar.disabled = !!problema; sel.disabled = !lista.length;
      passo(dlgStart, 1);
      dlgStart.showModal();
    }
    dlgStart.addEventListener('click', function (e) {
      var b = e.target.closest('[data-ir], [data-fechar]');
      if (e.target === dlgStart || (b && b.hasAttribute('data-fechar'))) { dlgStart.close(); return; }
      if (!b) { return; }
      if (b.dataset.ir === '2') {
        var sel = campos(dlgStart, 'quem')[0];
        texto(dlgStart, 'quem-nome', sel.options[sel.selectedIndex] ? sel.options[sel.selectedIndex].textContent : '');
      }
      passo(dlgStart, b.dataset.ir);
    });

    var fimDados = null;
    function quemFim() {
      var sel = campos(dlgFim, 'quem-fim')[0];
      var a = fimDados.abertos[parseInt(sel.value, 10)] || fimDados.abertos[0];
      if (!a) { return null; }
      texto(dlgFim, 'quem-nome', a.nome);
      texto(dlgFim, 'desde', 'desde ' + a.desde + ' · ' + a.nome);
      dlgFim.querySelector('[data-ferr-encerrar-form]').action = a.encerrar;
      campos(dlgFim, 'passar-quem')[0].value = a.mantenedor;
      clearInterval(relogioPop);
      var tick = function () { texto(dlgFim, 'tempo', hms(Math.floor(Date.now() / 1000) - a.desdeTs)); };
      tick(); relogioPop = setInterval(tick, 1000);
      return a;
    }
    function abrirFim(d) {
      fimDados = d;
      dlgFim.querySelectorAll('form').forEach(function (f) { f.reset(); });
      texto(dlgFim, 'os', d.os); texto(dlgFim, 'descricao', d.descricao); texto(dlgFim, 'componente', d.componente);
      texto(dlgFim, 'lote-texto', (d.pecasTotal > d.pecas ? d.pecas + ' de ' + d.pecasTotal : d.pecas) + ' pç · ' + d.etapa);
      foto(dlgFim, d.foto);
      var sel = campos(dlgFim, 'quem-fim')[0];
      sel.textContent = '';
      var meu = -1;
      d.abertos.forEach(function (a, i) { if (a.mantenedor === quemDados.eu) { meu = i; } });
      d.abertos.forEach(function (a, i) {
        // Encerrar o de outra pessoa: só quem aponta pelos outros (o servidor confere de novo).
        if (i === meu || d.outros) { opcao(sel, i, a.nome + (i === meu ? ' (você)' : ''), i === meu); }
      });
      if (!sel.options.length) { d.abertos.forEach(function (a, i) { opcao(sel, i, a.nome, i === 0); }); }
      var est = campos(dlgFim, 'estado')[0]; est.value = d.estado;
      var q = campos(dlgFim, 'quantidade')[0]; q.max = d.pecas; q.value = d.pecas;
      texto(dlgFim, 'de-pecas', 'de ' + d.pecas + ' pç');
      var fs = campos(dlgFim, 'destinos')[0];
      fs.querySelectorAll('label').forEach(function (l) { l.remove(); });
      d.destinos.forEach(function (e) {
        var l = document.createElement('label'), r = document.createElement('input'), t = document.createElement('span');
        r.type = 'radio'; r.name = 'proxima_etapa_id'; r.value = e.id; r.checked = e.id === d.padrao; t.textContent = e.nome;
        l.appendChild(r); l.appendChild(t); fs.appendChild(l);
      });
      fs.hidden = !d.destinos.length;
      campos(dlgFim, 'ultima')[0].hidden = !!d.destinos.length;
      dlgFim.querySelector('[data-ferr-passar-form]').action = d.passar;
      campos(dlgFim, 'botao-passar')[0].hidden = !d.executa;
      quemFim();
      passo(dlgFim, 1);
      dlgFim.showModal();
    }
    campos(dlgFim, 'quem-fim')[0].addEventListener('change', quemFim);
    dlgFim.addEventListener('click', function (e) {
      var b = e.target.closest('[data-ir], [data-fechar]');
      if (e.target === dlgFim || (b && b.hasAttribute('data-fechar'))) { dlgFim.close(); return; }
      if (b) { passo(dlgFim, b.dataset.ir); }
    });
    dlgFim.addEventListener('close', function () { clearInterval(relogioPop); });
    // Envio: trava o botão (clique duplo na TV).
    document.querySelectorAll('.ferr-pop form').forEach(function (f) {
      f.addEventListener('submit', function () { f.querySelectorAll('[type=submit]').forEach(function (b) { b.disabled = true; }); });
    });

    function dadosDo(card) { try { return JSON.parse(card.dataset.ferrLote || '{}'); } catch (x) { return null; } }
    conteudo.addEventListener('click', function (e) {
      var start = e.target.closest('[data-ferr-start]');
      if (start) { var d = dadosDo(start.closest('[data-ferr-lote]')); if (d && d.lote) { abrirStart(d); } return; }
      if (e.target.closest('a, button')) { return; }
      var card = e.target.closest('[data-ferr-encerrar]');
      if (card) { var dc = dadosDo(card); if (dc && dc.abertos && dc.abertos.length) { abrirFim(dc); } }
    });
    conteudo.addEventListener('keydown', function (e) {
      if ((e.key === 'Enter' || e.key === ' ') && e.target.matches && e.target.matches('[data-ferr-encerrar]')) {
        e.preventDefault(); var dc = dadosDo(e.target); if (dc && dc.abertos && dc.abertos.length) { abrirFim(dc); }
      }
    });

    document.querySelector('[data-tv-tela-cheia]').addEventListener('click', function () {
      if (document.fullscreenElement) { document.exitFullscreen(); } else if (document.documentElement.requestFullscreen) { document.documentElement.requestFullscreen(); }
    });
    var cursor;
    document.addEventListener('mousemove', function () {
      document.body.classList.remove('tv-sem-cursor');
      clearTimeout(cursor);
      cursor = setTimeout(function () { document.body.classList.add('tv-sem-cursor'); }, 4000);
    });
  })();
  </script>
</body>
</html>
