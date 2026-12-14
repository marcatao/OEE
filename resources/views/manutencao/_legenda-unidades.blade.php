{{-- Aba "Todas" das listas de SS/OS (14/12/2026): cada linha tem o fundo da unidade; esta é a legenda das cores.
     Variáveis: $atual (aba escolhida), $unidades. --}}
@if ($atual === \App\Support\UnidadePadraoTela::TODAS && count($unidades) > 1)
  <p class="legenda-unidades" aria-hidden="true">Cores das linhas:
    @foreach ($unidades as $un)<span><i class="linha-unidade-{{ $un }}"></i>{{ config('oee.unidades')[$un] ?? $un }}</span>@endforeach
  </p>
@endif
