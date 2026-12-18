// Escalonamento da Manutenção (18/12/2026): quadro fixo do Gestor de Manutenção e do Diretor Industrial
// (layouts.partials.escalonamentos). Atualiza a cada 30 s; "Ciente" grava para a pessoa e tira o aviso na hora.
(function () {
  var caixa = document.querySelector('[data-escalonamentos]');
  if (!caixa) return;
  var lista = caixa.querySelector('[data-escalonamentos-lista]');

  function desenhar(itens) {
    lista.textContent = '';
    itens.forEach(function (a) {
      var li = document.createElement('li');
      li.className = 'escal-item' + (a.nivel === 'diretor' ? ' escal-diretor' : '');
      li.dataset.escalonamentoId = a.id;
      var icone = document.createElement('span'); icone.className = 'escal-icone'; icone.setAttribute('aria-hidden', 'true');
      icone.textContent = a.nivel === 'diretor' ? '!' : '⏱';
      var texto = document.createElement('div'); texto.className = 'escal-texto';
      var t = document.createElement('strong'); t.textContent = a.titulo;
      var l = document.createElement('span'); l.className = 'escal-limite'; l.textContent = '(' + a.limite + ')';
      var s = document.createElement('small'); s.textContent = a.texto;
      texto.appendChild(t); texto.appendChild(document.createTextNode(' ')); texto.appendChild(l); texto.appendChild(s);
      var acoes = document.createElement('div'); acoes.className = 'escal-acoes';
      var b = document.createElement('button'); b.type = 'button'; b.className = 'botao pequeno'; b.textContent = 'Ciente';
      b.setAttribute('data-escalonamento-ciente', '');
      acoes.appendChild(b);
      if (a.url) { var ab = document.createElement('a'); ab.className = 'botao pequeno secundario'; ab.href = a.url; ab.textContent = 'Abrir'; acoes.appendChild(ab); }
      li.appendChild(icone); li.appendChild(texto); li.appendChild(acoes);
      lista.appendChild(li);
    });
    caixa.hidden = itens.length === 0;
  }

  function buscar() {
    fetch(caixa.dataset.url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
      .then(function (d) { desenhar(d.itens || []); })
      .catch(function () {});
  }

  lista.addEventListener('click', function (e) {
    var b = e.target.closest('[data-escalonamento-ciente]');
    if (!b) return;
    var li = b.closest('[data-escalonamento-id]');
    b.disabled = true;
    fetch(caixa.dataset.ciente.replace(/\/0\/ciente$/, '/' + li.dataset.escalonamentoId + '/ciente'), {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': caixa.dataset.csrf || '' }
    }).then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
      .then(function (d) { desenhar(d.itens || []); })
      .catch(function () { b.disabled = false; alert('Não foi possível registrar o "Ciente". Tente de novo.'); });
  });

  setInterval(buscar, 30000);
  document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') buscar(); });
})();
