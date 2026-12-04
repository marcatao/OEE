{{-- Quem curtiu e quem viu uma postagem (só o autor e os moderadores). --}}
<div class="integra-audiencia">
  <section>
    <h3>Curtiram ({{ number_format($curtidas->count(), 0, ',', '.') }})</h3>
    @if ($curtidas->isEmpty())
      <p class="suave">Ninguém curtiu ainda.</p>
    @else
      <ul>
        @foreach ($curtidas as $c)
          <li>{{ $c->usuario?->nome ?? 'Pessoa não identificada' }} <small class="suave">@dataHora($c->DT_CURTIU)</small></li>
        @endforeach
      </ul>
    @endif
  </section>
  <section>
    <h3>Viram ({{ number_format($vistas->count(), 0, ',', '.') }})</h3>
    @if ($vistas->isEmpty())
      <p class="suave">Ninguém viu ainda.</p>
    @else
      <ul>
        @foreach ($vistas as $v)
          <li>{{ $v->usuario?->nome ?? 'Pessoa não identificada' }} <small class="suave">@dataHora($v->DT_VISUALIZACAO)</small></li>
        @endforeach
      </ul>
    @endif
  </section>
</div>
