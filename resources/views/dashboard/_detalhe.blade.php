{{--
  "Como chegamos neste número" (DashboardController::detalhe + App\Services\DetalheCalculoMaquina): o quadro aberto ao
  clicar num valor do Dashboard por máquina ou numa hora da Produção por hora. Mostra a explicação, a conta com os números
  e os registros um a um (os mesmos que o cartão somou). Só o pedaço do quadro (vai para o <dialog> do componentes.js).
--}}
@use('App\Support\Formato')
@use('App\Services\DetalheCalculoMaquina')
@use('App\Services\CalculadoraOee')
@php
  $fuso = config('oee.fuso_exibicao');
  $podeAbrir = auth()->user()->pode('apontamentos');
  $url = fn (string $i, array $extra = []) => route('dashboard.maquina.detalhe', ['maquina' => $maquina, 'item' => $i, 'periodo' => $periodo->chave] + $extra);
  $q1 = fn ($v) => number_format((float) $v, 1, ',', '.'); // peças repartidas pelo tempo: uma casa
  $q2 = fn ($v) => number_format((float) $v, 2, ',', '.');
  $tempo = fn (int|float $s) => Formato::minutos($s / 60);
  $tempoS = fn (int|float $s) => Formato::segundos($s); // tabelas: com os segundos, para conferir os apontamentos
  $hm = fn ($d) => $d->format($d->isSameDay(now($fuso)) ? 'H:i:s' : 'd/m H:i:s');
  $titulo = DetalheCalculoMaquina::titulo($item);
  if ($item === 'legenda') {
      $legendaSel = collect($calc['linhas'])->first(fn ($l) => (int) $l['legenda']->id === (int) $legendaId)['legenda'] ?? null;
      $titulo = $legendaSel ? 'Legenda '.$legendaSel->codigo.' · '.$legendaSel->descricao : 'Legenda';
  }
@endphp
<div class="dc-topo">
  <div>
    <h2>{{ $titulo }}</h2>
    <p class="suave">{{ $maquina->nome }} · @if ($item === 'hora'){{ $h['de']->format('d/m/Y') }}, das {{ $h['de']->format('H:i') }} às {{ $h['ate']->format('H:i') }}@if ($h['turno']) · {{ $h['turno'] }}@endif @else{{ $periodo->rotulo() }}@endif</p>
  </div>
  <button type="button" class="botao secundario pequeno" data-detalhe-fechar>Fechar</button>
</div>
<div class="dc-corpo">

