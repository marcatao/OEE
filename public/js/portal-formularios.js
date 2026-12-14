/* Formulários do site tratados pelo portal OEE (Webmaster). Carregado DEPOIS do js/04-extras.js do site
   (App\Services\Site\SiteDinamico injeta este arquivo e o JSON #portal-site-dados em cada página):
   - Contato: a lista "Qual é o objetivo do contato?" vem do portal e o envio vai para /site-api/contato;
   - Trabalhe conosco: vagas (botão "Quero me candidatar"), formulário de currículo com arquivo até 10 MB e progresso.
   Sem sessão: o envio leva um token assinado pedido ao portal na 1ª vez que a pessoa mexe no formulário. */
(function () {
  'use strict';
  var dadosEl = document.getElementById('portal-site-dados');
  if (!dadosEl) return;
  var D;
  try { D = JSON.parse(dadosEl.textContent || '{}'); } catch (e) { return; }
  var E = D.enderecos || {};
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var esc = function (t) { return String(t).replace(/[&<>"']/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]; }); };

  /* ---------- Token do envio (assinado pelo portal; pedido uma vez por página) ---------- */
  var token = null, pedido = null;
  function obterToken(novo) {
    if (novo) { token = null; pedido = null; }
    if (token) return Promise.resolve(token);
    if (!pedido) {
      pedido = fetch(E.token, { headers: { Accept: 'application/json' }, cache: 'no-store' })
        .then(function (r) { return r.ok ? r.json() : {}; })
        .then(function (j) { token = j.token || null; return token; })
        .catch(function () { pedido = null; return null; });
    }
    return pedido;
  }
  // O token mede quanto tempo a pessoa levou: é pedido ao começar a preencher.
  ['#form', '#form-curriculo'].forEach(function (s) {
    var f = $(s);
    if (f) ['focusin', 'input', 'pointerdown'].forEach(function (ev) { f.addEventListener(ev, function () { obterToken(); }, { once: true }); });
  });
  function esperar(ms) { return new Promise(function (ok) { setTimeout(ok, ms); }); }

  /* ---------- Assuntos do contato ---------- */
  var assuntos = Array.isArray(D.assuntos) ? D.assuntos : [];
  function aplicarAssuntos() {
    if (window.ALUMBRA && window.ALUMBRA.config) window.ALUMBRA.config.contactSubjects = assuntos;
    var sel = $('#objetivo');
    if (!sel) return;
    var atual = sel.value;
    sel.innerHTML = '<option value="">Selecione</option>' + assuntos.map(function (a) {
      return '<option data-id="' + esc(a.id) + '">' + esc(a.label) + '</option>';
    }).join('');
    if (atual) sel.value = atual;
  }
  aplicarAssuntos();
  // Conteúdo publicado pelo gerenciador do site troca a configuração inteira: os assuntos do portal voltam por cima.
  if (window.ALUMBRA && window.ALUMBRA.setConfig && !window.ALUMBRA.__portal) {
    var original = window.ALUMBRA.setConfig;
    window.ALUMBRA.setConfig = function (n) { var r = original.call(this, n); aplicarAssuntos(); return r; };
    window.ALUMBRA.__portal = true;
  }

  /* ---------- Envio (fetch para o contato; XHR com progresso para o currículo) ---------- */
  function enviar(url, dados, progresso) {
    return new Promise(function (ok) {
      var x = new XMLHttpRequest();
      x.open('POST', url);
      x.setRequestHeader('Accept', 'application/json');
      x.timeout = 120000;
      if (progresso && x.upload) x.upload.onprogress = function (e) { if (e.lengthComputable) progresso(e.loaded / e.total); };
      x.onload = function () { var j = {}; try { j = JSON.parse(x.responseText || '{}'); } catch (e) {} ok({ status: x.status, json: j }); };
      x.onerror = x.ontimeout = function () { ok({ status: 0, json: {} }); };
      x.send(dados);
    });
  }
  // Token recusado: rápido demais = espera e reenvia com o mesmo; vencido ou inválido = pede outro, espera e reenvia
  // (uma vez só).
  function enviarComToken(url, montar, progresso) {
    var mandar = function () { var fd = montar(); fd.append('token', token || ''); return enviar(url, fd, progresso); };
    return obterToken().then(function (t) { return t ? null : esperar(1500).then(function () { return obterToken(true); }); })
      .then(mandar)
      .then(function (r) {
        var motivo = r.status === 422 && r.json.token_invalido;
        if (!motivo) return r;
        return (motivo === 'rapido' ? esperar(3200) : obterToken(true).then(function () { return esperar(3200); })).then(mandar);
      });
  }

  /* ---------- Contato (substitui o envio do js/04-extras.js) ---------- */
  var form = $('#form');
  if (form && E.contato) {
    // Captura no documento: roda antes do envio antigo do site e o impede.
    document.addEventListener('submit', function (ev) {
      if (ev.target !== form) return;
      ev.preventDefault();
      ev.stopImmediatePropagation();
      enviarContato();
    }, true);
  }
  function enviarContato() {
    var erro = $('#formErr'), btn = form.querySelector('button[type=submit]');
    if (!form.checkValidity()) {
      erro.textContent = 'Preencha os campos obrigatórios e aceite a política de privacidade.';
      form.reportValidity();
      return;
    }
    var op = form.objetivo.selectedOptions[0];
    if (!op || !op.dataset.id) { erro.textContent = 'Escolha o objetivo do contato.'; form.objetivo.focus(); return; }
    btn.disabled = true; erro.textContent = '';
    var textoBotao = btn.textContent; btn.textContent = 'Enviando…';
    enviarComToken(E.contato, function () {
      var fd = new FormData();
      fd.append('nome', form.nome.value);
      fd.append('telefone', form.tel ? form.tel.value : '');
      fd.append('email', form.email.value);
      fd.append('cidade', form.cidade ? form.cidade.value : '');
      fd.append('assunto_id', op.dataset.id);
      fd.append('assunto', op.textContent.trim());
      fd.append('perfil', form.perfil ? form.perfil.value : '');
      fd.append('pagina', location.pathname);
      fd.append('mensagem', form.msg.value);
      fd.append('lgpd', form.lgpd.checked ? '1' : '');
      fd.append('website', form.website ? form.website.value : '');
      return fd;
    }).then(function (r) {
      if (r.status === 200 && r.json.ok) {
        form.hidden = true;
        var s = $('#sucesso'); s.hidden = false;
        var h = $('#sucesso h2'); if (h) { h.setAttribute('tabindex', '-1'); h.focus(); }
        token = null; pedido = null;
      } else {
        erro.textContent = mensagemErro(r);
      }
    }).then(function () { btn.disabled = false; btn.textContent = textoBotao; });
  }
  function mensagemErro(r) {
    if (r.status === 0) return 'Sem conexão. Confira a internet e tente de novo, ou fale pelo SAC.';
    if (r.json && r.json.itens && r.json.itens.length) return r.json.itens.join(' ');
    if (r.json && r.json.mensagem) return r.json.mensagem;
    if (r.status === 413) return 'O arquivo é grande demais.';
    return 'Não foi possível enviar agora. Tente de novo em instantes.';
  }

  /* ---------- Trabalhe conosco ---------- */
  var fc = $('#form-curriculo');
  if (!fc || !E.curriculo) return;
  var maxBytes = (D.arquivo_max_mb || 10) * 1024 * 1024;
  var vaga = $('#tcVaga'), areaCampo = $('#tcAreaCampo');
  var arquivo = $('#tcArquivo'), caixaArquivo = $('[data-arquivo]', fc), textoArquivo = $('[data-arquivo-texto]', fc);
  var tirar = $('[data-arquivo-tirar]', fc), textoInicial = textoArquivo ? textoArquivo.innerHTML : '';
  var msg = $('#tcErr'), btnEnviar = $('[data-enviar]', fc), barra = $('[data-progresso]', fc);

  function mostrarArea() { if (areaCampo) areaCampo.hidden = !!(vaga && vaga.value); }
  if (vaga) vaga.addEventListener('change', mostrarArea);
  mostrarArea();

  // "Quero me candidatar": escolhe a vaga e leva ao formulário.
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest && ev.target.closest('[data-candidatar]');
    if (!b) return;
    if (vaga) { vaga.value = b.getAttribute('data-candidatar'); mostrarArea(); }
    var alvo = $('#tc-envio');
    if (alvo) alvo.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
    setTimeout(function () { var n = fc.querySelector('[name=nome]'); if (n) n.focus({ preventScroll: true }); }, 350);
  });

  // Contador da apresentação.
  var area = fc.querySelector('[name=mensagem]'), contador = $('[data-contador]', fc);
  if (area && contador) area.addEventListener('input', function () { contador.textContent = area.value.length + ' / ' + (area.maxLength || 1000); });

  // Arquivo: clique, arrastar e soltar, conferência de tipo e tamanho na hora.
  function tamanho(b) { return b >= 1048576 ? (b / 1048576).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }
  function conferirArquivo() {
    var f = arquivo.files && arquivo.files[0];
    marcarErro('arquivo', '');
    if (!f) { textoArquivo.innerHTML = textoInicial; caixaArquivo.classList.remove('tem-arquivo'); tirar.hidden = true; return true; }
    var ext = (f.name.split('.').pop() || '').toLowerCase();
    var problema = ['pdf', 'doc', 'docx'].indexOf(ext) < 0 ? 'Envie o currículo em PDF, DOC ou DOCX.'
      : f.size > maxBytes ? 'O arquivo tem ' + tamanho(f.size) + ': o limite é ' + (D.arquivo_max_mb || 10) + ' MB.'
      : f.size < 100 ? 'O arquivo está vazio.' : '';
    textoArquivo.innerHTML = '<strong>' + esc(f.name) + '</strong><span>' + tamanho(f.size) + ' · clique para trocar</span>';
    caixaArquivo.classList.add('tem-arquivo');
    tirar.hidden = false;
    if (problema) { marcarErro('arquivo', problema); return false; }
    return true;
  }
  arquivo.addEventListener('change', conferirArquivo);
  tirar.addEventListener('click', function () { arquivo.value = ''; conferirArquivo(); arquivo.focus(); });
  ['dragenter', 'dragover'].forEach(function (t) { caixaArquivo.addEventListener(t, function (e) { e.preventDefault(); caixaArquivo.classList.add('arrastando'); }); });
  ['dragleave', 'drop'].forEach(function (t) { caixaArquivo.addEventListener(t, function () { caixaArquivo.classList.remove('arrastando'); }); });
  caixaArquivo.addEventListener('drop', function (e) {
    e.preventDefault();
    if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
      try { arquivo.files = e.dataTransfer.files; } catch (x) { return; }
      conferirArquivo();
    }
  });

  // Erros por campo.
  function marcarErro(campo, texto) {
    var s = fc.querySelector('[data-erro="' + campo + '"]');
    if (s) s.textContent = texto || '';
    var c = fc.querySelector('[name="' + campo + '"]');
    if (c) { if (texto) c.setAttribute('aria-invalid', 'true'); else c.removeAttribute('aria-invalid'); }
    if (campo === 'arquivo') caixaArquivo.classList.toggle('invalido', !!texto);
  }
  function limparErros() { fc.querySelectorAll('[data-erro]').forEach(function (s) { marcarErro(s.getAttribute('data-erro'), ''); }); msg.textContent = ''; }
  fc.addEventListener('input', function (e) { if (e.target.name && e.target.name !== 'arquivo') marcarErro(e.target.name, ''); });

  function conferirNoNavegador() {
    var erros = {};
    var v = function (n) { var c = fc.querySelector('[name="' + n + '"]'); return c ? c.value.trim() : ''; };
    if (v('nome').length < 3) erros.nome = 'Informe o seu nome completo.';
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v('email'))) erros.email = 'Informe um e-mail válido.';
    if (v('telefone').replace(/\D/g, '').length < 10) erros.telefone = 'Informe o telefone com DDD.';
    if (v('cidade').length < 2) erros.cidade = 'Informe a cidade onde mora.';
    if (!(arquivo.files && arquivo.files[0])) erros.arquivo = 'Anexe o seu currículo (PDF, DOC ou DOCX).';
    if (!fc.lgpd.checked) erros.lgpd = 'Aceite o uso dos seus dados para o processo seletivo.';
    return erros;
  }
  function mostrarErros(erros) {
    var primeiro = null;
    Object.keys(erros).forEach(function (k) {
      marcarErro(k, erros[k]);
      if (!primeiro) primeiro = fc.querySelector('[name="' + k + '"]');
    });
    if (primeiro) { if (primeiro.type === 'file') caixaArquivo.scrollIntoView({ block: 'center' }); primeiro.focus(); }
  }

  fc.addEventListener('submit', function (ev) {
    ev.preventDefault();
    limparErros();
    var erros = conferirNoNavegador();
    if (arquivo.files && arquivo.files[0] && !conferirArquivo()) erros.arquivo = fc.querySelector('[data-erro=arquivo]').textContent;
    if (Object.keys(erros).length) { mostrarErros(erros); msg.textContent = 'Confira os campos destacados.'; return; }

    btnEnviar.disabled = true;
    var textoBotao = btnEnviar.textContent; btnEnviar.textContent = 'Enviando…';
    barra.hidden = false; var faixa = barra.firstElementChild; faixa.style.width = '0%';
    enviarComToken(E.curriculo, function () { return new FormData(fc); }, function (p) { faixa.style.width = Math.round(p * 100) + '%'; })
      .then(function (r) {
        if (r.status === 200 && r.json.ok) {
          fc.hidden = true;
          var ok = $('#tcSucesso'); ok.hidden = false; ok.focus();
          ok.scrollIntoView({ block: 'center' });
          token = null; pedido = null;
        } else {
          if (r.json && r.json.erros) mostrarErros(r.json.erros);
          msg.textContent = r.json && r.json.erros && Object.keys(r.json.erros).length ? 'Confira os campos destacados.' : mensagemErro(r);
        }
      })
      .then(function () { btnEnviar.disabled = false; btnEnviar.textContent = textoBotao; barra.hidden = true; });
  });

  var novo = $('#tcNovo');
  if (novo) novo.addEventListener('click', function () {
    fc.reset(); conferirArquivo(); mostrarArea(); limparErros();
    if (contador) contador.textContent = '0 / 1000';
    fc.hidden = false; $('#tcSucesso').hidden = true;
    var n = fc.querySelector('[name=nome]'); if (n) n.focus();
  });
})();
