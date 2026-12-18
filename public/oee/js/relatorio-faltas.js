/*
 * Relatório mensal da falta de produtos (producao.falta-produtos.relatorio): filtro em cada coluna da tabela, sem
 * recarregar a página. Mesmas regras do servidor (RelatorioFaltasMes::aplicar), que aplica os filtros na planilha:
 * texto = contém (sem acento), lista = igual, número = "10" (a partir de), ">10", ">=10", "<5", "<=5", "=3" ou
 * "10-20"; tempos em horas e % de 0 a 100. Recalcula o total do rodapé e monta o link "Exportar para Excel".
 */
(function () {
  'use strict';

  var tabela = document.querySelector('[data-frel-tabela]');
  if (!tabela) return;
  var campos = Array.prototype.slice.call(tabela.querySelectorAll('[data-frel-filtro]'));
  var linhas = Array.prototype.slice.call(tabela.querySelectorAll('tbody tr[data-linha]'));
  var contagem = document.querySelector('[data-frel-contagem]');
  var exportar = document.querySelector('[data-frel-exportar]');
  var baseExportar = exportar ? exportar.getAttribute('href') : '';

  function semAcento(t) {
    return (t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
  }

  function confereNumero(texto, expr) {
    expr = expr.replace(/\s/g, '').replace(/,/g, '.');
    var faixa = expr.match(/^(-?\d+(?:\.\d+)?)-(\d+(?:\.\d+)?)$/);
    var v = texto === '' ? null : parseFloat(texto);
    if (faixa) return v !== null && v >= parseFloat(faixa[1]) && v <= parseFloat(faixa[2]);
    var m = expr.match(/^(>=|<=|>|<|=)?(-?\d+(?:\.\d+)?)$/);
    if (!m) return true; // expressão incompleta: não filtra
    if (v === null) return false;
    var n = parseFloat(m[2]);
    switch (m[1]) {
      case '>': return v > n;
      case '<': return v < n;
      case '<=': return v <= n;
      case '=': return Math.abs(v - n) < 0.0001;
      default: return v >= n;
    }
  }

  function formatar(valor, formato) {
    if (formato === 'moeda') {
      return 'R$ ' + valor.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    if (formato === 'qtd') return valor.toLocaleString('pt-BR', { maximumFractionDigits: 6 });

    return valor.toLocaleString('pt-BR');
  }

  function aplicar() {
    var ativos = campos.filter(function (c) { return c.value.trim() !== ''; });
    var visiveis = 0;
    var somas = {};
    var pedidos = {};
    linhas.forEach(function (tr) {
      var ok = ativos.every(function (c) {
        var valor = tr.getAttribute('data-' + c.getAttribute('data-frel-filtro')) || '';
        var tipo = c.getAttribute('data-tipo');
        var filtro = c.value.trim();
        if (tipo === 'texto') return semAcento(valor).indexOf(semAcento(filtro)) !== -1;
        if (tipo === 'lista') return valor === filtro;

        return confereNumero(valor, filtro);
      });
      tr.hidden = !ok;
      if (ok) {
        visiveis++;
        ['faltas', 'abertas', 'solicitada', 'atendida', 'saldo', 'valor_itens'].forEach(function (k) {
          somas[k] = (somas[k] || 0) + (parseFloat(tr.getAttribute('data-' + k)) || 0);
        });
        // Valor do pedido (ZB5_VLPED = total do pedido): cada pedido conta UMA vez, mesmo em vários produtos.
        try {
          var valores = JSON.parse(tr.getAttribute('data-valores-pedidos') || '{}');
          Object.keys(valores).forEach(function (p) { pedidos[p] = Math.max(pedidos[p] || 0, valores[p]); });
        } catch (e) { /* sem pedidos */ }
      }
    });
    if (contagem) contagem.textContent = visiveis + ' de ' + linhas.length + ' produtos';
    tabela.querySelectorAll('[data-frel-soma]').forEach(function (td) {
      td.textContent = formatar(somas[td.getAttribute('data-frel-soma')] || 0, td.getAttribute('data-formato'));
    });
    var chaves = Object.keys(pedidos);
    var elPedidos = tabela.querySelector('[data-frel-pedidos]');
    if (elPedidos) elPedidos.textContent = chaves.length.toLocaleString('pt-BR');
    var elValor = tabela.querySelector('[data-frel-valor-pedidos]');
    if (elValor) {
      // Faltas sem pedido não entram aqui (o cartão do topo as soma à parte).
      elValor.textContent = formatar(chaves.reduce(function (t, p) { return t + pedidos[p]; }, 0), 'moeda');
    }
    var pct = tabela.querySelector('[data-frel-pct]');
    if (pct) {
      pct.textContent = somas.solicitada > 0
        ? (Math.min(1, somas.atendida / somas.solicitada) * 100).toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + '%'
        : '—';
    }
    if (exportar) {
      var params = ativos.map(function (c) {
        return 'c%5B' + encodeURIComponent(c.getAttribute('data-frel-filtro')) + '%5D=' + encodeURIComponent(c.value.trim());
      });
      exportar.setAttribute('href', baseExportar + (params.length ? '&' + params.join('&') : ''));
    }
  }

  var espera;
  campos.forEach(function (c) {
    c.addEventListener('input', function () { clearTimeout(espera); espera = setTimeout(aplicar, 150); });
    c.addEventListener('change', aplicar);
  });
  var limpar = document.querySelector('[data-frel-limpar]');
  if (limpar) {
    limpar.addEventListener('click', function () {
      campos.forEach(function (c) { c.value = ''; });
      aplicar();
    });
  }
  aplicar();
})();
