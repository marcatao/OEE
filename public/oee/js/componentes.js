/*
 * Componentes das telas do portal (sem dependências nem etapa de build).
 *
 * 1) <select data-busca> — lista com busca: troca a caixa de seleção por um botão que abre um painel com um campo de
 *    busca (por código ou nome) e a lista filtrada. Com data-busca-url="..." (listas enormes, ex.: produtos) as opções
 *    vêm do servidor enquanto se digita: GET url?q=texto → [{valor, texto}] (mínimo 2 letras). O <select> original continua no formulário (escondido) e é ele que
 *    envia o valor. Para mudar por código: select.value = 'x'; select.dispatchEvent(new Event('change')).
 *    select.disabled = true trava o campo (lembre que select desabilitado não é enviado no formulário).
 *    data-compacto: caixa mais baixa e texto menor (ex.: campo de OP).
 *
 * 3) [data-abas] — abas: botões [data-aba="x"] em .abas-lista e painéis [data-painel="x"]. Abre a aba do endereço
 *    (#aba-x), senão a de data-aba-inicial; trocar de aba atualiza o endereço (o link e o voltar levam à mesma aba).
 *
 * 4) [data-calculadora-pu="0.025"] — calculadora do apontamento de perdas: campos [data-campo="quantidade"] e
 *    [data-campo="peso"]; digitar um calcula o outro pelo PU (kg por peça), em formato brasileiro; [data-conta] mostra a
 *    conta. Sem PU (atributo vazio), só a quantidade vale. O botão [data-confirmar-perda] pede confirmação com a conta.
 *
 * 5) [data-assinatura] — quadro de assinatura com o dedo (celular) ou o mouse: um <canvas> e um campo escondido
 *    [data-assinatura-campo] que recebe a imagem (PNG em base64) ao soltar; [data-assinatura-limpar] apaga. O formulário
 *    não é enviado com o quadro em branco. Mesma ideia do quadro da avaliação da OS no aplicativo.
 *
 * 2) [data-escolha] — escolha de vários com busca (partial partials/escolha-multipla): <details> com o resumo do que
 *    está marcado; ao abrir, busca por nome e a lista de caixas de marcar.
 *
 * 6) Avisos nos campos obrigatórios (todo <form> sem novalidate): ao enviar, cada campo que falta (required, min, max…)
 *    ganha o aviso em vermelho embaixo dele, o primeiro recebe o foco e um resumo aparece junto do botão; corrigir o
 *    campo apaga o aviso. Funciona também na lista com busca (o <select> escondido). Os erros do servidor
 *    (#erros-campos, do layout) também aparecem no campo. Rótulo do aviso: data-rotulo, aria-label ou o <label>.
 *
 * 7) [data-detalhe-url] — "como chegamos neste número" (Dashboard por máquina e gráfico da Produção por hora): clicar
 *    (ou Enter) busca o quadro no servidor SÓ nessa hora (a tela continua leve) e mostra numa janela; dentro dela, outros
 *    [data-detalhe-url] abrem o detalhe de cada parte e [data-detalhe-fechar] fecha. Links (<a>) dentro do elemento
 *    continuam funcionando como antes. data-detalhe-dica vira a dica (title) quando o elemento não tem outra.
 *    data-detalhe-rotulo = nome do quadro (leitor de tela); data-detalhe-abrir = abre sozinho ao carregar (Auditoria).
 *
 * 8) <table data-ordenavel> — tabela SEM paginação que se ordena clicando no título (crescente, depois decrescente):
 *    cada <th> vira clicável (menos os com data-sem-ordem ou vazios); o valor da célula é data-valor (números, datas em
 *    AAAA-MM-DD HH:MM:SS, segundos) ou o texto. Listas paginadas ordenam no servidor (partials.th-ordenar).
 *
 * 9) <tr data-href> — linha inteira clicável (listas de OS e SS): abre o endereço; links, botões e campos da linha
 *    continuam com o clique deles (o número da OS/SS segue sendo um link, para o teclado e o leitor de tela).
 */
