{{-- Blocos ORDENS DE SERVIÇO, MANUTENÇÃO, FERRAMENTARIA e TECNOLOGIA (18/12/2026): itens pela regra única
     App\Support\MenuOrdensServico (mesmas páginas e permissões; nos blocos de unidade a página abre filtrada).
     Parâmetro: $bloco. --}}
@php($itensBloco = \App\Support\MenuOrdensServico::itens($u, $bloco))
@if ($itensBloco)
  <div class="menu-bloco" data-bloco="{{ $bloco }}" @if (\App\Support\ModuloAtual::eh($bloco)) data-modulo-atual @endif>
    @include('layouts.partials.menu-secao', ['titulo' => \App\Support\MenuOrdensServico::BLOCOS[$bloco]['titulo']])
    <div class="menu-itens">
      @foreach ($itensBloco as $item)
        @include('layouts.partials.menu-link', $item)
      @endforeach
    </div>
  </div>
@endif
