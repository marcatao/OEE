        {{-- Segurança (04/12/2026): Dispositivos IoT e Centros de custo saíram de Administração e ficam aqui, só para o
             Administrador de Tecnologia. --}}
        @if ($u->podeSeguranca() || $u->podeControleAcessos())
          <div class="menu-bloco" data-bloco="seguranca" @if (\App\Support\ModuloAtual::eh('seguranca')) data-modulo-atual @endif>
            @include('layouts.partials.menu-secao', ['titulo' => 'Segurança'])
            <div class="menu-itens">
              @if ($u->podeSeguranca())
                @include('layouts.partials.menu-link', ['rota' => 'cadastros.usuarios.index', 'rotulo' => 'Usuários', 'icone' => 'usuarios', 'ativo' => 'cadastros.usuarios.*'])
                @include('layouts.partials.menu-link', ['rota' => 'cadastros.grupos.index', 'rotulo' => 'Grupos', 'icone' => 'grupos', 'ativo' => 'cadastros.grupos.*'])
                @include('layouts.partials.menu-link', ['rota' => 'admin.entra', 'rotulo' => 'Sincronização Entra ID', 'icone' => 'atualizar', 'ativo' => 'admin.entra*'])
              @endif
              {{-- Controle de acessos: liberável por grupo ou direto no usuário (permissões restritas). --}}
              @if ($u->pode('seguranca_auditoria'))
                @include('layouts.partials.menu-link', ['rota' => 'cadastros.auditoria', 'rotulo' => 'Auditoria de acessos', 'icone' => 'escudo', 'ativo' => 'cadastros.auditoria*'])
              @endif
              @if ($u->pode('seguranca_painel'))
                @include('layouts.partials.menu-link', ['rota' => 'cadastros.painel-acessos', 'rotulo' => 'Painel de logins', 'icone' => 'barras'])
              @endif
              @if ($u->pode('seguranca_historico'))
                @include('layouts.partials.menu-link', ['rota' => 'cadastros.acessos', 'rotulo' => 'Histórico de logins', 'icone' => 'historico'])
              @endif
              @if ($u->pode('seguranca_paginas'))
                @include('layouts.partials.menu-link', ['rota' => 'cadastros.acessos-paginas', 'rotulo' => 'Acesso às páginas', 'icone' => 'relatorio'])
              @endif
              @if ($u->pode('seguranca_apis'))
                @include('layouts.partials.menu-link', ['rota' => 'admin.apis', 'rotulo' => 'Controle de APIs', 'icone' => 'sinal', 'ativo' => 'admin.apis*'])
                @include('layouts.partials.menu-link', ['rota' => 'admin.monitor-apis', 'rotulo' => 'Monitoramento de APIs', 'icone' => 'dashboard', 'ativo' => 'admin.monitor-apis*'])
              @endif
              @if ($u->pode('seguranca_sessoes'))
                @include('layouts.partials.menu-link', ['rota' => 'cadastros.sessoes', 'rotulo' => 'Sessões ativas', 'icone' => 'sinal', 'ativo' => 'cadastros.sessoes*'])
              @endif
              @if ($u->podeSeguranca())
                @include('layouts.partials.menu-link', ['rota' => 'admin.iot.index', 'rotulo' => 'Dispositivos IoT', 'icone' => 'iot', 'ativo' => 'admin.iot.*'])
                @include('layouts.partials.menu-link', ['rota' => 'admin.centros-custo.index', 'rotulo' => 'Centros de custo', 'icone' => 'centro_custo', 'ativo' => 'admin.centros-custo.*'])
                @include('layouts.partials.menu-link', ['rota' => 'admin.banco', 'rotulo' => 'Banco de dados', 'icone' => 'banco'])
                @include('layouts.partials.menu-link', ['rota' => 'admin.aplicativo', 'rotulo' => 'Aplicativo', 'icone' => 'celular'])
                @include('layouts.partials.menu-link', ['rota' => 'admin.teams', 'rotulo' => 'Parâmetros do Teams', 'icone' => 'mensagem', 'ativo' => 'admin.teams*'])
                @include('layouts.partials.menu-link', ['rota' => 'admin.smtp', 'rotulo' => 'SMTP (e-mail)', 'icone' => 'envelope', 'ativo' => 'admin.smtp*'])
                @include('layouts.partials.menu-link', ['rota' => 'admin.portaria.importar', 'rotulo' => 'Importar Portaria', 'icone' => 'atualizar', 'ativo' => 'admin.portaria.*'])
                @include('layouts.partials.menu-link', ['rota' => 'admin.integra.importar', 'rotulo' => 'Importar Integra', 'icone' => 'atualizar', 'ativo' => 'admin.integra.*'])
                @include('layouts.partials.menu-link', ['rota' => 'admin.biblioteca.importar', 'rotulo' => 'Importar Biblioteca', 'icone' => 'atualizar', 'ativo' => 'admin.biblioteca.*'])
              @endif
            </div>
          </div>
        @endif
