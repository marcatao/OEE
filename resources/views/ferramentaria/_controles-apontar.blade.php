{{-- Componente da Ferramentaria no Apontar horas (17/12/2026): imagem, prioridade (seletor só para os Gestores e o
     Administrador de Ferramentaria), status e os LOTES de peças com Parar/Retomar, Dividir lote e OK (o OK só vale quando
     ninguém mais estiver apontando no lote). O lote escolhido (START/OK do painel ou o do apontamento rodando) fica em
     destaque. Regras: ComponentesFerramentaria e LotesFerramentaria. Variáveis: $item, $prioridades (lista ou []),
     $mantenedorId, $loteId (opcional). Com ?ok=1 (botão OK do Painel TV) o quadro do OK do lote abre sozinho. --}}
@use('App\Services\Ferramentaria\ComponentesFerramentaria')
@php($mexe = ComponentesFerramentaria::podeMexer(auth()->user(), $item))
@php($pct = $item->percentual())
@php([$feitas, $totalPecas] = $item->etapasPecas())
<div class="ferr-ap-controles" id="componente-{{ $item->id }}" @if (! empty($loteId)) data-lote-foco="{{ $loteId }}" @endif @if (request()->boolean('ok')) data-abrir-ok @endif>
  <div class="ferr-ap-cab">
    @if ($item->imagem_caminho)<img src="{{ route('ferramentaria.componentes.imagem', $item->id) }}" alt="" class="ferr-miniatura" loading="lazy" data-ampliar>@endif
    <div>
      <h3>Componente — <u>{{ $item->nome() }}</u> <span class="etiqueta">P{{ $item->prioridade }}</span> <span class="etiqueta">{{ $item->quantidade }} peça(s)</span></h3>
      <ol class="ferr-roteiro" aria-label="Roteiro">
        @foreach ($item->etapas as $e)<li @class(['feito' => $e->concluida_em])>{{ $e->concluida_em ? '✓ ' : '' }}{{ $e->etapa?->nome }}</li>@endforeach
      </ol>
      <div class="ferr-status"><strong>STATUS</strong>
        <span class="ferr-barra" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="Andamento"><b style="width:{{ $pct }}%"></b></span>
        <strong>{{ $pct }}%</strong> <small class="suave">({{ $feitas }} de {{ $totalPecas }} etapas-peça)</small></div>
    </div>
  </div>
  <ul class="ferr-lotes" aria-label="Lotes de peças">
    @foreach ($item->lotes as $lote)
      @include('ferramentaria._lote', ['lote' => $lote, 'item' => $item, 'mexe' => $mexe, 'voltar' => 'apontar', 'mantenedorId' => $mantenedorId, 'comApontar' => false])
    @endforeach
  </ul>
  @if ($prioridades)
    <form method="post" action="{{ route('ferramentaria.componentes.prioridade', $item->id) }}" class="ferr-controle ferr-ap-prioridade">@csrf
      <input type="hidden" name="voltar" value="apontar"><input type="hidden" name="mantenedor_id" value="{{ $mantenedorId }}">
      <label>Prioridade <select name="prioridade" data-enviar-ao-mudar>
        @foreach ($prioridades as $n => $ocupada)<option value="{{ $n }}" @selected((int) $item->prioridade === $n)>{{ $n }}{{ (int) $item->prioridade === $n ? ' — este' : ($ocupada ? ' — em uso' : '') }}</option>@endforeach
      </select></label></form>
  @endif
  @if ($mexe)<p class="suave ferr-ap-dica">OK conclui a etapa atual para as peças do lote e manda para a próxima do roteiro; só vale quando ninguém mais estiver apontando nele.</p>@endif
</div>
<script>
  (function () {
    var bloco = document.getElementById('componente-{{ $item->id }}');
    bloco.querySelectorAll('select[data-enviar-ao-mudar]').forEach(function (s) {
      s.addEventListener('change', function () { s.form.requestSubmit ? s.form.requestSubmit() : s.form.submit(); });
    });
    var foco = bloco.dataset.loteFoco && document.getElementById('lote-' + bloco.dataset.loteFoco);
    if (foco) foco.classList.add('ferr-lote-foco');
    // OK do Painel TV: abre direto o quadro do OK do lote.
    var dlg = foco && bloco.hasAttribute('data-abrir-ok') && document.getElementById('ok-' + bloco.dataset.loteFoco);
    if (dlg && typeof dlg.showModal === 'function') dlg.showModal();
  })();
</script>