(function () {
  'use strict';

  function semAcento(texto) {
    return (texto || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
  }

  // ---------- 1) Lista com busca ----------
  function montarBusca(select) {
    if (select.dataset.buscaPronta) return;
    select.dataset.buscaPronta = '1';

    var caixa = document.createElement('div');
    caixa.className = 'busca-select';
    var botao = document.createElement('button');
    botao.type = 'button';
    botao.className = 'busca-select-botao';
    botao.setAttribute('aria-haspopup', 'listbox');
    botao.setAttribute('aria-expanded', 'false');
    if (select.getAttribute('aria-label')) botao.setAttribute('aria-label', select.getAttribute('aria-label'));
    var painel = document.createElement('div');
    painel.className = 'busca-select-painel';
    painel.hidden = true;
    var campo = document.createElement('input');
    campo.type = 'search';
    campo.placeholder = select.dataset.busca && select.dataset.busca !== '1' ? select.dataset.busca : 'Buscar por código ou nome…';
    campo.setAttribute('aria-label', 'Buscar');
    var lista = document.createElement('ul');
    lista.className = 'busca-select-lista';
    lista.setAttribute('role', 'listbox');
    var vazio = document.createElement('p');
    vazio.className = 'suave busca-select-vazio';
    vazio.textContent = 'Nada encontrado.';
    vazio.hidden = true;
    painel.append(campo, lista, vazio);

    if (select.hasAttribute('data-compacto')) caixa.classList.add('compacta'); // caixa mais baixa e texto menor
    select.parentNode.insertBefore(caixa, select);
    caixa.append(botao, painel, select);
    select.classList.add('busca-select-original');
    select.tabIndex = -1;

    var itens = [];
    var marcado = -1;

    function atualizarBotao() {
      var op = select.selectedOptions[0];
      botao.textContent = op ? op.textContent : '';
      botao.classList.toggle('vazio', !op || op.value === '');
      botao.disabled = select.disabled;
      caixa.classList.toggle('travado', select.disabled);
    }

    function montarLista() {
      lista.textContent = '';
      itens = Array.prototype.map.call(select.options, function (op) {
        var li = document.createElement('li');
        li.setAttribute('role', 'option');
        li.textContent = op.textContent;
        li.dataset.valor = op.value;
        li.dataset.texto = semAcento(op.textContent + ' ' + op.value + ' ' + (op.dataset.buscaExtra || '')); // data-busca-extra: termos a mais (ex.: patrimônio)
        if (op.selected) li.classList.add('selecionado');
        li.addEventListener('mousedown', function (e) { e.preventDefault(); escolher(op.value); });
        lista.appendChild(li);
        return li;
      });
    }

    function filtrar() {
      var termo = semAcento(campo.value.trim());
      var partes = termo.split(/\s+/).filter(Boolean);
      var visiveis = 0;
      itens.forEach(function (li) {
        var ok = partes.every(function (p) { return li.dataset.texto.indexOf(p) !== -1; });
        li.hidden = !ok;
        if (ok) visiveis++;
      });
      vazio.hidden = visiveis > 0;
      marcar(itens.findIndex(function (li) { return !li.hidden; }));
    }

    function marcar(i) {
      itens.forEach(function (li) { li.classList.remove('ativo'); });
      marcado = i;
      if (i >= 0 && itens[i]) { itens[i].classList.add('ativo'); itens[i].scrollIntoView({ block: 'nearest' }); }
    }

    function mover(passo) {
      var i = marcado;
      do { i += passo; } while (itens[i] && itens[i].hidden);
      if (itens[i]) marcar(i);
    }

    function abrir() {
      if (select.disabled) return;
      montarLista();
      painel.hidden = false;
      botao.setAttribute('aria-expanded', 'true');
      campo.value = '';
      ultimaBusca = '';
      filtrar();
      if (url) { vazio.textContent = 'Digite ao menos 2 letras do código ou da descrição.'; vazio.hidden = false; }
      var atual = itens.findIndex(function (li) { return li.classList.contains('selecionado'); });
      if (atual >= 0) marcar(atual);
      campo.focus();
    }

    function fechar() {
      painel.hidden = true;
      botao.setAttribute('aria-expanded', 'false');
    }

    function escolher(valor) {
      select.value = valor;
      select.dispatchEvent(new Event('change', { bubbles: true }));
      fechar();
      botao.focus();
    }

    botao.addEventListener('click', function () { painel.hidden ? abrir() : fechar(); });
    // Dentro de um <label>, o clique no painel seria repassado ao botão (e reabriria a lista): bloqueia esse repasse.
    painel.addEventListener('click', function (e) { if (e.target !== campo) e.preventDefault(); });
    // Busca no servidor (data-busca-url): troca as opções do <select> pelas encontradas, mantendo a escolhida.
    var url = select.dataset.buscaUrl, espera = null, ultimaBusca = '';
    function buscarNoServidor() {
      var termo = campo.value.trim();
      if (termo.length < 2) { vazio.textContent = 'Digite ao menos 2 letras do código ou da descrição.'; vazio.hidden = false; return; }
      if (termo === ultimaBusca) return;
      ultimaBusca = termo;
      vazio.textContent = 'Buscando…'; vazio.hidden = false;
      fetch(url + (url.indexOf('?') === -1 ? '?' : '&') + 'q=' + encodeURIComponent(termo), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : []; })
        .then(function (dados) {
          if (campo.value.trim() !== termo) return; // já digitou outra coisa
          var atual = select.selectedOptions[0];
          Array.prototype.slice.call(select.options).forEach(function (op) { if (op !== atual && op.value !== '') op.remove(); });
          dados.forEach(function (d) { if (!atual || d.valor !== atual.value) select.add(new Option(d.texto, d.valor)); });
          montarLista();
          itens.forEach(function (li) { li.hidden = li.dataset.valor === '' ; });
          var visiveis = itens.filter(function (li) { return !li.hidden; }).length;
          vazio.textContent = 'Nada encontrado.';
          vazio.hidden = visiveis > 0;
          marcar(itens.findIndex(function (li) { return !li.hidden; }));
        })
        .catch(function () { vazio.textContent = 'Não foi possível buscar agora.'; vazio.hidden = false; });
    }
    campo.addEventListener('input', function () {
      if (!url) { filtrar(); return; }
      clearTimeout(espera);
      espera = setTimeout(buscarNoServidor, 250);
    });
    campo.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown') { e.preventDefault(); mover(1); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); mover(-1); }
      else if (e.key === 'Enter') { e.preventDefault(); if (itens[marcado]) escolher(itens[marcado].dataset.valor); }
      else if (e.key === 'Escape') { fechar(); botao.focus(); }
    });
    document.addEventListener('mousedown', function (e) { if (!caixa.contains(e.target)) fechar(); });
    select.addEventListener('change', atualizarBotao);
    // Outro código mudou "disabled" ou as opções: redesenha.
    new MutationObserver(atualizarBotao).observe(select, { attributes: true, attributeFilter: ['disabled'], childList: true });
    atualizarBotao();
  }

  // ---------- 2) Escolha de vários com busca ----------
  function montarEscolha(caixa) {
    if (caixa.dataset.escolhaPronta) return;
    caixa.dataset.escolhaPronta = '1';
    var busca = caixa.querySelector('[data-escolha-busca]');
    var resumo = caixa.querySelector('[data-escolha-resumo]');
    var vazio = caixa.querySelector('[data-escolha-vazio]');
    var itens = Array.prototype.slice.call(caixa.querySelectorAll('[data-escolha-item]'));

    function atualizarResumo() {
      var nomes = itens.filter(function (it) { return it.querySelector('input').checked; })
        .map(function (it) { return it.dataset.nome; });
      resumo.textContent = '';
      if (!nomes.length) {
        resumo.textContent = resumo.dataset.vazio || 'Nenhum';
        resumo.classList.add('suave');
        return;
      }
      resumo.classList.remove('suave');
      nomes.forEach(function (n) {
        var chip = document.createElement('span');
        chip.className = 'escolha-chip';
        chip.textContent = n;
        resumo.appendChild(chip);
      });
    }

    function filtrar() {
      var partes = semAcento(busca.value.trim()).split(/\s+/).filter(Boolean);
      var visiveis = 0;
      itens.forEach(function (it) {
        var ok = partes.every(function (p) { return it.dataset.texto.indexOf(p) !== -1; });
        it.hidden = !ok;
        if (ok) visiveis++;
      });
      if (vazio) vazio.hidden = visiveis > 0;
    }

    itens.forEach(function (it) {
      it.dataset.texto = semAcento(it.textContent);
      it.querySelector('input').addEventListener('change', atualizarResumo);
    });
    // "Selecionar todos" (21/12/2026): marca/desmarca todos os itens (os fixos ficam marcados) e acompanha a lista.
    var todos = caixa.querySelector('[data-escolha-todos]');
    function conferirTodos() {
      if (!todos) return;
      todos.checked = itens.length > 0 && itens.every(function (it) { return it.querySelector('input').checked; });
    }
    if (todos) {
      todos.addEventListener('change', function () {
        itens.forEach(function (it) { var c = it.querySelector('input'); if (c.getAttribute('onclick') === null) c.checked = todos.checked; });
        atualizarResumo();
      });
      itens.forEach(function (it) { it.querySelector('input').addEventListener('change', conferirTodos); });
    }
    if (busca) {
      busca.addEventListener('input', filtrar);
      busca.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
      caixa.addEventListener('toggle', function () { if (caixa.open) busca.focus(); });
    }
    atualizarResumo();
  }

  function iniciar(raiz) {
    (raiz || document).querySelectorAll('select[data-busca]').forEach(montarBusca);
    (raiz || document).querySelectorAll('[data-escolha]').forEach(montarEscolha);
    (raiz || document).querySelectorAll('[data-abas]').forEach(function (c) { if (!c.dataset.abasProntas) { c.dataset.abasProntas = '1'; montarAbas(c); } });
    (raiz || document).querySelectorAll('[data-assinatura]').forEach(montarAssinatura);
    (raiz || document).querySelectorAll('[data-alternar-tema]').forEach(function (b) { if (!b.dataset.temaPronto) { b.dataset.temaPronto = '1'; montarTema(b); } });
    (raiz || document).querySelectorAll('[data-notificacoes]').forEach(function (n) { if (!n.dataset.notifPronto) { n.dataset.notifPronto = '1'; montarNotificacoes(n); } });
    (raiz || document).querySelectorAll('[data-grafico-ciclos]').forEach(function (g) { if (!g.dataset.ciclosPronto) { g.dataset.ciclosPronto = '1'; montarGraficoCiclos(g); } });
    (raiz || document).querySelectorAll('[data-calculadora-pu]').forEach(function (f) { if (!f.dataset.calcPronta) { f.dataset.calcPronta = '1'; montarCalculadoraPu(f); } });
    (raiz || document).querySelectorAll('[data-expandir-linhas]').forEach(function (b) { if (!b.dataset.expandirPronto) { b.dataset.expandirPronto = '1'; montarExpandirLinhas(b); } });
    (raiz || document).querySelectorAll('[data-detalhe-dica]').forEach(function (el) { if (!el.getAttribute('title')) el.setAttribute('title', el.getAttribute('data-detalhe-dica')); });
    (raiz || document).querySelectorAll('table[data-ordenavel]').forEach(function (t) { if (!t.dataset.ordenavelPronta) { t.dataset.ordenavelPronta = '1'; montarOrdenavel(t); } });
    prepararFormularios(raiz);
  }

  // ---------- 8) Tabela sem paginação que ordena clicando no título ----------
  function montarOrdenavel(tabela) {
    var corpo = tabela.tBodies[0];
    var titulos = tabela.tHead ? Array.prototype.slice.call(tabela.tHead.rows[0].cells) : [];
    if (!corpo) return;
    function valor(linha, indice) {
      var celula = linha.cells[indice];
      if (!celula) return '';
      return celula.hasAttribute('data-valor') ? celula.getAttribute('data-valor') : (celula.textContent || '').trim();
    }
    function comparar(a, b) {
      var na = parseFloat(a), nb = parseFloat(b);
      var numeros = a !== '' && b !== '' && !isNaN(na) && !isNaN(nb) && /^-?[\d.]+$/.test(a) && /^-?[\d.]+$/.test(b);
      if (numeros) return na - nb;
      if (a === '' && b !== '') return 1; // vazios sempre no fim
      if (b === '' && a !== '') return -1;
      return semAcento(a).localeCompare(semAcento(b), 'pt-BR', { numeric: true });
    }
    titulos.forEach(function (th, indice) {
      if (th.hasAttribute('data-sem-ordem') || !(th.textContent || '').trim()) return;
      th.setAttribute('data-ordenar', '');
      th.setAttribute('tabindex', '0');
      th.setAttribute('aria-sort', 'none');
      th.setAttribute('title', 'Clique para ordenar');
      var seta = document.createElement('span');
      seta.className = 'th-seta';
      seta.setAttribute('aria-hidden', 'true');
      seta.textContent = '↕';
      th.appendChild(seta);
      function ordenar() {
        var crescente = th.getAttribute('aria-sort') !== 'ascending';
        titulos.forEach(function (outro) {
          if (!outro.hasAttribute('data-ordenar')) return;
          outro.setAttribute('aria-sort', 'none');
          var s = outro.querySelector('.th-seta'); if (s) s.textContent = '↕';
        });
        th.setAttribute('aria-sort', crescente ? 'ascending' : 'descending');
        seta.textContent = crescente ? '▲' : '▼';
        // Só as linhas com dados (a linha "nenhum registro", de uma célula só, fica onde está).
        var linhas = Array.prototype.slice.call(corpo.rows).filter(function (l) { return l.cells.length > 1; });
        linhas.sort(function (x, y) { var r = comparar(valor(x, indice), valor(y, indice)); return crescente ? r : -r; });
        linhas.forEach(function (l) { corpo.appendChild(l); });
      }
      th.addEventListener('click', ordenar);
      th.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); ordenar(); } });
    });
  }

  // ---------- 7) "Como chegamos neste número" (quadro carregado só ao clicar) ----------
  var dialogoDetalhe = null;
  var origemDetalhe = null;
  function abrirDetalhe(url, rotulo) {
    if (!dialogoDetalhe) {
      dialogoDetalhe = document.createElement('dialog');
      dialogoDetalhe.className = 'dialogo dc-dialogo';
      // Clique fora do quadro (no fundo escurecido) fecha.
      dialogoDetalhe.addEventListener('click', function (e) { if (e.target === dialogoDetalhe) dialogoDetalhe.close(); });
      dialogoDetalhe.addEventListener('close', function () { if (origemDetalhe && origemDetalhe.focus) origemDetalhe.focus(); });
      document.body.appendChild(dialogoDetalhe);
    }
    // data-detalhe-rotulo: nome do quadro para o leitor de tela (Auditoria de acessos = "Acessos de Fulano").
    dialogoDetalhe.setAttribute('aria-label', rotulo || 'Como foi calculado');
    dialogoDetalhe.innerHTML = '<div class="dc-carregando" role="status">' + (rotulo ? 'Carregando…' : 'Calculando…') + '</div>';
    if (!dialogoDetalhe.open) dialogoDetalhe.showModal();
    fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' } })
      .then(function (r) { if (!r.ok) throw new Error(String(r.status)); return r.text(); })
      .then(function (html) {
        dialogoDetalhe.innerHTML = html;
        iniciar(dialogoDetalhe);
        var corpo = dialogoDetalhe.querySelector('.dc-corpo');
        if (corpo) corpo.scrollTop = 0;
      })
      .catch(function (e) {
        dialogoDetalhe.innerHTML = '<div class="dc-topo"><h2>Não foi possível calcular</h2><button type="button" class="botao secundario pequeno" data-detalhe-fechar>Fechar</button></div>'
          + '<div class="dc-corpo"><p class="aviso erro">O portal não respondeu (' + (e && e.message ? e.message : 'erro') + '). Tente de novo.</p></div>';
      });
  }
  document.addEventListener('click', function (e) {
    var fechar = e.target.closest && e.target.closest('[data-detalhe-fechar]');
    if (fechar && dialogoDetalhe) { dialogoDetalhe.close(); return; }
    var alvo = e.target.closest && e.target.closest('[data-detalhe-url]');
    if (!alvo) return;
    var link = e.target.closest('a');
    if (link && alvo.contains(link) && link !== alvo) return; // o link (ex.: OP) continua abrindo normalmente
    e.preventDefault();
    if (!dialogoDetalhe || !dialogoDetalhe.contains(alvo)) origemDetalhe = alvo;
    abrirDetalhe(alvo.getAttribute('data-detalhe-url'), alvo.getAttribute('data-detalhe-rotulo'));
  });
  // [data-detalhe-abrir]: o quadro desse elemento abre sozinho ao carregar a página (ex.: voltar do cadastro do usuário
  // para a Auditoria de acessos com a pessoa aberta).
  function abrirDetalheDoEndereco() {
    var alvo = document.querySelector('[data-detalhe-url][data-detalhe-abrir]');
    if (!alvo) return;
    origemDetalhe = alvo;
    abrirDetalhe(alvo.getAttribute('data-detalhe-url'), alvo.getAttribute('data-detalhe-rotulo'));
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', abrirDetalheDoEndereco); else abrirDetalheDoEndereco();
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter' && e.key !== ' ') return;
    var alvo = e.target.closest && e.target.closest('[data-detalhe-url][role="button"]');
    if (!alvo || e.target !== alvo) return;
    e.preventDefault();
    if (!dialogoDetalhe || !dialogoDetalhe.contains(alvo)) origemDetalhe = alvo;
    abrirDetalhe(alvo.getAttribute('data-detalhe-url'), alvo.getAttribute('data-detalhe-rotulo'));
  });

  // Botão numa linha de tabela que mostra/esconde as linhas filhas (tr[data-linhas-de="<id>"]).
  function montarExpandirLinhas(botao) {
    var id = botao.getAttribute('data-expandir-linhas');
    var tabela = botao.closest('table') || document;
    botao.addEventListener('click', function () {
      var abrir = botao.getAttribute('aria-expanded') !== 'true';
      botao.setAttribute('aria-expanded', abrir ? 'true' : 'false');
      tabela.querySelectorAll('tr[data-linhas-de="' + id + '"]').forEach(function (tr) { tr.hidden = !abrir; });
    });
  }

  // ---------- 4) Calculadora de perdas pelo PU ----------
  function lerNumero(texto) {
    texto = (texto || '').trim();
    if (texto.indexOf(',') >= 0) texto = texto.replace(/\./g, '').replace(',', '.');
    var n = parseFloat(texto);
    return isFinite(n) && n > 0 ? n : 0;
  }
  function numeroBr(n, casas) {
    return n.toLocaleString('pt-BR', { minimumFractionDigits: 0, maximumFractionDigits: casas });
  }
  function montarCalculadoraPu(form) {
    var pu = lerNumero(form.dataset.calculadoraPu);
    var qtd = form.querySelector('[data-campo="quantidade"]');
    var peso = form.querySelector('[data-campo="peso"]');
    var conta = form.querySelector('[data-conta]');
    var botao = form.querySelector('[data-confirmar-perda]');
    var textoInicial = conta ? conta.textContent : '';
    function mostrar() {
      var q = lerNumero(qtd.value), p = peso ? lerNumero(peso.value) : 0;
      if (!conta) return;
      conta.classList.toggle('perda-conta-ok', q > 0);
      conta.textContent = q > 0 ? (numeroBr(q, 4) + ' peças' + (pu ? ' × ' + numeroBr(pu, 6) + ' kg = ' + numeroBr(p, 4) + ' kg' : '')) : textoInicial;
    }
    qtd.addEventListener('input', function () {
      var q = lerNumero(qtd.value);
      if (peso && pu) peso.value = q > 0 ? numeroBr(q * pu, 4) : '';
      mostrar();
    });
    if (peso) peso.addEventListener('input', function () {
      var p = lerNumero(peso.value);
      if (pu) qtd.value = p > 0 ? numeroBr(p / pu, 4) : '';
      mostrar();
    });
    form.addEventListener('submit', function (e) {
      var q = lerNumero(qtd.value);
      if (q <= 0) { e.preventDefault(); qtd.focus(); if (conta) { conta.textContent = 'Informe a quantidade de peças' + (pu ? ' ou o peso' : '') + '.'; conta.classList.add('texto-alerta'); } return; }
      var p = peso ? lerNumero(peso.value) : 0;
      var defeito = form.querySelector('select[name="defeito"]');
      var nomeDefeito = defeito && defeito.value ? ' — ' + defeito.options[defeito.selectedIndex].text : '';
      if (!confirm('Apontar perda de ' + numeroBr(q, 4) + ' peças' + (p > 0 ? ' (' + numeroBr(p, 4) + ' kg)' : '') + nomeDefeito + '?')) e.preventDefault();
    });
    mostrar();
  }

  // ---------- 5) Quadro de assinatura ----------
  function montarAssinatura(caixa) {
    if (caixa.dataset.assinaturaPronta) return;
    caixa.dataset.assinaturaPronta = '1';
    var canvas = caixa.querySelector('canvas'), campo = caixa.querySelector('[data-assinatura-campo]');
    var ctx = canvas.getContext('2d'), desenhando = false, riscou = false, ultimo = null, tinta = 'black';
    function ajustar() {
      var r = canvas.getBoundingClientRect(), escala = window.devicePixelRatio || 1;
      if (!r.width) return;
      canvas.width = Math.round(r.width * escala); canvas.height = Math.round(r.height * escala);
      ctx.setTransform(escala, 0, 0, escala, 0, 0);
      tinta = getComputedStyle(canvas).color || 'black';
      ctx.lineWidth = 2.2; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = tinta;
      limpar();
    }
    function ponto(e) { var r = canvas.getBoundingClientRect(); return { x: e.clientX - r.left, y: e.clientY - r.top }; }
    function limpar() {
      ctx.clearRect(0, 0, canvas.width, canvas.height);
      riscou = false; campo.value = ''; caixa.classList.remove('assinado');
    }
    canvas.addEventListener('pointerdown', function (e) {
      e.preventDefault(); desenhando = true; ultimo = ponto(e);
      try { canvas.setPointerCapture(e.pointerId); } catch (x) {}
      ctx.beginPath(); ctx.arc(ultimo.x, ultimo.y, 1.1, 0, Math.PI * 2); ctx.fillStyle = tinta; ctx.fill();
    });
    canvas.addEventListener('pointerdown', function (e) { canvas.dispatchEvent(new PointerEvent('pointermove', e)); });
    canvas.addEventListener('pointermove', function (e) {
      if (!desenhando) return;
      e.preventDefault();
      var p = ponto(e);
      ctx.beginPath(); ctx.moveTo(ultimo.x, ultimo.y); ctx.lineTo(p.x, p.y); ctx.stroke();
      ultimo = p; riscou = true;
    });
    function soltar() {
      if (!desenhando) return;
      desenhando = false;
      if (riscou) { campo.value = canvas.toDataURL('image/png'); caixa.classList.add('assinado'); }
    }
    canvas.addEventListener('pointerup', soltar);
    canvas.addEventListener('pointercancel', soltar);
    canvas.addEventListener('pointerleave', soltar);
    var botao = caixa.querySelector('[data-assinatura-limpar]');
    if (botao) botao.addEventListener('click', limpar);
    var form = caixa.closest('form');
    if (form) form.addEventListener('submit', function (e) {
      if (!campo.value) { e.preventDefault(); alert('Assine no quadro antes de confirmar.'); }
    });
    window.addEventListener('resize', function () { if (!riscou) ajustar(); });
    // Quadro dentro de um bloco que abre e fecha (<details>): só tem tamanho depois de aberto.
    var bloco = caixa.closest('details');
    if (bloco) bloco.addEventListener('toggle', function () { if (bloco.open && !riscou) ajustar(); });
    ajustar();
  }

  window.OeeComponentes = { iniciar: iniciar };
  // ---------- Tema claro/escuro (botão do topo) ----------
  // Sem escolha o portal segue o sistema. O botão troca para o tema oposto ao que está na tela e guarda a escolha;
  // voltar ao tema do sistema apaga a escolha (passa a seguir o sistema de novo). Aviso 'oee-tema' para os gráficos.
  function montarTema(botao) {
    var raiz = document.documentElement, escuroSistema = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
    function atual() { return raiz.dataset.tema || (escuroSistema && escuroSistema.matches ? 'escuro' : 'claro'); }
    function rotular() {
      var texto = atual() === 'escuro' ? 'Mudar para o tema claro' : 'Mudar para o tema escuro';
      botao.title = texto; botao.setAttribute('aria-label', texto);
    }
    botao.addEventListener('click', function () {
      var novo = atual() === 'escuro' ? 'claro' : 'escuro', sistema = escuroSistema && escuroSistema.matches ? 'escuro' : 'claro';
      try {
        if (novo === sistema) { delete raiz.dataset.tema; localStorage.removeItem('oee-tema'); }
        else { raiz.dataset.tema = novo; localStorage.setItem('oee-tema', novo); }
      } catch (e) { raiz.dataset.tema = novo; }
      rotular(); document.dispatchEvent(new CustomEvent('oee-tema'));
    });
    if (escuroSistema) escuroSistema.addEventListener('change', rotular);
    rotular();
  }

  // ---------- Notificações (sino do topo, App\Services\Notificacoes\NotificacoesUsuario) ----------
  // Atualiza a cada minuto; o que é NOVO (id ainda não visto neste navegador) vira pop-up do Windows (Notification API)
  // quando a página não está à vista (navegador minimizado ou outra aba). Na 1ª vez só guarda o que já existe.
  function montarNotificacoes(caixa) {
    var botao = caixa.querySelector('[data-notificacoes-botao]'), painel = caixa.querySelector('[data-notificacoes-painel]');
    var lista = caixa.querySelector('[data-notificacoes-lista]'), contador = caixa.querySelector('[data-notificacoes-contador]');
    var ativar = caixa.querySelector('[data-notificacoes-ativar]'), dica = caixa.querySelector('[data-notificacoes-dica]');
    var CHAVE = 'oee-notificacoes-vistas', suporta = 'Notification' in window;
    function lerVistas() { try { return JSON.parse(localStorage.getItem(CHAVE) || 'null'); } catch (e) { return null; } }
    function gravarVistas(ids) { try { localStorage.setItem(CHAVE, JSON.stringify(ids.slice(-300))); } catch (e) {} }

    function abrir(sim) {
      painel.hidden = !sim; botao.setAttribute('aria-expanded', String(sim));
      if (sim) { painel.classList.remove('animar'); void painel.offsetWidth; painel.classList.add('animar'); }
      if (sim) { atualizarAtivar(); var primeiro = painel.querySelector('a, button:not([hidden])'); if (primeiro) primeiro.focus(); }
    }
    botao.addEventListener('click', function () { abrir(painel.hidden); });
    document.addEventListener('click', function (e) { // Elemento que já saiu da página (o "X" redesenha a lista) não é "clique fora".
      if (!painel.hidden && e.target.isConnected && !caixa.contains(e.target)) abrir(false); });
    caixa.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !painel.hidden) { abrir(false); botao.focus(); } });

    function atualizarAtivar() {
      if (!suporta) { ativar.hidden = true; dica.hidden = false; dica.textContent = 'Este navegador não mostra avisos no Windows.'; return; }
      ativar.hidden = Notification.permission !== 'default';
      dica.hidden = Notification.permission !== 'denied';
      if (Notification.permission === 'denied') dica.textContent = 'Os avisos no Windows estão bloqueados para este site (libere no cadeado da barra de endereço).';
    }
    ativar.addEventListener('click', function () {
      Notification.requestPermission().then(function () {
        atualizarAtivar();
        if (Notification.permission === 'granted') new Notification('Avisos ligados', { body: 'Você vai ver aqui as notificações do portal, mesmo com o navegador minimizado.', icon: caixa.dataset.icone, tag: 'oee-teste' });
      });
    });

    // Itens tirados nesta página (15/12/2026): somem na hora, mesmo antes de o servidor confirmar.
    var atuais = [], tirados = {};
    // 21/12/2026: mais novas em cima (o servidor já ordena), separadas por dia, com a data e a hora ("há N min") e a foto
    // (ou iniciais) de quem gerou o aviso com o selinho do tipo. A MESMA marcação de layouts.partials.notificacao-item.
    function el(tag, classe, texto) { var e = document.createElement(tag); if (classe) e.className = classe; if (texto != null) e.textContent = texto; return e; }
    function diaDe(d) { return d.getFullYear() + '-' + d.getMonth() + '-' + d.getDate(); }
    function rotuloDia(d) {
      var hoje = new Date(), ontem = new Date(); ontem.setDate(hoje.getDate() - 1);
      if (diaDe(d) === diaDe(hoje)) return 'Hoje';
      if (diaDe(d) === diaDe(ontem)) return 'Ontem';
      return d.toLocaleDateString('pt-BR', { weekday: 'long', day: '2-digit', month: '2-digit' });
    }
    function ha(d) {
      var min = Math.round((Date.now() - d.getTime()) / 60000);
      if (min < 1) return 'agora';
      if (min < 60) return 'há ' + min + ' min';
      var h = Math.round(min / 60);
      if (h < 24) return 'há ' + h + ' h';
      var dias = Math.round(h / 24);
      return dias === 1 ? 'há 1 dia' : 'há ' + dias + ' dias';
    }
    function desenharItem(n, i) {
      var li = el('li', 'notificacao-item' + (n.urgente ? ' urgente' : '')), a = el('a'), av = el('span', 'notificacao-avatar' + (n.pessoa ? '' : ' sem-pessoa'));
      var corpo = el('span', 'notificacao-corpo'), x = el('button', 'notificacoes-excluir', '×');
      li.dataset.notificacaoId = n.id; li.style.setProperty('--i', String(Math.min(i, 12)));
      a.href = n.url; av.setAttribute('aria-hidden', 'true');
      if (n.pessoa && n.pessoa.foto) { var img = el('img'); img.src = n.pessoa.foto; img.alt = ''; img.loading = 'lazy'; av.appendChild(img); }
      else av.appendChild(el('span', 'notificacao-iniciais', n.pessoa ? n.pessoa.iniciais : (n.selo || '🔔')));
      if (n.pessoa) av.appendChild(el('span', 'notificacao-selo', n.selo || '🔔'));
      corpo.appendChild(el('strong', null, n.titulo));
      corpo.appendChild(el('span', 'notificacao-texto', n.texto));
      if (n.quando) {
        var d = new Date(n.quando), t = el('time', 'notificacao-quando');
        t.dateTime = n.quando;
        t.textContent = (n.quando_texto ? n.quando_texto.replace(' ', ' às ') : d.toLocaleString('pt-BR')) + ' · ' + ha(d);
        if (Date.now() - d.getTime() < 2 * 3600000) li.classList.add('recente'); // chegou há pouco: anel animado na foto
        corpo.appendChild(t);
      }
      x.type = 'button'; x.setAttribute('data-notificacao-excluir', ''); x.setAttribute('aria-label', 'Excluir a notificação: ' + n.titulo); x.title = 'Excluir';
      a.appendChild(av); a.appendChild(corpo); li.appendChild(a); li.appendChild(x);
      return li;
    }
    var anterior = null;
    function desenhar(itens) {
      itens = itens.filter(function (n) { return !tirados[n.id]; });
      atuais = itens;
      contador.hidden = itens.length === 0; contador.textContent = itens.length > 99 ? '99+' : String(itens.length);
      botao.setAttribute('aria-label', 'Notificações' + (itens.length ? ' (' + itens.length + ' novas)' : ''));
      // Chegou aviso novo: o sino balança (parado para quem pediu menos movimento, pelo CSS).
      if (anterior !== null && itens.length > anterior) { botao.classList.remove('balancar'); void botao.offsetWidth; botao.classList.add('balancar'); }
      anterior = itens.length;
      lista.textContent = '';
      if (!itens.length) { lista.appendChild(el('li', 'notificacoes-vazia suave', 'Nenhuma notificação.')); return; }
      var diaAtual = null;
      itens.forEach(function (n, i) {
        var rotulo = n.quando ? rotuloDia(new Date(n.quando)) : 'Agora';
        if (rotulo !== diaAtual) { diaAtual = rotulo; var cab = el('li', 'notificacoes-dia', rotulo); cab.setAttribute('role', 'presentation'); lista.appendChild(cab); }
        lista.appendChild(desenharItem(n, i));
      });
    }

    // Lâmpada de ideias (21/12/2026): o contador de sugestões pendentes vem junto com o sino.
    function desenharIdeias(total) {
      var c = document.querySelector('[data-ideias-contador]'), b = document.querySelector('[data-ideias-botao]');
      if (!c || typeof total !== 'number') return;
      c.hidden = total === 0; c.textContent = total > 99 ? '99+' : String(total);
      if (b) { var r = 'Sugestões e melhorias' + (total ? ' (' + total + ' pendente' + (total > 1 ? 's' : '') + ')' : ''); b.title = r; b.setAttribute('aria-label', r); }
    }

    // "X" ou abrir o item: tira do sino deste usuário (rota notificacoes.dispensar) e atualiza o contador na hora.
    // keepalive: o pedido chega mesmo com a página indo para o destino do item.
    function dispensar(id, motivo) {
      if (!id || tirados[id]) return;
      tirados[id] = true;
      desenhar(atuais);
      if (!caixa.dataset.dispensar) return;
      var corpo = new FormData(); corpo.append('id', id); corpo.append('motivo', motivo);
      fetch(caixa.dataset.dispensar, { method: 'POST', body: corpo, keepalive: true, credentials: 'same-origin',
        headers: { 'X-CSRF-TOKEN': caixa.dataset.csrf || '', 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
        .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
        .then(function (d) { desenhar(d.itens || []); desenharIdeias(d.sugestoes); })
        .catch(function () { delete tirados[id]; });
    }
    lista.addEventListener('click', function (e) {
      var li = e.target.closest('li[data-notificacao-id]');
      if (!li) return;
      if (e.target.closest('[data-notificacao-excluir]')) {
        e.stopPropagation(); // o "X" mantém a janela do sino aberta (15/12/2026); abrir o item segue para o destino
        var vizinhos = Array.prototype.slice.call(lista.querySelectorAll('li[data-notificacao-id]')), k = vizinhos.indexOf(li);
        var irmao = vizinhos[k + 1] || vizinhos[k - 1], posicao = irmao && irmao.dataset.notificacaoId;
        dispensar(li.dataset.notificacaoId, 'excluida');
        // Foco no item vizinho (ou no sino, se a lista ficou vazia), para quem usa o teclado continuar.
        var alvo = posicao && lista.querySelector('li[data-notificacao-id="' + (window.CSS && CSS.escape ? CSS.escape(posicao) : posicao) + '"] [data-notificacao-excluir]');
        (alvo || botao).focus();
      } else if (e.target.closest('a')) {
        dispensar(li.dataset.notificacaoId, 'aberta');
      }
    });
    // Clique do meio (abre em outra aba) também conta como aberto.
    lista.addEventListener('auxclick', function (e) {
      var li = e.target.closest('li[data-notificacao-id]');
      if (li && e.button === 1 && e.target.closest('a')) dispensar(li.dataset.notificacaoId, 'aberta');
    });

    function avisar(itens) {
      var vistas = lerVistas(), ids = itens.map(function (n) { return n.id; });
      if (vistas !== null && suporta && Notification.permission === 'granted' && (document.visibilityState !== 'visible' || !document.hasFocus())) {
        itens.filter(function (n) { return vistas.indexOf(n.id) < 0; }).slice(0, 5).forEach(function (n) {
          var pop = new Notification(n.titulo, { body: n.texto, icon: caixa.dataset.icone, tag: 'oee-' + n.id, requireInteraction: !!n.urgente });
          pop.onclick = function () { window.focus(); dispensar(n.id, 'aberta'); location.href = n.url; pop.close(); };
        });
      }
      // Com a página à vista o usuário já vê o contador: conta como vista (sem pop-up depois).
      gravarVistas((vistas || []).filter(function (id) { return ids.indexOf(id) >= 0; }).concat(ids.filter(function (id) { return (vistas || []).indexOf(id) < 0; })));
    }

    function buscar() {
      fetch(caixa.dataset.url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
        .then(function (d) { desenhar(d.itens || []); desenharIdeias(d.sugestoes); avisar(d.itens || []); })
        .catch(function () {});
    }

    var iniciais = [];
    try { iniciais = JSON.parse(caixa.querySelector('[data-notificacoes-dados]').textContent || '[]'); } catch (e) {}
    desenhar(iniciais); // separadores por dia e "há N min" já na abertura da página
    avisar(iniciais);
    setInterval(buscar, 60000);
    document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') buscar(); });
  }

  // ---------- Gráfico de ciclos da máquina (Dashboard por máquina, App\Services\CiclosIot) ----------
  // Dados: [ts_unix, contador, peças, intervalo s, ciclo por peça s, nível 0 normal | 1 micro | 2 parada grande].
  // Uma barra por mudança do contador; a escala vem dos ciclos normais e microparadas (percentil 98), então as paradas
  // grandes (vermelhas) e o que passa do topo são CORTADOS e ganham uma marca, para não esconder os ciclos normais.
  // Com mais barras que pixels, cada coluna mostra a maior barra dela (e a cor mais grave).
  function montarGraficoCiclos(caixa) {
    var todos = JSON.parse(caixa.querySelector('script[type="application/json"]').textContent || '[]');
    var canvas = caixa.querySelector('canvas'), dica = caixa.querySelector('.ciclos-dica');
    var cartao = caixa.closest('.ciclos-iot') || document, seletorHora = cartao.querySelector('[data-ciclos-hora]');
    var fuso = caixa.dataset.fuso, dados = todos, colunas = [], escala = 1;
    var fHora = new Intl.DateTimeFormat('pt-BR', { timeZone: fuso, hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' });
    var fH = new Intl.DateTimeFormat('pt-BR', { timeZone: fuso, hour: '2-digit', hourCycle: 'h23' });
    function hora(ts) { return fHora.format(new Date(ts * 1000)); }
    function horaDe(ts) { return parseInt(fH.format(new Date(ts * 1000)), 10); }
    function seg(s) { return s === null ? '—' : numeroBr(s, s < 10 ? 3 : 1) + ' s'; }
    function tempo(s) { if (s === null) return '—'; if (s < 60) return seg(s); var m = Math.floor(s / 60); return m >= 60 ? Math.floor(m / 60) + ' h ' + (m % 60) + ' min' : m + ' min ' + Math.round(s % 60) + ' s'; }
    function cor(nome) { return getComputedStyle(caixa).getPropertyValue(nome).trim(); }
    var NIVEL = ['Ciclo normal', 'Microparada', 'Parada grande'];

    function desenhar() {
      var largura = caixa.clientWidth, altura = Math.max(220, Math.min(340, Math.round(largura * 0.28)));
      var dpr = window.devicePixelRatio || 1;
      canvas.width = largura * dpr; canvas.height = altura * dpr; canvas.style.width = largura + 'px'; canvas.style.height = altura + 'px';
      var ctx = canvas.getContext('2d'); ctx.setTransform(dpr, 0, 0, dpr, 0, 0); ctx.clearRect(0, 0, largura, altura);
      var esq = 56, dir = 8, topo = 16, base = 26, w = largura - esq - dir, h = altura - topo - base;
      var cores = [cor('--primaria'), cor('--alerta'), cor('--erro')], texto = cor('--suave'), grade = cor('--borda');
      ctx.font = '11px ' + getComputedStyle(document.body).fontFamily; ctx.textBaseline = 'middle';
      if (!dados.length) { ctx.fillStyle = texto; ctx.fillText('Nenhuma mudança do contador nesta hora.', esq, topo + h / 2); colunas = []; return; }
      // Escala: percentil 98 dos ciclos NORMAIS (+ 15%); microparadas e paradas grandes passam do topo e são cortadas.
      var vals = dados.filter(function (d) { return d[5] === 0 && d[4] !== null; }).map(function (d) { return d[4]; }).sort(function (a, b) { return a - b; });
      escala = vals.length ? vals[Math.min(vals.length - 1, Math.floor(vals.length * 0.98))] * 1.15 : 1;
      if (!(escala > 0)) escala = 1;
      // Linhas de grade e rótulos do eixo Y.
      ctx.strokeStyle = grade; ctx.fillStyle = texto; ctx.lineWidth = 1; ctx.textAlign = 'right';
      for (var i = 0; i <= 4; i++) {
        var y = topo + h - h * i / 4; ctx.beginPath(); ctx.moveTo(esq, Math.round(y) + .5); ctx.lineTo(esq + w, Math.round(y) + .5); ctx.stroke();
        ctx.fillText(seg(escala * i / 4), esq - 6, y);
      }
      // Colunas: uma por barra ou, com barras demais, uma por pixel.
      var n = dados.length, porPixel = n > w, total = porPixel ? Math.floor(w) : n, larguraBarra = w / total;
      colunas = [];
      for (var c = 0; c < total; c++) {
        var de = porPixel ? Math.floor(c * n / total) : c, ate = porPixel ? Math.max(de + 1, Math.floor((c + 1) * n / total)) : c + 1;
        var maior = null, nivel = 0;
        for (var k = de; k < ate; k++) { var d = dados[k]; nivel = Math.max(nivel, d[5]); if (d[4] !== null && (maior === null || d[4] > maior)) maior = d[4]; }
        colunas.push({ x: esq + c * larguraBarra, de: de, ate: ate });
        if (maior === null) continue;
        var cortada = nivel === 2 || maior > escala, alt = cortada ? h : Math.max(1, h * maior / escala);
        var x = esq + c * larguraBarra, bw = Math.max(nivel === 2 ? 3 : 1, larguraBarra - (larguraBarra > 3 ? 1 : 0));
        ctx.fillStyle = cores[nivel]; ctx.fillRect(x, topo + h - alt, bw, alt);
        if (nivel === 2) { // parada grande: barra cortada com um triângulo vermelho no topo
          ctx.fillStyle = cores[2]; ctx.beginPath();
          ctx.moveTo(x + bw / 2, topo - 9); ctx.lineTo(x + bw / 2 - 4, topo - 2); ctx.lineTo(x + bw / 2 + 4, topo - 2); ctx.fill();
        }
      }
      // Eixo X: hora cheia onde a hora muda.
      ctx.fillStyle = texto; ctx.textAlign = 'center'; var ultimaHora = null, ultimoX = -99;
      colunas.forEach(function (col) {
        var hh = horaDe(dados[col.de][0]);
        if (hh !== ultimaHora) { ultimaHora = hh; if (col.x - ultimoX > 34) { ctx.fillText(String(hh).padStart(2, '0') + 'h', col.x, topo + h + 13); ultimoX = col.x; } }
      });
    }

    function filtrar() {
      var hh = seletorHora && seletorHora.value !== '' ? parseInt(seletorHora.value, 10) : null;
      dados = hh === null ? todos : todos.filter(function (d) { return horaDe(d[0]) === hh; });
      desenhar();
    }

    canvas.addEventListener('pointerdown', function (e) { canvas.dispatchEvent(new PointerEvent('pointermove', e)); });
    canvas.addEventListener('pointermove', function (e) {
      var r = canvas.getBoundingClientRect(), x = e.clientX - r.left, col = null;
      for (var i = colunas.length - 1; i >= 0; i--) { if (colunas[i].x <= x) { col = colunas[i]; break; } }
      if (!col) { dica.hidden = true; return; }
      var linhas;
      if (col.ate - col.de === 1) {
        var d = dados[col.de];
        linhas = ['<strong>' + hora(d[0]) + '</strong> · ' + NIVEL[d[5]] + (d[5] ? ': <strong>' + tempo(d[3]) + '</strong> sem produzir' : ''), 'Ciclo por peça: <strong>' + seg(d[4]) + '</strong>',
          'Intervalo desde a mudança anterior: ' + tempo(d[3]), 'Contador (' + caixa.dataset.canal + '): ' + numeroBr(d[1], 0) + ' (+' + d[2] + ')'];
      } else {
        var grupo = dados.slice(col.de, col.ate), v = grupo.map(function (g) { return g[4]; }).filter(function (g) { return g !== null; });
        linhas = ['<strong>' + hora(grupo[0][0]) + ' – ' + hora(grupo[grupo.length - 1][0]) + '</strong> · ' + grupo.length + ' ciclos',
          'Menor / maior: ' + seg(v.length ? Math.min.apply(null, v) : null) + ' / ' + seg(v.length ? Math.max.apply(null, v) : null),
          'Escolha uma hora para ver ciclo a ciclo.'];
      }
      dica.innerHTML = linhas.join('<br>'); dica.hidden = false;
      var px = Math.min(x + 12, caixa.clientWidth - dica.offsetWidth - 4);
      dica.style.left = Math.max(0, px) + 'px'; dica.style.top = Math.max(0, e.clientY - r.top - dica.offsetHeight - 10) + 'px';
    });
    canvas.addEventListener('pointerleave', function () { dica.hidden = true; });
    if (seletorHora) seletorHora.addEventListener('change', filtrar);
    var botaoCsv = cartao.querySelector('[data-ciclos-csv]');
    if (botaoCsv) botaoCsv.addEventListener('click', function () {
      var linhas = ['Hora;ts_unix;' + caixa.dataset.canal + ';Pecas;Intervalo (s);Ciclo por peca (s);Classificacao'];
      todos.forEach(function (d) { linhas.push([hora(d[0]), d[0], String(d[1]).replace('.', ','), d[2], d[3] === null ? '' : d[3], d[4] === null ? '' : String(d[4]).replace('.', ','), NIVEL[d[5]]].join(';')); });
      var a = document.createElement('a');
      a.href = URL.createObjectURL(new Blob(['﻿' + linhas.join('\r\n')], { type: 'text/csv;charset=utf-8' }));
      a.download = caixa.dataset.arquivo; document.body.appendChild(a); a.click(); a.remove();
    });
    var espera; window.addEventListener('resize', function () { clearTimeout(espera); espera = setTimeout(desenhar, 150); });
    if (window.matchMedia) window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', desenhar);
    document.addEventListener('oee-tema', desenhar);
    desenhar();
  }

  // ---------- 6) Avisos nos campos obrigatórios ----------
  // O navegador não consegue avisar campo escondido (ex.: o <select> da lista com busca) e só mostra um balão no
  // primeiro campo. Aqui o portal valida ao enviar: cada campo que falta ganha o aviso embaixo dele (.aviso-campo),
  // o primeiro recebe o foco e um resumo aparece junto do botão. Os erros do servidor (#erros-campos, JSON do
  // layout) também vão para o campo. Formulário com novalidate (ou botão com formnovalidate) fica de fora.
  var ROTULO_NEUTRO = 'este campo';

  function controleVisivel(el) {
    if (el.classList.contains('busca-select-original')) {
      var caixa = el.closest('.busca-select');
      return caixa ? caixa.querySelector('.busca-select-botao') : el;
    }
    var escolha = el.closest('[data-escolha]');
    if (escolha && el.type === 'checkbox') return escolha.querySelector('summary') || el;
    return el;
  }

  function rotuloDo(el) {
    if (el.dataset.rotulo) return el.dataset.rotulo;
    if (el.getAttribute('aria-label')) return el.getAttribute('aria-label');
    var label = el.id && document.querySelector('label[for="' + el.id + '"]') || el.closest('label');
    if (label) {
      for (var i = 0; i < label.childNodes.length; i++) {
        var t = label.childNodes[i].nodeType === 3 ? label.childNodes[i].textContent.trim() : '';
        if (t) return t.replace(/[:*]\s*$/, '');
      }
    }
    var grupo = el.closest('fieldset');
    var legenda = grupo && grupo.querySelector('legend');
    return legenda ? legenda.textContent.trim() : ROTULO_NEUTRO;
  }

  function mensagemDo(el) {
    var v = el.validity, nome = rotuloDo(el), alvo = nome === ROTULO_NEUTRO ? nome : '"' + nome + '"';
    // data-aviso-faltando="…": texto curto próprio para o campo vazio (ex.: o horário da refeição do Cardápio).
    if (v.valueMissing && el.dataset.avisoFaltando) return el.dataset.avisoFaltando;
    if (v.valueMissing) {
      if (el.tagName === 'SELECT' || el.type === 'radio') return 'Escolha ' + alvo + '.';
      if (el.type === 'checkbox') return 'Marque ' + alvo + '.';
      return 'Preencha ' + alvo + '.';
    }
    if (v.typeMismatch && el.type === 'email') return 'Informe um e-mail válido em ' + alvo + '.';
    if (v.rangeUnderflow) return nome + ': o mínimo é ' + el.min + '.';
    if (v.rangeOverflow) return nome + ': o máximo é ' + el.max + '.';
    if (v.tooShort) return nome + ': use pelo menos ' + el.minLength + ' caracteres.';
    if (v.badInput || v.typeMismatch || v.patternMismatch || v.stepMismatch) return 'Valor inválido em ' + alvo + '.';
    return el.validationMessage || 'Confira ' + alvo + '.';
  }

  // Onde o aviso entra: depois da lista com busca, do grupo de opções ou do próprio campo (dentro do <label>).
  function lugarDoAviso(el) {
    if (el.classList.contains('busca-select-original')) return el.closest('.busca-select') || el;
    if (el.type === 'radio' || el.type === 'checkbox') {
      return el.closest('[data-escolha]') || el.closest('fieldset') || el.closest('.grade-opcoes') || el.closest('label') || el;
    }
    return el;
  }

  function idDoAviso(el) {
    if (!el.dataset.avisoId) el.dataset.avisoId = 'aviso-' + Math.random().toString(36).slice(2, 9);
    return el.dataset.avisoId;
  }

  function limparAviso(el) {
    var chave = el.type === 'radio' && el.name ? el.form && el.form.querySelectorAll('[name="' + el.name + '"]') : [el];
    Array.prototype.forEach.call(chave || [el], function (c) {
      var vis = controleVisivel(c);
      vis.classList.remove('campo-invalido');
      c.removeAttribute('aria-invalid');
      var aviso = c.dataset.avisoId && document.getElementById(c.dataset.avisoId);
      if (aviso) aviso.remove();
    });
  }

  function mostrarAviso(el, texto) {
    // Radio: um aviso só para o grupo (no primeiro).
    if (el.type === 'radio' && el.name && el.form) el = el.form.querySelector('[name="' + el.name + '"]') || el;
    var id = idDoAviso(el);
    var aviso = document.getElementById(id);
    if (!aviso) {
      aviso = document.createElement('small');
      aviso.id = id;
      aviso.className = 'aviso-campo';
      aviso.setAttribute('role', 'alert');
      var lugar = lugarDoAviso(el);
      if (lugar.tagName === 'FIELDSET') lugar.appendChild(aviso);
      else lugar.insertAdjacentElement('afterend', aviso);
    }
    aviso.textContent = texto;
    var vis = controleVisivel(el);
    vis.classList.add('campo-invalido');
    el.setAttribute('aria-invalid', 'true');
    var desc = (vis.getAttribute('aria-describedby') || '').split(/\s+/).filter(function (x) { return x && x !== id; });
    desc.push(id);
    vis.setAttribute('aria-describedby', desc.join(' '));
  }

  function resumoDoFormulario(form, quantos) {
    var resumo = form.querySelector('.aviso-formulario');
    if (!quantos) { if (resumo) resumo.remove(); return; }
    if (!resumo) {
      resumo = document.createElement('p');
      resumo.className = 'aviso erro aviso-formulario';
      resumo.setAttribute('role', 'alert');
      var botao = form.querySelector('[type=submit]');
      var acoes = botao && (botao.closest('.acoes') || botao.parentNode);
      if (acoes && acoes !== form && form.contains(acoes)) acoes.insertAdjacentElement('beforebegin', resumo);
      else form.appendChild(resumo);
    }
    resumo.textContent = quantos === 1 ? 'Falta 1 campo obrigatório: veja o aviso em vermelho.'
      : 'Faltam ' + quantos + ' campos: veja os avisos em vermelho.';
  }

  function validarFormulario(form) {
    var invalidos = [], grupos = {};
    Array.prototype.forEach.call(form.elements, function (el) {
      if (!el.willValidate || el.disabled) return;
      if (el.checkValidity()) { limparAviso(el); return; }
      if (el.type === 'radio' && el.name) { if (grupos[el.name]) return; grupos[el.name] = true; }
      mostrarAviso(el, mensagemDo(el));
      invalidos.push(el);
    });
    resumoDoFormulario(form, invalidos.length);
    if (invalidos.length) {
      var primeiro = controleVisivel(invalidos[0]);
      primeiro.scrollIntoView({ block: 'center', behavior: 'smooth' });
      try { primeiro.focus({ preventScroll: true }); } catch (e) { /* sem foco */ }
      // Escolha de vários fechada: abre para mostrar as opções.
      var det = invalidos[0].closest && invalidos[0].closest('details');
      if (det) det.open = true;
    }
    return invalidos.length === 0;
  }

  function prepararFormularios(raiz) {
    (raiz || document).querySelectorAll('form').forEach(function (f) {
      if (f.dataset.validacaoPronta || f.hasAttribute('novalidate')) return;
      f.dataset.validacaoPronta = '1';
      f.noValidate = true; // o portal valida (o balão do navegador não alcança campo escondido)
    });
  }

  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form.dataset || !form.dataset.validacaoPronta) return;
    if (e.submitter && e.submitter.formNoValidate) return;
    if (!validarFormulario(form)) {
      e.preventDefault();
      e.stopImmediatePropagation(); // não abre o confirm() do formulário com campos faltando
    }
  }, true);

  // Corrigiu o campo: o aviso some na hora (e o resumo é recontado).
  function aoMudar(e) {
    var el = e.target;
    if (!el.form || !el.form.dataset.validacaoPronta || el.getAttribute('aria-invalid') !== 'true' && !(el.type === 'radio')) return;
    if (el.checkValidity()) {
      limparAviso(el);
      var restantes = el.form.querySelectorAll('[aria-invalid="true"]').length;
      resumoDoFormulario(el.form, restantes);
    }
  }
  document.addEventListener('input', aoMudar, true);
  document.addEventListener('change', aoMudar, true);

  // Erros do servidor (validação do Laravel): "campo.sub" → name="campo[sub]" (ou campo[sub][]).
  function errosDoServidor() {
    var bloco = document.getElementById('erros-campos');
    if (!bloco) return;
    var erros;
    try { erros = JSON.parse(bloco.textContent); } catch (e) { return; }
    var primeiro = null;
    Object.keys(erros).forEach(function (chave) {
      var partes = chave.split('.');
      var nome = partes[0] + partes.slice(1).map(function (p) { return '[' + p + ']'; }).join('');
      var el = document.querySelector('[name="' + CSS.escape(nome) + '"]')
        || document.querySelector('[name="' + CSS.escape(nome) + '[]"]')
        || document.querySelector('[name^="' + CSS.escape(nome) + '["]');
      if (!el || el.type === 'hidden') return;
      // A tela já mostra esta mensagem perto do campo (ex.: @error da grade de turnos)? Não repete.
      var texto = erros[chave];
      var jaTem = Array.prototype.some.call((el.form || document).querySelectorAll('.erro, .aviso-campo'), function (n) {
        return n.textContent.trim() === texto && !n.classList.contains('aviso');
      });
      if (jaTem) return;
      mostrarAviso(el, texto);
      primeiro = primeiro || el;
    });
    if (primeiro) {
      var vis = controleVisivel(primeiro);
      vis.scrollIntoView({ block: 'center' });
      try { vis.focus({ preventScroll: true }); } catch (e) { /* sem foco */ }
    }
  }

  // ---------- 9) Linha clicável: <tr data-href> abre o endereço (listas de OS e SS) ----------
  // Clique em qualquer parte da linha abre o detalhe; links, botões (ex.: cartão da pessoa), campos e texto selecionado
  // ficam como estão. Ctrl/⌘ ou botão do meio abrem em nova aba.
  // Clicar fora de um cartão aberto (popover) só fecha o cartão: não abre a linha que estava por baixo.
  var fechandoCartao = false;
  document.addEventListener('pointerdown', function () {
    try { fechandoCartao = !!document.querySelector('[popover]:popover-open'); } catch (err) { fechandoCartao = false; }
  }, true);
  document.addEventListener('click', function (e) {
    var linha = e.target.closest && e.target.closest('tr[data-href]');
    if (fechandoCartao) { fechandoCartao = false; return; }
    if (!linha || e.target.closest('a, button, input, select, textarea, label, [popover]')) return;
    if (window.getSelection && String(window.getSelection()).trim() !== '') return;
    if (e.ctrlKey || e.metaKey) { window.open(linha.getAttribute('data-href'), '_blank'); return; }
    window.location.href = linha.getAttribute('data-href');
  });
  document.addEventListener('auxclick', function (e) {
    var linha = e.button === 1 && e.target.closest && e.target.closest('tr[data-href]');
    if (linha && !e.target.closest('a, button')) window.open(linha.getAttribute('data-href'), '_blank');
  });

  function iniciarTudo() {
    iniciar();
    errosDoServidor();
  }
  window.OeeValidacao = { prepararFormularios: prepararFormularios, validar: validarFormulario };

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciarTudo);
  else iniciarTudo();
  // ---------- 3) Abas ----------
  function montarAbas(caixa) {
    var botoes = Array.prototype.slice.call(caixa.querySelectorAll('[data-aba]'));
    var paineis = caixa.querySelectorAll('[data-painel]');
    function abrir(nome, guardar) {
      if (!botoes.some(function (b) { return b.dataset.aba === nome; })) return false;
      botoes.forEach(function (b) {
        var ativa = b.dataset.aba === nome;
        b.classList.toggle('ativa', ativa); b.setAttribute('aria-selected', ativa ? 'true' : 'false'); b.tabIndex = ativa ? 0 : -1;
      });
      paineis.forEach(function (p) { p.hidden = p.dataset.painel !== nome; });
      if (guardar) history.replaceState(null, '', '#aba-' + nome);
      return true;
    }
    botoes.forEach(function (b, i) {
      b.addEventListener('click', function () { abrir(b.dataset.aba, true); });
      b.addEventListener('keydown', function (e) {
        var passo = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
        if (!passo) return;
        var outro = botoes[(i + passo + botoes.length) % botoes.length];
        abrir(outro.dataset.aba, true); outro.focus(); e.preventDefault();
      });
    });
    var pedida = (location.hash.match(/^#aba-([\w-]+)/) || [])[1];
    if (!pedida || !abrir(pedida, false)) abrir(caixa.dataset.abaInicial || botoes[0].dataset.aba, false);
    // Link para #aba-x na mesma página (ex.: o cartão "Perda da OP") abre a aba.
    window.addEventListener('hashchange', function () {
      var nome = (location.hash.match(/^#aba-([\w-]+)/) || [])[1];
      if (nome && abrir(nome, false)) caixa.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  }
  // ---------- 10) Confirmar envio, imprimir e ampliar imagem (Cardápio e Integra, 12/12/2026) ----------
  // <form data-confirmar-envio="Pergunta?">: pede confirmação depois da validação (sem onsubmit inline).
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (form.dataset && form.dataset.confirmarEnvio && !confirm(form.dataset.confirmarEnvio)) e.preventDefault();
  });
  // <button data-imprimir>: imprime a página (o CSS de impressão esconde menu e topo).
  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-imprimir]')) window.print();
  });
  // <img data-ampliar>: abre a imagem em tela cheia (fundo escuro, setas entre as imagens do mesmo [data-ampliar-grupo],
  // Esc ou clique fora fecha). O foco volta para a imagem ao fechar.
  var ampliar = null;
  function montarAmpliar() {
    if (ampliar) return ampliar;
    var d = document.createElement('dialog');
    d.className = 'ampliar';
    d.setAttribute('aria-label', 'Imagem ampliada');
    d.innerHTML = '<button type="button" class="ampliar-fechar" data-ampliar-fechar aria-label="Fechar">×</button>'
      + '<button type="button" class="ampliar-seta anterior" data-ampliar-passo="-1" aria-label="Imagem anterior">‹</button>'
      + '<figure><img alt=""><figcaption class="ampliar-contador" aria-live="polite"></figcaption></figure>'
      + '<button type="button" class="ampliar-seta proxima" data-ampliar-passo="1" aria-label="Próxima imagem">›</button>';
    document.body.appendChild(d);
    d.addEventListener('click', function (e) {
      var passo = e.target.closest('[data-ampliar-passo]');
      if (passo) { mostrar(d._indice + Number(passo.dataset.ampliarPasso)); return; }
      if (e.target === d || e.target.closest('[data-ampliar-fechar]')) d.close();
    });
    d.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowRight') { mostrar(d._indice + 1); e.preventDefault(); }
      if (e.key === 'ArrowLeft') { mostrar(d._indice - 1); e.preventDefault(); }
    });
    d.addEventListener('close', function () { if (d._origem) d._origem.focus({ preventScroll: true }); });
    function mostrar(i) {
      var lista = d._lista;
      if (!lista.length) return;
      d._indice = (i + lista.length) % lista.length;
      var img = lista[d._indice];
      var alvo = d.querySelector('figure img');
      alvo.src = img.currentSrc || img.src;
      alvo.alt = img.alt || '';
      d.querySelector('.ampliar-contador').textContent = lista.length > 1 ? (d._indice + 1) + ' de ' + lista.length : '';
      d.querySelectorAll('.ampliar-seta').forEach(function (b) { b.hidden = lista.length < 2; });
    }
    d._mostrar = mostrar;
    ampliar = d;
    return d;
  }
  function abrirAmpliar(img) {
    var d = montarAmpliar();
    var grupo = img.closest('[data-ampliar-grupo]');
    d._lista = grupo ? Array.prototype.slice.call(grupo.querySelectorAll('img[data-ampliar]')) : [img];
    d._origem = img;
    d._mostrar(Math.max(0, d._lista.indexOf(img)));
    if (typeof d.showModal === 'function') d.showModal(); else window.open(img.src, '_blank', 'noopener');
  }
  document.addEventListener('click', function (e) {
    var img = e.target.closest('img[data-ampliar]');
    if (img && !e.defaultPrevented) abrirAmpliar(img);
  });
  document.addEventListener('keydown', function (e) {
    var img = e.target.closest && e.target.closest('img[data-ampliar]');
    if (img && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); abrirAmpliar(img); }
  });
  document.querySelectorAll('img[data-ampliar]').forEach(function (img) { if (!img.hasAttribute('tabindex')) img.tabIndex = 0; });
})();


