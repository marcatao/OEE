{{-- Área que atualiza a cada 30 s (?parcial=1): cards e tabela. --}}
@php($h = \App\Services\Manutencao\ApontamentosTempoReal::class)
<div class="tr-cards" data-tr-n="{{ $ao_vivo }}">
  <div class="cartao tr-card"><small>Total de apontamentos</small><strong>{{ $cards['total'] }} {{ $com_periodo ? 'no período' : 'hoje' }}</strong></div>
  <div class="cartao tr-card"><small>Ativos agora</small><strong>{{ $cards['ativos'] }} {{ $cards['ativos'] === 1 ? 'colaborador' : 'colaboradores' }} @if ($cards['ativos'])<span class="tr-ponto" aria-hidden="true"></span>@endif</strong></div>
  <div class="cartao tr-card"><small>Horas acumuladas {{ $com_periodo ? 'no período' : 'hoje' }}</small><strong>{{ $h::hhmm($cards['minutos']) }} h</strong></div>
  <div class="cartao tr-card"><small>Média por OS</small><strong>{{ intdiv($cards['media_os'], 60) }} h {{ str_pad((string) ($cards['media_os'] % 60), 2, '0', STR_PAD_LEFT) }} min</strong></div>
</div>

<section class="cartao tr-tabela-cartao">
  <h2>Colaboradores em Atividade</h2>
  <p class="suave">{{ $com_periodo ? 'Apontamentos ativos e finalizados no período' : 'Quem está apontando agora (informe o período para ver também os finalizados)' }}</p>
  <div class="rolagem" tabindex="0" role="region" aria-label="Colaboradores em atividade">
    <table class="tabela tr-tabela">
      <thead><tr><th>Colaborador</th><th>Dia trabalhado</th><th>Hora inicial / tempo decorrido</th><th>Centro de custo</th><th>Descrição da OS</th><th>Área executante</th></tr></thead>
      <tbody>
        @forelse ($linhas as $l)
          <tr>
            <td data-rotulo="Colaborador"><div class="tr-pessoa">
              @if ($l['usuario'])@include('partials.avatar', ['usuario' => $l['usuario']])@else<span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($l['nome'], 0, 1)) }}</span>@endif
              <div><strong>{{ $l['nome'] }}</strong>@if ($l['matricula'])<small>Matrícula: #{{ $l['matricula'] }}</small>@endif</div>
            </div></td>
            <td data-rotulo="Dia trabalhado">{{ $l['dia'] }}@if ($l['eh_hoje']) • Hoje @endif</td>
            <td data-rotulo="Hora inicial / tempo decorrido"><span class="tr-hora">{{ $l['hora'] }}</span>
              @if ($l['rodando'])
                <span class="tr-cron" data-tr-inicio="{{ $l['inicio_ts'] }}"><span class="tr-ponto" aria-hidden="true"></span><span data-tr-cron-texto>{{ $l['decorrido'] }}</span></span>
              @else
                <span class="tr-cron tr-cron-fim" title="Finalizado">{{ $l['decorrido'] }} · finalizado</span>
              @endif
            </td>
            <td data-rotulo="Centro de custo">{{ $l['cc'] }}</td>
            <td data-rotulo="Descrição da OS">
              @if ($l['os'])<a class="tr-os" href="{{ route('os.ordens.show', $l['os']->id) }}">{{ $l['os']->numeroFormatado() }}</a>@endif
              <div class="tr-desc">{{ \Illuminate\Support\Str::limit($l['descricao'], 90) }}</div>
            </td>
            <td data-rotulo="Área executante">@if ($l['area'])<span class="tr-area tr-area-{{ $l['area_unidade'] }}">{{ $l['area'] }}</span>@else — @endif</td>
          </tr>
        @empty
          <tr><td colspan="6" class="suave">{{ $com_periodo ? 'Nenhum apontamento no período.' : 'Ninguém está apontando agora.' }}</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
  <div class="tr-rodape">
    <span class="suave">Exibindo {{ $apontamentos->count() }} de {{ $apontamentos->total() }} {{ $apontamentos->total() === 1 ? 'apontamento' : 'apontamentos' }}</span>
    {{ $apontamentos->links('partials.paginacao') }}
  </div>
</section>
