{{-- Tour de boas-vindas (12/12/2026; regra em App\Services\BoasVindas\TourBoasVindas, tela em public/oee/js/boas-vindas.js). --}}
@php($tour = app(\App\Services\BoasVindas\TourBoasVindas::class))
@if (auth()->check() && $tour->deveMostrar(auth()->user(), request()))
  <div data-boas-vindas data-concluir="{{ route('boas-vindas.concluir') }}" data-csrf="{{ csrf_token() }}" hidden>
    <script type="application/json">@json($tour->passos(auth()->user()))</script>
  </div>
  <script src="{{ asset('oee/js/boas-vindas.js') }}?v={{ @filemtime(public_path('oee/js/boas-vindas.js')) }}" defer></script>
@endif