/*
 * 10) [data-selecao] — lista recolhida de marcar vários (edição do usuário: Grupos e Páginas; 14/12/2026): o <summary>
 *    mostra "N selecionados" ([data-selecao-resumo]); dentro, busca ([data-selecao-busca], sem acento e sem diferença de
 *    maiúsculas, também pelo nome do menu: data-texto do item), filtro Selecionados | Não selecionados | Todos
 *    ([data-selecao-filtro]) e os marcados sempre no topo de cada lista ([data-selecao-lista]). Grupos de menu
 *    ([data-selecao-grupo]) mostram "N de M" e abrem sozinhos durante a busca. Não muda os campos enviados.
 */
(function () {
  function normal(t) { return (t || '').toString().normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); }
  function montar(raiz) {
    var busca = raiz.querySelector('[data-selecao-busca]');
    var resumo = raiz.querySelector('[data-selecao-resumo]');
    var vazio = raiz.querySelector('[data-selecao-vazio]');
    var itens = Array.prototype.slice.call(raiz.querySelectorAll('[data-selecao-item]'));
    itens.forEach(function (it, i) { it._ordem = i; it._texto = normal(it.dataset.texto || it.textContent); });
    var marcado = function (it) { var c = it.querySelector('input[type=checkbox]'); return c && c.checked; };
    var singular = (resumo && /selecionada/.test(resumo.textContent)) ? ['selecionada', 'selecionadas'] : ['selecionado', 'selecionados'];
    function aplicar() {
      var termo = normal(busca ? busca.value.trim() : '');
      var filtro = (raiz.querySelector('[data-selecao-filtro]:checked') || {}).value || '';
      var visiveis = 0, total = 0;
      itens.forEach(function (it) {
        var m = marcado(it); if (m) total++;
        var ok = (!termo || it._texto.indexOf(termo) >= 0) && (filtro === '' || (filtro === 'sim' ? m : !m));
        it.hidden = !ok; if (ok) visiveis++;
      });
      // Marcados no topo de cada lista, mantendo a ordem original entre eles.
      raiz.querySelectorAll('[data-selecao-lista]').forEach(function (lista) {
        Array.prototype.slice.call(lista.querySelectorAll('[data-selecao-item]'))
          .sort(function (a, b) { return (marcado(b) - marcado(a)) || (a._ordem - b._ordem); })
          .forEach(function (it) { lista.appendChild(it); });
      });
      raiz.querySelectorAll('[data-selecao-grupo]').forEach(function (g) {
        var dele = g.querySelectorAll('[data-selecao-item]');
        var vis = 0, sel = 0;
        dele.forEach(function (it) { if (!it.hidden) vis++; if (marcado(it)) sel++; });
        g.hidden = vis === 0;
        var cont = g.querySelector('[data-selecao-contagem]');
        if (cont) cont.textContent = sel ? '(' + sel + ' de ' + dele.length + ')' : '(' + dele.length + ')';
        if (termo || filtro === 'sim') g.open = vis > 0;
        else if (raiz._buscando) g.open = sel > 0; // ao limpar a busca: abertos só os menus com páginas marcadas
      });
      raiz._buscando = !!(termo || filtro === 'sim');
      if (resumo) resumo.textContent = total + ' ' + (total === 1 ? singular[0] : singular[1]);
      if (vazio) vazio.hidden = visiveis > 0;
    }
    raiz.addEventListener('change', aplicar);
    if (busca) {
      busca.addEventListener('input', aplicar);
      busca.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); }); // não envia o formulário
    }
    aplicar();
  }
  document.querySelectorAll('[data-selecao]').forEach(montar);
})();


