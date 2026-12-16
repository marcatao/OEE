@extends('layouts.portal')

@section('titulo', 'Notas fiscais')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Portaria</p>
  <div class="titulo-com-acao">
    <h1>Notas fiscais</h1>
    <div class="acoes">
      @if (auth()->user()->pode('portaria_remover'))
        <a class="botao secundario" href="{{ route('portaria.fornecedores') }}">@include('layouts.partials.icone', ['nome' => 'maleta']) <span>Fornecedores</span></a>
      @endif
      @unless ($motorista)
        <a class="botao secundario" href="{{ route('portaria.notas', ['cadastrar' => 1]) }}">@include('layouts.partials.icone', ['nome' => 'mais']) <span>Cadastrar novo motorista</span></a>
      @endunless
    </div>
  </div>
  @if ($motorista)
    {{-- Motorista escolhido: a caixa fica compacta e o foco vai para a entrada da NF. --}}
    <p class="portaria-escolhido">Entrada de <strong>{{ $motorista->nome }}</strong> <span class="suave">RG {{ $motorista->rg }}</span>
      <a class="botao secundario pequeno" href="{{ route('portaria.notas') }}">Trocar motorista</a></p>
  @else
    <p class="suave">Entrada de nota fiscal: <strong>1.</strong> digite o RG, o nome ou a placa e clique no motorista;
      <strong>2.</strong> leia a <strong>chave da NF-e</strong> de cada nota (número, CNPJ e fornecedor vêm sozinhos);
      <strong>3.</strong> escolha o responsável pela visita e registre. O motorista também entra em <strong>Visitas</strong>: a saída é dada lá ou no Fluxo do dia.</p>
    <form method="get" action="{{ route('portaria.notas') }}" class="portaria-busca-motorista" role="search" data-busca-digitar="{{ route('portaria.notas.motoristas.buscar') }}">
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
  <form method="post" action="{{ route('portaria.notas.motoristas') }}" class="campos" data-cadastro-motorista>
    @csrf
    <label>RG <input name="rg" value="{{ old('rg') }}" required maxlength="50" autocomplete="off"></label>
    <label>Nome do motorista <input name="nome" value="{{ old('nome') }}" required maxlength="50" autocomplete="off"></label>
    <label>Telefone <input name="telefone" value="{{ old('telefone') }}" maxlength="50" inputmode="tel"></label>
    <label class="opcao largo"><input type="checkbox" name="sem_veiculo" value="1" data-sem-veiculo @checked(old('sem_veiculo'))>
      <span><strong>Nota fiscal em mãos</strong> <small class="suave">— cadastrar sem veículo</small></span></label>
    <label data-veiculo-cadastro>Veículo <input name="veiculo" value="{{ old('veiculo') }}" required maxlength="50" placeholder="Ex.: CARRETA, STRADA"></label>
    <label data-veiculo-cadastro>Placa <input name="placa" value="{{ old('placa') }}" required maxlength="50" placeholder="ABC1234 (carreta: ABC1234/DEF5678)"></label>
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
    {{-- Nota fiscal em mãos: a nota entra sem veículo (VEICULO = NF EM MÃOS; marcada em portaria_notas_em_maos). --}}
    <label class="opcao portaria-em-maos">
      <input type="checkbox" name="em_maos" value="1" data-em-maos @checked(old('em_maos') || $motorista->veiculosAtivos->isEmpty())>
      <span><strong>Nota fiscal em mãos</strong> <small class="suave">— trouxe a nota sem veículo</small></span>
    </label>
    <div class="campos">
      <label data-so-com-veiculo>Veículo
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
    <details class="portaria-empresa portaria-outro-veiculo" data-so-com-veiculo @if ($errors->hasAny(['veiculo', 'placa', 'veiculos', 'veiculos.0.veiculo', 'veiculos.0.placa', 'veiculos.1.placa'])) open @endif>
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
          <td class="portaria-fornecedor-celula">
            {{-- Correção do nome (16/12/2026): uma vez só; depois de confirmado, só o Administrador de Tecnologia, com motivo.
                 O CNPJ nunca se corrige (vem da chave). Campo e botão lado a lado; motivo e aviso embaixo. --}}
            <div class="portaria-fornecedor-linha">
              <input name="notas[{{ $i }}][fornecedor]" value="{{ $n['fornecedor'] ?? '' }}" data-fornecedor readonly tabindex="-1" maxlength="50"
                data-rotulo="Fornecedor" aria-label="Fornecedor" placeholder="da chave">
              <button class="botao secundario pequeno portaria-corrigir-nome" type="button" data-botao-corrigir hidden>Corrigir nome</button>
            </div>
            <input type="hidden" name="notas[{{ $i }}][corrigir_nome]" value="{{ ! empty($n['corrigir_nome']) ? 1 : 0 }}" data-corrigir-nome>
            <input class="portaria-motivo-correcao" name="notas[{{ $i }}][motivo_correcao]" value="{{ $n['motivo_correcao'] ?? '' }}" maxlength="150" data-motivo-correcao hidden disabled
              data-rotulo="Motivo da correção" aria-label="Motivo da nova correção do nome" placeholder="Motivo da nova correção">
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
  // info (cadastrado): pode_corrigir e fornecedor_confirmado da leitura da chave.
  function fornecedor(linha, nome, novo, info) {
    var campo = linha.querySelector('[data-fornecedor]'), av = linha.querySelector('[data-aviso-fornecedor]');
    campo.readOnly = !novo; campo.required = !!novo; campo.tabIndex = novo ? 0 : -1;
    campo.placeholder = novo ? 'Nome do fornecedor novo' : 'da chave';
    if (!novo) campo.value = nome || '';
    campo.dataset.original = novo ? '' : (nome || '');
    campo.dataset.confirmado = info && info.fornecedor_confirmado ? '1' : '';
    modoCorrecao(linha, false);
    linha.querySelector('[data-botao-corrigir]').hidden = !(info && info.pode_corrigir && nome);
    if (novo) aviso(av, 'Fornecedor não cadastrado: informe o nome para cadastrar.', 'erro');
    else if (nome && info && info.fornecedor_confirmado && !info.pode_corrigir) aviso(av, 'Nome confirmado (não se altera mais).');
    else aviso(av, '');
  }
  // Correção do nome do fornecedor: uma vez só (depois de confirmado, só o Administrador de Tecnologia, com motivo).
  function modoCorrecao(linha, ligar) {
    var campo = linha.querySelector('[data-fornecedor]'), av = linha.querySelector('[data-aviso-fornecedor]');
    var botao = linha.querySelector('[data-botao-corrigir]'), motivo = linha.querySelector('[data-motivo-correcao]');
    var confirmado = campo.dataset.confirmado === '1';
    linha.querySelector('[data-corrigir-nome]').value = ligar ? '1' : '0';
    botao.textContent = ligar ? 'Cancelar correção' : 'Corrigir nome';
    motivo.hidden = motivo.disabled = !(ligar && confirmado);
    motivo.required = ligar && confirmado;
    if (!ligar) { motivo.value = ''; if (campo.dataset.original) { campo.value = campo.dataset.original; campo.readOnly = true; campo.required = false; campo.tabIndex = -1; } return; }
    campo.readOnly = false; campo.required = true; campo.tabIndex = 0;
    aviso(av, confirmado ? 'O nome já estava confirmado: informe o motivo da nova correção.'
      : 'Atenção: o nome só pode ser corrigido UMA vez (o CNPJ não muda). Confira antes de registrar.', 'erro');
    campo.focus(); campo.select();
  }
  corpo.addEventListener('click', function (e) {
    var botao = e.target.closest('[data-botao-corrigir]');
    if (!botao) return;
    var linha = botao.closest('[data-linha]');
    modoCorrecao(linha, linha.querySelector('[data-corrigir-nome]').value !== '1');
  });
  function limpar(linha) {
    linha.querySelector('[data-numero]').value = '';
    linha.querySelector('[data-cnpj]').value = '';
    fornecedor(linha, '', false);
  }
  async function ler(campo) {
    var linha = campo.closest('[data-linha]'), av = linha.querySelector('[data-aviso-chave]');
    var c = campo.value.replace(/\D/g, '');
    var digitado = linha.querySelector('[data-fornecedor]').value;
    var corrigia = linha.querySelector('[data-corrigir-nome]').value === '1';
    var motivoDigitado = linha.querySelector('[data-motivo-correcao]').value;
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
      if (d.fornecedor) {
        fornecedor(linha, d.fornecedor, false, d);
        // Voltou com erro do servidor no meio de uma correção: mantém o nome e o motivo digitados.
        if (corrigia && d.pode_corrigir && digitado) {
          modoCorrecao(linha, true);
          linha.querySelector('[data-fornecedor]').value = digitado;
          linha.querySelector('[data-motivo-correcao]').value = motivoDigitado;
        }
      } else {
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
@include('portaria._busca-ao-digitar')
<script>
// Cadastro de motorista "em mãos": sem veículo e placa (não são exigidos nem enviados).
(function () {
  var form = document.querySelector('form[data-cadastro-motorista]');
  if (!form) return;
  var marca = form.querySelector('[data-sem-veiculo]');
  function aplicar() {
    form.querySelectorAll('[data-veiculo-cadastro]').forEach(function (c) { c.hidden = marca.checked; c.querySelector('input').disabled = marca.checked; });
  }
  marca.addEventListener('change', aplicar);
  aplicar();
})();

// Registrar entrada: depois de passar pela validação, trava o botão (sem envio duplo) e mostra que está gravando.
(function () {
  var form = document.querySelector('form[data-notas-portaria]');
  if (!form) return;
  // Nota fiscal em mãos: esconde o veículo (não é exigido nem enviado).
  var emMaos = form.querySelector('[data-em-maos]');
  function veiculo() {
    form.querySelectorAll('[data-so-com-veiculo]').forEach(function (c) {
      c.hidden = emMaos.checked;
      c.querySelectorAll('select').forEach(function (s) { s.disabled = emMaos.checked; });
    });
  }
  emMaos.addEventListener('change', veiculo);
  veiculo();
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
