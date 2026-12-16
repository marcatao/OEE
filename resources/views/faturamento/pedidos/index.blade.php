@extends('layouts.portal')

@section('titulo', 'Pedidos de venda')

@section('conteudo')
@php($moeda = fn ($v) => \App\Support\Formato::moeda((float) $v))
@php($etapasInfo = \App\Services\Faturamento\EtapasPedidoVenda::ETAPAS)
<section class="cartao">
  <p class="trilha">Faturamento</p>
  <div class="tl-topo">
    <h1>Pedidos de venda</h1>
    <div class="tl-topo-acoes">
      <button type="button" id="pv-alternar-filtros" class="botao secundario pequeno" aria-expanded="false" aria-controls="pv-painel-filtros">
        @include('layouts.partials.icone', ['nome' => 'filtro']) <span data-rotulo>Mostrar filtros</span>
      </button>
    </div>
  </div>
  <p class="suave">Pedidos do Protheus pelo <strong>status do pedido</strong> (<code>C5_XSTEX</code>), com a data de cada status.
    <small>@if ($ultimaSincronizacao)Sincronizado com o Protheus em @dataHora($ultimaSincronizacao). @endif @include('partials.proxima-sincronizacao', ['chave' => 'pedidos_venda'])</small></p>

  <form id="pv-filtros" class="tl-filtros" method="get" action="{{ route('faturamento.pedidos.index') }}">
    <input type="hidden" name="f" value="1">
    <div class="pv-mes" role="group" aria-label="Mês">
      <a class="botao secundario pequeno" href="{{ route('faturamento.pedidos.index', $filtro->parametros(['mes' => $filtro->mes->subMonthNoOverflow()->format('Y-m')])) }}" aria-label="Mês anterior">‹</a>
      <label>Mês <input type="month" name="mes" value="{{ $filtro->mes->format('Y-m') }}" required></label>
      <a class="botao secundario pequeno" href="{{ route('faturamento.pedidos.index', $filtro->parametros(['mes' => $filtro->mes->addMonthNoOverflow()->format('Y-m')])) }}" aria-label="Próximo mês">›</a>
      @unless ($filtro->ehMesAtual())
        <a class="botao secundario pequeno" href="{{ route('faturamento.pedidos.index', $filtro->parametros(['mes' => null])) }}">Mês atual</a>
      @endunless
    </div>

    <button type="button" id="pv-resumo-filtros" class="tl-resumo-filtros" title="Mostrar filtros">
      @include('layouts.partials.icone', ['nome' => 'filtro']) <span data-texto></span>
    </button>

    <div id="pv-painel-filtros" class="tl-painel-filtros" hidden>
      <div class="tl-selecoes">
        @include('producao.falta-produtos._multi', ['campo' => 'etapas', 'rotulo' => 'Etapa', 'opcoes' => $etapas, 'marcados' => $filtro->etapas])
        <label class="tl-salvos">Buscar
          <input type="search" name="busca" value="{{ $filtro->busca }}" maxlength="60" placeholder="Pedido, cliente, produto ou pedido do cliente"></label>
        <label class="tl-salvos">Filtros salvos
          <select id="pv-salvos" aria-label="Filtros salvos">
            <option value="">{{ $escolhido ? 'Personalizado' : '—' }}</option>
            @foreach ($salvos as $s)
              <option value="{{ $s->id }}" @selected($escolhido?->id === $s->id)>{{ $s->nome }}{{ $s->padrao ? ' ★ padrão' : '' }}</option>
            @endforeach
          </select>
        </label>
      </div>
      <p class="suave"><small>Em aberto = situação de agora; faturados e cancelados = no mês. Nenhuma etapa marcada = todas. O mês não vai no filtro salvo.</small></p>
      <noscript><button class="botao" type="submit">Aplicar filtros</button></noscript>
      <div class="tl-acoes-filtro">
        <details class="tl-salvar">
          <summary class="botao secundario pequeno">Salvar filtro</summary>
          <div class="tl-salvar-form">
            <label>Nome <input name="nome_salvar" maxlength="80" value="{{ $escolhido?->nome }}" placeholder="Ex.: Em separação" form="pv-salvar"></label>
            <label class="opcao"><input type="checkbox" name="padrao" value="1" @checked($escolhido?->padrao) form="pv-salvar"> <span>Abrir a tela com este filtro</span></label>
            <button class="botao pequeno" type="submit" form="pv-salvar">Salvar</button>
          </div>
        </details>
        @if ($escolhido)
          <button class="botao secundario pequeno" type="submit" form="pv-excluir">Excluir filtro "{{ $escolhido->nome }}"</button>
        @endif
      </div>
    </div>
  </form>
  <form id="pv-salvar" method="post" action="{{ route('faturamento.pedidos.filtros.salvar') }}">@csrf<input type="hidden" name="nome"></form>
  @if ($escolhido)
    <form id="pv-excluir" method="post" action="{{ route('faturamento.pedidos.filtros.excluir', $escolhido) }}" data-pergunta="Excluir o filtro “{{ $escolhido->nome }}”?" onsubmit="return confirm(this.dataset.pergunta)">@csrf @method('delete')</form>
  @endif
  <p class="tl-avisos">
    <span id="pv-carregando" class="suave" hidden>Atualizando…</span>
    <span id="pv-falha" class="erro" hidden>Não foi possível atualizar. Tente de novo.</span>
  </p>