/*
 * 11) [data-abrir-dialogo="id"] — abre o <dialog id="id"> (ex.: "Editar" de Plantas e linhas; 14/12/2026); dentro dele,
 *     [data-fechar-dialogo] fecha. Clique no botão dentro de um <summary> não abre/fecha o <details>.
 */
(function () {
  document.addEventListener('click', function (e) {
    var abrir = e.target.closest('[data-abrir-dialogo]');
    if (abrir) {
      e.preventDefault();
      var d = document.getElementById(abrir.dataset.abrirDialogo);
      if (d && typeof d.showModal === 'function') d.showModal();
      return;
    }
    var fechar = e.target.closest('[data-fechar-dialogo]');
    if (fechar) { var dl = fechar.closest('dialog'); if (dl) dl.close(); }
  });
})();


/*
 * 12) [data-termo-folha] — termo de comodato numa folha A4 só (15/12/2026): mede a folha com a geometria exata do papel
 *     (classe .termo-medindo: 210 mm de largura, margens do contrato) e, se passar de 297 mm, baixa --termo-fonte de
 *     0,25 em 0,25 pt a partir de data-fonte até data-fonte-minima. Se nem assim couber, mostra [data-termo-aviso] (só
 *     na tela). Roda ao abrir, depois de carregar as fontes e antes de imprimir.
 */
