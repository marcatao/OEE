{{--
  Título de coluna que ordena uma lista PAGINADA no servidor: clicar ordena por ela (crescente), clicar de novo inverte.
  Parâmetros: $campo (chave da coluna), $rotulo, $ordenar (coluna atual), $direcao (asc|desc) e opcional $classe.
  Mantém os outros filtros do endereço e volta para a página 1. (Tabelas sem paginação: <table data-ordenavel>, componentes.js 8.)
--}}
@php
  $ativa = $ordenar === $campo;
  $proxima = $ativa && $direcao === 'asc' ? 'desc' : 'asc';
  $url = request()->fullUrlWithQuery(['ordenar' => $campo, 'direcao' => $proxima, 'page' => null]);
@endphp
<th @class([$classe ?? null, 'th-ordenar', 'ativa' => $ativa]) aria-sort="{{ $ativa ? ($direcao === 'asc' ? 'ascending' : 'descending') : 'none' }}">
  <a href="{{ $url }}" title="Ordenar por {{ mb_strtolower($rotulo) }} ({{ $proxima === 'asc' ? 'crescente' : 'decrescente' }})">{{ $rotulo }}<span class="th-seta" aria-hidden="true">{{ $ativa ? ($direcao === 'asc' ? '▲' : '▼') : '↕' }}</span></a>
</th>
