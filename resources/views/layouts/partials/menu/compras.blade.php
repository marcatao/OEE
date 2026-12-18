        {{-- Compras (18/12/2026): por enquanto só o Administrador de Tecnologia (compras_pedidos exige o perfil). --}}
        @if ($u->pode('compras_pedidos'))
          <div class="menu-bloco" data-bloco="compras" @if (\App\Support\ModuloAtual::eh('compras')) data-modulo-atual @endif>
            @include('layouts.partials.menu-secao', ['titulo' => 'Compras'])
            <div class="menu-itens">
              @include('layouts.partials.menu-link', ['rota' => 'compras.pedidos.index', 'rotulo' => 'Pedidos de compra', 'icone' => 'caixa', 'ativo' => 'compras.pedidos.*'])
              @include('layouts.partials.menu-link', ['rota' => 'compras.centro-custo', 'rotulo' => 'Visão por centro de custo', 'icone' => 'barras'])
              @include('layouts.partials.menu-link', ['rota' => 'compras.aprovadores', 'rotulo' => 'Aprovadores', 'icone' => 'usuarios'])
            </div>
          </div>
        @endif
