/*
 * Tour de boas-vindas (pedido do usuário em 12/12/2026). Os passos vêm do servidor (App\Services\BoasVindas\TourBoasVindas,
 * JSON dentro de [data-boas-vindas]); aqui só a tela: um destaque recortado sobre cada parte da página (menu, sino, foto,
 * sair…) e um cartão com o texto. Sem alvo visível, o cartão fica no centro. No celular, os passos do menu abrem o menu
 * lateral e o fecham depois. Teclado: setas avançam/voltam, Esc pula, Tab fica dentro do cartão.
 * Concluir ou pular avisa o servidor (rota boas-vindas.concluir) e o tour não abre mais sozinho.
 */
(function () {
  'use strict';
  var raiz = document.querySelector('[data-boas-vindas]');
  if (!raiz) return;
  var passos;
  try { passos = JSON.parse(raiz.querySelector('script').textContent); } catch (e) { return; }
  if (!passos || !passos.length) return;

  var indice = -1, menuAbertoPeloTour = false, focoAntes = null, aberto = false, quadro = 0, alvoAtual = null;
  var caixaMenu = document.getElementById('menu-aberto');
  var reduzir = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function criar(tag, classe, texto) {
    var el = document.createElement(tag);
    if (classe) el.className = classe;
    if (texto !== undefined) el.textContent = texto;
    return el;
  }

  // ----- Estrutura: fundo (bloqueia cliques), destaque (recorte) e cartão (diálogo) -----
  var fundo = criar('div', 'tour-fundo');
  var destaque = criar('div', 'tour-destaque');
  destaque.setAttribute('aria-hidden', 'true');
  var cartao = criar('div', 'tour-cartao');
  cartao.setAttribute('role', 'dialog');
  cartao.setAttribute('aria-modal', 'true');
  cartao.setAttribute('aria-labelledby', 'tour-titulo');
  cartao.setAttribute('aria-describedby', 'tour-texto');
  var contador = criar('p', 'tour-contador');
  var titulo = criar('h2', 'tour-titulo');
  titulo.id = 'tour-titulo';
  titulo.tabIndex = -1;
  var texto = criar('div', 'tour-texto');
  texto.id = 'tour-texto';
  var pontos = criar('div', 'tour-pontos');
  pontos.setAttribute('aria-hidden', 'true');
  var acoes = criar('div', 'tour-acoes');
  var pular = criar('button', 'tour-pular', 'Pular tour');
  pular.type = 'button';
  var voltar = criar('button', 'botao secundario', 'Voltar');
  voltar.type = 'button';
  var avancar = criar('button', 'botao', 'Avançar');
  avancar.type = 'button';
  var espaco = criar('span', 'tour-espaco');
  acoes.append(pular, espaco, voltar, avancar);
  cartao.append(contador, titulo, texto, pontos, acoes);
  passos.forEach(function () { pontos.appendChild(criar('span')); });

  pular.addEventListener('click', function () { terminar(); });
  voltar.addEventListener('click', function () { ir(indice - 1); });
  avancar.addEventListener('click', function () { indice >= passos.length - 1 ? terminar() : ir(indice + 1); });
  fundo.addEventListener('click', function (e) { e.preventDefault(); avancar.focus(); });

  // ----- Alvo do passo -----
  function visivel(el) {
    if (!el || !el.getClientRects().length) return false;
    var r = el.getBoundingClientRect();
    return r.width > 0 && r.height > 0 && r.right > 0 && r.bottom > 0 && r.left < window.innerWidth && r.top < window.innerHeight * 3;
  }

  function noMenu(el) { return !!(el && el.closest('.menu-lateral')); }

  function resolver(seletores) {
    for (var i = 0; i < seletores.length; i++) {
      var el = null;
      try { el = document.querySelector(seletores[i]); } catch (e) { el = null; }
      if (!el) continue;
      // Link dentro de uma seção fechada do menu: destaca o título da seção (que leva até ele).
      var bloco = el.closest('.menu-bloco.fechado');
      if (bloco && bloco.querySelector('.menu-secao')) el = bloco.querySelector('.menu-secao');
      return el;
    }
    return null;
  }

  function abrirMenuSePreciso(el) {
    if (!el || !noMenu(el) || !caixaMenu || visivel(el)) return false;
    if (!caixaMenu.checked) {
      caixaMenu.checked = true;
      menuAbertoPeloTour = true;
      return true;
    }
    return false;
  }

  function fecharMenuDoTour() {
    if (menuAbertoPeloTour && caixaMenu) caixaMenu.checked = false;
    menuAbertoPeloTour = false;
  }

  // ----- Posição do destaque e do cartão -----
  function posicionar() {
    quadro = 0;
    var el = alvoAtual;
    var margem = 12, largura = window.innerWidth, altura = window.innerHeight;
    cartao.style.left = cartao.style.top = '';
    if (!el || !visivel(el)) {
      destaque.hidden = true;
      fundo.classList.add('escuro');
      cartao.classList.add('centro');
      return;
    }
    var r = el.getBoundingClientRect(), folga = 6;
    destaque.hidden = false;
    fundo.classList.remove('escuro');
    cartao.classList.remove('centro');
    destaque.style.left = (r.left - folga) + 'px';
    destaque.style.top = (r.top - folga) + 'px';
    destaque.style.width = (r.width + folga * 2) + 'px';
    destaque.style.height = (r.height + folga * 2) + 'px';

    var c = cartao.getBoundingClientRect(), x, y;
    if (largura < 600) { // celular: o cartão fica em baixo (ou em cima, se o alvo estiver na metade de baixo)
      x = margem;
      y = r.top + r.height / 2 > altura / 2 && r.height < altura / 2 ? margem : altura - c.height - margem;
    } else if (r.right + margem + c.width <= largura - margem) { // à direita do alvo (menu lateral)
      x = r.right + margem + folga;
      y = r.top + r.height / 2 - c.height / 2;
    } else if (r.bottom + margem + c.height <= altura - margem) { // abaixo (topo da página)
      x = r.left + r.width / 2 - c.width / 2;
      y = r.bottom + margem + folga;
    } else if (r.top - margem - c.height >= margem) { // acima
      x = r.left + r.width / 2 - c.width / 2;
      y = r.top - margem - folga - c.height;
    } else { // à esquerda
      x = r.left - margem - folga - c.width;
      y = r.top + r.height / 2 - c.height / 2;
    }
    cartao.style.left = Math.max(margem, Math.min(x, largura - c.width - margem)) + 'px';
    cartao.style.top = Math.max(margem, Math.min(y, altura - c.height - margem)) + 'px';
  }

  function reposicionar() {
    if (aberto && !quadro) quadro = window.requestAnimationFrame(posicionar);
  }

  // ----- Passos -----
  function ir(novo) {
    if (novo < 0 || novo >= passos.length) return;
    indice = novo;
    var p = passos[indice];
    contador.textContent = 'Passo ' + (indice + 1) + ' de ' + passos.length;
    titulo.textContent = p.titulo;
    texto.textContent = '';
    (p.texto || []).forEach(function (t) { texto.appendChild(criar('p', '', t)); });
    Array.prototype.forEach.call(pontos.children, function (s, i) { s.className = i === indice ? 'atual' : (i < indice ? 'visto' : ''); });
    voltar.hidden = indice === 0;
    avancar.textContent = indice === 0 ? 'Começar' : (indice === passos.length - 1 ? 'Concluir' : 'Avançar');
    pular.hidden = indice === passos.length - 1;

    var el = resolver(p.alvo || []);
    if (!el || !noMenu(el)) fecharMenuDoTour();
    var esperar = abrirMenuSePreciso(el);
    alvoAtual = el;
    var mostrar = function () {
      if (el && visivel(el)) el.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: reduzir ? 'auto' : 'smooth' });
      posicionar();
      window.setTimeout(posicionar, reduzir ? 0 : 320); // depois da rolagem suave
      titulo.focus({ preventScroll: true });
    };
    esperar ? window.setTimeout(mostrar, 260) : mostrar();
  }

  function teclas(e) {
    if (!aberto) return;
    if (e.key === 'Escape') { e.preventDefault(); terminar(); return; }
    var campo = e.target && /^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName);
    if (!campo && e.key === 'ArrowRight') { e.preventDefault(); indice >= passos.length - 1 ? terminar() : ir(indice + 1); return; }
    if (!campo && e.key === 'ArrowLeft') { e.preventDefault(); ir(indice - 1); return; }
    if (e.key === 'Tab') { // foco preso no cartão
      var focaveis = Array.prototype.filter.call(cartao.querySelectorAll('button'), function (b) { return !b.hidden; });
      if (!focaveis.length) return;
      var primeiro = focaveis[0], ultimo = focaveis[focaveis.length - 1];
      if (!cartao.contains(document.activeElement)) { e.preventDefault(); primeiro.focus(); return; }
      if (e.shiftKey && (document.activeElement === primeiro || document.activeElement === titulo)) { e.preventDefault(); ultimo.focus(); }
      else if (!e.shiftKey && document.activeElement === ultimo) { e.preventDefault(); primeiro.focus(); }
    }
  }

  function comecar() {
    if (aberto) return;
    aberto = true;
    focoAntes = document.activeElement;
    document.body.append(fundo, destaque, cartao);
    document.documentElement.classList.add('tour-aberto');
    document.addEventListener('keydown', teclas, true);
    window.addEventListener('resize', reposicionar);
    window.addEventListener('scroll', reposicionar, true);
    ir(0);
  }

  function terminar() {
    if (!aberto) return;
    aberto = false;
    fecharMenuDoTour();
    document.removeEventListener('keydown', teclas, true);
    window.removeEventListener('resize', reposicionar);
    window.removeEventListener('scroll', reposicionar, true);
    [fundo, destaque, cartao].forEach(function (el) { el.remove(); });
    document.documentElement.classList.remove('tour-aberto');
    if (focoAntes && focoAntes.focus) { try { focoAntes.focus({ preventScroll: true }); } catch (e) {} }
    // Tira o ?tour=1 do endereço (recarregar não abre de novo).
    try {
      var url = new URL(window.location.href);
      if (url.searchParams.has('tour')) { url.searchParams.delete('tour'); window.history.replaceState(null, '', url.toString()); }
    } catch (e) {}
    if (window.fetch) {
      fetch(raiz.dataset.concluir, {
        method: 'POST', credentials: 'same-origin', keepalive: true,
        headers: { 'X-CSRF-TOKEN': raiz.dataset.csrf, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
      }).catch(function () {});
    }
  }

  // Começa depois que a página se arruma (fontes, imagens do topo); no máximo 3 s depois de abrir.
  var comecou = false;
  var iniciar = function () { if (!comecou) { comecou = true; window.setTimeout(comecar, 450); } };
  document.readyState === 'complete' ? iniciar() : window.addEventListener('load', iniciar);
  window.setTimeout(iniciar, 2500);
})();
