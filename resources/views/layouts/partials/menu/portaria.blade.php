        {{-- Portaria: o perfil Portaria só registra entrada e saída; os relatórios são liberados por grupo. --}}
        @php($portariaTelas = ['portaria_visitas', 'portaria_frotas', 'portaria_gestores', 'portaria_notas', 'portaria_visitas_relatorio', 'portaria_frotas_relatorio', 'portaria_gestores_relatorio', 'portaria_notas_relatorio'])
        @if (collect($portariaTelas)->contains(fn ($p) => $u->pode($p)))
          <div class="menu-bloco" data-bloco="portaria" @if (\App\Support\ModuloAtual::eh('portaria')) data-modulo-atual @endif>
            @include('layouts.partials.menu-secao', ['titulo' => 'Portaria'])
            <div class="menu-itens">
              @if ($u->pode('portaria_visitas'))
                @include('layouts.partials.menu-link', ['rota' => 'portaria.visitas', 'rotulo' => 'Visitas', 'icone' => 'usuarios', 'ativo' => 'portaria.visitas*'])
              @endif
              @if ($u->pode('portaria_frotas'))
                @include('layouts.partials.menu-link', ['rota' => 'portaria.frotas', 'rotulo' => 'Frotas', 'icone' => 'caminhao', 'ativo' => 'portaria.frotas*'])
              @endif
              @if ($u->pode('portaria_gestores'))
                @include('layouts.partials.menu-link', ['rota' => 'portaria.gestores', 'rotulo' => 'Gestores', 'icone' => 'perfil', 'ativo' => 'portaria.gestores*'])
              @endif
              @if ($u->pode('portaria_notas'))
                @include('layouts.partials.menu-link', ['rota' => 'portaria.notas', 'rotulo' => 'Notas fiscais', 'icone' => 'caixa', 'ativo' => 'portaria.notas*'])
              @endif
              @if ($u->pode('portaria_remover'))
                @include('layouts.partials.menu-link', ['rota' => 'portaria.fornecedores', 'rotulo' => 'Fornecedores das notas', 'icone' => 'maleta', 'ativo' => 'portaria.fornecedores*'])
              @endif
              @if ($u->pode('portaria_visitas_relatorio'))
                @include('layouts.partials.menu-link', ['rota' => 'portaria.relatorios.visitas', 'rotulo' => 'Visitas - Relatório', 'icone' => 'relatorio'])
              @endif
              @if ($u->pode('portaria_frotas_relatorio'))
                @include('layouts.partials.menu-link', ['rota' => 'portaria.relatorios.frotas', 'rotulo' => 'Frotas - Relatório', 'icone' => 'relatorio'])
              @endif
              @if ($u->pode('portaria_gestores_relatorio'))
                @include('layouts.partials.menu-link', ['rota' => 'portaria.relatorios.gestores', 'rotulo' => 'Gestores - Relatório', 'icone' => 'relatorio'])
              @endif
              @if ($u->pode('portaria_notas_relatorio'))
                @include('layouts.partials.menu-link', ['rota' => 'portaria.relatorios.notas', 'rotulo' => 'Notas fiscais - Relatório', 'icone' => 'relatorio'])
              @endif
            </div>
          </div>
        @endif
