@extends('layouts.portal')

@section('titulo', 'Notas fiscais')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Portaria</p>
  <div class="titulo-com-acao">
    <h1>Notas fiscais</h1>
    @unless ($motorista)
      <a class="botao secundario" href="{{ route('portaria.notas', ['cadastrar' => 1]) }}">@include('layouts.partials.icone', ['nome' => 'mais']) <span>Cadastrar novo motorista</span></a>
    @endunless
  </div>
  @if ($motorista)
    {{-- Motorista escolhido: a caixa fica compacta e o foco vai para a entrada da NF. --}}
    <p class="portaria-escolhido">Entrada de <strong>{{ $motorista->nome }}</strong> <span class="suave">RG {{ $motorista->rg }}</span>
      <a class="botao secundario pequeno" href="{{ route('portaria.notas') }}">Trocar motorista</a></p>
  @else
    <p class="suave">Entrada de nota fiscal: <strong>1.</strong> digite o RG, o nome ou a placa e clique no motorista;
      <strong>2.</strong> leia a <strong>chave da NF-e</strong> de cada nota (número, CNPJ e fornecedor vêm sozinhos);
      <strong>3.</strong> escolha o responsável pela visita e registre. O motorista também entra em <strong>Visitas</strong>: a saída é dada lá ou no Fluxo do dia.</p>
    <form method="get" action="{{ route('portaria.notas') }}" class="portaria-busca-motorista" role="search" data-busca-motoristas="{{ route('portaria.notas.motoristas.buscar') }}">
      <label class="portaria-busca">Motorista
        <input type="search" name="busca" value="{{ $busca }}" placeholder="RG, nome ou placa" autofocus autocomplete="off" spellcheck="false"
          maxlength="50" aria-controls="resultado-motoristas" aria-describedby="resultado-motoristas" data-busca-campo></label>
    </form>
    <div id="resultado-motoristas" class="portaria-resultado-busca" aria-live="polite" data-busca-resultado>
      @include('portaria._notas-motoristas')
    </div>
  @endif
</section>

@if ($cadastrar)
<section class="cartao">
  <h2>Cadastrar motorista</h2>
  <p class="suave">RG e nome do motorista e o veículo que ele está usando. Depois, outros veículos podem ser incluídos para o mesmo motorista.</p>
  <form method="post" action="{{ route('portaria.notas.motoristas') }}" class="campos">
    @csrf
    <label>RG <input name="rg" value="{{ old('rg') }}" required maxlength="50" autocomplete="off"></label>
    <label>Nome do motorista <input name="nome" value="{{ old('nome') }}" required maxlength="50" autocomplete="off"></label>
    <label>Telefone <input name="telefone" value="{{ old('telefone') }}" maxlength="50" inputmode="tel"></label>
    <label>Veículo <input name="veiculo" value="{{ old('veiculo') }}" required maxlength="50" placeholder="Ex.: CARRETA, STRADA"></label>
    <label>Placa <input name="placa" value="{{ old('placa') }}" required maxlength="50" placeholder="ABC1234 (carreta: ABC1234/DEF5678)"></label>
    <div class="largo"><button class="botao" type="submit">Salvar motorista</button></div>
  </form>
</section>
@endif