@if ($item === 'hora')
  {{-- ===== Uma hora da Produção por hora ===== --}}
  @php $hr = $h['hora']; @endphp
  <div class="dc-partes">
    <div><span>Peças na hora (IoT)</span><strong>{{ Formato::inteiro($hr['pecas'] ?? round($h['total'])) }}</strong></div>
    <div><span>Meta da hora</span><strong>{{ ($hr['meta'] ?? null) === null ? 'sem meta' : Formato::inteiro($hr['meta']) }}</strong></div>
    @if (($hr['metaAteAgora'] ?? null) && ! empty($hr['atual']))<div><span>Meta até agora</span><strong>{{ Formato::inteiro($hr['metaAteAgora']) }}</strong></div>@endif
    @if (($hr['meta'] ?? null) && ($hr['metaAteAgora'] ?? null))<div><span>% da meta</span><strong>{{ Formato::pct(($hr['pecas'] ?? 0) / $hr['metaAteAgora'], 0) }}</strong></div>@endif
  </div>
  <div class="dc-conta">
    <p><strong>Peças:</strong> cada apontamento real conta as peças do IoT (ciclos × cavidades ativas do molde). Quando um
      apontamento passa por mais de uma hora, as peças dele são repartidas pelo tempo: <em>peças do apontamento × (tempo dentro da
      hora ÷ duração do apontamento)</em>@if ($h['inicioTurno']) — a primeira hora começa no início do turno ({{ $h['inicioTurno']->format('H:i') }})@endif.
      Apontamento em aberto vale até a última contagem do integrador.</p>
    <p><strong>Meta:</strong> meta da OP em peças por minuto (item MO da estrutura, a da época) × minutos que a OP ficou na máquina
      dentro da hora e dentro dos turnos. Troca de OP no meio da hora = proporcional.</p>
  </div>
  <h3>Apontamentos que tocam a hora</h3>
  <div class="rolagem" tabindex="0" role="region" aria-label="Apontamentos da hora">
  <table class="tabela dc-tabela">
    <thead><tr><th>Legenda</th><th>OP</th><th>Início</th><th>Fim</th><th class="num">Duração</th><th class="num">Peças do apontamento</th>
      <th class="num">Tempo na hora</th><th class="num">Fração</th><th class="num">Peças na hora</th>@if ($podeAbrir)<th></th>@endif</tr></thead>
    <tbody>
    @forelse ($h['apontamentos'] as $l)
      @php $a = $l['apontamento']; @endphp
      <tr @class(['dc-fora' => $l['pecas'] <= 0])>
        <td>@if ($a->legenda)<span class="tl-chip"><i class="tl-cor" style="background: {{ $a->legenda->cor }}"></i>{{ $a->legenda->codigo }}</span> <small>{{ $a->legenda->descricao }}</small>@endif</td>
        <td>@if ($a->ordemProducao)@include('partials.link-op', ['op' => $a->ordemProducao])@else<span class="suave">—</span>@endif</td>
        <td>{{ $hm($l['inicio']) }}</td>
        <td>{{ $l['fim'] ? $hm($l['fim']) : 'em aberto' }}</td>
        <td class="num">{{ $tempoS($l['duracao']) }}</td>
        <td class="num">{{ Formato::inteiro((int) ($a->pecas ?? 0)) }}@if ($a->ciclos !== null)<small class="suave"> ({{ Formato::inteiro($a->ciclos) }} ciclos × {{ $a->cavidades ?? 1 }} cav.)</small>@endif</td>
        <td class="num">{{ $tempoS($l['sobreposto']) }}</td>
        <td class="num">{{ Formato::pct($l['sobreposto'] / max(1, $l['duracao']), 1) }}</td>
        <td class="num"><strong>{{ $q1($l['pecas']) }}</strong></td>
        @if ($podeAbrir)<td><a href="{{ route('apontamentos.edit', $a) }}" target="_blank" rel="noopener">Abrir</a></td>@endif
      </tr>
    @empty
      <tr><td colspan="10" class="suave">Nenhum apontamento real nessa hora.</td></tr>
    @endforelse
    </tbody>
    <tfoot><tr><td colspan="8">Total (arredondado no gráfico)</td><td class="num">{{ $q1($h['total']) }}</td>@if ($podeAbrir)<td></td>@endif</tr></tfoot>
  </table>
  </div>
  @if (! empty($hr['ops']))
    <h3>Meta da hora por OP</h3>
    <table class="tabela dc-tabela">
      <thead><tr><th>OP</th><th class="num">Meta (pç/min)</th><th class="num">Tempo da OP na hora</th><th class="num">Meta da hora</th><th class="num">Peças da OP</th></tr></thead>
      <tbody>
      @foreach (array_filter($hr['ops'], fn ($o) => $o['segundos'] > 0 || $o['pecas'] > 0) as $o)
        <tr>
          <td>{{ $o['numero'] ? 'OP '.$o['numero'] : 'Sem OP' }}</td>
          <td class="num">{{ $o['meta_por_minuto'] === null ? 'sem meta' : $q2($o['meta_por_minuto']) }}</td>
          <td class="num">{{ $tempo($o['segundos']) }}</td>
          <td class="num">{{ $o['meta'] === null ? '—' : $q1($o['meta']) }}@if ($o['meta'] !== null)<small class="suave"> = {{ $q2($o['meta_por_minuto']) }} × {{ $q1($o['segundos'] / 60) }} min</small>@endif</td>
          <td class="num">{{ Formato::inteiro($o['pecas']) }}</td>
        </tr>
      @endforeach
      </tbody>
    </table>
  @endif

