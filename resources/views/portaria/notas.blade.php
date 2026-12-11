@extends('layouts.portal')

@section('titulo', 'Notas fiscais')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Portaria</p>
  <div class="titulo-com-acao">
    <h1>Notas fiscais</h1>
    <a class="botao secundario" href="{{ route('portaria.notas', ['cadastrar' => 1]) }}">@include('layouts.partials.icone', ['nome' => 'mais']) <span>Cadastrar novo motorista</span></a>
  </div>
  <p class="suave">Todas as notas são de <strong>entrada</strong>. Selecione o motorista (pelo RG, nome ou placa) e o veículo dele, informe as notas e registre a entrada. Quando o veículo sair pelo portão, libere a saída do motorista em <strong>Motoristas na empresa</strong>.
    Com o leitor de código de barras, leia a chave do DANFE: o número da nota e o CNPJ vêm sozinhos.</p>

  <form method="get" action="{{ route('portaria.notas') }}" class="filtros" novalidate>
    <label class="portaria-busca">Selecione o motorista
      <input type="search" name="busca" value="{{ $busca }}" placeholder="RG, nome ou placa" autofocus minlength="2" autocomplete="off"></label>
    <button class="botao" type="submit">Buscar</button>
  </form>

  @if ($busca !== '')
    @if ($resultados->isEmpty())
      <p class="texto-alerta">Nenhum motorista encontrado para "{{ $busca }}".
        <a href="{{ route('portaria.notas', ['cadastrar' => 1]) }}">Cadastrar novo motorista</a>.</p>
    @else
      <div class="rolagem" tabindex="0" role="region" aria-label="Motoristas encontrados">
      <table class="tabela">
        <thead><tr><th>Motorista</th><th>RG</th><th>Veículos</th><th></th></tr></thead>
        <tbody>
        @foreach ($resultados as $m)
          <tr>
            <td><strong>{{ $m->nome }}</strong></td>
            <td>{{ $m->rg }}</td>
            <td>@foreach ($m->veiculosAtivos as $v){{ $v->veiculo }} <span class="placa">{{ $v->placa }}</span>@if (! $loop->last)<br>@endif @endforeach</td>
            <td><a class="botao pequeno" href="{{ route('portaria.notas', ['motorista' => $m->id]) }}">Escolher</a></td>
          </tr>
        @endforeach
        </tbody>
      </table>
      </div>
    @endif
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
<section class="cartao">
  <h2>Entrada de nota fiscal</h2>
  <dl class="dados-curtos">
    <div><dt>Motorista</dt><dd><strong>{{ $motorista->nome }}</strong></dd></div>
    <div><dt>RG</dt><dd>{{ $motorista->rg }}</dd></div>
    @if ($motorista->telefone)<div><dt>Telefone</dt><dd>{{ $motorista->telefone }}</dd></div>@endif
  </dl>

  <form method="post" action="{{ route('portaria.notas.entrada') }}" data-notas-portaria>
    @csrf
    <input type="hidden" name="motorista_id" value="{{ $motorista->id }}">
    <div class="campos">
      <label>Veículo
        <select name="veiculo_id" required data-rotulo="Veículo">
          @if ($motorista->veiculosAtivos->count() !== 1)<option value="">Escolha o veículo…</option>@endif
          @foreach ($motorista->veiculosAtivos as $v)
            <option value="{{ $v->id }}" @selected((int) old('veiculo_id') === (int) $v->id)>{{ $v->veiculo }} — {{ $v->placa }}</option>
          @endforeach
        </select></label>
      <label>Responsável pelo recebimento <small class="suave">(opcional)</small>
        <input name="responsavel" value="{{ old('responsavel') }}" maxlength="50"></label>
    </div>

    <h3>Notas</h3>
    <div class="rolagem" tabindex="0" role="region" aria-label="Notas da entrada">
    <table class="tabela portaria-notas">
      <thead><tr><th>Chave da NF-e <small class="suave">(leitor ou digitada)</small></th><th>Nº da nota</th><th>Fornecedor</th><th>CNPJ</th><th>Devolução</th><th></th></tr></thead>
      <tbody data-linhas>
      @foreach (old('notas', [[]]) as $i => $n)
        <tr data-linha>
          <td><input name="notas[{{ $i }}][chave]" value="{{ $n['chave'] ?? '' }}" inputmode="numeric" maxlength="60" data-chave-nfe aria-label="Chave da NF-e" autocomplete="off">
            <small class="aviso-chave" data-aviso-chave></small></td>
          <td><input name="notas[{{ $i }}][numero]" value="{{ $n['numero'] ?? '' }}" inputmode="numeric" maxlength="10" data-numero aria-label="Número da nota" size="10"></td>
          <td><input name="notas[{{ $i }}][fornecedor]" value="{{ $n['fornecedor'] ?? '' }}" list="fornecedores-portaria" maxlength="50" aria-label="Fornecedor"></td>
          <td><input name="notas[{{ $i }}][cnpj]" value="{{ $n['cnpj'] ?? '' }}" inputmode="numeric" maxlength="20" data-cnpj aria-label="CNPJ" size="16"></td>
          <td><label class="opcao"><input type="checkbox" name="notas[{{ $i }}][devolvido]" value="1" @checked(! empty($n['devolvido']))> <span>Material devolvido</span></label></td>
          <td><button class="botao perigo pequeno" type="button" data-remover-linha aria-label="Tirar esta nota">✕</button></td>
        </tr>
      @endforeach
      </tbody>
    </table>
    </div>
    <datalist id="fornecedores-portaria">@foreach ($fornecedores as $f)<option value="{{ $f }}">@endforeach</datalist>
    <div class="acoes">
      <button class="botao secundario" type="button" data-adicionar-linha>@include('layouts.partials.icone', ['nome' => 'mais']) Mais uma nota</button>
      <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'check']) Registrar entrada</button>
    </div>
  </form>

  <details class="portaria-empresa" @if ($errors->hasAny(['veiculos', 'veiculos.0.veiculo', 'veiculos.0.placa', 'veiculos.1.placa'])) open @endif>
    <summary>O motorista está com outro veículo? Incluir veículo</summary>
    <form method="post" action="{{ route('portaria.notas.motoristas.veiculos', $motorista->id) }}" class="filtros">
      @csrf
      <label>Veículo <input name="veiculo" required maxlength="50"></label>
      <label>Placa <input name="placa" required maxlength="50" placeholder="ABC1234"></label>
      <button class="botao secundario" type="submit">Incluir veículo</button>
    </form>
  </details>
