@extends('layouts.portal')

@section('titulo', 'Gestores')

@section('conteudo')
@php($Op = \App\Services\Portaria\OperacaoPortaria::class)
<section class="cartao">
  <p class="trilha">Portaria</p>
  <h1>Gestores</h1>
  <p class="suave">Escolha o gestor ou coordenador: a tela sabe se ele está entrando ou saindo. Depois é só escolher como
    ele está chegando ou saindo — veículo dele, a pé, de carona ou de táxi/aplicativo. Nada precisa ser digitado.</p>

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
  @php($modoMarcado = old('modo', $sugestao['modo']))
  @php($veiculoMarcado = (string) old('veiculo_gestor_id', request('veiculo', $sugestao['veiculo'])))
<section class="cartao">
  <h2>{{ $gestor->nome }}</h2>
  @if ($aberto)
    <p><span class="etiqueta sinc-sucesso">Na empresa</span> desde @dataHora($aberto->DT_IN)
      <small class="suave">({{ $Op::duracao($aberto->DT_IN) }})</small> — entrou: {{ $Op::transporteGestor($aberto->VEICULO_IN, $aberto->PLACA_IN) }}.</p>
    @if (\Illuminate\Support\Carbon::parse($aberto->DT_IN, 'UTC')->lt(now()->subHours($Op::HORAS_GESTOR_ABERTO)))
      <p class="texto-alerta">A saída desta entrada nunca foi registrada. Toda entrada precisa da saída: registre a saída antes de uma nova entrada.</p>
    @endif
  @else
    <p><span class="etiqueta">Fora da empresa</span>
      @if ($ultimo && ! $Op::vazia($ultimo->DT_OUT)) — última saída @dataHora($ultimo->DT_OUT) ({{ $Op::transporteGestor($ultimo->VEICULO_OUT, $ultimo->PLACA_OUT) }}).@endif</p>
  @endif

  @error('gestor_id')<p class="aviso erro" role="alert">{{ $message }}</p>@enderror
  <form method="post" action="{{ route('portaria.gestores.registrar') }}" data-gestor-portaria>
    @csrf
    <input type="hidden" name="gestor_id" value="{{ $gestor->id }}">
    {{-- A ação que a tela mostrou: o servidor recusa entrada de quem já está na empresa e saída de quem já saiu. --}}
    <input type="hidden" name="acao" value="{{ $aberto ? 'saida' : 'entrada' }}">
    <fieldset>
      <legend>Como está {{ $aberto ? 'saindo' : 'entrando' }}?</legend>
      <div class="portaria-modos">
        @foreach ($modos as $valor => $rotulo)
          <label class="opcao portaria-modo">
            <input type="radio" name="modo" value="{{ $valor }}" required data-rotulo="Como está {{ $aberto ? 'saindo' : 'entrando' }}" @checked($modoMarcado === $valor)>
            <span>{{ $rotulo }}</span>
          </label>
        @endforeach
      </div>
    </fieldset>

    <fieldset data-modo-secao="veiculo" hidden>
      <legend>Veículo do gestor</legend>
      @if ($veiculos)
        <div class="portaria-modos">
          @foreach ($veiculos as $v)
            <div class="portaria-veiculo-gestor">
              <label class="opcao portaria-modo">
                <input type="radio" name="veiculo_gestor_id" value="{{ $v['chave'] }}" required data-rotulo="Veículo do gestor" @checked($veiculoMarcado === $v['chave'])>
                <span>{{ $v['veiculo'] }} <span class="placa">{{ $v['placa'] }}</span>
                  @if ($v['historico'])<small class="suave">usado antes — entra no cadastro</small>@endif</span>
              </label>
              {{-- Só administradores: tira da lista (desativa; nada apagado). Envia o formulário escondido "tirar-veiculo". --}}
              @if ($podeRemover)
              <button class="portaria-tirar-veiculo" type="submit" form="tirar-veiculo" name="chave" value="{{ $v['chave'] }}" formnovalidate
                title="Tirar {{ $v['veiculo'] }} {{ $v['placa'] }} da lista" aria-label="Tirar {{ $v['veiculo'] }} {{ $v['placa'] }} da lista"
                data-confirmar="{{ 'Tirar '.$v['veiculo'].' '.$v['placa'].' da lista de '.$gestor->nome.'? Ele não aparece mais para escolher (cadastrar a mesma placa de novo volta).' }}">&times;</button>
              @endif
            </div>
          @endforeach
        </div>
      @else
        <p class="texto-alerta">Nenhum veículo cadastrado para {{ $gestor->nome }}. Cadastre abaixo (uma vez só).</p>
      @endif
    </fieldset>

    <fieldset data-modo-secao="carona" hidden>
      <legend>Carona com</legend>
      <label>Funcionário que está dando a carona
        <select name="carona_id" data-busca required data-rotulo="Carona com">
          <option value="">Escolha o funcionário…</option>
          @foreach ($pessoas as $p)
            @continue((int) $p->id === (int) $gestor->id)
            <option value="{{ $p->id }}" @selected((int) old('carona_id') === (int) $p->id)>{{ $p->nome }}@if ($p->setor) — {{ $p->setor }}@endif</option>
          @endforeach
        </select></label>
    </fieldset>

    <div class="acoes">
      <button class="botao" type="submit" data-registrar>@include('layouts.partials.icone', ['nome' => 'check']) <span>{{ $aberto ? 'Registrar saída' : 'Registrar entrada' }}</span></button>
    </div>
  </form>

  @if ($podeRemover)
  <form id="tirar-veiculo" method="post" action="{{ route('portaria.gestores.veiculos.desativar') }}" hidden novalidate>
    @csrf
    <input type="hidden" name="gestor_id" value="{{ $gestor->id }}">
  </form>
  @endif

  <details class="portaria-empresa" @if ($errors->hasAny(['novo_veiculo', 'nova_placa'])) open @endif>
    <summary>Veículo novo do gestor? Cadastrar</summary>
    <form method="post" action="{{ route('portaria.gestores.veiculos') }}" class="filtros">
      @csrf
      <input type="hidden" name="gestor_id" value="{{ $gestor->id }}">
      <label>Veículo <input name="novo_veiculo" value="{{ old('novo_veiculo') }}" required maxlength="50" placeholder="Modelo e cor. Ex.: COROLLA PRATA"></label>
      <label>Placa <input name="nova_placa" value="{{ old('nova_placa') }}" required maxlength="10" placeholder="ABC1234 ou ABC1D23" pattern="[A-Za-z]{3}[\s-]?[0-9][A-Za-z0-9][0-9]{2}" data-rotulo="Placa" style="text-transform:uppercase"></label>
      <button class="botao secundario" type="submit">Cadastrar veículo</button>
    </form>
  </details>
