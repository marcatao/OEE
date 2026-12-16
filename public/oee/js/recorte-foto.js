/*
 * Recorte da foto de perfil (Meu perfil; pedido do usuário em 16/12/2026). Escolhida a imagem (ou "Ajustar a foto
 * atual"), abre o quadro [data-recorte-dialogo]: arrastar move, controle/rodinha/+− aproximam (1× a 4×), "Girar" vira
 * 90°, "Centralizar" volta ao início; setas do teclado também movem. "Salvar foto" desenha o recorte num JPEG quadrado
 * de SAIDA px, troca o arquivo do <input name="foto"> por ele e envia o formulário (o servidor continua sendo a regra
 * única: App\Services\FotoPerfil, que manda também ao Entra ID). A imagem sempre cobre o quadro inteiro (sem sobra).
 * A mesma conta do app (CalculoRecorte): escala base = cobrir o quadro; deslocamento limitado à sobra da imagem.
 */
(function () {
  var raiz = document.querySelector('[data-recorte-foto]');
  var dialogo = document.querySelector('[data-recorte-dialogo]');
  if (!raiz || !dialogo || !window.HTMLCanvasElement) return;

  var SAIDA = 800;
  var ZOOM_MAX = 4;
  var entrada = raiz.querySelector('[data-recorte-arquivo]');
  var form = entrada.form;
  var area = dialogo.querySelector('[data-recorte-area]');
  var canvas = dialogo.querySelector('[data-recorte-canvas]');
  var faixa = dialogo.querySelector('[data-recorte-zoom-faixa]');
  var erro = dialogo.querySelector('[data-recorte-erro]');
  var ctx = canvas.getContext('2d');

  var img = null, giro = 0, zoom = 1, dx = 0, dy = 0, lado = 0, nomeArquivo = 'foto.jpg', salvo = false;

  function mostrarErro(texto) { erro.textContent = texto || ''; erro.hidden = !texto; }

  function dimensoes() {
    var deitada = giro % 180 !== 0;
    return { l: deitada ? img.naturalHeight : img.naturalWidth, a: deitada ? img.naturalWidth : img.naturalHeight };
  }
  function escala() { var d = dimensoes(); return (lado / Math.min(d.l, d.a)) * zoom; }
  function limitar() {
    var d = dimensoes(), e = escala();
    var mx = Math.max(0, (d.l * e - lado) / 2), my = Math.max(0, (d.a * e - lado) / 2);
    dx = Math.min(mx, Math.max(-mx, dx));
    dy = Math.min(my, Math.max(-my, dy));
  }
  function desenharEm(c, tamanho) {
    var k = tamanho / lado, e = escala() * k;
    c.save();
    c.fillStyle = '#ffffff'; // PNG transparente: fundo branco, como no servidor
    c.fillRect(0, 0, tamanho, tamanho);
    c.translate(tamanho / 2 + dx * k, tamanho / 2 + dy * k);
    c.rotate(giro * Math.PI / 180);
    c.scale(e, e);
    c.imageSmoothingQuality = 'high';
    c.drawImage(img, -img.naturalWidth / 2, -img.naturalHeight / 2);
    c.restore();
  }
  function desenhar() {
    if (!img) return;
    var r = window.devicePixelRatio || 1;
    lado = area.clientWidth;
    if (canvas.width !== Math.round(lado * r)) { canvas.width = canvas.height = Math.round(lado * r); }
    limitar();
    desenharEm(ctx, canvas.width);
  }
  function definirZoom(z, cx, cy) {
    var antes = zoom;
    zoom = Math.min(ZOOM_MAX, Math.max(1, z));
    // Aproxima em torno do ponto (cx, cy relativos ao centro do quadro): o que está sob o mouse fica no lugar.
    var f = zoom / antes;
    dx = (dx - (cx || 0)) * f + (cx || 0);
    dy = (dy - (cy || 0)) * f + (cy || 0);
    faixa.value = zoom;
    desenhar();
  }
  function centralizar() { zoom = 1; dx = dy = 0; faixa.value = 1; desenhar(); }

  function abrir(src, nome) {
    mostrarErro('');
    salvo = false;
    var nova = new Image();
    nova.onload = function () {
      img = nova; giro = 0; nomeArquivo = (nome || 'foto').replace(/\.[^.]+$/, '') + '.jpg';
      if (!dialogo.open) dialogo.showModal();
      centralizar();
      area.focus();
    };
    nova.onerror = function () {
      entrada.value = '';
      alert('Não foi possível abrir essa imagem. Escolha uma foto JPG, PNG ou WEBP.');
    };
    nova.src = src;
  }

  entrada.addEventListener('change', function () {
    var arq = entrada.files && entrada.files[0];
    if (!arq || salvo) return;
    if (!/^image\/(jpeg|png|webp)$/.test(arq.type)) {
      entrada.value = '';
      alert('A foto precisa ser JPG, PNG ou WEBP.');
      return;
    }
    var leitor = new FileReader();
    leitor.onload = function () { abrir(leitor.result, arq.name); };
    leitor.readAsDataURL(arq);
  });
  raiz.querySelectorAll('[data-recorte-atual]').forEach(function (b) {
    b.addEventListener('click', function () { abrir(b.dataset.recorteAtual, 'foto'); });
  });

  // Arrastar (mouse, toque e caneta)
  var arrasto = null;
  area.addEventListener('pointerdown', function (e) {
    if (!img) return;
    arrasto = { x: e.clientX, y: e.clientY, dx: dx, dy: dy };
    area.setPointerCapture(e.pointerId);
    area.classList.add('arrastando');
  });
  area.addEventListener('pointermove', function (e) {
    if (!arrasto) return;
    dx = arrasto.dx + (e.clientX - arrasto.x);
    dy = arrasto.dy + (e.clientY - arrasto.y);
    desenhar();
  });
  function soltar() { arrasto = null; area.classList.remove('arrastando'); }
  area.addEventListener('pointerup', soltar);
  area.addEventListener('pointercancel', soltar);
  area.addEventListener('wheel', function (e) {
    if (!img) return;
    e.preventDefault();
    var r = area.getBoundingClientRect();
    definirZoom(zoom * (e.deltaY < 0 ? 1.1 : 1 / 1.1), e.clientX - r.left - r.width / 2, e.clientY - r.top - r.height / 2);
  }, { passive: false });
  area.addEventListener('keydown', function (e) {
    var passo = e.shiftKey ? 30 : 8, mover = { ArrowLeft: [passo, 0], ArrowRight: [-passo, 0], ArrowUp: [0, passo], ArrowDown: [0, -passo] }[e.key];
    if (mover) { e.preventDefault(); dx += mover[0]; dy += mover[1]; desenhar(); return; }
    if (e.key === '+' || e.key === '=') { e.preventDefault(); definirZoom(zoom * 1.1); }
    if (e.key === '-') { e.preventDefault(); definirZoom(zoom / 1.1); }
  });

  faixa.addEventListener('input', function () { definirZoom(parseFloat(faixa.value)); });
  dialogo.querySelectorAll('[data-recorte-zoom]').forEach(function (b) {
    b.addEventListener('click', function () { definirZoom(zoom * (b.dataset.recorteZoom === '1' ? 1.2 : 1 / 1.2)); });
  });
  dialogo.querySelector('[data-recorte-girar]').addEventListener('click', function () {
    var x = dx; dx = -dy; dy = x; // o ponto do centro gira junto
    giro = (giro + 90) % 360;
    desenhar();
  });
  dialogo.querySelector('[data-recorte-centralizar]').addEventListener('click', centralizar);

  function cancelar() {
    if (!salvo) entrada.value = '';
    if (dialogo.open) dialogo.close();
  }
  dialogo.querySelector('[data-recorte-cancelar]').addEventListener('click', cancelar);
  dialogo.addEventListener('cancel', function () { if (!salvo) entrada.value = ''; });

  dialogo.querySelector('[data-recorte-usar]').addEventListener('click', function () {
    if (!img) return;
    var saida = document.createElement('canvas');
    saida.width = saida.height = SAIDA;
    var c = saida.getContext('2d');
    desenharEm(c, SAIDA);
    var botao = this;
    botao.disabled = true;
    saida.toBlob(function (blob) {
      try {
        if (!blob || typeof DataTransfer === 'undefined') throw new Error('sem suporte');
        var dt = new DataTransfer();
        dt.items.add(new File([blob], nomeArquivo, { type: 'image/jpeg' }));
        salvo = true;
        entrada.files = dt.files;
        var remover = form.querySelector('[name="remover_foto"]');
        if (remover) remover.checked = false;
        dialogo.close();
        if (form.requestSubmit) form.requestSubmit(); else form.submit();
      } catch (e) {
        botao.disabled = false;
        mostrarErro('Este navegador não deixou recortar a foto. Atualize o navegador ou envie a foto já quadrada.');
      }
    }, 'image/jpeg', 0.9);
  });

  window.addEventListener('resize', function () { if (dialogo.open) desenhar(); });
})();
