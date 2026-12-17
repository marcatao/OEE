/*
 * Imagem do componente da Ferramentaria (aprovações da SS; pedido do usuário em 17/12/2026). Cada [data-imagem-componente]
 * tem um <input type=file data-imagem-arquivo> e a prévia [data-ferr-previa]; a imagem pode vir de:
 *  - "Escolher arquivo" (o próprio input);
 *  - "Tirar print" [data-tirar-print]: o navegador pergunta qual tela, janela ou aba capturar, o portal tira a foto
 *    daquele instante e abre o quadro de recorte (arrastar para marcar a área); "Usar o recorte" põe a imagem no input;
 *  - colar com Ctrl+V (imagem copiada, ex.: Win+Shift+S): vai para o quadro que tem o foco ou foi usado por último (com
 *    um quadro só na tela, para ele).
 * O arquivo entra no próprio input (DataTransfer): o formulário envia como se tivesse sido escolhido.
 */
(function () {
  'use strict';
  var MAX = 20 * 1024 * 1024;
  var ativa = null;

  function zonaDe(el) { return el && el.closest ? el.closest('[data-imagem-componente]') : null; }
  function zonas() { return document.querySelectorAll('[data-imagem-componente]'); }
  function marcar(z) {
    if (ativa && ativa !== z) ativa.classList.remove('ferr-img-ativa');
    ativa = z;
    if (z) z.classList.add('ferr-img-ativa');
  }

  function mostrar(zona, arquivo) {
    var previa = zona.querySelector('[data-ferr-previa]');
    var aviso = zona.querySelector('[data-imagem-aviso]');
    if (aviso) aviso.textContent = arquivo && arquivo.size > MAX ? 'A imagem passa de 20 MB: escolha outra.' : '';
    if (!previa) return;
    previa.textContent = '';
    if (arquivo && /^image\//.test(arquivo.type)) {
      var img = document.createElement('img');
      img.alt = 'Prévia da imagem';
      img.src = URL.createObjectURL(arquivo);
      previa.appendChild(img);
    } else {
      previa.textContent = 'Sem imagem';
    }
  }

  function colocar(zona, blob, nome) {
    var input = zona.querySelector('[data-imagem-arquivo]');
    if (!input || typeof DataTransfer === 'undefined') return;
    var arquivo = blob instanceof File ? blob : new File([blob], nome, { type: blob.type || 'image/png' });
    var dt = new DataTransfer();
    dt.items.add(arquivo);
    input.files = dt.files;
    input.dispatchEvent(new Event('change', { bubbles: true }));
    marcar(zona);
  }

  document.addEventListener('change', function (e) {
    if (!e.target.matches || !e.target.matches('[data-imagem-arquivo]')) return;
    var z = zonaDe(e.target);
    if (z) mostrar(z, e.target.files && e.target.files[0]);
  });
  document.addEventListener('focusin', function (e) { var z = zonaDe(e.target); if (z) marcar(z); });
  document.addEventListener('pointerdown', function (e) { var z = zonaDe(e.target); if (z) marcar(z); });

  document.addEventListener('paste', function (e) {
    var itens = e.clipboardData && e.clipboardData.items;
    if (!itens) return;
    var arquivo = null;
    for (var i = 0; i < itens.length; i++) {
      if (itens[i].kind === 'file' && /^image\//.test(itens[i].type)) { arquivo = itens[i].getAsFile(); break; }
    }
    if (!arquivo) return;
    var todas = zonas();
    var z = zonaDe(e.target) || (ativa && document.contains(ativa) ? ativa : null) || (todas.length === 1 ? todas[0] : null);
    if (!z) return;
    e.preventDefault();
    var ext = (arquivo.type.split('/')[1] || 'png').replace('jpeg', 'jpg');
    colocar(z, arquivo, 'imagem-colada.' + ext);
  });

  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-tirar-print]');
    if (!b) return;
    e.preventDefault();
    var z = zonaDe(b);
    if (z) tirarPrint(z, b);
  });

  function tirarPrint(zona, botao) {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getDisplayMedia) {
      alert('Este navegador não deixa tirar o print. Use Win+Shift+S e cole aqui com Ctrl+V.');
      return;
    }
    botao.disabled = true;
    navigator.mediaDevices.getDisplayMedia({ video: true, audio: false }).then(function (stream) {
      var video = document.createElement('video');
      video.muted = true;
      video.playsInline = true;
      video.srcObject = stream;
      return video.play().then(function () {
        return new Promise(function (ok) { setTimeout(ok, 250); });
      }).then(function () {
        var canvas = document.createElement('canvas');
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        canvas.getContext('2d').drawImage(video, 0, 0);
        stream.getTracks().forEach(function (t) { t.stop(); });
        abrirRecorte(canvas, zona);
      }, function (erro) { stream.getTracks().forEach(function (t) { t.stop(); }); throw erro; });
    }).catch(function (erro) {
      if (erro && erro.name !== 'NotAllowedError' && erro.name !== 'AbortError') {
        alert('Não foi possível tirar o print (' + (erro.message || erro.name) + '). Use Win+Shift+S e cole aqui com Ctrl+V.');
      }
    }).then(function () { botao.disabled = false; });
  }

  // Quadro de recorte: a imagem capturada cabendo na tela; arrastar marca a área (sem arrastar = a imagem inteira).
  var dlg, area, tela, sel, origem, zonaAlvo, ret;
  function montar() {
    if (dlg) return;
    dlg = document.createElement('dialog');
    dlg.className = 'dialogo ferr-recorte';
    dlg.setAttribute('aria-labelledby', 'ferr-recorte-titulo');
    dlg.innerHTML = '<h2 id="ferr-recorte-titulo">Recortar o print</h2>'
      + '<p class="suave ferr-recorte-dica">Arraste sobre a imagem para marcar só a parte do componente. Sem marcar, vai a imagem inteira.</p>'
      + '<div class="ferr-recorte-area" data-recorte-area><canvas></canvas><div class="ferr-recorte-selecao" hidden></div></div>'
      + '<div class="acoes"><button type="button" class="botao" data-recorte-usar>Usar o recorte</button>'
      + '<button type="button" class="botao secundario" data-recorte-novo>Tirar de novo</button>'
      + '<button type="button" class="botao secundario" data-recorte-cancelar>Cancelar</button></div>';
    document.body.appendChild(dlg);
    area = dlg.querySelector('[data-recorte-area]');
    tela = area.querySelector('canvas');
    sel = area.querySelector('.ferr-recorte-selecao');
    var inicio = null;
    function ponto(e) {
      var r = tela.getBoundingClientRect();
      return { x: Math.max(0, Math.min(r.width, e.clientX - r.left)), y: Math.max(0, Math.min(r.height, e.clientY - r.top)), w: r.width, h: r.height };
    }
    area.addEventListener('pointerdown', function (e) {
      inicio = ponto(e);
      area.setPointerCapture(e.pointerId);
      ret = null;
      sel.hidden = true;
    });
    area.addEventListener('pointermove', function (e) {
      if (!inicio) return;
      var p = ponto(e);
      var x = Math.min(inicio.x, p.x), y = Math.min(inicio.y, p.y), w = Math.abs(p.x - inicio.x), h = Math.abs(p.y - inicio.y);
      if (w < 4 || h < 4) return;
      var off = tela.getBoundingClientRect(), base = area.getBoundingClientRect();
      sel.hidden = false;
      sel.style.left = (off.left - base.left + x) + 'px';
      sel.style.top = (off.top - base.top + y) + 'px';
      sel.style.width = w + 'px';
      sel.style.height = h + 'px';
      ret = { x: x / p.w, y: y / p.h, w: w / p.w, h: h / p.h };
    });
    area.addEventListener('pointerup', function () { inicio = null; });
    dlg.querySelector('[data-recorte-cancelar]').addEventListener('click', function () { dlg.close(); });
    dlg.querySelector('[data-recorte-novo]').addEventListener('click', function () {
      dlg.close();
      var b = zonaAlvo && zonaAlvo.querySelector('[data-tirar-print]');
      if (b) tirarPrint(zonaAlvo, b);
    });
    dlg.querySelector('[data-recorte-usar]').addEventListener('click', function () {
      var r = ret || { x: 0, y: 0, w: 1, h: 1 };
      var sx = Math.round(r.x * origem.width), sy = Math.round(r.y * origem.height);
      var sw = Math.max(1, Math.round(r.w * origem.width)), sh = Math.max(1, Math.round(r.h * origem.height));
      var c = document.createElement('canvas');
      c.width = sw; c.height = sh;
      c.getContext('2d').drawImage(origem, sx, sy, sw, sh, 0, 0, sw, sh);
      c.toBlob(function (blob) {
        if (blob && zonaAlvo) colocar(zonaAlvo, blob, 'print.png');
        dlg.close();
      }, 'image/png');
    });
  }

  function abrirRecorte(canvas, zona) {
    montar();
    origem = canvas;
    zonaAlvo = zona;
    ret = null;
    sel.hidden = true;
    tela.width = canvas.width;
    tela.height = canvas.height;
    tela.getContext('2d').drawImage(canvas, 0, 0);
    dlg.showModal();
  }
})();
