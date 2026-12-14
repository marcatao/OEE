@php($pessoas ??= \App\Services\Portaria\OperacaoPortaria::pessoas()->get(['id', 'nome', 'setor']))
@php($podeEditar = auth()->user()?->ehAdmin())
@php($podeRemover = (bool) auth()->user()?->pode('portaria_remover'))
<div class="portaria-quadros">
  <section class="cartao">
    <h2>Veículos da frota na empresa <span class="etiqueta">{{ $naEmpresa->count() }}</span></h2>
    @forelse ($naEmpresa as $v)
      <article class="portaria-veiculo">
        @include('portaria._veiculo-cabecalho', ['v' => $v])
        <details>
          <summary class="botao pequeno">@include('layouts.partials.icone', ['nome' => 'seta']) Saída</summary>
          <form method="post" action="{{ route('portaria.frotas.saida', $v->ID) }}">
            @csrf
            <label>Motorista
              <select name="motorista_id" data-busca required data-rotulo="Motorista">
                <option value="">Escolha o motorista…</option>
                @foreach ($pessoas as $p)<option value="{{ $p->id }}">{{ $p->nome }}@if ($p->setor) — {{ $p->setor }}@endif</option>@endforeach
              </select></label>
            <button class="botao" type="submit">Registrar saída</button>
          </form>
        </details>
        @if ($podeEditar)@include('portaria._frota-editar', ['v' => $v, 'desativar' => $podeRemover])@endif
      </article>
    @empty
      <p class="suave">Nenhum veículo na empresa.</p>
    @endforelse
  </section>

  <section class="cartao">
    <h2>Veículos da frota em serviço <span class="etiqueta">{{ $emServico->count() }}</span></h2>
    @forelse ($emServico as $v)
      @php($saida = $abertas->get((int) $v->ID))
      <article class="portaria-veiculo portaria-em-servico">
        @include('portaria._veiculo-cabecalho', ['v' => $v])
        <p>
          @if ($saida)
            Com <strong>{{ $saida->motorista?->nome ?? 'motorista não identificado' }}</strong> desde @dataHora($saida->DT_OUT)
            <small class="suave">({{ \App\Services\Portaria\OperacaoPortaria::duracao($saida->DT_OUT) }})</small>
          @else
            <span class="suave">Fora da empresa (saída do sistema antigo sem registro aberto).</span>
          @endif
        </p>
        <form method="post" action="{{ route('portaria.frotas.retorno', $v->ID) }}" onsubmit="return confirm(@js('Registrar o retorno de '.$v->NOME.' ('.$v->PLACA.') agora?'))">
          @csrf
          <button class="botao pequeno" type="submit">@include('layouts.partials.icone', ['nome' => 'anterior']) Retorno</button>
        </form>
        @if ($podeEditar)@include('portaria._frota-editar', ['v' => $v, 'desativar' => false])@endif
      </article>
    @empty
      <p class="suave">Nenhum veículo em serviço.</p>
    @endforelse
  </section>
</div>
