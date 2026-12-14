@extends('layouts.portal')

@section('titulo', 'Visitas')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Portaria</p>
  <div class="titulo-com-acao">
    <h1>Visitas</h1>
    @unless ($selecionado)
      <a class="botao secundario" href="{{ route('portaria.visitas', ['cadastrar' => 1]) }}">@include('layouts.partials.icone', ['nome' => 'mais']) <span>Cadastrar visitante novo</span></a>
    @endunless
  </div>
  @if ($selecionado)
    {{-- Visitante escolhido: a caixa fica compacta e o foco vai para a entrada. --}}
    <p class="portaria-escolhido">Visitante <strong>{{ $selecionado->NOME ?: '(sem nome)' }}</strong>
      <span class="suave">{{ $selecionado->empresa?->NOME }}</span>
      <a class="botao secundario pequeno" href="{{ route('portaria.visitas') }}">Trocar visitante</a></p>
  @else
    <p class="suave">Digite o documento, o nome ou a empresa e clique no visitante para registrar a entrada. A saída fica na
      lista <strong>Na empresa agora</strong>, abaixo.</p>
    <form method="get" action="{{ route('portaria.visitas') }}" class="portaria-busca-motorista" role="search" data-busca-digitar="{{ route('portaria.visitas.visitantes.buscar') }}">
      <label class="portaria-busca">Visitante
        <input type="search" name="busca" value="{{ $busca }}" placeholder="RG, nome ou empresa" autofocus autocomplete="off" spellcheck="false"
          maxlength="50" aria-controls="resultado-visitantes" aria-describedby="resultado-visitantes" data-busca-campo></label>
    </form>
    <div id="resultado-visitantes" class="portaria-resultado-busca" aria-live="polite" data-busca-resultado>
      @include('portaria._visitas-visitantes')
    </div>
  @endif
</section>

@if ($selecionado)
<section class="cartao">
  <h2>Registrar entrada</h2>
  <div class="portaria-pessoa">
    @if ($selecionado->FOTO)
      <img src="{{ route('portaria.visitantes.foto', $selecionado->ID) }}" alt="Foto de {{ $selecionado->NOME }}" class="portaria-foto">
    @else
      <div class="portaria-foto portaria-sem-foto" aria-hidden="true">@include('layouts.partials.icone', ['nome' => 'perfil'])</div>
    @endif
    <dl class="dados-curtos">
      <div><dt>Visitante</dt><dd><strong>{{ $selecionado->NOME ?: '(sem nome)' }}</strong></dd></div>
      <div><dt>Documento</dt><dd>{{ $selecionado->RG ?: '—' }}</dd></div>
      <div><dt>Empresa</dt><dd>{{ $selecionado->empresa?->NOME ?? '—' }}</dd></div>
      <div><dt>Telefone</dt><dd>{{ $selecionado->TELEFONE ?: '—' }}</dd></div>
      @if ($ultimaVisita)
        <div><dt>Última visita</dt><dd>@dataHora($ultimaVisita->DT_IN) — {{ $ultimaVisita->MOTIVO }}
          @if ($ultimaVisita->responsavelVisita) com {{ $ultimaVisita->responsavelVisita->nome }}@endif</dd></div>
      @endif
    </dl>
  </div>

  @if ($emAberto)
    <p class="texto-alerta"><strong>{{ $selecionado->NOME }} já está na empresa</strong> desde @dataHora($emAberto->DT_IN).
      Registre a saída antes de uma nova entrada.</p>
    <form method="post" action="{{ route('portaria.visitas.saida', $emAberto->ID) }}" onsubmit="return confirm('Registrar a saída de {{ e($selecionado->NOME) }} agora?')">
      @csrf
      <button class="botao" type="submit">Registrar saída</button>
    </form>
  @elseif (! $selecionado->NOME || ! $selecionado->empresa)
    <p class="erro">O cadastro deste visitante está incompleto (sem nome ou sem empresa).
      <a href="{{ route('portaria.visitas', ['cadastrar' => 1]) }}">Cadastre o visitante de novo</a> para registrar a entrada.</p>
  @else
    <form method="post" action="{{ route('portaria.visitas.entrada') }}" class="campos">
      @csrf
      <input type="hidden" name="visitante_id" value="{{ $selecionado->ID }}">
      <label>Responsável pela visita
        <select name="responsavel_id" data-busca required data-rotulo="Responsável pela visita">
          <option value="">Escolha o funcionário…</option>
          @foreach ($pessoas as $p)
            <option value="{{ $p->id }}" @selected((int) old('responsavel_id') === (int) $p->id)>{{ $p->nome }}@if ($p->setor) — {{ $p->setor }}@endif</option>
          @endforeach
        </select></label>
      <label>Motivo
        <select name="motivo" required>
          <option value="">Escolha o motivo…</option>
          @foreach ($motivos as $m)<option @selected(old('motivo') === $m)>{{ $m }}</option>@endforeach
        </select></label>
      <div class="largo"><button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'check']) Registrar entrada</button></div>
    </form>
  @endif
