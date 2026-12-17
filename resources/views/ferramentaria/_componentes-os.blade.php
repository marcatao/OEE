{{-- Bloco "Componentes" da OS da Ferramentaria (pedido do usuário em 17/12/2026; no lugar do box comum). Cada componente:
     imagem, quantidade, prioridade, etapas marcadas (roteiro), ESTADO (Andamento/Parado), ETAPA ATUAL (manual entre as
     marcadas) e STATUS "X de Y" + %. Estado e etapa: quem executa a OS; prioridade: os Gestores. Regra única:
     App\Services\Ferramentaria\ComponentesFerramentaria (toda mudança vai para o histórico). Variáveis: $os. --}}
@use('App\Services\Ferramentaria\ComponentesFerramentaria')
@use('App\Models\Ferramentaria\ComponenteFerramentaria')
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
    @php($mexe = ComponentesFerramentaria::podeMexer(auth()->user(), $item))
    @php($mudaPrioridade = ComponentesFerramentaria::podeMudarPrioridade(auth()->user(), $item))
    @if ($mudaPrioridade && $prioridadesFerr === null)@php($prioridadesFerr = app(ComponentesFerramentaria::class)->listaPrioridades())@endif
    <article @class(['ferr-os-comp', 'ferr-parado' => $item->parado(), 'ferr-concluido' => $item->concluido_em])>
      <div class="ferr-os-imagem">
        @if ($item->imagem_caminho)<img src="{{ route('ferramentaria.componentes.imagem', $item->id) }}" alt="Imagem de {{ $item->nome() }}" loading="lazy" data-ampliar>
        @else<span class="ferr-sem-imagem">sem imagem</span>@endif
      </div>
      <div class="ferr-os-dados">
        <h3><u>{{ $item->nome() }}</u> <small class="suave">{{ $item->componente?->codigo }}</small></h3>
        <p class="ferr-etiquetas"><span class="etiqueta">Prioridade {{ $item->prioridade }}</span> <span class="etiqueta">{{ $item->quantidade }} peça(s)</span>
          @if ($item->concluido_em)<span class="etiqueta sinc-sucesso">Concluído</span>@elseif ($item->parado())<span class="etiqueta ferr-etq-parado">Parado</span>@endif</p>
        <ol class="ferr-roteiro" aria-label="Roteiro">
          @foreach ($item->etapas as $e)
            <li @class(['feito' => $e->concluida_em, 'atual' => ! $item->concluido_em && (int) $e->etapa_id === (int) $item->etapa_atual_id])
              title="{{ $e->concluida_em ? 'Concluída por '.($e->concluidaPor?->nome ?? '—').' em '.$e->concluida_em->timezone(config('oee.fuso_exibicao'))->format('d/m/Y H:i') : '' }}">{{ $e->concluida_em ? '✓ ' : '' }}{{ $e->etapa?->nome }}</li>
          @endforeach
        </ol>
        <div class="ferr-status"><strong>STATUS: {{ $item->etapasConcluidas() }} de {{ $item->totalEtapas() }}</strong>
          <span class="ferr-barra" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="Andamento"><b style="width:{{ $pct }}%"></b></span> {{ $pct }}%</div>
      </div>
      <div class="ferr-os-controles">
        @if ($mexe && ! $item->concluido_em)
          <form method="post" action="{{ route('ferramentaria.componentes.estado', $item->id) }}" class="ferr-controle">@csrf
            <label>Estado <select name="estado" data-enviar-ao-mudar>
              @foreach (ComponenteFerramentaria::ESTADOS as $v => $r)<option value="{{ $v }}" @selected($item->estado === $v)>{{ $r }}</option>@endforeach
            </select></label><noscript><button class="botao pequeno secundario">Salvar</button></noscript></form>
          <form method="post" action="{{ route('ferramentaria.componentes.etapa', $item->id) }}" class="ferr-controle">@csrf
            <label>Etapa atual <select name="etapa_atual_id" data-enviar-ao-mudar>
              @foreach ($item->etapas as $e)<option value="{{ $e->etapa_id }}" @selected((int) $item->etapa_atual_id === (int) $e->etapa_id)>{{ $e->etapa?->nome }}{{ $e->concluida_em ? ' (concluída)' : '' }}</option>@endforeach
            </select></label><noscript><button class="botao pequeno secundario">Salvar</button></noscript></form>
        @else
          <p><small class="suave">Estado</small><br><strong>{{ $item->concluido_em ? 'Concluído' : $item->rotuloEstado() }}</strong></p>
          <p><small class="suave">Etapa atual</small><br><strong>{{ $item->concluido_em ? '—' : ($item->etapaAtual?->nome ?? '—') }}</strong></p>
        @endif
        @if ($mudaPrioridade)
          <form method="post" action="{{ route('ferramentaria.componentes.prioridade', $item->id) }}" class="ferr-controle">@csrf
            <label>Prioridade <select name="prioridade" data-enviar-ao-mudar>
              @foreach ($prioridadesFerr as $n => $ocupada)<option value="{{ $n }}" @selected((int) $item->prioridade === $n)>{{ $n }}{{ (int) $item->prioridade === $n ? ' — este' : ($ocupada ? ' — em uso' : '') }}</option>@endforeach
            </select></label><noscript><button class="botao pequeno secundario">Salvar</button></noscript></form>
        @endif
        @if ($mexe && ! $item->concluido_em)
          <a class="botao pequeno" href="{{ route('os.minhas', ['ordem' => $os->id, 'componente' => $item->id]) }}">Apontar horas</a>
        @endif
      </div>
    </article>
  @endforeach
  </div>
</section>
<script>
  // Estado, etapa e prioridade gravam ao escolher (cada mudança vai para o histórico).
  document.querySelectorAll('#componentes select[data-enviar-ao-mudar]').forEach(function (s) {
    s.addEventListener('change', function () { s.form.requestSubmit ? s.form.requestSubmit() : s.form.submit(); });
  });
</script>
