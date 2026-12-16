{{-- Fluxo do dia (só hoje): resumo + uma linha por entrada (motorista + horário), notas recolhidas e no máximo $limite
     linhas ("Carregar mais" traz outras $porVez). A saída também pode ser dada em Visitas (a visita do motorista). --}}
<div class="portaria-resumo-fluxo">
  <span><strong>{{ $resumo['entradas'] }}</strong> {{ $resumo['entradas'] === 1 ? 'entrada' : 'entradas' }}</span>
  <span><strong>{{ $resumo['notas'] }}</strong> {{ $resumo['notas'] === 1 ? 'nota' : 'notas' }}</span>
  <span><strong>{{ $resumo['na_empresa'] }}</strong> na empresa agora</span>
</div>
@if ($entradas->isEmpty())
  <p class="suave">Nenhuma entrada de nota fiscal hoje.</p>
@else
  <div class="rolagem" tabindex="0" role="region" aria-label="Fluxo do dia">
  <table class="tabela">
    <thead><tr><th>Motorista</th><th>Veículo</th><th>Notas</th><th>Responsável</th><th>Entrada</th><th>Saída</th></tr></thead>
    <tbody>
    @foreach ($entradas as $grupo)
      @php($n = $grupo->first())
      @php($naEmpresa = $grupo->contains(fn ($x) => (int) $x->STATUS === 0))
      <tr>
        <td>@if (trim((string) $n->NOME_MOTORISTA) !== '')<strong>{{ $n->NOME_MOTORISTA }}</strong>@else<span class="suave">Motorista não informado</span>@endif
          @if (trim((string) $n->RG_MOTO) !== '')<br><small class="suave">RG {{ $n->RG_MOTO }}</small>@endif</td>
        <td>{{ $n->VEICULO }} @if (trim((string) $n->PLACA_VEICULO) !== '')<span class="placa">{{ $n->PLACA_VEICULO }}</span>@endif</td>
        <td>
          <details class="portaria-notas-grupo">
            <summary>{{ $grupo->count() }} {{ $grupo->count() === 1 ? 'nota' : 'notas' }}</summary>
            <ul>
            @foreach ($grupo as $nota)
              {{-- Nome ATUAL do fornecedor (cadastro, pelo CNPJ); o gravado na nota não muda e aparece quando é diferente. --}}
              @php($forn = app(\App\Services\Portaria\NomesFornecedores::class)->daNota($nota->CNPJ, $nota->FORNECEDOR))
              <li>NF {{ $nota->NR_NF !== null ? (int) $nota->NR_NF : '—' }}@if ($forn['nome'] !== '') — {{ $forn['nome'] }}@endif
                @if ($forn['na_nota']) <small class="suave" title="Nome gravado quando a nota entrou (o histórico não muda)">(na nota: {{ $forn['na_nota'] }})</small>@endif
                @if (trim((string) $nota->MATERIAL_DEVOLVIDO) === 'S') <small class="suave">(devolução)</small>@endif</li>
            @endforeach
            </ul>
          </details>
        </td>
        <td>{{ $n->RESPONSAVEL ?: '-' }}</td>
        <td>@dataHora($n->DATA_IN)</td>
        <td>
          @if ($naEmpresa)
            <span class="etiqueta sinc-sucesso">Na empresa há {{ \App\Services\Portaria\OperacaoPortaria::duracao($n->DATA_IN) }}</span>
            <form method="post" action="{{ route('portaria.notas.saida', $n->ID) }}" onsubmit="return confirm(@js('Registrar a saída de '.($n->NOME_MOTORISTA ?: 'motorista não informado').' ('.$n->VEICULO.' '.$n->PLACA_VEICULO.') agora?'))">
              @csrf
              <button class="botao pequeno" type="submit">Registrar saída</button>
            </form>
          @else
            @dataHora($grupo->max('DATA_OUT'))
          @endif
        </td>
      </tr>
    @endforeach
    </tbody>
  </table>
  </div>
  @if ($resumo['entradas'] > $entradas->count())
    <div class="acoes portaria-mais">
      <button class="botao secundario" type="button" data-mais-notas="{{ route('portaria.notas', ['parcial' => 1, 'limite' => $limite + $porVez]) }}">Carregar mais</button>
    </div>
  @endif
@endif
