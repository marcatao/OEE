@extends('layouts.portal')

@section('titulo', 'Pedidos de venda')

@section('conteudo')
@php($moeda = fn ($v) => \App\Support\Formato::moeda((float) $v))
@php($qtd = fn ($v) => \App\Support\Formato::quantidade((float) $v))
@php($duracao = fn ($m) => \App\Services\Faturamento\PainelPedidosVenda::duracao((int) $m))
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
  <p class="suave">Pedidos do Protheus por etapa, <strong>item a item</strong>: um item pode estar parte em cada etapa (SC6 → SC9 → WMS D12 → conferência DCU → nota).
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
      <p class="suave"><small>Em aberto = situação de agora; faturados = nota no mês. Nenhuma etapa marcada = todas. O mês não vai no filtro salvo.</small></p>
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
    <button type="button" role="tab" data-aba="funcionarios">Funcionários <span class="abas-contador">{{ $produtividade->count() }}</span></button>
  </div>

  <div class="abas-painel" role="tabpanel" data-painel="etapas">
    <div id="pv-resultado" aria-live="polite">
      @include('faturamento.pedidos._resultado')
    </div>
  </div>

  {{-- Movimento do dia: liberado, separado, conferido e faturado (R$ e quantidade), dia a dia do mês. --}}
  <div class="abas-painel" role="tabpanel" data-painel="movimento" hidden>
    <section class="cartao">
      <h2 style="margin-top:0">Movimento do dia <small class="suave">{{ $filtro->rotuloMes() }}</small></h2>
      <div class="pv-cartoes">
        @foreach (['liberado' => 'Liberado (SC9)', 'separado' => 'Separado (WMS)', 'conferido' => 'Conferido (DCU)', 'faturado' => 'Faturado (NF)'] as $ind => $rotulo)
          <div class="tempo-cartao pv-mov-{{ $ind }}"><span class="tempo-titulo">{{ $rotulo }}</span><strong>{{ $moeda($movimento['totais'][$ind]['valor']) }}</strong>
            <small>{{ $qtd($movimento['totais'][$ind]['quantidade']) }} peças no mês</small></div>
        @endforeach
      </div>
      @php($maiorDia = max(1, collect($movimento['dias'])->flatMap(fn ($d) => $d['indicadores']->pluck('valor'))->max() ?? 1))
      <div class="rolagem" tabindex="0" role="region" aria-label="Movimento de cada dia">
      <table class="tabela pv-mov">
        <thead><tr><th>Dia</th>
          @foreach (['liberado' => 'Liberado', 'separado' => 'Separado', 'conferido' => 'Conferido', 'faturado' => 'Faturado'] as $ind => $rotulo)
            <th class="num">{{ $rotulo }}</th>
          @endforeach
        </tr></thead>
        <tbody>
        @foreach ($movimento['dias'] as $dia)
          @continue($dia['indicadores']->isEmpty() && $dia['data']->isFuture())
          <tr @if ($dia['data']->isWeekend()) class="suave" @endif>
            <td>{{ $dia['data']->format('d/m') }} <small class="suave">{{ ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'][$dia['data']->dayOfWeek] }}</small></td>
            @foreach (['liberado', 'separado', 'conferido', 'faturado'] as $ind)
              @php($l = $dia['indicadores'][$ind] ?? null)
              <td class="num">
                @if ($l && $l->valor > 0)
                  <span class="pv-barra pv-mov-{{ $ind }}" style="--largura: {{ round($l->valor / $maiorDia * 100) }}%"></span>
                  {{ $moeda($l->valor) }}<br><small class="suave">{{ $qtd($l->quantidade) }} pç · {{ $l->pedidos }} ped.</small>
                @else <span class="suave">-</span> @endif
              </td>
            @endforeach
          </tr>
        @endforeach
        </tbody>
      </table>
      </div>
      <p class="suave"><small>Liberado = <code>C9_DATALIB</code>; separado = movimento da D12 concluído (<code>D12_DATFIM</code>); conferido = valor separado do
        pedido no dia em que a conferência começa (<code>DCU_DATINI</code>); faturado = liberações com nota (<code>C9_NFISCAL</code>) pelo dia do faturamento do item (<code>C6_DATFAT</code>).</small></p>
    </section>
  </div>

  {{-- Funcionários: separado (D12) e embalado (DCU) por pessoa, no mês e dia a dia. --}}
  <div class="abas-painel" role="tabpanel" data-painel="funcionarios" hidden>
    <section class="cartao">
      <h2 style="margin-top:0">Produtividade por funcionário <small class="suave">{{ $filtro->rotuloMes() }}</small></h2>
      <div class="rolagem" tabindex="0" role="region" aria-label="Produtividade por funcionário">
      <table class="tabela">
        <thead>
          <tr><th rowspan="2">Funcionário</th><th colspan="4" class="pv-grupo">Separação (WMS)</th><th colspan="4" class="pv-grupo">Embalagem / conferência (DCU)</th></tr>
          <tr><th class="num">Peças</th><th class="num">R$</th><th class="num">Movimentos</th><th class="num">Tempo</th>
            <th class="num">Volumes</th><th class="num">Pedidos</th><th class="num">R$ (rateado)</th><th class="num">Tempo</th></tr>
        </thead>
        <tbody>
        @forelse ($produtividade as $f)
          <tr>
            <td class="quebra"><strong>{{ $f->nome ?: 'Operador '.$f->codigo }}</strong> <small class="suave">{{ $f->codigo }}</small>
            </td>
            <td class="num">{{ $qtd($f->separado_quantidade) }}</td><td class="num">{{ $moeda($f->separado_valor) }}</td>
            <td class="num">{{ $f->separado_movimentos }}</td><td class="num">{{ $duracao($f->separado_minutos) }}</td>
            <td class="num">{{ $f->embalado_volumes }}</td><td class="num">{{ $f->embalado_pedidos }}</td>
            <td class="num">{{ $moeda($f->embalado_valor) }}</td><td class="num">{{ $duracao($f->embalado_minutos) }}</td>
          </tr>
          <tr class="pv-dias-linha"><td colspan="9">
              <details class="pv-dias"><summary>Dia a dia</summary>
                <table class="tabela compacta">
                  <thead><tr><th>Dia</th><th>Atividade</th><th class="num">Peças</th><th class="num">R$</th><th class="num">Mov./vol.</th><th class="num">Tempo</th></tr></thead>
                  <tbody>
                  @foreach ($f->dias as $dia => $linhas)
                    @foreach ($linhas as $l)
                      <tr><td>{{ \App\Services\Faturamento\PainelPedidosVenda::data($dia) }}</td><td>{{ $l->atividade === 'separacao' ? 'Separação' : 'Embalagem' }}</td>
                        <td class="num">{{ $l->atividade === 'separacao' ? $qtd($l->quantidade) : '-' }}</td><td class="num">{{ $moeda($l->valor) }}</td>
                        <td class="num">{{ $l->movimentos }}</td><td class="num">{{ $duracao($l->minutos) }}</td></tr>
                    @endforeach
                  @endforeach
                  </tbody>
                </table>
              </details>
          </td></tr>
        @empty
          <tr><td colspan="9" class="suave">Nenhum serviço do WMS ou volume no mês.</td></tr>
        @endforelse
        </tbody>
      </table>
      </div>
      <p class="suave"><small>Separação: movimento da D12 concluído, creditado ao operador da última atividade (<code>D12_RECHUM</code>, nome da DCD); tempo =
        início → fim de cada atividade. Embalagem: volumes da DCU pelo embalador (<code>DCU_OPERAD</code>) no dia em que começou; o R$ do pedido é rateado pelos volumes.</small></p>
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
    // O mês muda também o movimento e os funcionários: recarrega a página.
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
