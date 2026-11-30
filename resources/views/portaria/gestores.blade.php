@extends('layouts.portal')

@section('titulo', 'Gestores')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Portaria</p>
  <h1>Gestores</h1>
  <p class="suave">Escolha o gestor ou coordenador: a tela sabe se ele está entrando ou saindo e já traz o veículo e a placa
    do último registro (confira e ajuste se mudou).</p>

  <form method="get" action="{{ route('portaria.gestores') }}" class="filtros" novalidate>
    <label class="portaria-busca">Gestor
      <select name="gestor" data-busca onchange="this.form.submit()">
        <option value="">Escolha o gestor…</option>
        @foreach ($pessoas as $p)
          <option value="{{ $p->id }}" @selected($gestor && (int) $gestor->id === (int) $p->id)>{{ $p->nome }}@if ($p->setor) — {{ $p->setor }}@endif</option>
        @endforeach
      </select></label>
    <noscript><button class="botao" type="submit">Escolher</button></noscript>
  </form>
</section>

@if ($gestor)
  @php($veiculo = old('veiculo', $aberto?->VEICULO_IN ?? $ultimo?->VEICULO_IN))
  @php($placa = old('placa', $aberto?->PLACA_IN ?? $ultimo?->PLACA_IN))
<section class="cartao">
  <h2>{{ $gestor->nome }}</h2>
  @if ($aberto)
    <p><span class="etiqueta sinc-sucesso">Na empresa</span> desde @dataHora($aberto->DT_IN)
      <small class="suave">({{ \App\Services\Portaria\OperacaoPortaria::duracao($aberto->DT_IN) }})</small> — entrou com
      {{ $aberto->VEICULO_IN }} {{ $aberto->PLACA_IN }}.</p>
  @else
    <p><span class="etiqueta">Fora da empresa</span>
      @if ($ultimo && ! \App\Services\Portaria\OperacaoPortaria::vazia($ultimo->DT_OUT)) — última saída @dataHora($ultimo->DT_OUT).@endif</p>
  @endif
  <form method="post" action="{{ route('portaria.gestores.registrar') }}" class="campos">
    @csrf
    <input type="hidden" name="gestor_id" value="{{ $gestor->id }}">
    <label>Veículo <input name="veiculo" value="{{ $veiculo }}" required maxlength="50" placeholder="Ex.: COROLLA"></label>
    <label>Placa <input name="placa" value="{{ $placa }}" required maxlength="50" placeholder="ABC1234 ou ABC1D23"></label>
    <div class="largo">
      <button class="botao" type="submit">{{ $aberto ? 'Registrar saída' : 'Registrar entrada' }}</button>
    </div>
  </form>
</section>
@endif

<section class="cartao">
  <h2>Fluxo do dia</h2>
  @if ($fluxo->isEmpty())
    <p class="suave">Nenhum registro hoje.</p>
  @else
    <div class="rolagem" tabindex="0" role="region" aria-label="Fluxo do dia dos gestores">
    <table class="tabela">
      <thead><tr><th>Gestor</th><th>Entrada</th><th>Veículo / placa (entrada)</th><th>Saída</th><th>Veículo / placa (saída)</th><th>Situação</th></tr></thead>
      <tbody>
      @foreach ($fluxo as $m)
        <tr>
          <td><a href="{{ route('portaria.gestores', ['gestor' => $m->ID_FUNC]) }}">{{ $m->gestor?->nome ?? 'não identificado' }}</a></td>
          <td>@dataHora($m->DT_IN)</td>
          <td>{{ $m->VEICULO_IN }} <span class="placa">{{ $m->PLACA_IN }}</span></td>
          <td>{{ \App\Services\Portaria\OperacaoPortaria::vazia($m->DT_OUT) ? '—' : \App\Providers\AppServiceProvider::dataHora($m->DT_OUT) }}</td>
          <td>{{ $m->VEICULO_OUT }} <span class="placa">{{ $m->PLACA_OUT }}</span></td>
          <td>@if ((int) $m->STATUS === 0)<span class="etiqueta sinc-sucesso">Na empresa</span>@else<span class="etiqueta">Saiu</span>@endif</td>
        </tr>
      @endforeach
      </tbody>
    </table>
    </div>
  @endif
</section>
@endsection
