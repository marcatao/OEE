{{-- Foto do aniversariante (do login ligado) ou as iniciais num círculo colorido. Parâmetros: $a (Aniversariante), $classe. --}}
@php($temFoto = $a->usuario && $a->usuario->foto)
<span class="aniv-avatar aniv-cor-{{ ($a->id % 6) + 1 }} {{ $classe ?? '' }}" aria-hidden="true">
  @if ($temFoto)
    <img src="{{ route('aniversariantes.foto', $a) }}" alt="" loading="lazy" decoding="async">
  @else
    <span>{{ $a->iniciais() }}</span>
  @endif
</span>
