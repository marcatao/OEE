{{-- Controles do componente da Ferramentaria no Apontar horas (pedido do usuário em 17/12/2026): Estado, Etapa atual,
     Prioridade (só os Gestores) e, sem apontamento rodando, "Concluir etapa" (só conclui se ninguém estiver apontando no
     componente). Regra única: ComponentesFerramentaria. Variáveis: $item, $prioridades (lista ou []), $mantenedorId,
     $comConcluir (opcional: botão próprio de concluir, quando não há apontamento rodando). --}}
@use('App\Models\Ferramentaria\ComponenteFerramentaria')
@use('App\Services\Ferramentaria\ComponentesFerramentaria')
@php($mexe = ComponentesFerramentaria::podeMexer(auth()->user(), $item))
@php($pct = $item->percentual())
<div class="ferr-ap-controles" id="componente-{{ $item->id }}">
  <div class="ferr-ap-cab">
    @if ($item->imagem_caminho)<img src="{{ route('ferramentaria.componentes.imagem', $item->id) }}" alt="" class="ferr-miniatura" loading="lazy" data-ampliar>@endif
    <div>
      <h3>Componente — <u>{{ $item->nome() }}</u> <span class="etiqueta">P{{ $item->prioridade }}</span> <span class="etiqueta">{{ $item->quantidade }} peça(s)</span>
        @if ($item->parado())<span class="etiqueta ferr-etq-parado">Parado</span>@endif</h3>
      <ol class="ferr-roteiro" aria-label="Roteiro">
        @foreach ($item->etapas as $e)<li @class(['feito' => $e->concluida_em, 'atual' => ! $item->concluido_em && (int) $e->etapa_id === (int) $item->etapa_atual_id])>{{ $e->concluida_em ? '✓ ' : '' }}{{ $e->etapa?->nome }}</li>@endforeach
      </ol>
      <div class="ferr-status"><strong>STATUS: {{ $item->etapasConcluidas() }} de {{ $item->totalEtapas() }}</strong>
        <span class="ferr-barra" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="Andamento"><b style="width:{{ $pct }}%"></b></span> {{ $pct }}%</div>
    </div>
  </div>
  @if ($mexe && ! $item->concluido_em)
    <div class="ferr-ap-linha">
      <form method="post" action="{{ route('ferramentaria.componentes.estado', $item->id) }}" class="ferr-controle">@csrf
        <input type="hidden" name="voltar" value="apontar"><input type="hidden" name="mantenedor_id" value="{{ $mantenedorId }}">
        <label>Estado <select name="estado" data-enviar-ao-mudar>
          @foreach (ComponenteFerramentaria::ESTADOS as $v => $r)<option value="{{ $v }}" @selected($item->estado === $v)>{{ $r }}</option>@endforeach
        </select></label></form>
      <form method="post" action="{{ route('ferramentaria.componentes.etapa', $item->id) }}" class="ferr-controle">@csrf
        <input type="hidden" name="voltar" value="apontar"><input type="hidden" name="mantenedor_id" value="{{ $mantenedorId }}">
        <label>Etapa atual <select name="etapa_atual_id" data-enviar-ao-mudar>
          @foreach ($item->etapas as $e)<option value="{{ $e->etapa_id }}" @selected((int) $item->etapa_atual_id === (int) $e->etapa_id)>{{ $e->etapa?->nome }}{{ $e->concluida_em ? ' (concluída)' : '' }}</option>@endforeach
        </select></label></form>
      @if ($prioridades)
        <form method="post" action="{{ route('ferramentaria.componentes.prioridade', $item->id) }}" class="ferr-controle">@csrf
          <input type="hidden" name="voltar" value="apontar"><input type="hidden" name="mantenedor_id" value="{{ $mantenedorId }}">
          <label>Prioridade <select name="prioridade" data-enviar-ao-mudar>
            @foreach ($prioridades as $n => $ocupada)<option value="{{ $n }}" @selected((int) $item->prioridade === $n)>{{ $n }}{{ (int) $item->prioridade === $n ? ' — este' : ($ocupada ? ' — em uso' : '') }}</option>@endforeach
          </select></label></form>
      @endif
      @if ($comConcluir ?? false)
        <form method="post" action="{{ route('ferramentaria.componentes.concluir-etapa', $item->id) }}" class="ferr-controle"
              onsubmit="return confirm('Concluir a etapa {{ e($item->etapaAtual?->nome) }} de {{ e($item->nome()) }}?')">@csrf
          <input type="hidden" name="voltar" value="apontar"><input type="hidden" name="mantenedor_id" value="{{ $mantenedorId }}">
          <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'check']) Concluir etapa {{ $item->etapaAtual?->nome }}</button></form>
      @endif
    </div>
    <p class="suave ferr-ap-dica">"Concluir etapa" só funciona quando ninguém mais estiver apontando neste componente; depois ele vai para a próxima etapa marcada.</p>
  @endif
</div>
<script>
  document.querySelectorAll('#componente-{{ $item->id }} select[data-enviar-ao-mudar]').forEach(function (s) {
    s.addEventListener('change', function () { s.form.requestSubmit ? s.form.requestSubmit() : s.form.submit(); });
  });
</script>
