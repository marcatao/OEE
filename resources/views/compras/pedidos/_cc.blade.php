{{-- Centro de custo: código + descrição (cadastro sincronizado da CTT). Variáveis: $codigo (null = "—", "varios" = vários) e $nome. --}}
@if ($codigo === null || $codigo === '')
  <span class="suave">—</span>
@elseif ($codigo === 'varios')
  <span class="suave">vários (veja os itens)</span>
@else
  <code>{{ $codigo }}</code>@if (! empty($nome)) <span class="pc-cc-nome">{{ $nome }}</span>@endif
@endif
