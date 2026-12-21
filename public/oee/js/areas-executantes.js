/*
 * Ordens de serviço › Áreas executantes (layout novo de 21/12/2026, prévia aprovada).
 * - Filtros no navegador: "Mostrar apenas ativas" e busca por código ou nome (linhas [data-aex-linha]).
 * - [data-aex-auto]: unidade e mês do resumo enviam o filtro ao mudar.
 * - Painel lateral <dialog id="aex-painel">: "Editar" ([data-aex-editar] = JSON da área) e "+ Nova área executante"
 *   preenchem o MESMO formulário (rotas de gravação de sempre: PUT da área ou POST da nova). Esc, X e Cancelar fecham e
 *   o foco volta ao botão que abriu. Erro de validação do servidor = reabre com o que foi digitado (data-aex-reabrir).
 * - Check "Tocar no celular dos gestores somente máquina parada": salva sozinho ao clicar (POST JSON, mostra "Salvo").
 */
(function () {
  var painel = document.getElementById('aex-painel');
  var form = painel && painel.querySelector('[data-aex-form]');
  var tabela = document.getElementById('aex-tabela');
  var soAtivas = document.querySelector('[data-aex-so-ativas]');
  var busca = document.querySelector('[data-aex-busca]');
  var quemAbriu = null;
  var areaAtual = null;

  function semAcento(t) {
    return (t || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  }

  function filtrar() {
    if (!tabela) return;
    var termo = semAcento(busca ? busca.value.trim() : '');
    var visiveis = 0;
    tabela.querySelectorAll('[data-aex-linha]').forEach(function (tr) {
      var mostra = (!soAtivas || !soAtivas.checked || tr.dataset.ativa === '1')
        && (termo === '' || semAcento(tr.dataset.buscaTexto).indexOf(termo) !== -1);
      tr.hidden = !mostra;
      if (mostra) visiveis++;
    });
    var vazio = tabela.querySelector('[data-aex-vazio]');
    if (vazio) vazio.hidden = visiveis > 0;
  }
  if (soAtivas) soAtivas.addEventListener('change', filtrar);
  if (busca) busca.addEventListener('input', filtrar);
  filtrar();

  document.addEventListener('change', function (e) {
    var campo = e.target.closest && e.target.closest('[data-aex-auto]');
    if (campo && campo.form) campo.form.submit();
  });

  if (!painel || !form) return;

  function campo(nome) { return form.querySelector('[data-aex-campo="' + nome + '"]'); }

  function escala(unidade) { return unidade === 'manutencao' || unidade === 'ambos'; }

  function ajustarEscalar() {
    var pode = escala(campo('unidade').value);
    painel.querySelectorAll('[data-aex-escalar] input').forEach(function (i) {
      i.disabled = !pode;
      i.placeholder = pode ? 'hh:mm' : '—';
    });
    var texto = painel.querySelector('[data-aex-escalar-texto]');
    if (texto) texto.textContent = pode ? 'Depois do aviso ao Gestor de Manutenção. Vazio = não escala ao diretor.' : 'Escalonamento só na unidade Manutenção.';
    var tocar = painel.querySelector('[data-aex-tocar]');
    if (tocar) tocar.hidden = !(areaAtual && areaAtual.url_tocar && escala(areaAtual.unidade));
  }

  function preencher(area, valores) {
    areaAtual = area;
    var nova = !area;
    form.action = nova ? painel.dataset.urlNova : area.url;
    var metodo = form.querySelector('[data-aex-metodo]');
    metodo.disabled = nova;
    form.querySelector('[data-aex-id]').value = nova ? 'nova' : String(area.id);
    painel.querySelector('[data-aex-titulo]').textContent = nova ? 'Nova área executante' : 'Editar área: ' + area.nome;
    var v = valores || area || {};
    var unidade = campo('unidade');
    if (v.unidade && unidade.querySelector('option[value="' + v.unidade + '"]')) unidade.value = v.unidade;
    else if (nova) unidade.value = painel.dataset.unidadePadrao || unidade.options[0].value;
    ['codigo', 'nome', 'meta_atendimento', 'meta_reparo', 'escalar_diretor_atendimento', 'escalar_diretor_reparo'].forEach(function (n) {
      campo(n).value = v[n] != null ? v[n] : '';
    });
    var ativo = v.ativo === undefined ? true : (v.ativo === true || v.ativo === '1' || v.ativo === 1);
    form.querySelector('#aex-ativa').checked = ativo;
    form.querySelector('#aex-inativa').checked = !ativo;
    var check = painel.querySelector('[data-aex-tocar-check]');
    if (check) check.checked = area ? !!area.tocar : true;
    var situacao = painel.querySelector('[data-aex-tocar-situacao]');
    if (situacao) { situacao.textContent = ''; situacao.className = 'aex-salvo'; }
    ajustarEscalar();
  }

  function abrir(area, botao, valores) {
    quemAbriu = botao || document.activeElement;
    preencher(area, valores);
    if (typeof painel.showModal === 'function') painel.showModal(); else painel.setAttribute('open', '');
    var primeiro = campo('codigo');
    if (primeiro) primeiro.focus();
  }

  function fechar() {
    if (painel.open) painel.close();
  }
  painel.addEventListener('close', function () {
    if (quemAbriu && typeof quemAbriu.focus === 'function') quemAbriu.focus();
  });
  // Clique no fundo escurecido (fora do painel) fecha.
  painel.addEventListener('click', function (e) { if (e.target === painel) fechar(); });

  document.addEventListener('click', function (e) {
    var editar = e.target.closest && e.target.closest('[data-aex-editar]');
    if (editar) {
      try { abrir(JSON.parse(editar.dataset.aexEditar), editar); } catch (err) { /* JSON inválido: ignora */ }
      return;
    }
    var nova = e.target.closest && e.target.closest('[data-aex-nova]');
    if (nova) { abrir(null, nova); return; }
    if (e.target.closest && e.target.closest('[data-aex-fechar]')) fechar();
  });
  campo('unidade').addEventListener('change', ajustarEscalar);

  // Check do celular: salva sozinho.
  var check = painel.querySelector('[data-aex-tocar-check]');
  if (check) {
    check.addEventListener('change', function () {
      if (!areaAtual || !areaAtual.url_tocar) return;
      var situacao = painel.querySelector('[data-aex-tocar-situacao]');
      var valor = check.checked;
      check.disabled = true;
      situacao.className = 'aex-salvo';
      situacao.textContent = 'Salvando…';
      fetch(areaAtual.url_tocar, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': painel.dataset.csrf || '' },
        body: JSON.stringify({ tocar: valor })
      }).then(function (r) {
        return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; });
      }).then(function (res) {
        if (!res.ok || !res.j.ok) throw new Error((res.j && res.j.message) || 'Não foi possível salvar.');
        areaAtual.tocar = !!res.j.tocar;
        // Mantém o JSON do botão "Editar" em dia (abrir de novo mostra o valor salvo).
        var botao = Array.prototype.find.call(document.querySelectorAll('[data-aex-editar]'), function (b) {
          try { return JSON.parse(b.dataset.aexEditar).id === areaAtual.id; } catch (err) { return false; }
        });
        if (botao) botao.dataset.aexEditar = JSON.stringify(areaAtual);
        situacao.className = 'aex-salvo ok';
        situacao.textContent = '✓ Salvo';
      }).catch(function (err) {
        check.checked = !valor;
        situacao.className = 'aex-salvo erro';
        situacao.textContent = err.message || 'Não foi possível salvar.';
      }).then(function () { check.disabled = false; });
    });
  }

  // Erro de validação do servidor: reabre o painel com o que foi digitado.
  if (painel.dataset.aexReabrir) {
    try {
      var antigos = JSON.parse(painel.dataset.aexReabrir);
      var area = null;
      if (antigos._aex_area && antigos._aex_area !== 'nova') {
        document.querySelectorAll('[data-aex-editar]').forEach(function (b) {
          try { var a = JSON.parse(b.dataset.aexEditar); if (String(a.id) === String(antigos._aex_area)) area = a; } catch (err) { /* ignora */ }
        });
      }
      abrir(area, null, antigos);
    } catch (err) { /* ignora */ }
  }
})();
