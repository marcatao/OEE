{{-- Motoristas na empresa: uma linha por entrada (motorista + horário), notas recolhidas e no máximo $limite linhas
     ("Carregar mais" traz outras $porVez). --}}
@if ($pendentes->isEmpty())
  <p class="suave">Nenhum motorista na empresa.</p>
@else
  <p class="suave portaria-total-pendentes">{{ $totalGrupos }} {{ $totalGrupos === 1 ? 'motorista' : 'motoristas' }} na empresa
    @if ($totalGrupos > $pendentes->count()) · mostrando {{ $pendentes->count() }}@endif</p>
  <div class="rolagem" tabindex="0" role="region" aria-label="Motoristas na empresa">
  <table class="tabela">
    <thead><tr><th>Motorista</th><th>Veículo</th><th>Notas de entrada</th><th>Chegou</th><th>Tempo na empresa</th><th></th></tr></thead>
    <tbody>
    @foreach ($pendentes as $grupo)
      @php($n = $grupo->first())
      <tr>
        <td>@if (trim((string) $n->NOME_MOTORISTA) !== '')<strong>{{ $n->NOME_MOTORISTA }}</strong>@else<span class="suave">Motorista não informado</span>@endif
          @if (trim((string) $n->RG_MOTO) !== '')<br><small class="suave">RG {{ $n->RG_MOTO }}</small>@endif</td>
        <td>{{ $n->VEICULO }} @if (trim((string) $n->PLACA_VEICULO) !== '')<span class="placa">{{ $n->PLACA_VEICULO }}</span>@endif</td>
        <td>
          <details class="portaria-notas-grupo">
            <summary>{{ $grupo->count() }} {{ $grupo->count() === 1 ? 'nota' : 'notas' }}</summary>
            <ul>
            @foreach ($grupo as $nota)
              <li>NF {{ $nota->NR_NF !== null ? (int) $nota->NR_NF : '—' }}@if (trim((string) $nota->FORNECEDOR) !== '') — {{ $nota->FORNECEDOR }}@endif</li>
            @endforeach
            </ul>
          </details>
        </td>
        <td>@dataHora($n->DATA_IN)</td>
        <td>{{ \App\Services\Portaria\OperacaoPortaria::duracao($n->DATA_IN) }}</td>
        <td>
          <form method="post" action="{{ route('portaria.notas.saida', $n->ID) }}" onsubmit="return confirm(@js('Liberar a saída de '.($n->NOME_MOTORISTA ?: 'motorista não informado').' ('.$n->VEICULO.' '.$n->PLACA_VEICULO.') pelo portão agora?'))">
            @csrf
            <button class="botao pequeno" type="submit">Liberar saída do motorista</button>
          </form>
        </td>
      </tr>
    @endforeach
    </tbody>
  </table>
  </div>
  @if ($totalGrupos > $pendentes->count())
    <div class="acoes portaria-mais">
      <button class="botao secundario" type="button" data-mais-notas="{{ route('portaria.notas', ['parcial' => 1, 'limite' => $limite + $porVez]) }}">Carregar mais</button>
    </div>
  @endif
@endif
