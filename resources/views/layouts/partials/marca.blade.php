{{-- Topo das páginas (pedido do usuário em 11/12/2026): sem o logotipo branco da Alumbra; ao lado do botão do menu, o
     MÓDULO da página ("Módulo Ordens de Serviço", regra única App\Support\ModuloAtual). Sem o menu lateral (visitante
     ou usuário sem perfil) a marca INTRANET aparece aqui, já que não há o alto do menu. --}}
@php($tituloModulo = \App\Support\ModuloAtual::titulo())
@if (! empty($comMarca))
  <a class="topo-marca" href="{{ route('inicio') }}" title="{{ config('oee.nome') }}">
    <img src="{{ asset('oee/img/alumbra-icone.svg') }}" alt="" width="30" height="30">
    <span><strong>{{ config('oee.sigla') }}</strong><small>Alumbra</small></span>
  </a>
@endif
@if ($tituloModulo)
  @if (! empty($comMarca))<span class="topo-divisor" aria-hidden="true"></span>@endif
  <span class="topo-sistema"><strong>{{ $tituloModulo }}</strong></span>
@endif