</section>
@endif

<section class="cartao">
  <h2>Fluxo do dia</h2>
  @if ($fluxo->isEmpty())
    <p class="suave">Nenhum registro hoje.</p>
  @else
    <div class="rolagem" tabindex="0" role="region" aria-label="Fluxo do dia dos gestores">
    <table class="tabela">
      <thead><tr><th>Gestor</th><th>Entrada</th><th>Como entrou</th><th>Saída</th><th>Como saiu</th><th>Situação</th></tr></thead>
      <tbody>
      @foreach ($fluxo as $m)
        <tr>
          <td><a href="{{ route('portaria.gestores', ['gestor' => $m->ID_FUNC]) }}">{{ $m->gestor?->nome ?? 'não identificado' }}</a></td>
          <td>@dataHora($m->DT_IN)</td>
          <td>{{ $Op::transporteGestor($m->VEICULO_IN, $m->PLACA_IN) }}</td>
          <td>{{ $Op::vazia($m->DT_OUT) ? '—' : \App\Providers\AppServiceProvider::dataHora($m->DT_OUT) }}</td>
          <td>{{ $Op::vazia($m->DT_OUT) ? '—' : $Op::transporteGestor($m->VEICULO_OUT, $m->PLACA_OUT) }}</td>
          <td>@if ((int) $m->STATUS === 0)<span class="etiqueta sinc-sucesso">Na empresa</span>@else<span class="etiqueta">Saiu</span>@endif</td>
        </tr>
      @endforeach
      </tbody>
    </table>
    </div>
  @endif
</section>

<script>
(function () {
  var form = document.querySelector('form[data-gestor-portaria]');
  if (!form) return;
  // Mostra só a parte do modo escolhido; os campos das outras ficam desligados (não são exigidos nem enviados).
  function mostrar() {
    var marcado = form.querySelector('input[name=modo]:checked');
    var modo = marcado ? marcado.value : '';
    form.querySelectorAll('[data-modo-secao]').forEach(function (secao) {
      var ativa = secao.dataset.modoSecao === modo;
      secao.hidden = !ativa;
      secao.querySelectorAll('input, select').forEach(function (c) { c.disabled = !ativa; });
      if (ativa && window.OeeComponentes) window.OeeComponentes.iniciar(secao);
    });
  }
  form.addEventListener('change', function (e) { if (e.target.name === 'modo') mostrar(); });
  // "×" do veículo: confirma antes de tirar da lista.
  form.querySelectorAll('.portaria-tirar-veiculo').forEach(function (b) {
    b.addEventListener('click', function (e) { if (!confirm(b.dataset.confirmar)) e.preventDefault(); });
  });
  mostrar();
  // Depois de passar pela validação, trava o botão: um clique só (sem entrada ou saída repetida).
  var botao = form.querySelector('[data-registrar]'), texto = botao.querySelector('span').textContent;
  form.addEventListener('submit', function (e) {
    setTimeout(function () { if (e.defaultPrevented) return; botao.disabled = true; botao.querySelector('span').textContent = 'Registrando…'; }, 0);
  });
  window.addEventListener('pageshow', function () { botao.disabled = false; botao.querySelector('span').textContent = texto; });
})();
</script>
@endsection
