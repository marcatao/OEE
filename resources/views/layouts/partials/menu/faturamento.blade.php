        @if ($u->pode('faturamento_pedidos') || $u->pode('faturamento_etapas'))
          <div class="menu-bloco" data-bloco="faturamento" @if (\App\Support\ModuloAtual::eh('faturamento')) data-modulo-atual @endif>
            @include('layouts.partials.menu-secao', ['titulo' => 'Faturamento'])
            <div class="menu-itens">
              @if ($u->pode('faturamento_pedidos'))
                @include('layouts.partials.menu-link', ['rota' => 'faturamento.pedidos.index', 'rotulo' => 'Pedidos de venda', 'icone' => 'caminhao', 'ativo' => 'faturamento.pedidos.*'])
              @endif
              @if ($u->pode('faturamento_etapas'))
                @include('layouts.partials.menu-link', ['rota' => 'faturamento.etapas.index', 'rotulo' => 'Etapas dos pedidos', 'icone' => 'engrenagem', 'ativo' => 'faturamento.etapas.*'])
              @endif
            </div>
          </div>
        @endif