</section>
@endif

@if ($cadastrar)
<section class="cartao">
  <h2>Cadastrar visitante</h2>
  <p class="suave">Nome, documento e empresa são obrigatórios. Se o documento já estiver cadastrado, o portal avisa: aí é só
    buscar e escolher o cadastro existente.</p>
  <form method="post" action="{{ route('portaria.visitas.visitantes') }}" class="campos" data-foto-portaria>
    @csrf
    <label>Nome completo <input name="nome" value="{{ old('nome') }}" required maxlength="50" autocomplete="off"></label>
    <label>RG ou documento <input name="rg" value="{{ old('rg') }}" required maxlength="50" autocomplete="off"></label>
    <label>Empresa
      <select name="empresa_id" data-busca required data-rotulo="Empresa">
        <option value="">Escolha a empresa…</option>
        @foreach ($empresas as $e)
          <option value="{{ $e->ID }}" @selected((int) old('empresa_id', $empresaEscolhida) === (int) $e->ID)>{{ $e->NOME }}</option>
        @endforeach
      </select></label>
    <label>Telefone <input name="telefone" value="{{ old('telefone') }}" maxlength="50" inputmode="tel"></label>
    <label>E-mail <input type="email" name="email" value="{{ old('email') }}" maxlength="50"></label>
    @include('portaria._foto', ['campo' => 'foto'])
    <div class="largo"><button class="botao" type="submit">Salvar visitante</button></div>
  </form>

  <details class="portaria-empresa" @if ($errors->has('empresa_nome')) open @endif>
    <summary>A empresa não está na lista? Cadastrar empresa</summary>
    <form method="post" action="{{ route('portaria.visitas.empresas') }}" class="filtros">
      @csrf
      <label>Nome da empresa <input name="empresa_nome" value="{{ old('empresa_nome') }}" required maxlength="50"></label>
      <button class="botao secundario" type="submit">Cadastrar empresa</button>
    </form>
  </details>
</section>
@endif

<section class="cartao">
  <div class="titulo-com-acao">
    <h2>Na empresa agora</h2>
    {{-- Ordem de chegada: escondida num botão; padrão = quem entrou por último primeiro. --}}
    <details class="portaria-ordem" data-ordem-visitas>
      <summary class="botao secundario pequeno" title="Ordenar pela chegada">@include('layouts.partials.icone', ['nome' => 'filtro']) <span>Ordenar</span></summary>
      <fieldset>
        <legend>Ordem de chegada</legend>
        @foreach ($ordens as $valor => $rotulo)
          <label class="opcao"><input type="radio" name="ordem_visitas" value="{{ $valor }}" @checked($ordem === $valor)> <span>{{ $rotulo }}</span></label>
        @endforeach
      </fieldset>
    </details>
  </div>
  <p class="suave portaria-busca-dica">Atualiza sozinho a cada minuto · <span data-ordem-texto>{{ $ordens[$ordem] }}</span>.</p>
  <div data-atualizar-parcial="{{ route('portaria.visitas', ['parcial' => 1, 'ordem' => $ordem]) }}">
    @include('portaria._visitas-na-empresa')
  </div>
</section>

@include('portaria._atualizar')
@include('portaria._busca-ao-digitar')
<script>
// Ordem da lista "Na empresa agora": troca só a lista (sem recarregar) e guarda a escolha no endereço.
(function () {
  var caixa = document.querySelector('[data-ordem-visitas]'), area = document.querySelector('[data-atualizar-parcial]');
  if (!caixa || !area || !window.fetch) return;
  var base = @js(route('portaria.visitas', ['parcial' => 1])), textos = @js($ordens);
  caixa.addEventListener('change', async function (e) {
    var ordem = e.target.value, url = base + '&ordem=' + encodeURIComponent(ordem);
    area.dataset.atualizarParcial = url;
    document.querySelector('[data-ordem-texto]').textContent = textos[ordem];
    var endereco = new URL(location.href);
    if (ordem === @js(array_key_first($ordens))) endereco.searchParams.delete('ordem'); else endereco.searchParams.set('ordem', ordem);
    history.replaceState(null, '', endereco);
    caixa.open = false;
    try {
      var r = await fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
      if (r.ok) { area.innerHTML = await r.text(); if (window.OeeValidacao) window.OeeValidacao.prepararFormularios(area); }
    } catch (erro) { /* sem rede: a próxima atualização automática já vem na ordem nova */ }
  });
})();
</script>
@endsection
