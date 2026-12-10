/*
 * Integra (mural da empresa): curtir, comentar, excluir comentário, "Carregar mais", visualizações e imagem em tela
 * cheia, sem recarregar a página. As regras ficam no servidor (App\Services\Integra\MuralIntegra); aqui só a tela.
 */
(function () {
  'use strict';
  var raiz = document.querySelector('[data-integra]');
  if (!raiz || !window.fetch) return;
  var csrf = raiz.dataset.csrf;

  function pedir(url, opcoes) {
    opcoes = opcoes || {};
    opcoes.credentials = 'same-origin';
    opcoes.headers = Object.assign({ 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest', 'Accept': opcoes.html ? 'text/html' : 'application/json' }, opcoes.headers || {});
    return fetch(url, opcoes).then(function (r) {
      if (r.status === 419) throw new Error('A sessão expirou. Atualize a página.');
      if (r.status === 422) return r.json().then(function (d) { throw new Error(primeiroErro(d)); });
      if (!r.ok) throw new Error('Não foi possível concluir (erro ' + r.status + '). Tente de novo.');
      if (!opcoes.html && !/json/i.test(r.headers.get('Content-Type') || '')) throw new Error('O servidor respondeu de um jeito inesperado. Atualize a página e tente de novo.');
      return opcoes.html ? r.text() : r.json();
    });
  }

  function primeiroErro(d) {
    if (d && d.errors) { for (var k in d.errors) { return d.errors[k][0]; } }
    return (d && d.message) || 'Confira o que foi digitado.';
  }

  function avisar(perto, mensagem) {
    var antigo = perto.querySelector(':scope > .integra-erro');
    if (antigo) antigo.remove();
    if (!mensagem) return;
    var p = document.createElement('p');
    p.className = 'erro integra-erro';
    p.setAttribute('role', 'alert');
    p.textContent = mensagem;
    perto.appendChild(p);
  }

  function numero(n) { return Number(n || 0).toLocaleString('pt-BR'); }

  function abrirComentarios(botao, focar) {
    var post = botao.closest('[data-post-id]');
    var bloco = post.querySelector('[data-comentarios]');
    var abrir = bloco.hidden;
    bloco.hidden = !abrir;
    botao.setAttribute('aria-expanded', String(abrir));
    if (!abrir) return;
    if (bloco.dataset.carregado) { if (focar) focarCampo(bloco); return; }
    bloco.textContent = 'Carregando comentários…';
    pedir(botao.dataset.abrirComentarios, { html: true }).then(function (html) {
      bloco.innerHTML = html;
      bloco.dataset.carregado = '1';
      if (focar) focarCampo(bloco);
    }).catch(function (e) { bloco.textContent = ''; avisar(bloco, e.message); });
  }

  function focarCampo(bloco) {
    var campo = bloco.querySelector('textarea');
    if (campo) campo.focus();
  }

  function trocarComentarios(bloco, dados) {
    bloco.innerHTML = dados.html;
    bloco.dataset.carregado = '1';
    var total = bloco.closest('[data-post-id]').querySelector('[data-total-comentarios]');
    if (total) total.textContent = numero(dados.total);
  }

  // Cliques: curtir, comentários, excluir comentário, carregar mais, imagem em tela cheia.
  raiz.addEventListener('click', function (ev) {
    var curtir = ev.target.closest('[data-curtir]');
    if (curtir) {
      curtir.disabled = true;
      pedir(curtir.dataset.curtir, { method: 'POST' }).then(function (d) {
        curtir.setAttribute('aria-pressed', String(!!d.curtiu));
        curtir.querySelector('[data-total]').textContent = numero(d.total);
      }).catch(function (e) { avisar(curtir.closest('footer'), e.message); })
        .finally(function () { curtir.disabled = false; });
      return;
    }
    var comentarios = ev.target.closest('[data-abrir-comentarios]');
    if (comentarios) { abrirComentarios(comentarios, true); return; }

    var excluir = ev.target.closest('[data-excluir-comentario]');
    if (excluir) {
      if (!confirm('Excluir este comentário?')) return;
      var bloco = excluir.closest('[data-comentarios]');
      excluir.disabled = true;
      pedir(excluir.dataset.excluirComentario, { method: 'DELETE' }).then(function (d) { trocarComentarios(bloco, d); })
        .catch(function (e) { excluir.disabled = false; avisar(bloco, e.message); });
      return;
    }
    var mais = ev.target.closest('[data-mais]');
    if (mais) {
      mais.disabled = true;
      mais.textContent = 'Carregando…';
      pedir(mais.dataset.mais, { html: true }).then(function (html) {
        var molde = document.createElement('template');
        molde.innerHTML = html;
        var novos = Array.prototype.slice.call(molde.content.querySelectorAll('[data-post-id]'));
        mais.replaceWith(molde.content);
        novos.forEach(observar);
        var primeiro = raiz.querySelector('[data-post-id="' + (novos[0] && novos[0].dataset.postId) + '"]');
        if (primeiro) primeiro.setAttribute('tabindex', '-1'), primeiro.focus({ preventScroll: true });
      }).catch(function (e) { mais.disabled = false; mais.textContent = 'Carregar mais'; avisar(mais.parentNode, e.message); });
      return;
    }
    var imagem = ev.target.closest('.integra-texto img');
    if (imagem && !imagem.closest('a')) {
      var dialogo = raiz.querySelector('[data-imagem-cheia]');
      if (!dialogo || !dialogo.showModal) return;
      var img = dialogo.querySelector('img');
      img.src = imagem.currentSrc || imagem.src;
      img.alt = imagem.alt || '';
      dialogo.showModal();
    }
  });

  // Comentar: Enter envia, Shift+Enter quebra a linha.
  raiz.addEventListener('keydown', function (ev) {
    if (ev.key !== 'Enter' || ev.shiftKey || ev.isComposing || !ev.target.matches('[data-comentar] textarea')) return;
    ev.preventDefault();
    ev.target.form.requestSubmit();
  });

  raiz.addEventListener('submit', function (ev) {
    var form = ev.target.closest('[data-comentar]');
    if (!form) return;
    ev.preventDefault();
    var campo = form.querySelector('textarea');
    if (!campo.value.trim()) { avisar(form, 'Escreva o comentário.'); campo.focus(); return; }
    var botao = form.querySelector('button');
    botao.disabled = true;
    var bloco = form.closest('[data-comentarios]');
    pedir(form.action, { method: 'POST', body: new FormData(form) }).then(function (d) {
      trocarComentarios(bloco, d);
      focarCampo(bloco);
    }).catch(function (e) { botao.disabled = false; avisar(form, e.message); });
  }, true);

  // Visualizações: a postagem que ficou pelo menos metade na tela por 1 s conta como vista (uma vez por pessoa).
  var urlVistas = raiz.dataset.visualizacoes;
  var pendentes = {};
  var enviando = null;
  function enviarVistas() {
    var ids = Object.keys(pendentes);
    if (!ids.length || !urlVistas) return;
    pendentes = {};
    var corpo = new FormData();
    ids.forEach(function (id) { corpo.append('ids[]', id); });
    pedir(urlVistas, { method: 'POST', body: corpo }).catch(function () { ids.forEach(function (id) { pendentes[id] = true; }); });
  }
  var observador = ('IntersectionObserver' in window && urlVistas) ? new IntersectionObserver(function (entradas) {
    entradas.forEach(function (e) {
      var el = e.target;
      if (e.isIntersecting) {
        el._vista = setTimeout(function () {
          pendentes[el.dataset.postId] = true;
          observador.unobserve(el);
          clearTimeout(enviando);
          enviando = setTimeout(enviarVistas, 1500);
        }, 1000);
      } else {
        clearTimeout(el._vista);
      }
    });
  }, { threshold: 0.5 }) : null;
  function observar(el) { if (observador) observador.observe(el); }
  raiz.querySelectorAll('[data-post-id]').forEach(observar);
  window.addEventListener('pagehide', enviarVistas);

  // Painel de filtros recolhido: abre pelo botão "Filtrar"; Esc, o X ou clique fora fecham.
  var gaveta = raiz.querySelector('[data-gaveta-filtros]');
  var abrirFiltros = raiz.querySelector('[data-abrir-filtros]');
  if (gaveta && abrirFiltros && gaveta.showModal) {
    abrirFiltros.addEventListener('click', function () {
      gaveta.showModal();
      abrirFiltros.setAttribute('aria-expanded', 'true');
      var campo = gaveta.querySelector('[data-busca-assunto]') || gaveta.querySelector('a[aria-current], a');
      if (campo) campo.focus();
    });
    gaveta.addEventListener('close', function () { abrirFiltros.setAttribute('aria-expanded', 'false'); abrirFiltros.focus(); });
    gaveta.addEventListener('click', function (ev) { if (ev.target === gaveta) gaveta.close(); }); // clique no fundo
    var buscaAssunto = gaveta.querySelector('[data-busca-assunto]');
    if (buscaAssunto) {
      buscaAssunto.addEventListener('input', function () {
        var termo = buscaAssunto.value.trim().toLowerCase();
        var algum = false;
        gaveta.querySelectorAll('[data-lista-assuntos] li[data-nome]').forEach(function (li) {
          var mostra = !termo || li.dataset.nome.indexOf(termo) !== -1;
          li.hidden = !mostra;
          algum = algum || mostra;
        });
        gaveta.querySelector('[data-assunto-vazio]').hidden = algum;
      });
    }
  }
  // "/" leva para a busca do mural (fora de campos de texto).
  var busca = raiz.querySelector('[data-atalho-busca]');
  document.addEventListener('keydown', function (ev) {
    if (!busca || ev.key !== '/' || ev.ctrlKey || ev.metaKey || ev.altKey) return;
    if (ev.target.closest('input, textarea, select, [contenteditable="true"]')) return;
    ev.preventDefault();
    busca.focus();
  });

  // Quem curtiu e quem viu (autor e moderadores): carrega ao abrir.
  raiz.querySelectorAll('[data-audiencia]').forEach(function (d) {
    d.addEventListener('toggle', function () {
      if (!d.open || d.dataset.carregado) return;
      var lista = d.querySelector('[data-audiencia-lista]');
      pedir(d.dataset.audiencia, { html: true }).then(function (html) { lista.innerHTML = html; d.dataset.carregado = '1'; })
        .catch(function (e) { lista.textContent = ''; avisar(lista, e.message); });
    });
  });

  // Abrir direto nos comentários (#comentarios-123, do aviso do sino).
  var alvo = location.hash && document.querySelector(location.hash + '[data-comentarios]');
  if (alvo && alvo.hidden) {
    var botao = alvo.closest('[data-post-id]').querySelector('[data-abrir-comentarios]');
    if (botao) abrirComentarios(botao, false);
  }
})();