(function () {
  var folhas = document.querySelectorAll('[data-termo-folha]');
  if (!folhas.length) return;
  var MM = 96 / 25.4;
  function caber(folha) {
    var fonte = parseFloat(folha.dataset.fonte) || 11.5;
    var minima = parseFloat(folha.dataset.fonteMinima) || fonte;
    var limite = 296 * MM; // 1 mm de folga para arredondamentos da impressão
    folha.classList.add('termo-medindo');
    folha.style.setProperty('--termo-fonte', fonte + 'pt');
    while (folha.getBoundingClientRect().height > limite && fonte - 0.25 >= minima - 0.001) {
      fonte = Math.round((fonte - 0.25) * 100) / 100;
      folha.style.setProperty('--termo-fonte', fonte + 'pt');
    }
    var coube = folha.getBoundingClientRect().height <= limite;
    folha.classList.remove('termo-medindo');
    folha.dataset.fonteAplicada = fonte;
    var aviso = document.querySelector('[data-termo-aviso]');
    if (aviso) aviso.hidden = coube;
  }
  function todas() { folhas.forEach(caber); }
  todas();
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(todas);
  window.addEventListener('load', todas);
  window.addEventListener('beforeprint', todas);
})();

/*
 * 13) Manter a posição da página ao salvar e "Marcar todos | Desmarcar todos" (Cardápio, 17/12/2026).
 *   - Formulário dentro de [data-manter-posicao]: ao enviar guarda a rolagem e os <details data-manter-aberto="chave">
 *     abertos (sessionStorage, só esta aba); na volta para o MESMO endereço (até 60 s depois) reabre esses quadros e
 *     rola até onde estava, em vez de ir para o topo ou para a âncora do redirecionamento.
 *   - <button data-marcar-todos> dentro de um [data-grupo-marcar]: marca todos os checks do grupo (ou desmarca, se
 *     todos já estão marcados); o texto do botão acompanha.
 */
