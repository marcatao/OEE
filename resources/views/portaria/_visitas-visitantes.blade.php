{{-- Resultado da busca de visitantes (troca ao digitar, rota portaria.visitas.visitantes.buscar), no mesmo padrão da
     busca de motoristas das Notas fiscais. Clicar na linha escolhe; quem está na empresa aparece marcado e o clique leva
     à saída. --}}
@if (mb_strlen($busca) < 2)
  <p class="suave portaria-busca-dica" data-busca-status>Digite pelo menos 2 letras ou números do RG, do nome ou da empresa.</p>
@elseif ($resultados->isEmpty())
  <p class="texto-alerta" data-busca-status>Nenhum visitante encontrado para "{{ $busca }}".
    <a href="{{ route('portaria.visitas', ['cadastrar' => 1]) }}">Cadastrar visitante novo</a>.</p>
@else
  <p class="suave portaria-busca-dica" data-busca-status>{{ $resultados->count() }} {{ $resultados->count() === 1 ? 'visitante encontrado' : 'visitantes encontrados' }}@if ($resultados->count() >= $limiteBusca) (mostrando os {{ $limiteBusca }} primeiros: digite mais para filtrar)@endif.
    Clique no visitante para registrar a entrada.</p>
  <ul class="portaria-lista-motoristas" tabindex="-1" aria-label="Visitantes encontrados">
  @foreach ($resultados as $v)
    @php($dentro = $visitantesNaEmpresa[(int) $v->ID] ?? null)
    <li>
      <a class="portaria-motorista" href="{{ route('portaria.visitas', ['visitante' => $v->ID]) }}" data-visitante data-busca-item>
        <span class="portaria-motorista-nome">{{ $v->NOME }}</span>
        <span class="portaria-motorista-empresa">{{ $v->empresa?->NOME ?? 'sem empresa' }}</span>
        <span class="portaria-motorista-rg">{{ $v->RG ? 'RG '.$v->RG : 'sem documento' }}</span>
        @if ($dentro)<span class="etiqueta alerta">Na empresa desde @dataHora($dentro)</span>@endif
        <span class="portaria-motorista-ir" aria-hidden="true">@include('layouts.partials.icone', ['nome' => 'seta'])</span>
      </a>
    </li>
  @endforeach
  </ul>
@endif
