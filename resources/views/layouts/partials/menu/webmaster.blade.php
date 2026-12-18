        {{-- Webmaster (14/12/2026): partes do site público editadas pelo portal, um item por página do site. --}}
        @if ($u->pode('webmaster_contato') || $u->pode('webmaster_trabalhe'))
          <div class="menu-bloco" data-bloco="webmaster" @if (\App\Support\ModuloAtual::eh('webmaster')) data-modulo-atual @endif>
            @include('layouts.partials.menu-secao', ['titulo' => 'Webmaster'])
            <div class="menu-itens">
              @if ($u->pode('webmaster_contato'))
                @include('layouts.partials.menu-link', ['rota' => 'webmaster.contato.mensagens', 'rotulo' => 'Contato', 'icone' => 'mensagem', 'ativo' => 'webmaster.contato.*'])
              @endif
              @if ($u->pode('webmaster_trabalhe'))
                @include('layouts.partials.menu-link', ['rota' => 'webmaster.trabalhe.curriculos', 'rotulo' => 'Trabalhe conosco', 'icone' => 'maleta', 'ativo' => 'webmaster.trabalhe.*'])
              @endif
            </div>
          </div>
        @endif
