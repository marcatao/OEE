        {{-- Recursos humanos (16/12/2026, pedido do usuário): Aniversariantes, Cardápio, Biblioteca, GRHNET e Igualdade salarial
             agrupados no ÚLTIMO bloco do menu; cada item com a mesma permissão de antes (GRHNET para todos com menu). --}}
        <div class="menu-bloco" data-bloco="recursos-humanos" @if (\App\Support\ModuloAtual::eh('recursos-humanos')) data-modulo-atual @endif>
          @include('layouts.partials.menu-secao', ['titulo' => 'Recursos humanos'])
          <div class="menu-itens">
            @if ($u->pode('aniversariantes'))
              @include('layouts.partials.menu-link', ['rota' => 'aniversariantes.index', 'rotulo' => 'Aniversariantes', 'icone' => 'bolo', 'ativo' => 'aniversariantes.*'])
            @endif
            @if ($u->pode('cardapio'))
              @include('layouts.partials.menu-link', ['rota' => 'cardapio.index', 'rotulo' => 'Cardápio', 'icone' => 'cardapio', 'ativo' => 'cardapio.*'])
            @endif
            @if ($u->pode('biblioteca'))
              @include('layouts.partials.menu-link', ['rota' => 'biblioteca.index', 'rotulo' => 'Biblioteca', 'icone' => 'livro', 'ativo' => 'biblioteca.*'])
            @endif
            {{-- GRHNET (15/12/2026): portal externo de ponto e salário do colaborador, em nova aba. --}}
            <a href="{{ config('oee.grhnet_url') }}" target="_blank" rel="noopener noreferrer" title="GRHNET — ponto e salário (abre em nova aba)">
              @include('layouts.partials.icone', ['nome' => 'relogio'])<span class="menu-rotulo">GRHNET</span>
            </a>
            @if ($u->pode('igualdade_salarial'))
              @include('layouts.partials.menu-link', ['rota' => 'igualdade-salarial', 'rotulo' => 'Igualdade salarial', 'icone' => 'balanca', 'ativo' => 'igualdade-salarial'])
            @endif
          </div>
        </div>
