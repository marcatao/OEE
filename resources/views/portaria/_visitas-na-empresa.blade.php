@if ($naEmpresa->isEmpty())
  <p class="suave">Nenhum visitante na empresa.</p>
@else
  <p><strong>{{ $naEmpresa->count() }}</strong> {{ $naEmpresa->count() === 1 ? 'visitante' : 'visitantes' }} na empresa.</p>
  <div class="rolagem" tabindex="0" role="region" aria-label="Visitantes na empresa agora">
  <table class="tabela">
    <thead><tr><th>Visitante</th><th>Empresa</th><th>Motivo</th><th>Responsável</th><th>Entrada</th><th>Tempo</th><th></th></tr></thead>
    <tbody>
    @foreach ($naEmpresa as $v)
      <tr>
        <td><strong>{{ $v->visitante?->NOME ?? '(visitante não encontrado)' }}</strong><br><small class="suave">{{ $v->visitante?->RG }}</small></td>
        <td>{{ $v->empresa?->NOME ?? '—' }}</td>
        <td>{{ $v->MOTIVO }}</td>
        <td>{{ $v->responsavelVisita?->nome ?? 'não identificado' }}</td>
        <td>@dataHora($v->DT_IN)</td>
        <td>{{ \App\Services\Portaria\OperacaoPortaria::duracao($v->DT_IN) }}</td>
        <td>
          <form method="post" action="{{ route('portaria.visitas.saida', $v->ID) }}" onsubmit="return confirm(@js('Registrar a saída de '.($v->visitante?->NOME ?? 'visitante').' agora?'))">
            @csrf
            @if (request('ordem'))<input type="hidden" name="ordem" value="{{ request('ordem') }}">@endif
            <button class="botao pequeno" type="submit">Saída</button>
          </form>
        </td>
      </tr>
    @endforeach
    </tbody>
  </table>
  </div>
@endif
