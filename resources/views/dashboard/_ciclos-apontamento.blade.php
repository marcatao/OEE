{{--
  Conferência ciclo a ciclo de UM apontamento real (DashboardController::ciclosApontamento + CiclosIot::doApontamento;
  pedido do usuário em 14/12/2026). Pedaço do <dialog> do componentes.js (item 7): aberto pela edição do apontamento e
  pelo "como chegamos neste número". Cada linha = uma mudança do contador na IOT001, com a hora exata do aparelho.
--}}
@use('App\Support\Formato')
@use('App\Support\Segundos')
@php
  $fuso = \App\Services\HorarioApontamento::fuso();
  $hora = fn (int $ts) => \Carbon\CarbonImmutable::createFromTimestamp($ts, $fuso);
  $r = $c['resumo'];
  $lim = $c['limites'];
  $cav = max(1, (int) ($a->cavidades ?? 1));
  $registrados = $a->ciclos !== null ? (int) $a->ciclos : null;
  $nomes = ['normal' => 'Ciclo normal', 'micro' => 'Microparada', 'parada' => 'Parada grande'];
  $urlCiclos = fn (bool $todas) => route('dashboard.apontamento.ciclos', array_filter(['apontamento' => $a, 'todas' => $todas ? 1 : null, 'voltar' => $voltar]));
  $linhas = $todas ? ($c['leituras_lista'] ?? []) : array_map(fn ($l) => $l + ['mudou' => true], $c['ciclos']);
  $legenda = $a->legenda;
@endphp
<div class="dc-topo">
  <div>
    <h2>Ciclos do apontamento — conferência</h2>
    <p class="suave">{{ $c['maquina']->nome }}@if ($legenda) · {{ $legenda->codigo }} {{ $legenda->descricao }}@endif
      · {{ $hora($c['inicio'])->format('d/m/Y H:i:s') }} até {{ $c['aberto'] ? 'agora (em aberto)' : $hora($c['fim'])->format('d/m/Y H:i:s') }}</p>
  </div>
  <div class="cic-topo-acoes">
    @if ($voltar)<button type="button" class="botao secundario pequeno" data-detalhe-url="{{ $voltar }}">Voltar</button>@endif
    <button type="button" class="botao secundario pequeno" data-detalhe-fechar>Fechar</button>
  </div>
