@extends('layouts.portal')

@section('titulo', 'Visitas')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Portaria</p>
  <div class="titulo-com-acao">
    <h1>Visitas</h1>
    <a class="botao secundario" href="{{ route('portaria.visitas', ['cadastrar' => 1]) }}">@include('layouts.partials.icone', ['nome' => 'mais']) <span>Cadastrar visitante novo</span></a>
  </div>
  <p class="suave">Busque o visitante pelo documento, nome ou empresa, escolha e registre a entrada. A saída fica na lista
    <strong>Na empresa agora</strong>, abaixo.</p>

  <form method="get" action="{{ route('portaria.visitas') }}" class="filtros" novalidate>
    <label class="portaria-busca">Buscar visitante
      <input type="search" name="busca" value="{{ $busca }}" placeholder="RG, nome ou empresa" autofocus minlength="2" autocomplete="off"></label>
    <button class="botao" type="submit">Buscar</button>
  </form>

  @if ($busca !== '')
    @if ($resultados->isEmpty())
      <p class="texto-alerta">Nenhum visitante encontrado para "{{ $busca }}".
        <a href="{{ route('portaria.visitas', ['cadastrar' => 1]) }}">Cadastrar visitante novo</a>.</p>
    @else
      <div class="rolagem" tabindex="0" role="region" aria-label="Visitantes encontrados">
      <table class="tabela">
        <thead><tr><th>Visitante</th><th>Documento</th><th>Empresa</th><th></th></tr></thead>
        <tbody>
        @foreach ($resultados as $v)
          <tr>
            <td><strong>{{ $v->NOME }}</strong></td>
            <td>{{ $v->RG }}</td>
            <td>{{ $v->empresa?->NOME ?? '—' }}</td>
            <td><a class="botao pequeno" href="{{ route('portaria.visitas', ['visitante' => $v->ID]) }}">Escolher</a></td>
          </tr>
        @endforeach
        </tbody>
      </table>
      </div>
    @endif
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
    <small class="suave">atualiza sozinho a cada minuto</small>
  </div>
  <div data-atualizar-parcial="{{ route('portaria.visitas', ['parcial' => 1]) }}">
    @include('portaria._visitas-na-empresa')
  </div>
</section>

@include('portaria._atualizar')
@endsection
