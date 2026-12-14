{{-- Registros (apontamentos reais cortados no período) de um detalhe. $colunas: tempo | meta | pecas; $fora: linhas que não entram na conta. --}}
@use('App\Support\Formato')
@php($fora ??= false)
<div class="rolagem" tabindex="0" role="region" aria-label="Registros do cálculo">
<table class="tabela dc-tabela">
  <thead><tr>
    <th>Legenda</th><th>OP</th><th>Início</th><th>Fim</th><th class="num">Tempo no período</th>
    @if ($colunas === 'meta')<th class="num">Meta (pç/min)</th><th class="num">Peças na meta</th><th class="num">Peças do IoT</th>@endif
    @if ($colunas === 'pecas')<th class="num">Ciclos × cav.</th><th class="num">Peças do apontamento</th><th class="num">Parte no período</th><th class="num">Peças no período</th>@endif
    <th></th>
  </tr></thead>
  <tbody>
  @forelse ($linhas as $l)
    @php($a = $l['apontamento'])
    <tr @class(['dc-fora' => $fora])>
      <td><span class="tl-chip"><i class="tl-cor" style="background: {{ $l['legenda']->cor }}"></i>{{ $l['legenda']->codigo }}</span> <small>{{ $l['legenda']->descricao }}</small></td>
      <td>@if ($l['op'])@include('partials.link-op', ['op' => $l['op']])@else<span class="suave">sem OP</span>@endif</td>
      <td>{{ $hm($l['inicio']) }}</td>
      <td>{{ $l['aberto'] && $l['fim']->greaterThanOrEqualTo(now()->subMinute()) ? 'agora (em aberto)' : $hm($l['fim']) }}@if ($l['cortado'])<small class="suave" title="O apontamento passa do período: conta só a parte dentro dele"> · cortado</small>@endif</td>
      <td class="num">{{ $tempoS($l['segundos']) }}</td>
      @if ($colunas === 'meta')
        <td class="num">{{ $l['meta'] === null ? 'sem meta' : $q2($l['meta']) }}</td>
        <td class="num">@if ($l['naMeta'] !== null){{ $q1($l['naMeta']) }}<small class="suave"> = {{ $q2($l['meta']) }} × {{ $q2($l['segundosMeta'] / 60) }} min</small>@else<span class="suave">{{ $l['tipo'] === 'produzindo' ? '—' : 'não produzindo' }}</span>@endif</td>
        <td class="num">{{ $q1($l['pecasBloco']) }}@if ($l['ciclos'] !== null)<small class="suave"> = {{ Formato::inteiro($l['ciclos']) }} ciclos × {{ $l['cavidades'] ?? 1 }} cav.@if ($l['pecasApontamento'] > 0 && abs($l['pecasBloco'] - $l['pecasApontamento']) > 0.05) × {{ Formato::pct($l['pecasBloco'] / $l['pecasApontamento'], 1) }}@endif</small>@endif</td>
      @endif
      @if ($colunas === 'pecas')
        <td class="num">@if ($l['ciclos'] !== null){{ Formato::inteiro($l['ciclos']) }} × {{ $l['cavidades'] ?? 1 }}@else — @endif</td>
        <td class="num">{{ Formato::inteiro($l['pecasApontamento']) }}</td>
        <td class="num">{{ $l['pecasApontamento'] > 0 ? Formato::pct($l['pecasBloco'] / $l['pecasApontamento'], 1) : '—' }}</td>
        <td class="num"><strong>{{ $q1($l['pecasBloco']) }}</strong></td>
      @endif
      <td class="dc-acoes">@if ($l['ciclos'] !== null || $a->automaticoIot())@php($urlCic = route('dashboard.apontamento.ciclos', ['apontamento' => $a, 'voltar' => request()->fullUrl()]))<a href="{{ $urlCic }}" data-detalhe-url="{{ $urlCic }}" title="Ver os ciclos do IoT um a um, com a hora exata">Ciclos</a>@endif
        @if ($podeAbrir)<a href="{{ route('apontamentos.edit', $a) }}" target="_blank" rel="noopener">Abrir</a>@endif</td>
    </tr>
  @empty
    <tr><td colspan="10" class="suave">Nenhum registro em {{ mb_strtolower($periodo->rotulo()) }}.</td></tr>
  @endforelse
  </tbody>
  @if ($linhas)
    <tfoot><tr>
      <td colspan="4">Total ({{ count($linhas) }})</td>
      <td class="num">{{ $tempoS(array_sum(array_column($linhas, 'segundos'))) }}</td>
      @if ($colunas === 'meta')<td></td><td class="num">{{ $q1(array_sum(array_map(fn ($l) => $l['naMeta'] ?? 0, $linhas))) }}</td><td class="num">{{ $q1(array_sum(array_column($linhas, 'pecasBloco'))) }}</td>@endif
      @if ($colunas === 'pecas')<td></td><td></td><td></td><td class="num">{{ $q1(array_sum(array_column($linhas, 'pecasBloco'))) }}</td>@endif
      <td></td>
    </tr></tfoot>
  @endif
</table>
</div>
