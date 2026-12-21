{{-- Bloco do menu lateral com SUBMÓDULOS (pedido do usuário em 21/12/2026, igual ao módulo OEE): título do bloco e, dentro
     dele, as páginas separadas por tipo (Dashboards, Chamados, Relatórios, Cadastros…). Parâmetros: $bloco (data-bloco /
     ModuloAtual), $titulo e $submodulos (MenuSubmodulos / MenuOrdensServico::submodulos). Sem submódulo = sem bloco.
     Item com `href` = link externo em nova aba (GRHNET). --}}
@if ($submodulos)
  <div class="menu-bloco" data-bloco="{{ $bloco }}" @if (\App\Support\ModuloAtual::eh($bloco)) data-modulo-atual @endif>
    @include('layouts.partials.menu-secao', ['titulo' => $titulo])
    <div class="menu-itens">
      @foreach ($submodulos as $sub)
        <p class="menu-subsecao" role="presentation">{{ $sub['titulo'] }}</p>
        @foreach ($sub['itens'] as $item)
          @if (isset($item['href']))
            <a href="{{ $item['href'] }}" target="_blank" rel="noopener noreferrer" title="{{ $item['titulo'] ?? $item['rotulo'] }}">
              @include('layouts.partials.icone', ['nome' => $item['icone']])<span class="menu-rotulo">{{ $item['rotulo'] }}</span>
            </a>
          @else
            @include('layouts.partials.menu-link', $item)
          @endif
        @endforeach
      @endforeach
    </div>
  </div>
@endif