(function () {
  var CHAVE = 'oee-manter-posicao';

  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (e.defaultPrevented || !form.closest || !form.closest('[data-manter-posicao]')) return;
    var abertos = [];
    document.querySelectorAll('details[data-manter-aberto][open]').forEach(function (d) { abertos.push(d.dataset.manterAberto); });
    try {
      sessionStorage.setItem(CHAVE, JSON.stringify({ caminho: location.pathname, y: window.scrollY, abertos: abertos, t: Date.now() }));
    } catch (erro) { /* sem sessionStorage: segue como antes */ }
  });

  function restaurar() {
    var dados = null;
    try { dados = JSON.parse(sessionStorage.getItem(CHAVE) || 'null'); sessionStorage.removeItem(CHAVE); } catch (erro) { return; }
    if (!dados || dados.caminho !== location.pathname || Date.now() - dados.t > 60000) return;
    (dados.abertos || []).forEach(function (chave) {
      var d = document.querySelector('details[data-manter-aberto="' + String(chave).replace(/"/g, '') + '"]');
      if (d) d.open = true;
    });
    if (location.hash) history.replaceState(null, '', location.pathname + location.search);
    window.scrollTo(0, dados.y || 0);
  }
  if (document.readyState === 'complete') restaurar(); else window.addEventListener('load', restaurar);

  function textoMarcar(grupo) {
    var botao = grupo.querySelector('[data-marcar-todos]');
    var checks = grupo.querySelectorAll('input[type="checkbox"]');
    if (!botao || !checks.length) return;
    var todos = Array.prototype.every.call(checks, function (c) { return c.checked; });
    botao.textContent = todos ? 'Desmarcar todos' : 'Marcar todos';
  }
  document.addEventListener('click', function (e) {
    var botao = e.target.closest && e.target.closest('[data-marcar-todos]');
    if (!botao) return;
    var grupo = botao.closest('[data-grupo-marcar]');
    if (!grupo) return;
    var checks = grupo.querySelectorAll('input[type="checkbox"]');
    var marcar = !Array.prototype.every.call(checks, function (c) { return c.checked; });
    checks.forEach(function (c) { c.checked = marcar; c.dispatchEvent(new Event('change', { bubbles: true })); });
    textoMarcar(grupo);
  });
  document.addEventListener('change', function (e) {
    var grupo = e.target.closest && e.target.closest('[data-grupo-marcar]');
    if (grupo && e.target.type === 'checkbox') textoMarcar(grupo);
  });
  // <input type="checkbox" data-premium> (Cardápio, 17/12/2026): marcado = prato premium, só na sexta. Desliga os dias
  // ([data-dias-opcao]) do mesmo formulário, troca o texto do prazo e, se o horário ainda é o padrão do outro tipo,
  // põe o padrão deste (08:30 normal, 11:00 premium).
  document.addEventListener('change', function (e) {
    var premium = e.target;
    if (!premium.matches || !premium.matches('input[data-premium]')) return;
    var form = premium.form;
    if (!form) return;
    var dias = form.querySelector('[data-dias-opcao]');
    if (dias) dias.disabled = premium.checked;
    var hora = form.querySelector('[data-hora-limite]');
    var de = premium.checked ? premium.dataset.horaPadrao : premium.dataset.horaPremium;
    var para = premium.checked ? premium.dataset.horaPremium : premium.dataset.horaPadrao;
    if (hora && (hora.value === '' || hora.value === de)) hora.value = para;
    form.querySelectorAll('[data-prazo-texto]').forEach(function (texto) {
      texto.textContent = premium.checked ? premium.dataset.textoPremium : premium.dataset.textoNormal;
    });
    resumoPrazo(form);
  });
  // O horário fica num <details> recolhido: o resumo ([data-prazo-resumo]) mostra o horário escolhido.
  function resumoPrazo(form) {
    var hora = form.querySelector('[data-hora-limite]');
    var resumo = form.querySelector('[data-prazo-resumo]');
    if (hora && resumo) resumo.textContent = hora.value || '—';
    // Texto do "Prato premium": o horário escolhido quando é premium; senão o padrão do premium.
    var premium = form.querySelector('input[data-premium]');
    var textoPremium = form.querySelector('[data-prazo-premium]');
    if (hora && premium && textoPremium) textoPremium.textContent = premium.checked ? (hora.value || '—') : premium.dataset.horaPremium;
  }
  document.addEventListener('input', function (e) {
    if (e.target.matches && e.target.matches('input[data-hora-limite]') && e.target.form) resumoPrazo(e.target.form);
  });
  // <button data-recolher="id"> (Cardápio › Pedidos de prato, 17/12/2026): esconde/mostra o bloco #id; começa aberto e
  // nada é lembrado. [data-recolher-texto] troca entre "Esconder" e "Mostrar".
  document.addEventListener('click', function (e) {
    var botao = e.target.closest && e.target.closest('[data-recolher]');
    if (!botao) return;
    var alvo = document.getElementById(botao.dataset.recolher);
    if (!alvo) return;
    alvo.hidden = !alvo.hidden;
    botao.setAttribute('aria-expanded', alvo.hidden ? 'false' : 'true');
    var texto = botao.querySelector('[data-recolher-texto]');
    if (texto) texto.textContent = alvo.hidden ? 'Mostrar' : 'Esconder';
  });
  // <input data-auto-enviar>: mudou o valor (ex.: a data dos Pedidos de prato) = envia o formulário na hora.
  document.addEventListener('change', function (e) {
    var campo = e.target;
    if (!campo.matches || !campo.matches('[data-auto-enviar]') || !campo.form || !campo.value) return;
    // Data digitada à mão: o navegador avisa a cada dígito do ano ("0002", "0020"…); só envia com o ano completo.
    if (campo.type === 'date' && parseInt(campo.value.slice(0, 4), 10) < 2000) return;
    if (typeof campo.form.requestSubmit === 'function') campo.form.requestSubmit(); else campo.form.submit();
  });
  // Bloco escondido também sai na impressão ([data-abrir-ao-imprimir]).
  window.addEventListener('beforeprint', function () {
    document.querySelectorAll('[data-abrir-ao-imprimir][hidden]').forEach(function (b) {
      b.hidden = false;
      var botao = document.querySelector('[data-recolher="' + b.id + '"]');
      if (botao) {
        botao.setAttribute('aria-expanded', 'true');
        var texto = botao.querySelector('[data-recolher-texto]');
        if (texto) texto.textContent = 'Esconder';
      }
    });
  });
  // <details data-acordeao="grupo">: abrir um fecha os outros abertos do mesmo grupo (o atributo name="grupo" faz o
  // mesmo nos navegadores novos; isto cobre os antigos).
  document.addEventListener('toggle', function (e) {
    var d = e.target;
    if (!d.open || !d.dataset || !d.dataset.acordeao) return;
    document.querySelectorAll('details[data-acordeao="' + d.dataset.acordeao + '"][open]').forEach(function (outro) {
      if (outro !== d) outro.open = false;
    });
  }, true);
  // <input data-filtro-tabela="#tabela">: esconde as linhas cujo data-filtro-texto (ou texto) não contém o digitado.
  document.addEventListener('input', function (e) {
    var campo = e.target;
    if (!campo.dataset || !campo.dataset.filtroTabela) return;
    var tabela = document.querySelector(campo.dataset.filtroTabela);
    if (!tabela) return;
    var termo = campo.value.trim().toLowerCase();
    tabela.querySelectorAll('tbody tr').forEach(function (linha) {
      var texto = (linha.dataset.filtroTexto || linha.textContent).toLowerCase();
      linha.hidden = termo !== '' && texto.indexOf(termo) === -1;
    });
  });

  // ---------- 14) Texto explicativo do topo recolhido (pedido do usuário em 21/12/2026) ----------
  // Os parágrafos explicativos logo abaixo do título da página (<p> sem classe ou .suave) entram num
  // "ⓘ Como funciona esta tela" fechado, para a área de trabalho subir. Texto curto (subtítulo) fica à mostra.
  // Para ficar de fora: data-sem-recolher no <p> (ou no <h1>).
  (function () {
    var h1 = document.querySelector('main h1');
    if (!h1 || h1.hasAttribute('data-sem-recolher')) return;
    function explicativo(el) {
      if (!el || el.tagName !== 'P' || el.hasAttribute('data-sem-recolher')) return false;
      if (el.getAttribute('role') === 'alert' || el.getAttribute('role') === 'status') return false;
      var classes = (el.getAttribute('class') || '').trim();
      if (classes !== '' && classes !== 'suave') return false;
      return !el.querySelector('input, select, textarea, button, form');
    }
    function coletar(inicio) {
      var lista = [];
      var n = inicio.nextElementSibling;
      while (explicativo(n)) { lista.push(n); n = n.nextElementSibling; }
      return lista;
    }
    var paragrafos = coletar(h1);
    var pai = h1.parentElement;
    if (!paragrafos.length && pai && pai.tagName === 'DIV' && !pai.classList.contains('cartao')) {
      paragrafos = coletar(pai);
    }
    if (!paragrafos.length) return;
    var texto = paragrafos.map(function (x) { return x.textContent; }).join(' ').replace(/\s+/g, ' ').trim();
    if (texto.length < 90) return;
    var caixa = document.createElement('details');
    caixa.className = 'como-funciona';
    var titulo = document.createElement('summary');
    titulo.textContent = 'Como funciona esta tela';
    caixa.appendChild(titulo);
    var corpo = document.createElement('div');
    corpo.className = 'como-funciona-texto';
    caixa.appendChild(corpo);
    paragrafos[0].parentNode.insertBefore(caixa, paragrafos[0]);
    paragrafos.forEach(function (x) { corpo.appendChild(x); });
  })();
})();
