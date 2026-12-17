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
