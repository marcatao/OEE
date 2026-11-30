@if ($pendentes->isEmpty())
  <p class="suave">Nenhum motorista na empresa.</p>
@else
  <div class="rolagem" tabindex="0" role="region" aria-label="Motoristas na empresa">
  <table class="tabela">
    <thead><tr><th>Motorista</th><th>Veículo</th><th>Notas de entrada</th><th>Chegou</th><th>Tempo na empresa</th><th></th></tr></thead>
    <tbody>
    @foreach ($pendentes as $grupo)
      @php($n = $grupo->first())
      <tr>
        <td><strong>{{ $n->NOME_MOTORISTA }}</strong><br><small class="suave">RG {{ $n->RG_MOTO }}</small></td>
        <td>{{ $n->VEICULO }} <span class="placa">{{ $n->PLACA_VEICULO }}</span></td>
        <td>@foreach ($grupo as $nota)NF {{ $nota->NR_NF !== null ? (int) $nota->NR_NF : '—' }} — {{ $nota->FORNECEDOR }}@if (! $loop->last)<br>@endif @endforeach</td>
        <td>@dataHora($n->DATA_IN)</td>
        <td>{{ \App\Services\Portaria\OperacaoPortaria::duracao($n->DATA_IN) }}</td>
        <td>
          <form method="post" action="{{ route('portaria.notas.saida', $n->ID) }}" onsubmit="return confirm(@js('Liberar a saída de '.$n->NOME_MOTORISTA.' ('.$n->VEICULO.' '.$n->PLACA_VEICULO.') pelo portão agora?'))">
            @csrf
            <button class="botao pequeno" type="submit">Liberar saída do motorista</button>
          </form>
        </td>
      </tr>
    @endforeach
    </tbody>
  </table>
  </div>
@endif
