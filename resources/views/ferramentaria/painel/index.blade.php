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
        {{-- 21/12/2026: a pessoa escolhida já aponta (em qualquer OS) = erro aqui e só "Fechar". --}}
        <p class="ferr-pop-erro" role="alert" data-campo="ja-apontando" hidden></p>
        <div class="ferr-pop-acoes"><button type="button" class="tv-botao" data-fechar data-campo="fechar-start">Cancelar</button>
          <button type="button" class="tv-botao ferr-pop-prim" data-ir="2">Avançar →</button></div>
      </div>
      <div data-passo="2" hidden>
        <p class="ferr-pop-passos"><b>1 Quem</b><b class="atual">2 Lote</b></p>
        <h2><span data-campo="componente"></span> · OS <span data-campo="os"></span></h2>
        <p class="ferr-pop-linha">Apontando: <strong data-campo="quem-nome"></strong> · Etapa <strong data-campo="etapa"></strong></p>
        <div class="ferr-pop-campo">Lote — peças nesta etapa
          <span class="ferr-pop-lote"><strong data-campo="pecas"></strong> pç <small data-campo="pecas-total"></small></span></div>
        <p class="ferr-pop-erro" role="alert" data-erro-envio hidden></p>
        <div class="ferr-pop-acoes"><button type="button" class="tv-botao" data-ir="1">← Voltar</button>
          <button type="submit" class="tv-botao ferr-pop-prim ferr-pop-grande">▶ Apontar horas</button></div>
      </div>
    </form>
  </dialog>

  {{-- OK do card (21/12/2026, prévia aprovada): Tela 1 = OS, descrição, componente + foto, "Quem" (padrão = logado; lista =
       mantenedores da Ferramentaria) → 2A "Encerrar horas" (lote, tempo correndo, descrição obrigatória, "Concluir a OS")
       ou 2B "Passar peças" (todas ou parte, próxima etapa = a do roteiro, descrição obrigatória; encerra o apontamento,
       move as peças e RECOMEÇA o apontamento da mesma pessoa na etapa nova). Envio por JavaScript (JSON): o pop-up fecha
       e os cards atualizam na hora; clicar no card com apontamento aberto abre o mesmo pop-up. --}}
  <dialog class="ferr-pop" data-ferr-fim-dlg aria-labelledby="ferr-fim-titulo">
    <div data-passo="1">
      <p class="ferr-pop-passos"><b class="atual">1 Quem</b><b>2 Ação</b></p>
      <h2 id="ferr-fim-titulo">OK — OS <span data-campo="os"></span></h2>
      <div class="ferr-pop-dados">
        <dl><dt>OS</dt><dd data-campo="os"></dd><dt>Descrição</dt><dd data-campo="descricao"></dd>
          <dt>Componente</dt><dd data-campo="componente"></dd><dt>Lote</dt><dd data-campo="lote-texto"></dd></dl>
        <div class="ferr-pop-foto" data-campo="foto"></div>
      </div>
      <label class="ferr-pop-campo">Quem
        <select data-campo="quem-fim"></select>
        <small>Padrão = quem está logado. Lista = mantenedores da Ferramentaria.</small></label>
      <p class="ferr-pop-aviso" data-campo="aviso-ok" hidden></p>
      <div class="ferr-pop-acoes">
        <button type="button" class="tv-botao ferr-pop-perigo ferr-pop-grande" data-ir="encerrar" data-campo="botao-encerrar">■ Encerrar horas</button>
        <button type="button" class="tv-botao ferr-pop-prim ferr-pop-grande" data-ir="passar" data-campo="botao-passar">⇢ Passar peças para outra etapa</button>
      </div>
      <div class="ferr-pop-acoes"><button type="button" class="tv-botao" data-fechar>Fechar</button></div>
    </div>
    <form method="post" action="" data-passo="encerrar" data-ferr-encerrar-form hidden>
      @csrf
      <input type="hidden" name="voltar" value="painel">
      <p class="ferr-pop-passos"><b>1 Quem</b><b class="atual">2 Encerrar horas</b></p>
      <h2>Encerrar horas — <span data-campo="quem-nome"></span></h2>
      <div class="ferr-pop-dados"><dl><dt>Lote</dt><dd><span data-campo="pecas"></span> pç nesta etapa (<span data-campo="etapa"></span>)</dd>
        <dt>Apontado até agora</dt><dd class="ferr-pop-cron"><strong data-campo="tempo">00:00:00</strong> <small data-campo="desde"></small></dd></dl></div>
      <label class="ferr-pop-campo">Descrição do serviço *
        <textarea name="descricao" rows="3" maxlength="1000" required data-rotulo="Descrição do serviço" placeholder="Ex.: eletroerosão do alojamento do extrator"></textarea></label>
      <label class="ferr-pop-check"><input type="checkbox" name="concluir_os" value="1"> Concluir a OS</label>
      <p class="ferr-pop-erro" role="alert" data-erro-envio hidden></p>
      <div class="ferr-pop-acoes"><button type="button" class="tv-botao" data-ir="1">← Voltar</button>
        <button type="submit" class="tv-botao ferr-pop-perigo">Encerrar horas</button></div>
    </form>
    <form method="post" action="" data-passo="passar" data-ferr-passar-form hidden>
      @csrf
      <input type="hidden" name="voltar" value="painel"><input type="hidden" name="reiniciar" value="1">
      <input type="hidden" name="mantenedor_id" value="" data-campo="passar-quem">
      <p class="ferr-pop-passos"><b>1 Quem</b><b class="atual">2 Passar peças</b></p>
      <h2>Passar peças — <span data-campo="quem-nome"></span></h2>
      <div class="ferr-pop-dados"><dl><dt>Lote</dt><dd><span data-campo="pecas"></span> pç nesta etapa (<span data-campo="etapa"></span>)</dd></dl></div>
      <fieldset class="ferr-pop-campo ferr-pop-qtd"><legend>Quantas passam</legend>
        <label><input type="radio" name="modo_qtd" value="todas" checked data-campo="qtd-todas"> Todas (<span data-campo="pecas"></span>)</label>
        <label><input type="radio" name="modo_qtd" value="parte" data-campo="qtd-parte"> Parte:
          <input type="number" name="quantidade" min="1" required data-campo="quantidade" data-rotulo="Quantas peças"> peças</label>
      </fieldset>
      <label class="ferr-pop-campo" data-campo="destinos-campo">Próxima etapa
        <select name="proxima_etapa_id" data-campo="destinos"></select>
        <small>Padrão = a próxima do roteiro do componente.</small></label>
      <p class="ferr-pop-aviso" data-campo="ultima" hidden>É a última etapa do roteiro para estas peças: elas concluem o roteiro.</p>
      <label class="ferr-pop-campo">Descrição *
        <textarea name="descricao" rows="2" maxlength="1000" required data-rotulo="Descrição"></textarea></label>
      <small class="ferr-pop-nota" data-campo="nota-reinicio">Ao confirmar: encerra as horas nesta etapa, move as peças (divide o lote se for parte) e o apontamento recomeça sozinho na etapa nova.</small>
      <p class="ferr-pop-erro" role="alert" data-erro-envio hidden></p>
      <div class="ferr-pop-acoes"><button type="button" class="tv-botao" data-ir="1">← Voltar</button>
        <button type="submit" class="tv-botao ferr-pop-prim">OK</button></div>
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

    // ===== Pop-ups do card (18/12/2026; 21/12/2026: OK em pop-up, erro de quem já aponta, envio em JSON). =====
    var dlgStart = document.querySelector('[data-ferr-start-dlg]'), dlgFim = document.querySelector('[data-ferr-fim-dlg]');
    var relogioPop = null;
    // "Quem" vem junto com os cards (a cada 30 s): quem já aponta em qualquer OS aparece com a frase do erro.
    function quemDados() {
      try { return JSON.parse((conteudo.querySelector('[data-ferr-quem]') || {}).textContent || '{}'); } catch (x) { return {}; }
    }
    function campos(raiz, nome) { return raiz.querySelectorAll('[data-campo="' + nome + '"]'); }
    function campo(raiz, nome) { return raiz.querySelector('[data-campo="' + nome + '"]'); }
    function texto(raiz, nome, valor) { campos(raiz, nome).forEach(function (el) { el.textContent = valor == null ? '' : String(valor); }); }
    function foto(raiz, url) {
      campos(raiz, 'foto').forEach(function (el) {
        el.textContent = '';
        if (url) { var img = document.createElement('img'); img.src = url; img.alt = ''; el.appendChild(img); }
        else { var s = document.createElement('span'); s.className = 'ferr-card-sem-foto'; s.textContent = '⚙'; el.appendChild(s); }
      });
    }
    function limparErros(dlg) { dlg.querySelectorAll('[data-erro-envio]').forEach(function (p) { p.hidden = true; p.textContent = ''; }); }
    function passo(dlg, qual) {
      limparErros(dlg);
      dlg.querySelectorAll('[data-passo]').forEach(function (p) { p.hidden = p.dataset.passo !== String(qual); });
      var alvo = dlg.querySelector('[data-passo="' + qual + '"] select, [data-passo="' + qual + '"] textarea, [data-passo="' + qual + '"] button');
      if (alvo) { alvo.focus(); }
    }
    function opcao(sel, valor, rotulo, marcado) {
      var o = document.createElement('option'); o.value = valor; o.textContent = rotulo; o.selected = !!marcado; sel.appendChild(o);
    }
    function hms(seg) { seg = Math.max(0, seg); return [Math.floor(seg / 3600), Math.floor(seg / 60) % 60, seg % 60].map(function (n) { return String(n).padStart(2, '0'); }).join(':'); }
    function aviso(msg, erro) {
      var p = document.querySelector('.ferr-tv-aviso');
      if (!p) { p = document.createElement('p'); p.setAttribute('role', 'status'); conteudo.parentNode.insertBefore(p, conteudo); }
      p.className = 'ferr-tv-aviso' + (erro ? ' erro' : '');
      p.textContent = msg;
      clearTimeout(p._tempo);
      p._tempo = setTimeout(function () { p.remove(); }, 12000);
    }

    // ----- START -----
    var startDados = null;
    function conferirQuemStart() {
      var sel = campo(dlgStart, 'quem'), q = quemDados(), id = parseInt(sel.value, 10);
      var m = (q.opcoes || []).filter(function (o) { return o.id === id; })[0];
      var erro = campo(dlgStart, 'ja-apontando'), avancar = dlgStart.querySelector('[data-ir="2"]');
      var ja = m && m.apontando;
      erro.hidden = !ja; erro.textContent = ja || '';
      avancar.hidden = !!ja;
      campo(dlgStart, 'fechar-start').textContent = ja ? 'Fechar' : 'Cancelar';
    }
    function abrirStart(d) {
      startDados = d;
      var form = dlgStart.querySelector('[data-ferr-start-form]'), q = quemDados();
      form.action = d.iniciar;
      form.reset();
      texto(dlgStart, 'os', d.os); texto(dlgStart, 'descricao', d.descricao); texto(dlgStart, 'componente', d.componente);
      texto(dlgStart, 'etapa', d.etapa); texto(dlgStart, 'pecas', d.pecas);
      texto(dlgStart, 'pecas-total', d.pecasTotal > d.pecas ? 'de ' + d.pecasTotal + ' pç do componente' : '');
      campo(dlgStart, 'lote').value = d.lote;
      foto(dlgStart, d.foto);
      var sel = campo(dlgStart, 'quem');
      sel.textContent = '';
      var lista = (q.opcoes || []).filter(function (m) { return d.outros || m.id === q.eu; });
      lista.forEach(function (m) { opcao(sel, m.id, m.nome + (m.id === q.eu ? ' (você)' : ''), m.id === q.eu); });
      var av = campo(dlgStart, 'aviso'), avancar = dlgStart.querySelector('[data-ir="2"]');
      var problema = !d.executa ? 'Esta OS não é de uma área executante que você atende.'
        : (lista.length ? '' : 'Seu login não está ligado a um mantenedor da Ferramentaria.');
      av.hidden = !problema; av.textContent = problema; avancar.disabled = !!problema; sel.disabled = !lista.length;
      passo(dlgStart, 1);
      conferirQuemStart();
      dlgStart.showModal();
    }
    campo(dlgStart, 'quem').addEventListener('change', conferirQuemStart);
    dlgStart.addEventListener('click', function (e) {
      var b = e.target.closest('[data-ir], [data-fechar]');
      if (e.target === dlgStart || (b && b.hasAttribute('data-fechar'))) { dlgStart.close(); return; }
      if (!b) { return; }
      if (b.dataset.ir === '2') {
        var sel = campo(dlgStart, 'quem');
        texto(dlgStart, 'quem-nome', sel.options[sel.selectedIndex] ? sel.options[sel.selectedIndex].textContent : '');
      }
      passo(dlgStart, b.dataset.ir);
    });

    // ----- OK (encerrar horas | passar peças) -----
    var fimDados = null;
    function abertoDe(id) { return (fimDados.abertos || []).filter(function (a) { return a.mantenedor === id; })[0] || null; }
    function quemFim() {
      var sel = campo(dlgFim, 'quem-fim'), id = parseInt(sel.value, 10);
      var nome = sel.options[sel.selectedIndex] ? sel.options[sel.selectedIndex].textContent.replace(' (você)', '') : '';
      var a = abertoDe(id);
      texto(dlgFim, 'quem-nome', nome);
      campo(dlgFim, 'passar-quem').value = isNaN(id) ? '' : id;
      campo(dlgFim, 'botao-encerrar').disabled = !a;
      var av = campo(dlgFim, 'aviso-ok');
      av.hidden = !!a;
      av.textContent = a ? '' : nome + ' não está apontando neste lote: "Encerrar horas" não se aplica; "Passar peças" só move as peças.';
      texto(dlgFim, 'nota-reinicio', a ? 'Ao confirmar: encerra as horas nesta etapa, move as peças (divide o lote se for parte) e o apontamento de ' + nome + ' recomeça sozinho na etapa nova.'
        : 'Ao confirmar: move as peças (divide o lote se for parte).');
      clearInterval(relogioPop);
      if (a) {
        dlgFim.querySelector('[data-ferr-encerrar-form]').action = a.encerrar;
        texto(dlgFim, 'desde', 'desde ' + a.desde);
        var tick = function () { texto(dlgFim, 'tempo', hms(Math.floor(Date.now() / 1000) - a.desdeTs)); };
        tick(); relogioPop = setInterval(tick, 1000);
      }
    }
    function qtdModo() {
      var parte = campo(dlgFim, 'qtd-parte').checked, q = campo(dlgFim, 'quantidade');
      q.readOnly = !parte;
      if (!parte) { q.value = fimDados.pecas; } else if (parseInt(q.value, 10) >= fimDados.pecas) { q.value = Math.max(1, fimDados.pecas - 1); }
      if (parte) { q.focus(); }
    }
    function abrirFim(d) {
      fimDados = d;
      var q = quemDados();
      dlgFim.querySelectorAll('form').forEach(function (f) { f.reset(); });
      texto(dlgFim, 'os', d.os); texto(dlgFim, 'descricao', d.descricao); texto(dlgFim, 'componente', d.componente);
      texto(dlgFim, 'etapa', d.etapa); texto(dlgFim, 'pecas', d.pecas);
      texto(dlgFim, 'lote-texto', (d.pecasTotal > d.pecas ? d.pecas + ' de ' + d.pecasTotal : d.pecas) + ' pç · ' + d.etapa);
      foto(dlgFim, d.foto);
      // Quem: o logado primeiro (padrão); os outros só para quem aponta pelos outros. Quem aponta no lote sempre entra.
      var sel = campo(dlgFim, 'quem-fim'), vistos = {};
      sel.textContent = '';
      (q.opcoes || []).forEach(function (m) {
        if (m.id === q.eu || d.outros) { vistos[m.id] = true; opcao(sel, m.id, m.nome + (m.id === q.eu ? ' (você)' : ''), m.id === q.eu); }
      });
      (d.abertos || []).forEach(function (a) { if (!vistos[a.mantenedor] && d.outros) { vistos[a.mantenedor] = true; opcao(sel, a.mantenedor, a.nome, false); } });
      if (!sel.options.length) { (d.abertos || []).forEach(function (a) { opcao(sel, a.mantenedor, a.nome, false); }); }
      if (q.eu == null || !vistos[q.eu]) { var primeiro = (d.abertos || [])[0]; if (primeiro) { sel.value = primeiro.mantenedor; } }
      var qtd = campo(dlgFim, 'quantidade'); qtd.max = d.pecas; qtd.value = d.pecas; qtd.readOnly = true;
      campo(dlgFim, 'qtd-parte').disabled = d.pecas < 2;
      var dest = campo(dlgFim, 'destinos');
      dest.textContent = '';
      d.destinos.forEach(function (e) { opcao(dest, e.id, e.nome + (e.id === d.padrao ? ' (próxima do roteiro)' : ''), e.id === d.padrao); });
      campo(dlgFim, 'destinos-campo').hidden = !d.destinos.length;
      dest.disabled = !d.destinos.length;
      campo(dlgFim, 'ultima').hidden = !!d.destinos.length;
      dlgFim.querySelector('[data-ferr-passar-form]').action = d.passar;
      campo(dlgFim, 'botao-passar').hidden = !d.executa;
      quemFim();
      passo(dlgFim, 1);
      dlgFim.showModal();
    }
    campo(dlgFim, 'quem-fim').addEventListener('change', quemFim);
    campo(dlgFim, 'qtd-todas').addEventListener('change', qtdModo);
    campo(dlgFim, 'qtd-parte').addEventListener('change', qtdModo);
    dlgFim.addEventListener('click', function (e) {
      var b = e.target.closest('[data-ir], [data-fechar]');
      if (e.target === dlgFim || (b && b.hasAttribute('data-fechar'))) { dlgFim.close(); return; }
      if (b && !b.disabled) { passo(dlgFim, b.dataset.ir); }
    });
    dlgFim.addEventListener('close', function () { clearInterval(relogioPop); });

    // Envio dos pop-ups em JSON (21/12/2026): deu certo = fecha, avisa e atualiza os cards na hora; erro = no próprio pop-up.
    document.querySelectorAll('.ferr-pop form').forEach(function (f) {
      f.addEventListener('submit', function (e) {
        if (e.defaultPrevented) { return; } // o componentes.js recusou (campo obrigatório)
        e.preventDefault();
        var botoes = f.querySelectorAll('[type=submit]'), erro = f.querySelector('[data-erro-envio]') || f.closest('dialog').querySelector('[data-passo]:not([hidden]) [data-erro-envio]');
        botoes.forEach(function (b) { b.disabled = true; });
        fetch(f.action, { method: 'POST', body: new FormData(f), credentials: 'same-origin',
          headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
          .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, status: r.status, j: j }; }); })
          .then(function (res) {
            if (res.ok) { f.closest('dialog').close(); aviso(res.j.mensagem || 'Feito.'); atualizar(); return; }
            if (res.status === 419 || res.status === 401) { location.reload(); return; }
            var msg = res.j.errors ? Object.keys(res.j.errors).map(function (k) { return res.j.errors[k][0]; }).join(' ') : (res.j.message || 'Não foi possível concluir (erro ' + res.status + ').');
            if (erro) { erro.textContent = msg; erro.hidden = false; } else { aviso(msg, true); }
          })
          .catch(function () { if (erro) { erro.textContent = 'Sem conexão com o portal. Tente de novo.'; erro.hidden = false; } })
          .then(function () { botoes.forEach(function (b) { b.disabled = false; }); });
      });
    });

    function dadosDo(card) { try { return JSON.parse(card.dataset.ferrLote || '{}'); } catch (x) { return null; } }
    conteudo.addEventListener('click', function (e) {
      var start = e.target.closest('[data-ferr-start]');
      if (start) { var d = dadosDo(start.closest('[data-ferr-lote]')); if (d && d.lote) { abrirStart(d); } return; }
      var ok = e.target.closest('[data-ferr-ok]');
      if (ok) { var dk = dadosDo(ok.closest('[data-ferr-lote]')); if (dk && dk.lote) { abrirFim(dk); } return; }
      if (e.target.closest('a, button')) { return; }
      var card = e.target.closest('[data-ferr-encerrar]');
      if (card) { var dc = dadosDo(card); if (dc && dc.lote) { abrirFim(dc); } }
    });
    conteudo.addEventListener('keydown', function (e) {
      if ((e.key === 'Enter' || e.key === ' ') && e.target.matches && e.target.matches('[data-ferr-encerrar]')) {
        e.preventDefault(); var dc = dadosDo(e.target); if (dc && dc.lote) { abrirFim(dc); }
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
