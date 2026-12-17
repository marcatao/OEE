{{-- Bloco "Componentes" da OS da Ferramentaria (no lugar do box comum). Cada componente: imagem, quantidade, prioridade,
     roteiro, STATUS (Σ etapas concluídas por peça ÷ peças × etapas do roteiro) e os LOTES de peças (17/12/2026: "2 pç —
     CNC ACABAMENTO — Andamento", com Parar/Retomar, Dividir lote e OK para quem executa a OS). Prioridade: só os Gestores
     e o Administrador de Ferramentaria; o mantenedor só vê. Regras: ComponentesFerramentaria e LotesFerramentaria (toda
     mudança vai para o histórico). Variáveis: $os. --}}
@use('App\Services\Ferramentaria\ComponentesFerramentaria')
@php($itensFerr = ComponentesFerramentaria::daOs($os))
@php($prioridadesFerr = null)
<section class="cartao os-quadro" id="componentes">
  <div class="titulo-com-acao">
    <h2>Componentes <span class="suave">· {{ $itensFerr->count() }}</span></h2>
    @if (\App\Support\AcessoFerramentaria::pode(auth()->user(), 'ferr_painel'))<a class="botao secundario pequeno" href="{{ route('ferramentaria.painel') }}" target="_blank" rel="noopener">Painel TV</a>@endif
  </div>
  @if ($os->prazo_entrega)<p class="suave">Prazo de entrega: <strong>{{ $os->prazo_entrega->format('d/m/Y') }}</strong></p>@endif
  <div class="ferr-os-lista">
  @foreach ($itensFerr as $item)
    @php($pct = $item->percentual())
    @php([$feitas, $totalPecas] = $item->etapasPecas())
    @php($mexe = ComponentesFerramentaria::podeMexer(auth()->user(), $item))
    @php($mudaPrioridade = ComponentesFerramentaria::podeMudarPrioridade(auth()->user(), $item))
    @if ($mudaPrioridade && $prioridadesFerr === null)@php($prioridadesFerr = app(ComponentesFerramentaria::class)->listaPrioridades())@endif
    <article @class(['ferr-os-comp', 'ferr-parado' => ! $item->concluido_em && $item->parado(), 'ferr-concluido' => $item->concluido_em])>
      <div class="ferr-os-imagem">
        @if ($item->imagem_caminho)<img src="{{ route('ferramentaria.componentes.imagem', $item->id) }}" alt="Imagem de {{ $item->nome() }}" loading="lazy" data-ampliar>
        @else<span class="ferr-sem-imagem">sem imagem</span>@endif
      </div>
      <div class="ferr-os-dados">
        <h3><u>{{ $item->nome() }}</u> <small class="suave">{{ $item->componente?->codigo }}</small></h3>
        <p class="ferr-etiquetas"><span class="etiqueta">Prioridade {{ $item->prioridade }}</span> <span class="etiqueta">{{ $item->quantidade }} peça(s)</span>
          @if ($item->concluido_em)<span class="etiqueta sinc-sucesso">Concluído</span>@endif</p>
        <ol class="ferr-roteiro" aria-label="Roteiro">
          @foreach ($item->etapas as $e)
            <li @class(['feito' => $e->concluida_em]) title="{{ $e->concluida_em ? 'Todas as peças concluíram' : '' }}">{{ $e->concluida_em ? '✓ ' : '' }}{{ $e->etapa?->nome }}</li>
          @endforeach
        </ol>
        <div class="ferr-status"><strong>STATUS</strong>
          <span class="ferr-barra" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="Andamento"><b style="width:{{ $pct }}%"></b></span>
          <strong>{{ $pct }}%</strong> <small class="suave">({{ $feitas }} de {{ $totalPecas }} etapas-peça)</small></div>
        <ul class="ferr-lotes" aria-label="Lotes de peças de {{ $item->nome() }}">
          @foreach ($item->lotes as $lote)
            @include('ferramentaria._lote', ['lote' => $lote, 'item' => $item, 'mexe' => $mexe, 'voltar' => 'os'])
          @endforeach
        </ul>
      </div>
      <div class="ferr-os-controles">
        @if ($mudaPrioridade)
          <form method="post" action="{{ route('ferramentaria.componentes.prioridade', $item->id) }}" class="ferr-controle">@csrf
            <label>Prioridade <select name="prioridade" data-enviar-ao-mudar>
              @foreach ($prioridadesFerr as $n => $ocupada)<option value="{{ $n }}" @selected((int) $item->prioridade === $n)>{{ $n }}{{ (int) $item->prioridade === $n ? ' — este' : ($ocupada ? ' — em uso' : '') }}</option>@endforeach
            </select></label><noscript><button class="botao pequeno secundario">Salvar</button></noscript></form>
        @else
          <p><small class="suave">Prioridade</small><br><strong>{{ $item->prioridade }}</strong><br><small class="suave">só os gestores e o administrador mudam</small></p>
        @endif
      </div>
    </article>
  @endforeach
  </div>
</section>
<script>
  // Prioridade grava ao escolher (cada mudança vai para o histórico).
  document.querySelectorAll('#componentes select[data-enviar-ao-mudar]').forEach(function (s) {
    s.addEventListener('change', function () { s.form.requestSubmit ? s.form.requestSubmit() : s.form.submit(); });
  });
</script>