</div>
<div class="dc-corpo" data-ciclos-conferencia>
  @if ($c['origem'])
    <p class="suave cic-fonte">Leituras de <code>{{ $c['tabela'] }}</code>, dispositivo <strong>{{ $c['origem']['dispositivo']->codigo }}</strong>,
      canal <code>{{ $c['origem']['canal'] }}</code>. Cada linha é uma mudança do contador com a <strong>hora exata</strong> em que o
      aparelho a registrou (o aparelho marca a hora em segundos); intervalo = tempo desde a mudança anterior; ciclo por
      peça = intervalo ÷ pulsos.</p>
  @endif

  @if ($c['erro'])
    <p class="aviso alerta" role="status">{{ $c['erro'] }}</p>
  @else
    <div class="dc-partes">
      <div><span>Ciclos registrados no apontamento</span><strong>{{ $registrados === null ? '—' : Formato::inteiro($registrados) }}</strong></div>
      <div><span>Pulsos somados aqui (IoT)</span><strong>{{ Formato::inteiro($r['pecas']) }}</strong> <small class="suave">em {{ Formato::inteiro($r['mudancas']) }} {{ $r['mudancas'] === 1 ? 'mudança' : 'mudanças' }}</small></div>
      <div><span>Peças</span><strong>{{ Formato::inteiro($r['pecas'] * $cav) }}</strong> <small class="suave">= {{ Formato::inteiro($r['pecas']) }} × {{ $cav }} {{ $cav === 1 ? 'cavidade' : 'cavidades' }}</small></div>
      <div><span>Ciclo médio (normais)</span><strong>{{ Segundos::ciclo($r['ciclo_medio']) }}</strong>@if ($r['ciclo_minimo'] !== null) <small class="suave">menor {{ Segundos::ciclo($r['ciclo_minimo']) }} · maior {{ Segundos::ciclo($r['ciclo_maximo']) }}</small>@endif</div>
      <div><span>Microparadas / paradas grandes</span><strong>{{ Formato::inteiro($r['micro']) }} / {{ Formato::inteiro($r['paradas']) }}</strong>@if ($r['paradas']) <small class="suave">({{ Formato::segundos($r['tempo_paradas']) }})</small>@endif</div>
      <div><span>Leituras do aparelho no período</span><strong>{{ Formato::inteiro($r['leituras']) }}</strong> <small class="suave">a cada ~{{ Segundos::limite($lim['passo']) }} s</small></div>
    </div>

    @if ($registrados !== null && $registrados !== (int) $r['pecas'])
      <p class="aviso alerta cic-diferenca" role="status">Diferença de {{ Formato::inteiro(abs($registrados - (int) $r['pecas'])) }}
        {{ abs($registrados - (int) $r['pecas']) === 1 ? 'pulso' : 'pulsos' }} entre o que está gravado no apontamento e as leituras de agora.
        Acontece quando o aparelho reenviou leituras depois do último ciclo do integrador ou quando o apontamento foi
        encurtado/alongado depois. A próxima conferência das peças (a cada 5 min) ou o próximo ciclo do integrador acerta.</p>
    @endif

    <div class="ciclos-legenda cic-legenda">
      <span><i class="ciclos-cor normal"></i> Ciclo normal (&lt; {{ Segundos::limite($lim['micro']) }} s)</span>
      <span><i class="ciclos-cor micro"></i> Microparada ({{ Segundos::limite($lim['micro']) }} s a {{ Segundos::limite($lim['macro']) }} s)</span>
      <span><i class="ciclos-cor parada"></i> Parada grande (≥ {{ Segundos::limite($lim['macro']) }} s{{ $lim['macro_padrao'] ? ', padrão' : '' }})</span>
    </div>
    <p class="suave cic-limites">Micro efetiva = a maior entre a micro do cadastro ({{ Segundos::limite($c['maquina']->microParadaSegundos()) }} s)
      e 1,5 × o intervalo das leituras ({{ Segundos::limite($lim['passo']) }} s), como no integrador.</p>

    <div class="cic-alternar" role="group" aria-label="O que listar">
      <button type="button" @class(['botao pequeno', 'secundario' => $todas]) data-detalhe-url="{{ $urlCiclos(false) }}" aria-pressed="{{ $todas ? 'false' : 'true' }}">Só as mudanças do contador ({{ Formato::inteiro($r['mudancas']) }})</button>
      <button type="button" @class(['botao pequeno', 'secundario' => ! $todas]) data-detalhe-url="{{ $urlCiclos(true) }}" aria-pressed="{{ $todas ? 'true' : 'false' }}">Todas as leituras do aparelho ({{ Formato::inteiro($r['leituras']) }})</button>
      <a class="botao secundario pequeno" href="{{ route('dashboard.apontamento.ciclos', ['apontamento' => $a, 'formato' => 'csv']) }}">Baixar CSV</a>
    </div>
    @if ($todas && $c['leituras_cortadas'])
      <p class="aviso info">Mostrando as primeiras {{ Formato::inteiro(\App\Services\CiclosIot::LIMITE_LEITURAS) }} leituras. O CSV também para nesse limite.</p>
    @endif

    @if (! $linhas)
      <p class="suave">Nenhuma {{ $todas ? 'leitura do aparelho' : 'mudança do contador' }} neste apontamento.</p>
    @else
      <div class="rolagem cic-rolagem" tabindex="0" role="region" aria-label="Ciclos do apontamento, um a um">
        <table class="tabela dc-tabela cic-tabela" data-ordenavel>
          <thead><tr>
            <th class="num">#</th><th>Data e hora exata</th><th class="num">Contador</th><th class="num">Pulsos</th>
            <th class="num">Peças</th><th class="num">Intervalo</th><th class="num">Ciclo por peça</th><th>Classificação</th>
          </tr></thead>
          <tbody>
          @php($n = 0)
          @foreach ($linhas as $l)
            @if ($l['mudou'])
              @php($n++)
              <tr class="cic-{{ $l['nivel'] }}">
                <td class="num" data-valor="{{ $n }}">{{ $n }}</td>
                <td data-valor="{{ $l['ts'] }}"><time datetime="{{ $hora($l['ts'])->toIso8601String() }}">{{ $hora($l['ts'])->format('d/m/Y H:i:s') }}</time></td>
                <td class="num" data-valor="{{ $l['valor'] }}">{{ Formato::quantidade($l['valor']) }}@if ($l['zerado'] ?? false) <small class="suave">(zerado)</small>@endif</td>
                <td class="num" data-valor="{{ $l['pecas'] }}">{{ Formato::inteiro($l['pecas']) }}</td>
                <td class="num" data-valor="{{ $l['pecas'] * $cav }}">{{ Formato::inteiro($l['pecas'] * $cav) }}</td>
                <td class="num" data-valor="{{ $l['intervalo'] ?? -1 }}">{{ $l['intervalo'] === null ? '—' : Formato::segundos($l['intervalo']) }}</td>
                <td class="num" data-valor="{{ $l['por_peca'] ?? -1 }}">{{ Segundos::ciclo($l['por_peca']) }}</td>
                <td data-valor="{{ ['normal' => 0, 'micro' => 1, 'parada' => 2][$l['nivel']] }}"><span class="cic-nivel"><i class="ciclos-cor {{ $l['nivel'] }}"></i> {{ $nomes[$l['nivel']] }}</span></td>
              </tr>
            @else
              <tr class="cic-sem-mudanca">
                <td class="num" data-valor="0"></td>
                <td data-valor="{{ $l['ts'] }}"><time datetime="{{ $hora($l['ts'])->toIso8601String() }}">{{ $hora($l['ts'])->format('d/m/Y H:i:s') }}</time></td>
                <td class="num" data-valor="{{ $l['valor'] }}">{{ Formato::quantidade($l['valor']) }}</td>
                <td colspan="5" class="suave">leitura sem mudança do contador</td>
              </tr>
            @endif
          @endforeach
          </tbody>
          <tfoot><tr>
            <td colspan="3">Total ({{ Formato::inteiro($r['mudancas']) }} {{ $r['mudancas'] === 1 ? 'mudança' : 'mudanças' }})</td>
            <td class="num">{{ Formato::inteiro($r['pecas']) }}</td><td class="num">{{ Formato::inteiro($r['pecas'] * $cav) }}</td>
            <td colspan="3"></td>
          </tr></tfoot>
        </table>
      </div>
    @endif
  @endif
</div>
