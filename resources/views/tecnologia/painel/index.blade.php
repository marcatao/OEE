<!DOCTYPE html>
{{-- Painel de TI para a TV (55", 1920×1080 ou 4K): tela inteira, sempre escura, sem menu. Atualiza sozinha a cada 30 s. --}}
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title>Painel de TI · {{ config('oee.nome') }}</title>
  <link rel="icon" type="image/svg+xml" href="{{ asset('oee/img/alumbra-icone.svg') }}">
  <link rel="stylesheet" href="{{ asset('oee/css/portal.css') }}?v={{ @filemtime(public_path('oee/css/portal.css')) }}">
</head>
<body class="tv-ti">
  <header class="tv-topo">
    <div class="tv-marca">
      <img src="{{ asset('oee/img/alumbra-icone.svg') }}" alt="">
      <div>
        <h1>Central de TI</h1>
        <p>{{ config('oee.nome') }} · chamados da Tecnologia e dispositivos IoT</p>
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

  <main class="tv-conteudo" data-tv-conteudo data-url="{{ route('painel-ti', ['parcial' => 1]) }}">
    @include('tecnologia.painel._conteudo')
  </main>

  <script>
  (function () {
    'use strict';
    var conteudo = document.querySelector('[data-tv-conteudo]');
    var hora = document.querySelector('[data-tv-hora]');
    var data = document.querySelector('[data-tv-data]');
    var atualizado = document.querySelector('[data-tv-atualizado]');
    var vivo = document.querySelector('[data-tv-vivo]');
    var calma = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var falhas = 0;
    var abertoEm = Date.now();

    // Relógio (hora local do aparelho da TV).
    var fmtData = new Intl.DateTimeFormat('pt-BR', { weekday: 'long', day: '2-digit', month: 'long' });
    function relogio() {
      var d = new Date();
      hora.textContent = String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
      var t = fmtData.format(d);
      data.textContent = t.charAt(0).toUpperCase() + t.slice(1);
    }
    relogio();
    setInterval(relogio, 1000);

    // Rolagem automática das listas que não cabem (desce devagar, para no fim e volta ao topo).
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
          if (el.scrollTop + el.clientHeight >= el.scrollHeight - 2) {
            pausa = 80;
            el.scrollTo({ top: 0, behavior: 'smooth' });
            return;
          }
          el.scrollTop += 1;
        }, 50));
      });
    }
    iniciarRolagens();

    // Atualização a cada 30 s só da área de dados (sem piscar a tela).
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
        .catch(function () {
          falhas++;
          vivo.classList.add('tv-vivo-falha');
          if (falhas >= 6) { location.reload(); }
        });
      // Recarrega a página inteira a cada 6 h (pega CSS novo e evita vazamento de memória do navegador da TV).
      if (Date.now() - abertoEm > 6 * 3600 * 1000) { location.reload(); }
    }
    setInterval(atualizar, 30000);

    // Tela cheia.
    var botao = document.querySelector('[data-tv-tela-cheia]');
    botao.addEventListener('click', function () {
      if (document.fullscreenElement) { document.exitFullscreen(); } else if (document.documentElement.requestFullscreen) { document.documentElement.requestFullscreen(); }
    });

    // Esconde o cursor parado.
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
