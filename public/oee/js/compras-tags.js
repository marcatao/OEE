/* Compras: tags dos pedidos (compras._tags). Inclui e remove UMA tag por vez sem recarregar a página; sem este
   arquivo os formulários continuam funcionando (recarregam). */
(function () {
  'use strict';
  var token = (document.querySelector('meta[name="csrf-token"]') || {}).content
    || (document.querySelector('input[name="_token"]') || {}).value || '';

  function enviar(form) {
    return fetch(form.action, {
      method: 'POST', body: new FormData(form), credentials: 'same-origin',
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token }
    }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, json: j }; }); });
  }

  function desenhar(caixa, tags) {
    var lista = caixa.querySelector('[data-pc-tags-lista]');
    lista.textContent = '';
    tags.forEach(function (t) {
      var span = document.createElement('span');
      span.className = 'pc-tag';
      span.appendChild(document.createTextNode(t.tag + ' '));
      var form = document.createElement('form');
      form.method = 'post';
      form.action = t.remover;
      form.setAttribute('data-pc-tag-remover', '');
      var csrf = document.createElement('input');
      csrf.type = 'hidden'; csrf.name = '_token'; csrf.value = token;
      var botao = document.createElement('button');
      botao.type = 'submit'; botao.textContent = '×'; botao.title = 'Remover a tag';
      botao.setAttribute('aria-label', 'Remover a tag ' + t.tag);
      form.appendChild(csrf); form.appendChild(botao); span.appendChild(form);
      lista.appendChild(span);
    });
  }

  function aviso(caixa, texto) {
    var a = caixa.querySelector('.pc-tag-aviso');
    if (!a) { a = document.createElement('small'); a.className = 'pc-tag-aviso'; a.setAttribute('role', 'status'); caixa.appendChild(a); }
    a.textContent = texto || '';
  }

  document.addEventListener('submit', function (e) {
    var form = e.target;
    var incluir = form.matches('[data-pc-tag-incluir]');
    if (!incluir && !form.matches('[data-pc-tag-remover]')) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    var caixa = form.closest('[data-pc-tags]');
    var campo = incluir ? form.querySelector('input[name="tag"]') : null;
    if (campo && campo.value.trim() === '') { aviso(caixa, 'Digite a tag.'); campo.focus(); return; }
    enviar(form).then(function (r) {
      if (!r.ok) { aviso(caixa, r.json.erro || r.json.message || 'Não foi possível gravar a tag.'); return; }
      desenhar(caixa, r.json.tags || []);
      aviso(caixa, r.json.ok === 'O pedido já tem essa tag.' ? r.json.ok : '');
      if (campo) { campo.value = ''; campo.focus(); }
    }).catch(function () { aviso(caixa, 'Sem conexão com o portal. Tente de novo.'); });
  }, true);
})();
