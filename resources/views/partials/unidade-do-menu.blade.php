{{-- Tela aberta pelo bloco de uma unidade no menu (Manutenção, Ferramentaria, Tecnologia; 18/12/2026): mostra o filtro
     de unidade aplicado e "Ver todas". Parâmetros: $unidadeMenu ('' = sem filtro), $rota e, opcional, $manter. --}}
@if (($unidadeMenu ?? '') !== '')
  <p class="unidade-menu">Unidade: <strong>{{ config('oee.unidades')[$unidadeMenu] ?? $unidadeMenu }}</strong>
    <a href="{{ route($rota, $manter ?? []) }}">Ver todas as minhas unidades</a></p>
@endif
