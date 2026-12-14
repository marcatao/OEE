{{-- Busca ao digitar da Portaria (Visitas e Notas fiscais): o form [data-busca-digitar="url"] tem o campo [data-busca-campo];
     a lista vem em HTML parcial dentro de [data-busca-resultado] e cada item escolhível é um link [data-busca-item].
     Espera a pessoa parar (250 ms), cancela a busca anterior e troca só a lista. Setas ↑/↓ andam pela lista, Enter
     escolhe (com um só resultado, Enter no campo já escolhe), Esc volta ao campo. A lista rola dentro dela mesma. --}}
@once
<script>
(function () {
  var form = document.querySelector('[data-busca-digitar]');
  if (!form || !window.fetch) return;
  var campo = form.querySelector('[data-busca-campo]'), saida = document.querySelector('[data-busca-resultado]');
  var url = form.dataset.buscaDigitar, espera = null, pedido = null, ultimo = campo.value.trim();

  function itens() { return Array.prototype.slice.call(saida.querySelectorAll('[data-busca-item]')); }
  async function buscar(termo) {
    if (pedido) pedido.abort();
    pedido = new AbortController();
    saida.setAttribute('aria-busy', 'true');
    try {
      var r = await fetch(url + '?busca=' + encodeURIComponent(termo), { signal: pedido.signal, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
      if (!r.ok) throw new Error(String(r.status));
      saida.innerHTML = await r.text();
      var endereco = new URL(location.href);
      if (termo) endereco.searchParams.set('busca', termo); else endereco.searchParams.delete('busca');
      history.replaceState(null, '', endereco);
    } catch (e) {
      if (e.name === 'AbortError') return;
      saida.innerHTML = '<p class="texto-alerta">Não foi possível buscar agora. Confira a rede e digite de novo.</p>';
    } finally { saida.removeAttribute('aria-busy'); }
  }
  campo.addEventListener('input', function () {
    var termo = campo.value.trim();
    if (termo === ultimo) return;
    ultimo = termo;
    clearTimeout(espera);
    espera = setTimeout(function () { buscar(termo); }, termo.length < 2 ? 0 : 250);
  });
  // Enter no campo: escolhe se só há um resultado; com vários, vai para a lista (nunca escolhe "o primeiro" por engano).
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var lista = itens();
    if (lista.length === 1) lista[0].click(); else if (lista.length) lista[0].focus();
  });
  campo.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowDown' && itens().length) { e.preventDefault(); itens()[0].focus(); }
    else if (e.key === 'Escape' && campo.value) { e.preventDefault(); campo.value = ''; campo.dispatchEvent(new Event('input')); }
  });
  saida.addEventListener('keydown', function (e) {
    var lista = itens(), i = lista.indexOf(document.activeElement);
    if (i < 0) return;
    if (e.key === 'ArrowDown') { e.preventDefault(); (lista[i + 1] || lista[i]).focus(); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); (i === 0 ? campo : lista[i - 1]).focus(); }
    else if (e.key === 'Home') { e.preventDefault(); lista[0].focus(); }
    else if (e.key === 'End') { e.preventDefault(); lista[lista.length - 1].focus(); }
    else if (e.key === 'Escape') { e.preventDefault(); campo.focus(); }
  });
  // Clique escolhe: um clique só (o segundo não abre de novo).
  saida.addEventListener('click', function (e) {
    var item = e.target.closest('[data-busca-item]');
    if (!item) return;
    if (item.dataset.indo) { e.preventDefault(); return; }
    item.dataset.indo = '1';
    item.classList.add('escolhido');
  });
  window.addEventListener('pageshow', function () {
    itens().forEach(function (i) { delete i.dataset.indo; i.classList.remove('escolhido'); });
  });
  campo.focus();
  var fim = campo.value.length; campo.setSelectionRange(fim, fim);
})();
</script>
@endonce
