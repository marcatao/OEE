{{-- Histórico do atendimento (contato ou currículo) + anotação. Parâmetros: eventos, rotaNota, recebidoEm, aviso (texto ou null). --}}
<section class="cartao" id="historico" aria-labelledby="wm-historico-titulo">
  <h2 id="wm-historico-titulo">Histórico</h2>
  <form method="post" action="{{ $rotaNota }}" class="wm-nota">
    @csrf
    <textarea id="wm-nota-texto" name="texto" aria-label="Anotação interna" rows="2" maxlength="2000" required data-rotulo="Anotação"
              placeholder="Anotação interna (só a equipe vê): ligação feita, encaminhado para…"></textarea>
    <button class="botao secundario" type="submit">Anotar</button>
  </form>
  <ol class="wm-linha-tempo">
    @foreach ($eventos as $ev)
      <li class="wm-evento wm-evento-{{ $ev->tipo }}">
        <span class="wm-evento-ponto" aria-hidden="true"></span>
        <div>
          <p class="wm-evento-topo"><strong>{{ \App\Models\Site\EventoSite::TIPOS[$ev->tipo] ?? $ev->tipo }}</strong>
            <span class="suave">· {{ $ev->usuario?->nome ?? 'Automático' }} · @dataHora($ev->criado_em)</span></p>
          @if ($ev->texto)<div class="wm-evento-texto">{!! nl2br(e($ev->texto)) !!}</div>@endif
        </div>
      </li>
    @endforeach
    <li class="wm-evento wm-evento-recebido">
      <span class="wm-evento-ponto" aria-hidden="true"></span>
      <div><p class="wm-evento-topo"><strong>Recebido pelo site</strong> <span class="suave">· @dataHora($recebidoEm)</span></p>
        @if ($aviso)<div class="wm-evento-texto suave">{{ $aviso }}</div>@endif</div>
    </li>
  </ol>
</section>
