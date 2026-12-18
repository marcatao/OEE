// Apontamentos em tempo real (18/12/2026): o cronômetro de quem está apontando corre a cada segundo e a área de dados
// (cards e tabela) é trocada a cada 30 s pelo ?parcial=1, sem recarregar a página.
(function () {
  var area = document.querySelector('[data-tr-area]');
  if (!area) return;
  var aoVivo = document.querySelector('[data-tr-ao-vivo-n]');
  function dois(n) { return (n < 10 ? '0' : '') + n; }
  function tic() {
    var agora = Math.floor(Date.now() / 1000);
    area.querySelectorAll('[data-tr-inicio]').forEach(function (c) {
      var s = Math.max(0, agora - parseInt(c.dataset.trInicio, 10));
      c.querySelector('[data-tr-cron-texto]').textContent = dois(Math.floor(s / 3600)) + ':' + dois(Math.floor(s % 3600 / 60)) + ':' + dois(s % 60);
    });
  }
  function atualizar() {
    fetch(area.dataset.url, { headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
      .then(function (html) {
        area.innerHTML = html;
        var n = area.querySelector('[data-tr-n]');
        if (n && aoVivo) aoVivo.textContent = n.dataset.trN;
        tic();
      }).catch(function () {});
  }
  tic();
  setInterval(tic, 1000);
  setInterval(atualizar, 30000);
})();
