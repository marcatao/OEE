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
    {{-- Música ambiente (rádios em App\Services\Tecnologia\PainelTi::RADIOS). A escolha fica guardada na TV. --}}
    <div class="tv-musica" data-tv-musica>
      <button type="button" class="tv-botao tv-musica-botao" data-tv-musica-tocar aria-pressed="false" title="Ligar ou desligar a música">
        <span class="tv-musica-ondas" aria-hidden="true"><i></i><i></i><i></i></span><span data-tv-musica-rotulo>Música</span>
      </button>
      <select class="tv-musica-estacao" data-tv-musica-estacao aria-label="Estação de música">
        @foreach (\App\Services\Tecnologia\PainelTi::RADIOS as $grupo => $radios)
          <optgroup label="{{ $grupo }}">
            @foreach ($radios as $nome => $url)<option value="{{ $url }}">{{ $nome }}</option>@endforeach
          </optgroup>
        @endforeach
      </select>
      <input type="range" class="tv-musica-volume" data-tv-musica-volume min="0" max="100" value="35" aria-label="Volume da música">
      <audio data-tv-musica-audio preload="none"></audio>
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

    // Música ambiente: liga/desliga, estação e volume guardados na TV; ligada, tenta tocar sozinha ao abrir (o navegador
    // pode exigir um clique: aí o primeiro clique ou tecla em qualquer lugar começa a tocar). Stream caiu = volta em 10 s.
    var musica = document.querySelector('[data-tv-musica]');
    var audio = musica.querySelector('[data-tv-musica-audio]');
    var botaoMusica = musica.querySelector('[data-tv-musica-tocar]');
    var rotuloMusica = musica.querySelector('[data-tv-musica-rotulo]');
    var estacao = musica.querySelector('[data-tv-musica-estacao]');
    var volume = musica.querySelector('[data-tv-musica-volume]');
    var pref = {};
    try { pref = JSON.parse(localStorage.getItem('oee-tv-musica') || '{}') || {}; } catch (e) {}
    function guardar() { try { localStorage.setItem('oee-tv-musica', JSON.stringify(pref)); } catch (e) {} }
    if (pref.estacao && Array.prototype.some.call(estacao.options, function (o) { return o.value === pref.estacao; })) { estacao.value = pref.estacao; }
    if (typeof pref.volume === 'number') { volume.value = pref.volume; }
    audio.volume = volume.value / 100;
    var religar;
    function mostrar(estado) {
      musica.classList.toggle('tv-musica-tocando', estado === 'tocando');
      musica.classList.toggle('tv-musica-aguardando', estado === 'clique');
      botaoMusica.setAttribute('aria-pressed', String(estado === 'tocando'));
      rotuloMusica.textContent = estado === 'tocando' ? 'Tocando' : (estado === 'clique' ? 'Clique para tocar' : (estado === 'carregando' ? 'Conectando…' : 'Música'));
    }
    function tocar() {
      clearTimeout(religar);
      audio.src = estacao.value; // stream ao vivo: recarregar volta para o "agora"
      mostrar('carregando');
      var p = audio.play();
      if (p && p.catch) {
        p.then(function () { mostrar('tocando'); }).catch(function (e) {
          if (e && e.name === 'NotAllowedError') {
            mostrar('clique');
            var primeiro = function () { document.removeEventListener('click', primeiro, true); document.removeEventListener('keydown', primeiro, true); if (pref.ligada) { tocar(); } };
            document.addEventListener('click', primeiro, true);
            document.addEventListener('keydown', primeiro, true);
          }
        });
      }
    }
    function parar() { clearTimeout(religar); audio.pause(); audio.removeAttribute('src'); audio.load(); mostrar('parado'); }
    botaoMusica.addEventListener('click', function (e) {
      e.stopPropagation();
      pref.ligada = !(pref.ligada && !audio.paused);
      guardar();
      if (pref.ligada) { tocar(); } else { parar(); }
    });
    estacao.addEventListener('change', function () { pref.estacao = estacao.value; guardar(); if (pref.ligada) { tocar(); } });
    volume.addEventListener('input', function () { audio.volume = volume.value / 100; pref.volume = Number(volume.value); guardar(); });
    audio.addEventListener('playing', function () { mostrar('tocando'); });
    audio.addEventListener('error', function () { if (pref.ligada) { mostrar('carregando'); religar = setTimeout(tocar, 10000); } });
    audio.addEventListener('ended', function () { if (pref.ligada) { religar = setTimeout(tocar, 3000); } });
    if (pref.ligada) { tocar(); }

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
