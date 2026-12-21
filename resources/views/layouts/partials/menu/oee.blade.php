{{-- Módulo OEE (pedido do usuário em 21/12/2026): os antigos blocos Dashboards e Produção viraram UM bloco, com os
     submódulos Dashboards, Produção, Relatórios e Cadastros. Só a ORGANIZAÇÃO do menu mudou: as mesmas páginas, rotas,
     endereços e permissões de antes (cada link só aparece para quem já podia abrir a tela; submódulo sem nenhum link
     some). Regra de qual página é de qual submódulo: App\Support\MenuOee. --}}
@php($submodulosOee = \App\Support\MenuOee::submodulos($u))
@if ($submodulosOee)
  <div class="menu-bloco" data-bloco="oee" @if (\App\Support\ModuloAtual::eh('oee')) data-modulo-atual @endif>
    @include('layouts.partials.menu-secao', ['titulo' => 'OEE'])
    <div class="menu-itens">
      @foreach ($submodulosOee as $sub)
        <p class="menu-subsecao" role="presentation">{{ $sub['titulo'] }}</p>
        @foreach ($sub['itens'] as $item)
          @include('layouts.partials.menu-link', $item)
        @endforeach
      @endforeach
    </div>
  </div>
@endif