</section>

<div class="abas" data-abas data-aba-inicial="etapas">
  <div class="abas-lista" role="tablist" aria-label="Pedidos de venda">
    <button type="button" role="tab" data-aba="etapas">Etapas</button>
    <button type="button" role="tab" data-aba="movimento">Movimento do dia</button>
  </div>

  <div class="abas-painel" role="tabpanel" data-painel="etapas">
    <div id="pv-resultado" aria-live="polite">
      @include('faturamento.pedidos._resultado')
    </div>
  </div>

  {{-- Movimento do dia: pedidos e R$ que entraram em cada status, dia a dia do mês (datas C5_XDT.. do Protheus). --}}
  <div class="abas-painel" role="tabpanel" data-painel="movimento" hidden>
    <section class="cartao">
      <h2 style="margin-top:0">Movimento do dia <small class="suave">{{ $filtro->rotuloMes() }}</small></h2>
      <div class="pv-cartoes">
        @foreach ($etapasInfo as $chave => $e)
          <div class="tempo-cartao pv-{{ $chave }}"><span class="pv-etapa pv-{{ $chave }}">{{ $e['rotulo'] }}</span><strong>{{ $moeda($movimento['totais'][$chave]['valor']) }}</strong>
            <small>{{ $movimento['totais'][$chave]['pedidos'] }} {{ $movimento['totais'][$chave]['pedidos'] === 1 ? 'pedido entrou' : 'pedidos entraram' }} no mês</small></div>
        @endforeach
      </div>
      @php($maiorDia = max(1, collect($movimento['dias'])->flatMap(fn ($d) => collect($d['etapas'])->pluck('valor'))->max() ?? 1))
      <div class="rolagem" tabindex="0" role="region" aria-label="Movimento de cada dia">
      <table class="tabela pv-mov">
        <thead><tr><th>Dia</th>
          @foreach ($etapasInfo as $chave => $e)
            <th class="num">{{ $e['rotulo'] }}</th>
          @endforeach
        </tr></thead>
        <tbody>
        @foreach ($movimento['dias'] as $dia)
          @continue(empty($dia['etapas']) && $dia['data']->isFuture())
          <tr @if ($dia['data']->isWeekend()) class="suave" @endif>
            <td>{{ $dia['data']->format('d/m') }} <small class="suave">{{ ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'][$dia['data']->dayOfWeek] }}</small></td>
            @foreach ($etapasInfo as $chave => $e)
              @php($l = $dia['etapas'][$chave] ?? null)
              <td class="num">
                @if ($l)
                  <span class="pv-barra pv-fundo-{{ $chave }}" style="--largura: {{ round($l->valor / $maiorDia * 100) }}%"></span>
                  {{ $moeda($l->valor) }}<br><small class="suave">{{ $l->pedidos }} ped.</small>
                @else <span class="suave">-</span> @endif
              </td>
            @endforeach
          </tr>
        @endforeach
        </tbody>
      </table>
      </div>
      <p class="suave"><small>Cada pedido conta no dia da data do status no Protheus (<code>C5_XDTAX</code>, <code>C5_XDTAL</code>, <code>C5_XDTEX</code>,
        <code>C5_XDTEC</code>, <code>C5_XDTAT</code>, <code>C5_XDTAF</code>, <code>C5_XDTFT</code>, <code>C5_XDT996</code>), com o valor total do pedido.</small></p>
    </section>
  </div>
</div>

<script>
(function () {
  var form = document.getElementById('pv-filtros');
  var resultado = document.getElementById('pv-resultado');
  var carregando = document.getElementById('pv-carregando');
  var falha = document.getElementById('pv-falha');
  var salvos = document.getElementById('pv-salvos');
  var espera = null, pedido = 0;

  function resumirMultis() {
    form.querySelectorAll('[data-multi]').forEach(function (bloco) {
      var marcados = bloco.querySelectorAll('.multi-opcao input:checked');
      bloco.querySelector('[data-resumo]').textContent = marcados.length === 0 ? 'Todas'
        : (marcados.length === 1 ? marcados[0].closest('label').textContent.trim() : marcados.length + ' selecionadas');
    });
  }
  function parametros() {
    var p = new URLSearchParams();
    new FormData(form).forEach(function (v, k) { if (v !== '' && k !== 'nome_salvar' && k !== 'padrao') p.append(k, v); });
    return p;
  }
  function atualizar(url) {
    var meu = ++pedido;
    url = url || (form.action + '?' + parametros().toString());
    history.replaceState(null, '', url + window.location.hash);
    carregando.hidden = false;
    fetch(url + (url.indexOf('?') >= 0 ? '&' : '?') + 'parcial=1', { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
      .then(function (html) { if (meu === pedido) { resultado.innerHTML = html; falha.hidden = true; } })
      .catch(function () { if (meu === pedido) falha.hidden = false; })
      .finally(function () { if (meu === pedido) carregando.hidden = true; });
  }
  function agendar() { clearTimeout(espera); espera = setTimeout(function () { atualizar(); }, 350); }
  function mudou(e) {
    // O mês muda também o movimento do dia: recarrega a página.
    if (e && e.target && e.target.name === 'mes') { window.location = form.action + '?' + parametros().toString() + window.location.hash; return; }
    resumirMultis(); if (salvos) salvos.value = ''; textoResumo(); agendar();
  }
  form.addEventListener('change', mudou);
  form.elements.busca.addEventListener('input', mudou);
  form.addEventListener('submit', function (e) { e.preventDefault(); atualizar(); });
  form.querySelectorAll('[data-todas]').forEach(function (b) {
    b.addEventListener('click', function () {
      b.closest('[data-multi]').querySelectorAll('input[type=checkbox]').forEach(function (c) { c.checked = false; });
      mudou();
    });
  });
  if (salvos) salvos.addEventListener('change', function () {
    window.location = form.action + '?mes=' + encodeURIComponent(form.elements.mes.value) + (salvos.value ? '&filtro=' + salvos.value : '&f=1');
  });
  document.getElementById('pv-salvar').addEventListener('submit', function () {
    var destino = this;
    destino.querySelectorAll('input[data-copia]').forEach(function (i) { i.remove(); });
    destino.elements.nome.value = destino.elements.nome_salvar.value;
    parametros().forEach(function (v, k) {
      var i = document.createElement('input'); i.type = 'hidden'; i.name = k; i.value = v; i.dataset.copia = '1'; destino.appendChild(i);
    });
  });
  resultado.addEventListener('click', function (e) {
    var a = e.target.closest('a[data-parcial]');
    if (!a || e.ctrlKey || e.metaKey) return;
    e.preventDefault();
    var url = new URL(a.href, window.location.href);
    url.searchParams.delete('parcial');
    if (a.dataset.etapa !== undefined) {
      form.querySelectorAll('input[name="etapas[]"]').forEach(function (c) { c.checked = c.value === a.dataset.etapa; });
      resumirMultis(); textoResumo(); if (salvos) salvos.value = '';
    }
    atualizar(url.pathname + url.search);
  });

  var painel = document.getElementById('pv-painel-filtros');
  var alternar = document.getElementById('pv-alternar-filtros');
  var resumoFiltros = document.getElementById('pv-resumo-filtros');
  function textoResumo() {
    var partes = [];
    form.querySelectorAll('[data-multi]').forEach(function (bloco) {
      partes.push(bloco.querySelector('.multi-rotulo').textContent + ': ' + bloco.querySelector('[data-resumo]').textContent);
    });
    if (form.elements.busca.value) partes.push('Busca: ' + form.elements.busca.value);
    if (salvos && salvos.value) partes.push('Filtro: ' + salvos.options[salvos.selectedIndex].text);
    resumoFiltros.querySelector('[data-texto]').textContent = partes.join(' · ');
  }
  function mostrarFiltros(mostrar) {
    painel.hidden = !mostrar; resumoFiltros.hidden = mostrar;
    alternar.setAttribute('aria-expanded', String(mostrar));
    alternar.querySelector('[data-rotulo]').textContent = mostrar ? 'Esconder filtros' : 'Mostrar filtros';
    textoResumo();
  }
  alternar.addEventListener('click', function () { mostrarFiltros(painel.hidden); });
  resumoFiltros.addEventListener('click', function () { mostrarFiltros(true); });
  resumirMultis();
  mostrarFiltros(false);
})();
</script>
@endsection
