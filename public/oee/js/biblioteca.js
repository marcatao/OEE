/*
 * Biblioteca (14/12/2026): busca ao digitar no acervo, multa da devolução, busca de capa/dados na web no cadastro do
 * livro e a importação em etapas da Intranet antiga. Sem dependências.
 */
(function () {
  'use strict';

  // ---------------------------------------------------------------- 1. Busca do acervo (resultado sem recarregar)
  var form = document.querySelector('[data-bib-busca]');
  var saida = document.querySelector('[data-bib-resultado]');
  if (form && saida && window.fetch) {
    var campo = form.querySelector('[data-bib-campo]');
    var espera = null, pedido = null, ultimo = null;

    var parametros = function () {
      var p = new URLSearchParams(new FormData(form));
      Array.from(p.keys()).forEach(function (k) { if (p.get(k) === '' || (k === 'situacao' && p.get(k) === 'todos')) p.delete(k); });
      return p;
    };
    var buscar = async function (url, rolar) {
      if (pedido) pedido.abort();
      pedido = new AbortController();
      saida.setAttribute('aria-busy', 'true');
      try {
        var u = new URL(url, location.href);
        u.searchParams.set('parcial', '1');
        var r = await fetch(u, { signal: pedido.signal, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        if (!r.ok) throw new Error(String(r.status));
        saida.innerHTML = await r.text();
        u.searchParams.delete('parcial');
        history.replaceState(null, '', u);
        var novidades = document.querySelector('.bib-novidades');
        if (novidades) novidades.hidden = u.searchParams.toString() !== '';
        if (rolar) saida.scrollIntoView({ behavior: 'smooth', block: 'start' });
      } catch (e) {
        if (e.name === 'AbortError') return;
        saida.innerHTML = '<p class="texto-alerta">Não foi possível buscar agora. Confira a rede e tente de novo.</p>';
      } finally { saida.removeAttribute('aria-busy'); }
    };
    var buscarFiltros = function () {
      var p = parametros().toString();
      if (p === ultimo) return;
      ultimo = p;
      buscar(form.dataset.bibBusca + (p ? '?' + p : ''), false);
    };
    ultimo = parametros().toString();

    campo.addEventListener('input', function () {
      clearTimeout(espera);
      espera = setTimeout(buscarFiltros, campo.value.trim().length < 2 ? 0 : 250);
    });
    form.addEventListener('change', function (e) { if (e.target.matches('[data-bib-auto]')) buscarFiltros(); });
    form.addEventListener('submit', function (e) { e.preventDefault(); clearTimeout(espera); ultimo = null; buscarFiltros(); });
    campo.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && campo.value) { e.preventDefault(); campo.value = ''; buscarFiltros(); }
      if (e.key === 'ArrowDown') { var primeiro = saida.querySelector('.bib-cartao-link'); if (primeiro) { e.preventDefault(); primeiro.focus(); } }
    });
    // Paginação e "Limpar busca" dentro do resultado: sem recarregar a página.
    saida.addEventListener('click', function (e) {
      var a = e.target.closest('.paginacao a, [data-bib-limpar]');
      if (!a) return;
      e.preventDefault();
      if (a.hasAttribute('data-bib-limpar')) {
        form.reset();
        campo.value = '';
        form.querySelectorAll('[name="situacao"]').forEach(function (r) { r.checked = r.value === 'todos'; });
        form.querySelectorAll('select').forEach(function (s) { s.value = ''; });
        ultimo = null;
        buscarFiltros();
        campo.focus();
      } else {
        buscar(a.href, true);
      }
    });
    // "/" leva para a busca (fora de campos de texto).
    document.addEventListener('keydown', function (e) {
      if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return;
      var alvo = e.target;
      if (alvo && (alvo.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(alvo.tagName))) return;
      e.preventDefault();
      campo.focus();
      campo.select();
    });
  }

  // ---------------------------------------------------------------- 2. Multa da devolução com dias abonados
  document.querySelectorAll('[data-bib-multa]').forEach(function (f) {
    var abono = f.querySelector('[data-bib-abono]'), valor = f.querySelector('[data-bib-multa-valor]');
    if (!abono || !valor) return;
    var dias = Number(f.dataset.dias), inicial = Number(f.dataset.inicial), porDia = Number(f.dataset.porDia);
    var reais = function (v) { return 'R$ ' + v.toFixed(2).replace('.', ','); };
    abono.addEventListener('input', function () {
      var cobrados = Math.max(0, dias - Math.max(0, Number(abono.value) || 0));
      valor.textContent = cobrados > 0 ? reais(inicial + (cobrados - 1) * porDia) : 'sem multa';
    });
  });

  // ---------------------------------------------------------------- 3. Cadastro do livro: capa e dados da web
  var livroForm = document.querySelector('[data-bib-form]');
  if (livroForm) {
    var previa = livroForm.querySelector('[data-bib-previa]');
    var url = livroForm.querySelector('[data-bib-capa-url]');
    var arquivo = livroForm.querySelector('[data-bib-arquivo]');
    var painel = livroForm.querySelector('[data-bib-web]');
    var botao = livroForm.querySelector('[data-bib-buscar-web]');
    var campoDe = function (nome) { return livroForm.querySelector('[data-bib-' + nome + ']'); };
    var mostrarCapa = function (src) {
      previa.innerHTML = '';
      var img = document.createElement('img');
      img.className = 'bib-capa grande';
      img.alt = 'Capa escolhida';
      img.src = src;
      previa.appendChild(img);
    };
    if (arquivo) {
      arquivo.addEventListener('change', function () {
        if (arquivo.files && arquivo.files[0]) { mostrarCapa(URL.createObjectURL(arquivo.files[0])); url.value = ''; }
      });
    }
    var preencher = function (nome, valor) {
      var c = campoDe(nome);
      if (c && valor && !String(c.value).trim()) { c.value = valor; c.classList.add('bib-preenchido'); }
    };
    var escolher = function (cand, cartao) {
      painel.querySelectorAll('.bib-web-opcao').forEach(function (o) { o.classList.remove('escolhida'); o.setAttribute('aria-pressed', 'false'); });
      cartao.classList.add('escolhida');
      cartao.setAttribute('aria-pressed', 'true');
      if (cand.capa_url) { url.value = cand.capa_url; mostrarCapa(cand.capa_url); if (arquivo) arquivo.value = ''; }
      preencher('autor', cand.autores.split(',')[0]);
      preencher('editora', cand.editora);
      preencher('isbn', cand.isbn);
      preencher('ano', cand.ano);
      preencher('paginas', cand.paginas);
      preencher('sinopse', cand.sinopse);
    };
    if (botao) {
      botao.addEventListener('click', async function () {
        var titulo = campoDe('titulo').value.trim(), autor = campoDe('autor').value.trim(), isbn = campoDe('isbn').value.trim();
        painel.hidden = false;
        if (!titulo && !isbn) { painel.innerHTML = '<p class="texto-alerta">Digite o título (ou o ISBN) antes de buscar.</p>'; campoDe('titulo').focus(); return; }
        painel.innerHTML = '<p class="suave">Buscando na web…</p>';
        botao.disabled = true;
        try {
          var q = new URLSearchParams({ titulo: titulo, autor: autor, isbn: isbn });
          var r = await fetch(botao.dataset.bibBuscarWeb + '?' + q, { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
          var dados = await r.json();
          var lista = dados.candidatos || [];
          painel.innerHTML = '';
          var titulo2 = document.createElement('p');
          titulo2.innerHTML = lista.length ? '<strong>Escolha a opção que é este livro</strong> <small class="suave">(preenche a capa e os campos vazios)</small>'
            : (dados.aviso || 'Nada encontrado na web. Confira o título ou envie uma foto da capa.');
          painel.appendChild(titulo2);
          var grade = document.createElement('div');
          grade.className = 'bib-web-grade';
          lista.forEach(function (c) {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'bib-web-opcao';
            b.setAttribute('aria-pressed', 'false');
            if (c.capa_url) { var img = document.createElement('img'); img.src = c.capa_url; img.alt = ''; img.loading = 'lazy'; b.appendChild(img); }
            else { var sem = document.createElement('span'); sem.className = 'bib-capa bib-capa-gerada tom-2'; sem.textContent = 'Sem capa'; b.appendChild(sem); }
            var t = document.createElement('span');
            t.className = 'bib-web-texto';
            var forte = document.createElement('strong'); forte.textContent = c.titulo; t.appendChild(forte);
            var info = document.createElement('small');
            info.textContent = [c.autores, c.editora, c.ano, c.fonte].filter(Boolean).join(' · ');
            t.appendChild(info);
            b.appendChild(t);
            b.addEventListener('click', function () { escolher(c, b); });
            grade.appendChild(b);
          });
          painel.appendChild(grade);
        } catch (e) {
          painel.innerHTML = '<p class="texto-alerta">Não foi possível buscar na web agora.</p>';
        } finally { botao.disabled = false; }
      });
    }
  }

  // ---------------------------------------------------------------- 4. Importação em etapas (Segurança)
  var imp = document.querySelector('[data-bib-importar]');
  if (imp) {
    var progresso = document.querySelector('[data-bib-progresso]');
    imp.addEventListener('submit', async function (e) {
      e.preventDefault();
      var btn = imp.querySelector('button');
      btn.disabled = true;
      progresso.hidden = false;
      var primeira = true;
      try {
        for (;;) {
          var dados = new FormData(imp);
          if (primeira) dados.set('iniciar', '1');
          primeira = false;
          var r = await fetch(imp.action, { method: 'POST', body: dados, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
          var j = await r.json();
          if (!r.ok || j.erro) throw new Error(j.erro || ('Erro ' + r.status));
          progresso.querySelector('[data-titulo]').textContent = j.terminou ? 'Importação concluída' : 'Importando: ' + j.etapa + '…';
          var ul = progresso.querySelector('[data-contagem]');
          ul.innerHTML = '';
          Object.keys(j.contagem).forEach(function (k) {
            var li = document.createElement('li');
            li.textContent = k.replace(/_/g, ' ') + ': ' + j.contagem[k];
            ul.appendChild(li);
          });
          if (j.terminou) break;
        }
      } catch (erro) {
        progresso.querySelector('[data-titulo]').textContent = 'Parou: ' + erro.message + ' (clique de novo para continuar).';
      } finally { btn.disabled = false; }
    });
  }
})();
