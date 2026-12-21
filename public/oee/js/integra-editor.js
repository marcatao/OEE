/*
 * Editor de postagens do Integra: formatação simples, imagens (botão, arrastar ou colar), rascunho automático,
 * público com a contagem de pessoas, novo assunto e pré-visualização. O servidor limpa o HTML ao gravar
 * (App\Services\Integra\HtmlPostagem) e decide quem pode o quê (PublicacaoIntegra).
 */
(function () {
  'use strict';
  var form = document.querySelector('[data-editor]');
  if (!form || !window.fetch) return;
  var area = form.querySelector('[data-area]');
  var mensagem = form.querySelector('[data-mensagem]');
  var status = document.querySelector('[data-salvo]');
  var csrf = form.dataset.csrf;
  var rascunho = form.dataset.rascunho === '1';
  var alterado = false;
  var salvando = null;
  var espera = null;
  var selecao = null;

  function pedir(url, opcoes) {
    opcoes = opcoes || {};
    opcoes.credentials = 'same-origin';
    opcoes.headers = Object.assign({ 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest', 'Accept': opcoes.html ? 'text/html' : 'application/json' }, opcoes.headers || {});
    return fetch(url, opcoes).then(function (r) {
      if (r.status === 419) throw new Error('A sessão expirou. Copie o texto e atualize a página.');
      if (r.status === 422) return r.json().then(function (d) {
        var e = d && d.errors; var m = d && d.message;
        if (e) { for (var k in e) { m = e[k][0]; break; } }
        throw new Error(m || 'Confira os campos.');
      });
      if (!r.ok) throw new Error('Não foi possível concluir (erro ' + r.status + ').');
      if (!opcoes.html && !/json/i.test(r.headers.get('Content-Type') || '')) throw new Error('O servidor respondeu de um jeito inesperado. Atualize a página e tente de novo.');
      return opcoes.html ? r.text() : r.json();
    });
  }

  function sincronizar() { mensagem.value = area.innerHTML; }
  function avisar(texto, erro) {
    if (!status) return;
    status.textContent = texto;
    status.classList.toggle('erro', !!erro);
    status.classList.toggle('suave', !erro);
  }

  // ---- Rascunho automático (só no rascunho; a publicada salva no botão) ----
  function salvarAgora() {
    if (!rascunho || !alterado) return Promise.resolve();
    sincronizar();
    alterado = false;
    avisar('Salvando…');
    salvando = pedir(form.action, { method: 'POST', body: new FormData(form) }).then(function (d) {
      avisar('Rascunho salvo às ' + d.salvo_em + '.');
      mostrarPendencias(d.pendencias || {});
      if (typeof d.publico === 'number') mostrarAlcance(d.publico);
    }).catch(function (e) { alterado = true; avisar('Não foi salvo: ' + e.message, true); });
    return salvando;
  }
  function marcarAlterado() {
    alterado = true;
    if (!rascunho) { avisar('Alterações ainda não salvas.'); return; }
    clearTimeout(espera);
    espera = setTimeout(salvarAgora, 2000);
  }
  function mostrarPendencias(p) {
    var lista = form.querySelector('[data-pendencias]');
    if (!lista) return;
    lista.innerHTML = '';
    Object.keys(p).forEach(function (k) { var li = document.createElement('li'); li.textContent = p[k]; lista.appendChild(li); });
    lista.hidden = !Object.keys(p).length;
  }
  area.addEventListener('input', marcarAlterado);
  form.addEventListener('input', function (ev) { if (ev.target !== area && !ev.target.matches('[data-nova-tag], .escolha-busca')) marcarAlterado(); });
  form.addEventListener('change', function (ev) { if (!ev.target.matches('[data-arquivo-imagem], [data-nova-tag]')) marcarAlterado(); });
  window.addEventListener('beforeunload', function (ev) {
    if (alterado && !form.dataset.enviando) { if (rascunho) salvarAgora(); ev.preventDefault(); ev.returnValue = ''; }
  });
  form.addEventListener('submit', function (ev) {
    sincronizar();
    var modo = form.querySelector('input[name="modo"]:checked');
    var quando = form.querySelector('[data-publicar-em]');
    if (ev.submitter && ev.submitter.matches('[data-publicar]') && modo && modo.value === 'agendar' && quando && !quando.value) {
      ev.preventDefault(); avisar('Escolha a data e a hora do agendamento.', true); quando.focus(); return;
    }
    form.dataset.enviando = '1';
  }, true);

  // ---- Formatação ----
  function guardarSelecao() {
    var s = window.getSelection();
    if (s.rangeCount && area.contains(s.getRangeAt(0).commonAncestorContainer)) selecao = s.getRangeAt(0).cloneRange();
  }
  function voltarSelecao() {
    area.focus();
    if (!selecao) return;
    var s = window.getSelection(); s.removeAllRanges(); s.addRange(selecao);
  }
  area.addEventListener('keyup', guardarSelecao);
  area.addEventListener('mouseup', guardarSelecao);
  area.addEventListener('blur', guardarSelecao);
  var barra = form.querySelector('.integra-barra');
  barra.addEventListener('mousedown', function (ev) { if (ev.target.closest('button')) ev.preventDefault(); });
  barra.addEventListener('click', function (ev) {
    var b = ev.target.closest('button');
    if (!b) return;
    voltarSelecao();
    if (b.dataset.cmd) document.execCommand(b.dataset.cmd, false, null);
    else if (b.dataset.bloco) document.execCommand('formatBlock', false, b.dataset.bloco);
    else if (b.hasAttribute('data-link')) {
      var url = (prompt('Endereço do link (https://…):', 'https://') || '').trim();
      if (!/^(https?:\/\/|mailto:)\S+$/i.test(url)) { if (url && url !== 'https://') alert('Use um endereço começando com https:// ou http://.'); return; }
      document.execCommand('createLink', false, url);
    } else if (b.hasAttribute('data-escolher-imagem')) { form.querySelector('[data-arquivo-imagem]').click(); return; }
    guardarSelecao();
    marcarAlterado();
  });

  // ---- Imagens: botão, arrastar e colar ----
  function enviarImagens(arquivos) {
    Array.prototype.forEach.call(arquivos, function (arquivo) {
      if (!/^image\/(jpeg|png|gif|webp)$/.test(arquivo.type)) { avisar('Só imagens JPG, PNG, GIF ou WebP.', true); return; }
      var corpo = new FormData();
      corpo.append('imagem', arquivo);
      avisar('Enviando a imagem…');
      pedir(form.dataset.imagens, { method: 'POST', body: corpo }).then(function (d) {
        voltarSelecao();
        document.execCommand('insertHTML', false, '<p><img src="' + d.url.replace(/"/g, '') + '" alt=""></p>');
        guardarSelecao();
        avisar('Imagem incluída.');
        marcarAlterado();
      }).catch(function (e) { avisar('A imagem não foi enviada: ' + e.message, true); });
    });
  }
  form.querySelector('[data-arquivo-imagem]').addEventListener('change', function () { enviarImagens(this.files); this.value = ''; });
  area.addEventListener('dragover', function (ev) { if (ev.dataTransfer && Array.prototype.some.call(ev.dataTransfer.types, function (t) { return t === 'Files'; })) { ev.preventDefault(); area.classList.add('arrastando'); } });
  area.addEventListener('dragleave', function () { area.classList.remove('arrastando'); });
  area.addEventListener('drop', function (ev) {
    area.classList.remove('arrastando');
    if (!ev.dataTransfer || !ev.dataTransfer.files.length) return;
    ev.preventDefault();
    if (document.caretRangeFromPoint) { var r = document.caretRangeFromPoint(ev.clientX, ev.clientY); if (r) selecao = r; }
    enviarImagens(ev.dataTransfer.files);
  });
  area.addEventListener('paste', function (ev) {
    var arquivos = ev.clipboardData && ev.clipboardData.files;
    if (arquivos && arquivos.length) { ev.preventDefault(); guardarSelecao(); enviarImagens(arquivos); }
  });

  // ---- Público: Todos ou grupos, com a contagem de pessoas ----
  var grupos = form.querySelector('[data-publico-grupos]');
  function mostrarAlcance(n) {
    var alvo = form.querySelector('[data-alcance-total]');
    var rotulo = form.querySelector('[data-alcance-rotulo]');
    if (alvo) alvo.textContent = Number(n).toLocaleString('pt-BR');
    if (rotulo) rotulo.textContent = Number(n) === 1 ? 'pessoa' : 'pessoas';
  }
  function atualizarAlcance() {
    var todos = form.querySelector('input[name="publico"]:checked').value === 'todos';
    grupos.hidden = todos;
    var q = new URLSearchParams({ todos: todos ? '1' : '0' });
    if (!todos) form.querySelectorAll('input[name="grupos[]"]:checked').forEach(function (c) { q.append('grupos[]', c.value); });
    pedir(form.dataset.publico + '?' + q.toString()).then(function (d) { mostrarAlcance(d.total); }).catch(function () {});
  }
  form.addEventListener('change', function (ev) { if (ev.target.matches('[data-publico-modo], input[name="grupos[]"]')) atualizarAlcance(); });

  // ---- Novo assunto ----
  var botaoTag = form.querySelector('[data-criar-tag]');
  var campoTag = form.querySelector('[data-nova-tag]');
  function criarTag() {
    var nome = campoTag.value.trim();
    if (!nome) { campoTag.focus(); return; }
    var corpo = new FormData(); corpo.append('nome', nome);
    pedir(form.dataset.tags, { method: 'POST', body: corpo }).then(function (d) {
      var select = form.querySelector('select[name="tag"]');
      var opcao = select.querySelector('option[value="' + d.id + '"]');
      if (!opcao) { opcao = document.createElement('option'); opcao.value = d.id; opcao.textContent = d.nome; select.appendChild(opcao); }
      select.value = String(d.id);
      select.dispatchEvent(new Event('change', { bubbles: true }));
      campoTag.value = '';
      campoTag.closest('details').open = false;
      avisar('Assunto "' + d.nome + '" escolhido.');
    }).catch(function (e) { avisar(e.message, true); });
  }
  botaoTag.addEventListener('click', criarTag);
  campoTag.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); criarTag(); } });

  // ---- Cegonha (21/12/2026): tipo da postagem; os campos do bebê só aparecem (e só são obrigatórios) nela ----
  var camposCegonha = form.querySelector('[data-cegonha-campos]');
  function mostrarCegonha() {
    var tipo = form.querySelector('[data-tipo-postagem]:checked');
    var cegonha = !!tipo && tipo.value === 'cegonha';
    if (!camposCegonha) return;
    camposCegonha.hidden = !cegonha;
    camposCegonha.querySelectorAll('[data-cegonha-obrigatorio]').forEach(function (c) { c.required = cegonha; });
  }
  form.addEventListener('change', function (ev) {
    if (ev.target.matches('[data-tipo-postagem]')) {
      mostrarCegonha();
      if (ev.target.value === 'cegonha') { var nome = form.querySelector('[name="cegonha_nome"]'); if (nome && !nome.value) nome.focus(); }
    }
    // Colaborador escolhido: o setor vem do cadastro dele (só se o campo estiver vazio ou com o setor do anterior).
    if (ev.target.matches('[data-cegonha-colaborador]')) {
      var op = ev.target.selectedOptions[0];
      var setor = form.querySelector('[data-cegonha-setor]');
      if (setor && (!setor.value || setor.dataset.automatico === '1')) {
        setor.value = (op && op.dataset.setor) || '';
        setor.dataset.automatico = '1';
      }
    }
    if (ev.target.matches('[data-cegonha-setor]')) ev.target.dataset.automatico = '0';
  });
  mostrarCegonha();

  // ---- Pré-visualização ----
  var previa = document.querySelector('[data-previa-area]');
  form.querySelector('[data-ver-previa]').addEventListener('click', function () {
    sincronizar();
    pedir(form.dataset.previa, { method: 'POST', body: new FormData(form), html: true }).then(function (html) {
      previa.innerHTML = html;
      previa.hidden = false;
      previa.focus();
      previa.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }).catch(function (e) { avisar(e.message, true); });
  });

  sincronizar();
})();