@else
  @php
    $t = $calc['totais'];
    $linhas = $calc['linhas'];
    $perdasTotal = (float) $perdas->sum('quantidade');
    $disp = ($t['produzindo'] + $t['parada']) > 0 ? $t['produzindo'] / ($t['produzindo'] + $t['parada']) : null;
    $perf = CalculadoraOee::performancePelaMeta($t['pecas'], $t['pecasNaMeta']);
    $qual = CalculadoraOee::qualidadePelasPerdas($t['pecasTodas'], $perdasTotal);
    $tipoItem = DetalheCalculoMaquina::tipoDoItem($item);
  @endphp

  @if ($tipoItem || $item === 'legenda')
    {{-- ===== Tempo de um tipo de legenda (ou de uma legenda) ===== --}}
    @php $sel = array_values(array_filter($linhas, fn ($l) => $item === 'legenda' ? (int) $l['legenda']->id === (int) $legendaId : $l['tipo'] === $tipoItem)); @endphp
    @php $soma = array_sum(array_column($sel, 'segundos')); @endphp
    <div class="dc-conta">
      <p>Soma do tempo de cada apontamento real
        @if ($item === 'legenda')desta legenda @else com legenda do tipo <strong>{{ \App\Models\Legenda::TIPOS[$tipoItem] }}</strong>@endif
        em {{ mb_strtolower($periodo->rotulo()) }}. Apontamento que começa antes ou termina depois do período é cortado nele;
        o que está em aberto conta até agora. Legendas com "Exibir em dashboards" = Não ficam de fora (a Timeline mostra todas).</p>
      <p><strong class="dc-resultado">{{ $tempo($soma) }}</strong> em {{ count($sel) }} {{ count($sel) === 1 ? 'apontamento' : 'apontamentos' }}</p>
    </div>
    @include('dashboard._detalhe-linhas', ['linhas' => $sel, 'colunas' => 'tempo'])

  @elseif ($item === 'disponibilidade')
    <div class="dc-partes">
      <div {!! 'data-detalhe-url="'.e($url('produzindo')).'" role="button" tabindex="0"' !!}><span>Tempo produzindo</span><strong>{{ $tempo($t['produzindo']) }}</strong></div>
      <div {!! 'data-detalhe-url="'.e($url('parada')).'" role="button" tabindex="0"' !!}><span>Paradas não planejadas</span><strong>{{ $tempo($t['parada']) }}</strong></div>
      <div {!! 'data-detalhe-url="'.e($url('planejada')).'" role="button" tabindex="0"' !!}><span>Paradas planejadas (não contam)</span><strong>{{ $tempo($t['planejada']) }}</strong></div>
      <div {!! 'data-detalhe-url="'.e($url('desligada')).'" role="button" tabindex="0"' !!}><span>Fora de turno (não conta)</span><strong>{{ $tempo($t['desligada']) }}</strong></div>
    </div>
    <div class="dc-conta">
      <p><strong>Disponibilidade = tempo produzindo ÷ (tempo produzindo + paradas não planejadas)</strong>. Paradas planejadas e
        fora de turno não entram (não são perda de disponibilidade).</p>
      <p>{{ $tempo($t['produzindo']) }} ÷ ({{ $tempo($t['produzindo']) }} + {{ $tempo($t['parada']) }}) =
        <strong class="dc-resultado">{{ Formato::pct($disp) }}</strong></p>
    </div>
    <p class="suave">Toque num dos quadros acima para ver os apontamentos de cada tempo.</p>

  @elseif (in_array($item, ['performance', 'pecas_meta'], true))
    @php $comMeta = array_values(array_filter($linhas, fn ($l) => $l['contaNaPerformance'])); @endphp
    @php $semMeta = array_values(array_filter($linhas, fn ($l) => ! $l['contaNaPerformance'] && $l['tipo'] === 'produzindo')); @endphp
    @php $parada = array_values(array_filter($linhas, fn ($l) => $l['tipo'] !== 'produzindo' && $l['pecasBloco'] > 0)); @endphp
    <div class="dc-partes">
      <div><span>Peças do IoT (produzindo, OPs com meta)</span><strong>{{ Formato::inteiro(round($t['pecas'])) }}</strong></div>
      <div><span>Peças na meta</span><strong>{{ $t['pecasNaMeta'] > 0 ? Formato::inteiro(round($t['pecasNaMeta'])) : '—' }}</strong></div>
      <div><span>Performance</span><strong>{{ $perf === null ? '—' : Formato::pct($perf) }}</strong></div>
    </div>
    <div class="dc-conta">
      @if ($item === 'performance')
        <p><strong>Performance = peças contadas pelo IoT ÷ peças na meta</strong>, só enquanto a máquina trabalha: nos trechos
          com legenda do tipo <strong>Produzindo</strong> cuja OP tem meta. Parada não entra aqui — ela pesa só na disponibilidade.</p>
        <p>{{ Formato::inteiro(round($t['pecas'])) }} ÷ {{ Formato::inteiro(round($t['pecasNaMeta'])) }} = <strong class="dc-resultado">{{ $perf === null ? 'sem meta' : Formato::pct($perf) }}</strong>
          @if ($perf !== null && $perf > 1)<small class="suave">(acima de 100%: no OEE ela entra limitada a 100%)</small>@endif</p>
      @endif
      <p><strong>Peças na meta</strong> de cada apontamento produzindo = meta da OP em peças por minuto (item MO da estrutura, a
        vigente na época do apontamento) × minutos produzindo dele dentro do período. <strong>Peças do IoT</strong> = peças do
        mesmo apontamento produzindo (ciclos do contador × cavidades ativas do molde) × a parte dele que cai no período
        (quando o apontamento passa do período).</p>
    </div>
    @include('dashboard._detalhe-linhas', ['linhas' => $comMeta, 'colunas' => 'meta'])
    @if ($semMeta)
      <h3>Fora da performance (OP sem meta)</h3>
      <p class="suave">A OP destes apontamentos não tem item MO na estrutura (ou o apontamento está sem OP): sem meta, eles não entram na performance.</p>
      @include('dashboard._detalhe-linhas', ['linhas' => $semMeta, 'colunas' => 'meta', 'fora' => true])
    @endif
    @if ($parada)
      <h3>Fora da performance (peças contadas fora de "Produzindo")</h3>
      <p class="suave">Peças que o IoT contou em trechos de parada (ex.: ciclo lento que caiu numa parada): não entram na
        performance. Elas continuam na contagem de peças e na qualidade.</p>
      @include('dashboard._detalhe-linhas', ['linhas' => $parada, 'colunas' => 'meta', 'fora' => true])
    @endif

  @elseif ($item === 'pecas')
    @php $comPecas = array_values(array_filter($linhas, fn ($l) => $l['pecasBloco'] > 0 || $l['pecasApontamento'] > 0)); @endphp
    <div class="dc-conta">
      <p><strong>Peças (IoT)</strong> = soma das peças de cada apontamento real no período. As peças de um apontamento são os
        ciclos do contador × as cavidades ativas do molde da OP (sem molde = 1), congeladas no apontamento. Quando o apontamento
        começa antes ou termina depois do período, conta só a parte dele dentro do período (proporcional ao tempo). Inclui as
        peças perdidas (elas saem na qualidade).</p>
      <p><strong class="dc-resultado">{{ Formato::inteiro(round($t['pecasTodas'])) }} peças</strong></p>
    </div>
    @include('dashboard._detalhe-linhas', ['linhas' => $comPecas, 'colunas' => 'pecas'])

  @elseif (in_array($item, ['perdas', 'qualidade', 'pecas_boas'], true))
    <div class="dc-partes">
      <div {!! 'data-detalhe-url="'.e($url('pecas')).'" role="button" tabindex="0"' !!}><span>Peças do IoT</span><strong>{{ Formato::inteiro(round($t['pecasTodas'])) }}</strong></div>
      <div><span>Perdas apontadas</span><strong>{{ Formato::quantidade($perdasTotal) }}</strong></div>
      <div><span>Peças boas</span><strong>{{ Formato::inteiro(max(0, round($t['pecasTodas'] - $perdasTotal))) }}</strong></div>
      <div><span>Qualidade</span><strong>{{ $qual === null ? '—' : Formato::pct($qual) }}</strong></div>
    </div>
    <div class="dc-conta">
      @if ($item === 'qualidade')
        <p><strong>Qualidade = (peças do IoT − perdas apontadas) ÷ peças do IoT</strong> (o contador do IoT conta também as peças perdidas).</p>
        <p>({{ Formato::inteiro(round($t['pecasTodas'])) }} − {{ Formato::quantidade($perdasTotal) }}) ÷ {{ Formato::inteiro(round($t['pecasTodas'])) }} =
          <strong class="dc-resultado">{{ $qual === null ? 'sem peças' : Formato::pct($qual) }}</strong></p>
      @elseif ($item === 'pecas_boas')
        <p><strong>Peças boas = peças do IoT − perdas apontadas</strong> = {{ Formato::inteiro(round($t['pecasTodas'])) }} − {{ Formato::quantidade($perdasTotal) }}
          = <strong class="dc-resultado">{{ Formato::inteiro(max(0, round($t['pecasTodas'] - $perdasTotal))) }}</strong></p>
      @endif
      <p><strong>Perdas</strong>: as apontadas (aba "Apontamento de perdas" da OP ou o app) com esta máquina e com o dia dentro do
        período; as excluídas não contam.</p>
    </div>
    <h3>Perdas apontadas</h3>
    <div class="rolagem" tabindex="0" role="region" aria-label="Perdas apontadas">
    <table class="tabela dc-tabela">
      <thead><tr><th>Dia</th><th>Turno</th><th>OP</th><th class="num">Quantidade</th><th class="num">Peso (kg)</th><th>Origem</th><th>Defeito</th><th>Lançada em</th></tr></thead>
      <tbody>
      @forelse ($perdas as $p)
        <tr>
          <td>{{ \Carbon\Carbon::parse($p->dia)->format('d/m/Y') }}</td>
          <td>{{ $p->turno ? 'T'.$p->turno : '—' }}</td>
          <td>@if ($p->ordemProducao)@include('partials.link-op', ['op' => $p->ordemProducao])@else — @endif</td>
          <td class="num">{{ Formato::quantidade($p->quantidade) }}</td>
          <td class="num">{{ $p->peso !== null ? Formato::quantidade($p->peso) : '—' }}</td>
          <td>{{ $p->origem ?: '—' }}</td>
          <td>{{ $p->rotuloDefeito() ?? ($p->observacao ?: '') }}</td>
          <td>@dataHora($p->criado_em)</td>
        </tr>
      @empty
        <tr><td colspan="8" class="suave">Nenhuma perda apontada para esta máquina no período.</td></tr>
      @endforelse
      </tbody>
      <tfoot><tr><td colspan="3">Total</td><td class="num">{{ Formato::quantidade($perdasTotal) }}</td><td colspan="4"></td></tr></tfoot>
    </table>
    </div>

  @elseif ($item === 'oee')
    @php $oee = CalculadoraOee::oeeIot($disp, $perf, $qual); @endphp
    <div class="dc-partes">
      <div {!! 'data-detalhe-url="'.e($url('disponibilidade')).'" role="button" tabindex="0"' !!}><span>Disponibilidade (D)</span><strong>{{ Formato::pct($disp) }}</strong></div>
      <div {!! 'data-detalhe-url="'.e($url('performance')).'" role="button" tabindex="0"' !!}><span>Performance (P)</span><strong>{{ $perf === null ? '—' : Formato::pct($perf) }}</strong></div>
      <div {!! 'data-detalhe-url="'.e($url('qualidade')).'" role="button" tabindex="0"' !!}><span>Qualidade (Q)</span><strong>{{ $qual === null ? '—' : Formato::pct($qual) }}</strong></div>
    </div>
    <div class="dc-conta">
      <p><strong>OEE (IoT) = D × P × Q</strong>, com a performance limitada a 100% (produzir acima da meta não compensa paradas).</p>
      <p>{{ Formato::pct($disp) }} × {{ $perf === null ? '—' : Formato::pct(min($perf, 1)) }} × {{ $qual === null ? '—' : Formato::pct($qual) }} =
        <strong class="dc-resultado">{{ $oee === null ? 'sem OEE' : Formato::pct($oee) }}</strong></p>
      @if ($oee === null)
        <p class="suave">Sem OEE: falta {{ $disp === null ? 'apontamento produzindo ou parado' : ($perf === null ? 'a meta (OPs do período sem item MO na estrutura)' : 'peças do IoT') }}.</p>
      @endif
    </div>
    <p class="suave">Toque em D, P ou Q para ver os registros de cada parte.</p>
  @endif
@endif
</div>