@if ($motorista)
<section class="cartao portaria-entrada" id="entrada-nf">
  <h2>Entrada de nota fiscal</h2>
  @if ($motoristaNaEmpresa)
    <p class="texto-alerta">{{ $motorista->nome }} ainda está na empresa (entrada às @dataHora($motoristaNaEmpresa), sem saída).
      Registre a saída no Fluxo do dia ou em Visitas antes de uma nova entrada.</p>
    <p><a class="botao secundario" href="{{ route('portaria.notas') }}">Voltar</a></p>
  @else
  {{-- Só a chave da NF-e e o responsável pela visita são editáveis; número, CNPJ e fornecedor vêm da chave (o
       fornecedor só é digitado quando o CNPJ ainda não está cadastrado). Tudo obrigatório. --}}
  @if ($errors->hasAny(['motorista_id', 'notas']))<p class="aviso erro" role="alert">{{ $errors->first('motorista_id') ?: $errors->first('notas') }}</p>@endif
  <form method="post" action="{{ route('portaria.notas.entrada') }}" data-notas-portaria data-url-chave="{{ route('portaria.notas.chave') }}">
    @csrf
    <input type="hidden" name="motorista_id" value="{{ $motorista->id }}">
    <div class="campos">
      <label>Veículo
        <select name="veiculo_id" required data-rotulo="Veículo">
          @if ($motorista->veiculosAtivos->count() !== 1)<option value="">Escolha o veículo…</option>@endif
          @foreach ($motorista->veiculosAtivos as $v)
            <option value="{{ $v->id }}" @selected($motorista->veiculosAtivos->count() === 1 || (int) old('veiculo_id') === (int) $v->id)>{{ $v->veiculo }} — {{ $v->placa }}</option>
          @endforeach
        </select></label>
      <label>Responsável pela visita
        <select name="responsavel_id" data-busca required data-rotulo="Responsável pela visita">
          <option value="">Escolha o funcionário…</option>
          @foreach ($pessoas as $p)
            <option value="{{ $p->id }}" @selected((int) old('responsavel_id') === (int) $p->id)>{{ $p->nome }}@if ($p->setor) — {{ $p->setor }}@endif</option>
          @endforeach
        </select></label>
    </div>

    {{-- Logo abaixo do veículo. Os campos são do formulário "incluir-veiculo" (fora deste, pelo atributo form=): HTML
         não permite formulário dentro de formulário, e a entrada da NF não valida nem envia estes campos. --}}
    <details class="portaria-empresa portaria-outro-veiculo" @if ($errors->hasAny(['veiculo', 'placa', 'veiculos', 'veiculos.0.veiculo', 'veiculos.0.placa', 'veiculos.1.placa'])) open @endif>
      <summary>O motorista está com outro veículo? Incluir veículo</summary>
      <div class="filtros">
        <label>Veículo <input name="veiculo" form="incluir-veiculo" value="{{ old('veiculo') }}" required maxlength="50" placeholder="Ex.: STRADA"></label>
        <label>Placa <input name="placa" form="incluir-veiculo" value="{{ old('placa') }}" required maxlength="50" placeholder="ABC1234"></label>
        <button class="botao secundario" type="submit" form="incluir-veiculo">Incluir veículo</button>
      </div>
    </details>

    <h3>Notas</h3>
    <div class="rolagem" tabindex="0" role="region" aria-label="Notas da entrada">
    <table class="tabela portaria-notas">
      <thead><tr><th>Chave da NF-e <small class="suave">(leitor ou digitada)</small></th><th>Nº da nota</th><th>CNPJ</th><th>Fornecedor</th><th><span class="visualmente-oculto">Tirar</span></th></tr></thead>
      <tbody data-linhas>
      @foreach (old('notas', [[]]) as $i => $n)
        <tr data-linha>
          <td><input name="notas[{{ $i }}][chave]" value="{{ $n['chave'] ?? '' }}" inputmode="numeric" pattern="[0-9 ]*" maxlength="60" required data-chave-nfe
              data-rotulo="Chave da NF-e" aria-label="Chave da NF-e" autocomplete="off" @if ($loop->first) autofocus @endif>
            <small class="aviso-chave" data-aviso-chave></small></td>
          <td><input data-numero readonly tabindex="-1" aria-label="Número da nota (da chave)" size="10" placeholder="da chave"></td>
          <td><input data-cnpj readonly tabindex="-1" aria-label="CNPJ do fornecedor (da chave)" size="16" placeholder="da chave"></td>
          <td><input name="notas[{{ $i }}][fornecedor]" value="{{ $n['fornecedor'] ?? '' }}" data-fornecedor readonly tabindex="-1" maxlength="50"
              data-rotulo="Fornecedor" aria-label="Fornecedor" placeholder="da chave">
            <small class="aviso-chave" data-aviso-fornecedor></small></td>
          <td class="portaria-nota-tirar"><button class="portaria-tirar-nota" type="button" data-remover-linha title="Tirar esta nota" aria-label="Tirar esta nota">@include('layouts.partials.icone', ['nome' => 'lixeira']) <span>Tirar</span></button></td>
        </tr>
      @endforeach
      </tbody>
    </table>
    </div>
    <div class="acoes">
      <button class="botao secundario" type="button" data-adicionar-linha>@include('layouts.partials.icone', ['nome' => 'mais']) Mais uma nota</button>
      <button class="botao" type="submit" data-registrar>@include('layouts.partials.icone', ['nome' => 'check']) <span>Registrar entrada</span></button>
      <a class="botao secundario" href="{{ route('portaria.notas') }}">Cancelar</a>
    </div>
  </form>
  <form id="incluir-veiculo" method="post" action="{{ route('portaria.notas.motoristas.veiculos', $motorista->id) }}" hidden>@csrf</form>

  @endif
