@extends('layouts.portal')

@section('titulo', 'Pedidos de compra')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Compras</p>
  <h1>Pedidos de compra</h1>
  <p class="suave">Pedidos de compra do Protheus (<code>SC7</code>) com a alçada de aprovação (<code>SCR</code>).
    <small>@if ($ultimaSincronizacao)Sincronizado com o Protheus em @dataHora($ultimaSincronizacao). @endif @include('partials.proxima-sincronizacao', ['chave' => 'pedidos_compra_protheus'])</small></p>

  <form id="pc-filtros" class="filtros" method="get" action="{{ route('compras.pedidos.index') }}">
    <input type="hidden" name="cartao" value="{{ $filtro->cartao === 'pendentes' ? '' : $filtro->cartao }}">
    <label>Emissão de <input type="date" name="de" value="{{ $filtro->de->format('Y-m-d') }}" required></label>
    <label>até <input type="date" name="ate" value="{{ $filtro->ate->format('Y-m-d') }}" required></label>
    <label class="pc-busca">Buscar
      <input type="search" name="busca" value="{{ $filtro->busca }}" maxlength="60" placeholder="Pedido, produto, fornecedor, comprador, apelido ou tag"></label>
    <button class="botao" type="submit">Filtrar</button>
  </form>
  <p class="suave"><small>Os pedidos em aberto (pendentes, faltam aprovação, aprovados e atrasados) aparecem sempre, de qualquer data; o
    período de emissão vale para os encerrados e rejeitados.</small></p>
  <p class="tl-avisos">
    <span id="pc-carregando" class="suave" hidden>Atualizando…</span>
    <span id="pc-falha" class="erro" hidden>Não foi possível atualizar. Tente de novo.</span>
  </p>
</section>

<div id="pc-resultado" aria-live="polite">
  @include('compras.pedidos._resultado')
</div>

<script>
(function () {
  var form = document.getElementById('pc-filtros');
  var resultado = document.getElementById('pc-resultado');
  var carregando = document.getElementById('pc-carregando');
  var falha = document.getElementById('pc-falha');
  var pedido = 0, espera = null;

  function atualizar(url) {
    var meu = ++pedido;
    history.replaceState(null, '', url);
    carregando.hidden = false;
    fetch(url + (url.indexOf('?') >= 0 ? '&' : '?') + 'parcial=1', { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
      .then(function (html) { if (meu === pedido) { resultado.innerHTML = html; falha.hidden = true; } })
      .catch(function () { if (meu === pedido) falha.hidden = false; })
      .finally(function () { if (meu === pedido) carregando.hidden = true; });
  }
  function doFormulario() {
    var p = new URLSearchParams();
    new FormData(form).forEach(function (v, k) { if (v !== '') p.append(k, v); });
    return form.action + '?' + p.toString();
  }
  form.addEventListener('submit', function (e) { e.preventDefault(); atualizar(doFormulario()); });
  form.addEventListener('change', function () { atualizar(doFormulario()); });
  form.elements.busca.addEventListener('input', function () { clearTimeout(espera); espera = setTimeout(function () { atualizar(doFormulario()); }, 400); });
  resultado.addEventListener('click', function (e) {
    var a = e.target.closest('a[data-parcial]');
    if (!a || e.ctrlKey || e.metaKey) return;
    e.preventDefault();
    var url = new URL(a.href, window.location.href);
    if (a.dataset.cartao !== undefined) form.elements.cartao.value = a.dataset.cartao;
    atualizar(url.pathname + url.search);
  });
})();
</script>
@include('compras._tags-sugestoes')
@endsection
