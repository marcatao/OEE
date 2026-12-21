{{-- Reconhecer / encerrar um incidente aberto (parâmetro: $i). --}}
@if ($i->aberto())
  <div class="mon-acoes">
    @unless ($i->reconhecido_em)
      <form method="post" action="{{ route('admin.monitor-apis.incidentes.reconhecer', $i) }}">@csrf
        <button class="botao pequeno secundario" type="submit">Reconhecer</button></form>
    @endunless
    <details class="api-suspender">
      <summary class="botao pequeno">Encerrar</summary>
      <form method="post" action="{{ route('admin.monitor-apis.incidentes.encerrar', $i) }}" class="api-suspender-form">@csrf
        <label>Nota (o que foi feito)<textarea name="nota" rows="2" maxlength="2000"></textarea></label>
        <button class="botao pequeno" type="submit">Encerrar incidente</button>
      </form>
    </details>
  </div>
@endif