</section>
@endif

{{-- Com o motorista escolhido o fluxo fica recolhido (foco na entrada); depois de registrar, a tela volta aberta. --}}
<section class="cartao">
  <details class="portaria-fluxo" @unless ($motorista) open @endunless>
    <summary class="titulo-com-acao">
      <h2>Fluxo do dia <small class="suave">— hoje, {{ now(config('oee.fuso_exibicao'))->format('d/m/Y') }}</small></h2>
      <small class="suave">atualiza sozinho a cada minuto</small>
    </summary>
    <div data-atualizar-parcial="{{ route('portaria.notas', ['parcial' => 1]) }}">
      @include('portaria._notas-pendentes')
    </div>
  </details>
</section>

<script>
// "Carregar mais" do fluxo do dia: troca a lista e a atualização de cada minuto passa a trazer o mesmo tanto.
(function () {
  var area = document.querySelector('[data-atualizar-parcial]');
  if (!area || !window.fetch) return;
  area.addEventListener('click', async function (e) {
    var botao = e.target.closest('[data-mais-notas]');
    if (!botao) return;
    botao.disabled = true; botao.textContent = 'Carregando…';
    try {
      var r = await fetch(botao.dataset.maisNotas, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
      if (!r.ok) throw new Error();
      area.dataset.atualizarParcial = botao.dataset.maisNotas;
      area.innerHTML = await r.text();
      if (window.OeeValidacao) window.OeeValidacao.prepararFormularios(area);
    } catch (erro) { botao.disabled = false; botao.textContent = 'Carregar mais'; }
  });
})();
</script>

<script>
(function () {
  var form = document.querySelector('form[data-notas-portaria]');
  if (!form) return;
  var corpo = form.querySelector('[data-linhas]');
  var urlChave = form.dataset.urlChave;

  // Dígito verificador da chave da NF-e (módulo 11), igual ao conferido no servidor.
  function chaveValida(c) {
    if (!/^\d{44}$/.test(c)) return false;
    var soma = 0, peso = 2;
    for (var i = 42; i >= 0; i--) { soma += Number(c[i]) * peso; peso = peso === 9 ? 2 : peso + 1; }
    var dv = 11 - (soma % 11);
    return (dv >= 10 ? 0 : dv) === Number(c[43]);
  }
  function aviso(el, texto, tipo) { el.textContent = texto || ''; el.className = 'aviso-chave' + (tipo ? ' ' + tipo : ''); }
  // Fornecedor: travado (vem do cadastro pelo CNPJ) ou liberado e obrigatório (CNPJ novo = cadastro do nome).
  function fornecedor(linha, nome, novo) {
    var campo = linha.querySelector('[data-fornecedor]'), av = linha.querySelector('[data-aviso-fornecedor]');
    campo.readOnly = !novo; campo.required = !!novo; campo.tabIndex = novo ? 0 : -1;
    campo.placeholder = novo ? 'Nome do fornecedor novo' : 'da chave';
    if (!novo) campo.value = nome || '';
    aviso(av, novo ? 'Fornecedor não cadastrado: informe o nome para cadastrar.' : '', novo ? 'erro' : '');
  }
  function limpar(linha) {
    linha.querySelector('[data-numero]').value = '';
    linha.querySelector('[data-cnpj]').value = '';
    fornecedor(linha, '', false);
  }
  async function ler(campo) {
    var linha = campo.closest('[data-linha]'), av = linha.querySelector('[data-aviso-chave]');
    var c = campo.value.replace(/\D/g, '');
    var digitado = linha.querySelector('[data-fornecedor]').value;
    campo.setCustomValidity('');
    if (campo.dataset.lida === c && c.length === 44) return;
    campo.dataset.lida = '';
    limpar(linha);
    if (c.length === 0) { aviso(av, ''); return; }
    if (c.length < 44) { aviso(av, c.length + ' de 44 dígitos'); campo.setCustomValidity('A chave tem 44 dígitos.'); return; }
    if (!chaveValida(c)) { aviso(av, 'Chave inválida: leia ou digite de novo.', 'erro'); campo.setCustomValidity('Chave da NF-e inválida.'); return; }
    var repetida = Array.prototype.some.call(corpo.querySelectorAll('[data-chave-nfe]'), function (o) {
      return o !== campo && o.value.replace(/\D/g, '') === c;
    });
    if (repetida) { aviso(av, 'Esta chave já está em outra linha.', 'erro'); campo.setCustomValidity('Chave repetida.'); return; }
    campo.setCustomValidity('Aguarde a leitura da chave.');
    aviso(av, 'Conferindo…');
    try {
      var r = await fetch(urlChave + '?chave=' + encodeURIComponent(c), { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
      var d = await r.json();
      if (campo.value.replace(/\D/g, '') !== c) return; // mudou enquanto conferia
      if (!d.valida || d.registrada) { aviso(av, d.erro, 'erro'); campo.setCustomValidity(d.erro); return; }
      linha.querySelector('[data-numero]').value = d.numero;
      linha.querySelector('[data-cnpj]').value = d.cnpj;
      if (d.fornecedor) { fornecedor(linha, d.fornecedor, false); } else {
        fornecedor(linha, '', true);
        var nome = linha.querySelector('[data-fornecedor]');
        nome.value = digitado; nome.focus();
      }
      campo.setCustomValidity('');
      campo.dataset.lida = c;
      aviso(av, 'Chave conferida.', 'ok');
    } catch (e) {
      aviso(av, 'Não foi possível conferir a chave agora. Tente de novo.', 'erro');
      campo.setCustomValidity('Não foi possível conferir a chave.');
    }
  }
  // Chave: só números (o espaço do DANFE é aceito e sai ao gravar). Letra digitada não entra; colada, é tirada.
  corpo.addEventListener('beforeinput', function (e) {
    if (e.target.matches('[data-chave-nfe]') && e.data && /[^\d\s]/.test(e.data) && e.inputType !== 'insertFromPaste') e.preventDefault();
  });
  function soNumeros(campo) {
    var v = campo.value, limpo = v.replace(/[^\d ]/g, '');
    if (limpo === v) return;
    var pos = Math.max(0, (campo.selectionStart || limpo.length) - (v.length - limpo.length));
    campo.value = limpo;
    try { campo.setSelectionRange(pos, pos); } catch (erro) { /* campo sem seleção */ }
  }
  corpo.addEventListener('input', function (e) { if (e.target.matches('[data-chave-nfe]')) { soNumeros(e.target); ler(e.target); } });
  // O leitor costuma mandar Enter no fim: confere a chave em vez de enviar o formulário.
  corpo.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && e.target.matches('[data-chave-nfe]')) { e.preventDefault(); ler(e.target); }
  });
  form.querySelector('[data-adicionar-linha]').addEventListener('click', function () {
    var linhas = corpo.querySelectorAll('[data-linha]');
    var nova = linhas[linhas.length - 1].cloneNode(true), i = Date.now();
    nova.querySelectorAll('input').forEach(function (campo) {
      if (campo.name) campo.name = campo.name.replace(/notas\[[^\]]+\]/, 'notas[' + i + ']');
      campo.value = '';
      campo.removeAttribute('autofocus');
      campo.setCustomValidity && campo.setCustomValidity('');
      delete campo.dataset.lida;
    });
    nova.querySelectorAll('.aviso-campo').forEach(function (a) { a.remove(); });
    nova.querySelectorAll('.campo-invalido').forEach(function (c) { c.classList.remove('campo-invalido'); });
    nova.querySelector('[data-aviso-chave]').textContent = '';
    corpo.appendChild(nova);
    fornecedor(nova, '', false);
    nova.querySelector('[data-chave-nfe]').focus();
  });
  corpo.addEventListener('click', function (e) {
    var botao = e.target.closest('[data-remover-linha]');
    if (!botao) return;
    if (corpo.querySelectorAll('[data-linha]').length > 1) botao.closest('[data-linha]').remove();
    else { var c = botao.closest('[data-linha]').querySelector('[data-chave-nfe]'); c.value = ''; ler(c); c.focus(); }
  });
  // Voltou com erro do servidor: confere de novo as chaves já preenchidas.
  corpo.querySelectorAll('[data-chave-nfe]').forEach(function (c) { if (c.value) ler(c); });
})();
</script>
<script>
// Busca do motorista ao digitar: espera a pessoa parar (250 ms), cancela a busca anterior e troca só a lista.
// Setas ↑/↓ andam pela lista, Enter escolhe (com um só resultado, Enter no campo já escolhe), Esc volta ao campo.
(function () {
  var form = document.querySelector('[data-busca-motoristas]');
  if (!form || !window.fetch) return;
  var campo = form.querySelector('[data-busca-campo]'), saida = document.querySelector('[data-busca-resultado]');
  var url = form.dataset.buscaMotoristas, espera = null, pedido = null, ultimo = campo.value.trim();

  function itens() { return Array.prototype.slice.call(saida.querySelectorAll('[data-motorista]')); }
  async function buscar(termo) {
    if (pedido) pedido.abort();
    pedido = new AbortController();
    saida.setAttribute('aria-busy', 'true');
    try {
      var r = await fetch(url + '?busca=' + encodeURIComponent(termo), { signal: pedido.signal, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
      if (!r.ok) throw new Error(String(r.status));
      saida.innerHTML = await r.text();
      history.replaceState(null, '', termo ? '?busca=' + encodeURIComponent(termo) : location.pathname);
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
  // Enter no campo: escolhe se só há um motorista; com vários, vai para a lista (nunca escolhe "o primeiro" por engano).
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var lista = itens();
    if (lista.length === 1) lista[0].click(); else if (lista.length) lista[0].focus();
  });
  campo.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowDown' && itens().length) { e.preventDefault(); itens()[0].focus(); }
  });
  saida.addEventListener('keydown', function (e) {
    var lista = itens(), i = lista.indexOf(document.activeElement);
    if (i < 0) return;
    if (e.key === 'ArrowDown') { e.preventDefault(); (lista[i + 1] || lista[i]).focus(); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); (i === 0 ? campo : lista[i - 1]).focus(); }
    else if (e.key === 'Escape') { e.preventDefault(); campo.focus(); }
  });
  // Clique escolhe: um clique só (o segundo não abre de novo).
  saida.addEventListener('click', function (e) {
    var item = e.target.closest('[data-motorista]');
    if (!item) return;
    if (item.dataset.indo) { e.preventDefault(); return; }
    item.dataset.indo = '1';
    item.classList.add('escolhido');
  });
  campo.focus();
  var fim = campo.value.length; campo.setSelectionRange(fim, fim);
})();

// Registrar entrada: depois de passar pela validação, trava o botão (sem envio duplo) e mostra que está gravando.
(function () {
  var form = document.querySelector('form[data-notas-portaria]');
  if (!form) return;
  form.addEventListener('submit', function (e) {
    var botao = form.querySelector('[data-registrar]');
    // Grava a chave sem espaços (só os 44 números).
    form.querySelectorAll('[data-chave-nfe]').forEach(function (c) { c.value = c.value.replace(/\D/g, ''); });
    setTimeout(function () {
      if (e.defaultPrevented || !botao) return;
      botao.disabled = true;
      botao.querySelector('span').textContent = 'Registrando…';
    }, 0);
  });
  // Voltou pelo "voltar" do navegador: libera o botão.
  window.addEventListener('pageshow', function () {
    var botao = form.querySelector('[data-registrar]');
    if (botao && botao.disabled) { botao.disabled = false; botao.querySelector('span').textContent = 'Registrar entrada'; }
  });
})();
</script>
@include('portaria._atualizar')
@endsection
