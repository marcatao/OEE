{{-- Troca o conteúdo de [data-atualizar-parcial] a cada minuto (?parcial=1), sem recarregar a página. Não troca enquanto
     o porteiro está usando a área (foco num campo ou um formulário aberto). --}}
@once
<script>
(function () {
  document.querySelectorAll('[data-atualizar-parcial]').forEach(function (area) {
    setInterval(async function () {
      if (document.hidden || area.contains(document.activeElement) || area.querySelector('details[open]')) return;
      try {
        var r = await fetch(area.dataset.atualizarParcial, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        if (!r.ok) return;
        area.innerHTML = await r.text();
        if (window.OeeComponentes) window.OeeComponentes.iniciar(area);
        if (window.OeeValidacao) window.OeeValidacao.prepararFormularios(area);
      } catch (e) { /* sem rede: tenta no próximo minuto */ }
    }, 60000);
  });
})();
</script>
@endonce
