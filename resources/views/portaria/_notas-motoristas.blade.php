{{-- Resultado da busca de motoristas (troca ao digitar, rota portaria.notas.motoristas.buscar). Clicar na linha escolhe;
     quem ainda está na empresa (entrada sem saída nas últimas 24 h) não pode ser escolhido de novo. --}}
@if (mb_strlen($busca) < 2)
  <p class="suave portaria-busca-dica" data-busca-status>Digite pelo menos 2 letras ou números do RG, do nome ou da placa.</p>
@elseif ($resultados->isEmpty())
  <p class="texto-alerta" data-busca-status>Nenhum motorista encontrado para "{{ $busca }}".
    <a href="{{ route('portaria.notas', ['cadastrar' => 1]) }}">Cadastrar novo motorista</a>.</p>
@else
  <p class="suave portaria-busca-dica" data-busca-status>{{ $resultados->count() }} {{ $resultados->count() === 1 ? 'motorista encontrado' : 'motoristas encontrados' }}@if ($resultados->count() >= $limiteBusca) (mostrando os {{ $limiteBusca }} primeiros: digite mais para filtrar)@endif.
    Clique no motorista para registrar a entrada.</p>
  <ul class="portaria-lista-motoristas" tabindex="-1" aria-label="Motoristas encontrados" data-lista-motoristas>
  @foreach ($resultados as $m)
    @php($dentro = $naEmpresa[$m->rg] ?? null)
    <li>
      @if ($dentro)
        <div class="portaria-motorista indisponivel" aria-disabled="true">
          <span class="portaria-motorista-nome">{{ $m->nome }}</span>
          <span class="portaria-motorista-rg">RG {{ $m->rg }}</span>
          <span class="etiqueta alerta">Na empresa desde @dataHora($dentro)</span>
        </div>
      @else
        <a class="portaria-motorista" href="{{ route('portaria.notas', ['motorista' => $m->id]) }}" data-motorista data-busca-item>
          <span class="portaria-motorista-nome">{{ $m->nome }}</span>
          <span class="portaria-motorista-rg">RG {{ $m->rg }}</span>
          <span class="portaria-motorista-ir" aria-hidden="true">@include('layouts.partials.icone', ['nome' => 'seta'])</span>
        </a>
      @endif
    </li>
  @endforeach
  </ul>
@endif