</section>
@endif

<section class="cartao">
  <div class="titulo-com-acao">
    <h2>Motoristas na empresa</h2>
    <small class="suave">atualiza sozinho a cada minuto</small>
  </div>
  <div data-atualizar-parcial="{{ route('portaria.notas', ['parcial' => 1]) }}">
    @include('portaria._notas-pendentes')
  </div>
</section>

<script>
// "Carregar mais" dos motoristas na empresa: troca a lista e a atualização de cada minuto passa a trazer o mesmo tanto.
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

  // Dígito verificador da chave da NF-e (módulo 11), igual ao conferido no servidor.
  function chaveValida(c) {
    if (!/^\d{44}$/.test(c)) return false;
    var soma = 0, peso = 2;
    for (var i = 42; i >= 0; i--) { soma += Number(c[i]) * peso; peso = peso === 9 ? 2 : peso + 1; }
    var dv = 11 - (soma % 11);
    return (dv >= 10 ? 0 : dv) === Number(c[43]);
  }
  corpo.addEventListener('input', function (e) {
    if (!e.target.matches('[data-chave-nfe]')) return;
    var linha = e.target.closest('[data-linha]'), aviso = linha.querySelector('[data-aviso-chave]');
    var c = e.target.value.replace(/\D/g, '');
    aviso.textContent = ''; aviso.className = 'aviso-chave';
    if (c.length === 0) return;
    if (c.length < 44) { aviso.textContent = c.length + ' de 44 dígitos'; return; }
    if (!chaveValida(c)) { aviso.textContent = 'Chave inválida: leia ou digite de novo.'; aviso.className = 'aviso-chave erro'; return; }
    linha.querySelector('[data-numero]').value = String(Number(c.substr(25, 9)));
    linha.querySelector('[data-cnpj]').value = c.substr(6, 14);
    aviso.textContent = 'Chave conferida.'; aviso.className = 'aviso-chave ok';
  });
  // O leitor costuma mandar Enter no fim: vai para o fornecedor em vez de enviar o formulário.
  corpo.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && e.target.matches('[data-chave-nfe]')) {
      e.preventDefault();
      e.target.closest('[data-linha]').querySelector('input[list]').focus();
    }
  });
  form.querySelector('[data-adicionar-linha]').addEventListener('click', function () {
    var linhas = corpo.querySelectorAll('[data-linha]');
    var nova = linhas[linhas.length - 1].cloneNode(true), i = Date.now();
    nova.querySelectorAll('input').forEach(function (campo) {
      campo.name = campo.name.replace(/notas\[[^\]]+\]/, 'notas[' + i + ']');
      if (campo.type === 'checkbox') campo.checked = false; else campo.value = '';
    });
    nova.querySelector('[data-aviso-chave]').textContent = '';
    corpo.appendChild(nova);
    nova.querySelector('[data-chave-nfe]').focus();
  });
  corpo.addEventListener('click', function (e) {
    if (!e.target.matches('[data-remover-linha]')) return;
    if (corpo.querySelectorAll('[data-linha]').length > 1) e.target.closest('[data-linha]').remove();
  });
})();
</script>
@include('portaria._atualizar')
@endsection
