<!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  @hasSection('titulo_completo')
  <title>@yield('titulo_completo')</title>
  @else
  <title>@yield('titulo', 'Início') · {{ config('oee.nome') }}</title>
  @endif
  <link rel="icon" type="image/svg+xml" href="{{ asset('oee/img/alumbra-icone.svg') }}">
  <link rel="stylesheet" href="{{ asset('oee/css/portal.css') }}?v={{ @filemtime(public_path('oee/css/portal.css')) }}">
  {{-- Componentes das telas (lista com busca, escolha de vários): public/js/componentes.js --}}
  <script src="{{ asset('oee/js/componentes.js') }}?v={{ @filemtime(public_path('oee/js/componentes.js')) }}" defer></script>
  {{-- Aplica o menu recolhido antes de desenhar a página (sem "piscar") --}}
  <script>try { if (localStorage.getItem('oee-menu') === 'recolhido') document.documentElement.classList.add('menu-recolhido'); } catch (e) {}</script>
  {{-- Tema escolhido pelo usuário (claro/escuro), antes de desenhar a página; sem escolha segue o sistema --}}
  <script>try { var tema = localStorage.getItem('oee-tema'); if (tema === 'claro' || tema === 'escuro') document.documentElement.dataset.tema = tema; } catch (e) {}</script>
</head>
<body>
@php($u = auth()->user())
{{-- Menu para todo usuário ATIVO (16/12/2026): sem perfil, só os itens públicos aparecem (cada item confere pode()). --}}
@if ($u && $u->temMenu())
  {{-- No celular o menu abre pelo botão do topo (checkbox, sem JavaScript). No computador ele recolhe para só ícones. --}}
  <input type="checkbox" id="menu-aberto" class="menu-alternar" aria-hidden="true">
  <div class="estrutura">
    <aside class="menu-lateral" aria-label="Menu do sistema">
      <a class="menu-marca" href="{{ route('inicio') }}" title="{{ config('oee.nome') }}">
        <img src="{{ asset('oee/img/alumbra-icone.svg') }}" alt="">
        <span><strong>{{ config('oee.sigla') }}</strong><small>Alumbra</small></span>
      </a>
      <nav>
        {{-- Integra é a página inicial do portal (pedido do usuário em 10/12/2026): fica no lugar do antigo "Início",
             com o ícone da casa. O antigo Início virou o 1º item de Produção. --}}
        @include('layouts.partials.menu-link', ['rota' => 'integra.index', 'rotulo' => 'Integra', 'icone' => 'inicio', 'ativo' => 'integra.*', 'favoritavel' => false])

        {{-- Meus favoritos (pedido do usuário em 16/12/2026): as telas marcadas com a estrela, logo abaixo do Integra.
             Segue a regra das outras seções: começa FECHADO (só o título), abre pela seta e entra no acordeão; nada é
             lembrado. Os links são COPIADOS dos que o menu desenhou para a pessoa (script abaixo do menu), então só
             aparece o que ela pode abrir. Sem favorito = o grupo fica escondido. --}}
        <div class="menu-favoritos fechado" data-menu-favoritos data-url="{{ route('favoritos.alternar') }}" data-csrf="{{ csrf_token() }}"
             data-rotas='@json(app(\App\Services\Menu\FavoritosMenu::class)->rotas($u))' hidden>
          <button type="button" class="menu-secao menu-favoritos-titulo" data-menu-favoritos-secao aria-expanded="false" title="Mostrar ou esconder Meus favoritos">
            <svg class="menu-favoritos-estrela" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 3.6l2.6 5.3 5.8.8-4.2 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8-4.2-4.1 5.8-.8z"/></svg><span class="menu-secao-texto">Meus favoritos</span>@include('layouts.partials.icone', ['nome' => 'seta', 'classe' => 'menu-secao-seta'])
          </button>
          <div class="menu-itens" data-menu-favoritos-itens></div>
        </div>

        {{-- Seções recolhíveis: o título abre e fecha a lista (o navegador lembra). A seção da página atual fica aberta. --}}
        @if ($u->pode('dashboard_maquina') || $u->pode('timeline') || $u->pode('producao_hora'))
          <div class="menu-bloco" data-bloco="dashboards" @if (\App\Support\ModuloAtual::eh('dashboards')) data-modulo-atual @endif>
            @include('layouts.partials.menu-secao', ['titulo' => 'Dashboards'])
            <div class="menu-itens">
              @if ($u->pode('dashboard_maquina'))
                @include('layouts.partials.menu-link', ['rota' => 'dashboard.maquinas', 'rotulo' => 'Dashboard por máquina', 'icone' => 'dashboard', 'ativo' => 'dashboard.*'])
              @endif
              @if ($u->pode('timeline'))
                @include('layouts.partials.menu-link', ['rota' => 'timeline', 'rotulo' => 'Timeline', 'icone' => 'timeline'])
              @endif
              @if ($u->pode('producao_hora'))
                @include('layouts.partials.menu-link', ['rota' => 'producao-hora', 'rotulo' => 'Produção por hora', 'icone' => 'barras'])
              @endif
            </div>
          </div>
        @endif

        @php($inicioProducao = collect(config('oee.permissoes_inicio_producao', []))->contains(fn ($p) => $u->pode($p)))
        @if ($inicioProducao || $u->ehAdmin())
          <div class="menu-bloco" data-bloco="producao" @if (\App\Support\ModuloAtual::eh('producao')) data-modulo-atual @endif>
            @include('layouts.partials.menu-secao', ['titulo' => 'Produção'])
            <div class="menu-itens">
              @if ($inicioProducao)
                @include('layouts.partials.menu-link', ['rota' => 'producao.inicio', 'rotulo' => 'Início', 'icone' => 'painel'])
              @endif
              @if ($u->pode('apontamentos'))
                @include('layouts.partials.menu-link', ['rota' => 'apontamentos.index', 'rotulo' => 'Apontamento real', 'icone' => 'apontamento', 'ativo' => 'apontamentos.*'])
              @endif
              @if ($u->pode('apontamentos_producao'))
                @include('layouts.partials.menu-link', ['rota' => 'apontamentos-producao.index', 'rotulo' => 'Apontamentos OP', 'icone' => 'movimento', 'ativo' => 'apontamentos-producao.*'])
              @endif
              @if ($u->pode('empenhos_op'))
                @include('layouts.partials.menu-link', ['rota' => 'empenhos-op.index', 'rotulo' => 'Empenhos OP', 'icone' => 'caixa', 'ativo' => 'empenhos-op.*'])
              @endif
              @if ($u->pode('falta_produtos'))
                @include('layouts.partials.menu-link', ['rota' => 'falta-produtos.index', 'rotulo' => 'Falta de produtos', 'icone' => 'alerta', 'ativo' => 'falta-produtos.*'])
              @endif
              @if ($u->pode('ordens_producao'))
                @include('layouts.partials.menu-link', ['rota' => 'ordens-producao.index', 'rotulo' => 'Ordens de produção', 'icone' => 'ordem_producao', 'ativo' => 'ordens-producao.*'])
              @endif
              @if ($u->pode('estruturas'))
                @include('layouts.partials.menu-link', ['rota' => 'estruturas.index', 'rotulo' => 'Estruturas de produto', 'icone' => 'estrutura', 'ativo' => 'estruturas.*'])
              @endif
              @if ($u->pode('roteiros'))
                @include('layouts.partials.menu-link', ['rota' => 'roteiros.index', 'rotulo' => 'Roteiros de operação', 'icone' => 'roteiro', 'ativo' => 'roteiros.*'])
              @endif
              @if ($u->pode('ferramentas'))
                @include('layouts.partials.menu-link', ['rota' => 'ferramentas.index', 'rotulo' => 'Ferramentas', 'icone' => 'ferramenta', 'ativo' => 'ferramentas.*'])
              @endif
              @if ($u->pode('operadores'))
                @include('layouts.partials.menu-link', ['rota' => 'operadores.index', 'rotulo' => 'Operadores', 'icone' => 'usuarios', 'ativo' => 'operadores.*'])
              @endif
              @if ($u->pode('mao_obra'))
                @include('layouts.partials.menu-link', ['rota' => 'mao-de-obra.index', 'rotulo' => 'Mão de obra', 'icone' => 'relogio', 'ativo' => 'mao-de-obra.*'])
              @endif
              @if ($u->ehAdmin())
                @include('layouts.partials.menu-link', ['rota' => 'admin.legendas.index', 'rotulo' => 'Legendas', 'icone' => 'legenda', 'ativo' => 'admin.legendas.*'])
                {{-- Vindos de Administração (04/12/2026); também aparecem em Ordens de serviço. --}}
                @include('layouts.partials.menu-link', ['rota' => 'admin.maquinas.index', 'rotulo' => 'Máquinas', 'icone' => 'maquina', 'ativo' => 'admin.maquinas.*'])
                @include('layouts.partials.menu-link', ['rota' => 'admin.estrutura', 'rotulo' => 'Plantas e linhas', 'icone' => 'estrutura', 'ativo' => 'admin.estrutura*'])
                @include('layouts.partials.menu-link', ['rota' => 'admin.calendarios.index', 'rotulo' => 'Calendários', 'icone' => 'calendario', 'ativo' => 'admin.calendarios.*'])
              @endif
              @if ($u->pode('calculadora'))
                @include('layouts.partials.menu-link', ['rota' => 'calculadora', 'rotulo' => 'Calculadora de OEE', 'icone' => 'calculadora'])
              @endif
            </div>
          </div>
        @endif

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

        @if ($u->pode('os_painel') || $u->pode('os_indicadores') || $u->pode('os_material') || $u->pode('os_solicitar') || $u->pode('os_aprovar') || $u->pode('solicitacoes_manutencao') || $u->pode('os_almoxarifado') || $u->pode('os_preventivas') || $u->pode('os_relatorios') || $u->ehAdmin())
          <div class="menu-bloco" data-bloco="ordens-servico" @if (\App\Support\ModuloAtual::eh('ordens-servico')) data-modulo-atual @endif>
            @include('layouts.partials.menu-secao', ['titulo' => 'Ordens de serviço'])
            <div class="menu-itens">
              @if ($u->pode('os_painel'))
                @include('layouts.partials.menu-link', ['rota' => 'os.painel', 'rotulo' => 'Painel', 'icone' => 'dashboard'])
              @endif
              @if ($u->pode('os_indicadores'))
                @include('layouts.partials.menu-link', ['rota' => 'os.indicadores', 'rotulo' => 'Indicadores', 'icone' => 'relatorio'])
              @endif
              @if ($u->pode('os_solicitar') || $u->pode('os_aprovar') || $u->pode('solicitacoes_manutencao') || $u->pode('os_almoxarifado'))
                @include('layouts.partials.menu-link', ['rota' => 'os.solicitacoes.index', 'rotulo' => 'Solicitações (SS)', 'icone' => 'solicitacao', 'ativo' => 'os.solicitacoes.*'])
                @include('layouts.partials.menu-link', ['rota' => 'os.ordens.index', 'rotulo' => 'Ordens de serviço', 'icone' => 'ferramenta', 'ativo' => 'os.ordens.*'])
              @endif
              @if ($u->pode('solicitacoes_manutencao') || $u->pode('os_aprovar'))
                @include('layouts.partials.menu-link', ['rota' => 'os.minhas', 'rotulo' => 'Apontar horas', 'icone' => 'cronometro'])
              @endif
              @if ($u->pode('os_material'))
                @include('layouts.partials.menu-link', ['rota' => 'os.materiais-solicitacao.index', 'rotulo' => 'Solicitação de material', 'icone' => 'caixa', 'ativo' => 'os.materiais-solicitacao.*'])
              @endif
              @if ($u->pode('os_almoxarifado') || $u->pode('solicitacoes_manutencao') || $u->pode('os_aprovar'))
                @include('layouts.partials.menu-link', ['rota' => 'os.materiais.index', 'rotulo' => 'Materiais', 'icone' => 'caixa', 'ativo' => 'os.materiais.*'])
              @endif
              @if ($u->pode('os_preventivas'))
                @include('layouts.partials.menu-link', ['rota' => 'os.preventivas.index', 'rotulo' => 'Preventivas (PAMP)', 'icone' => 'calendario', 'ativo' => 'os.preventivas.*'])
              @endif
              @if ($u->pode('os_relatorios'))
                @include('layouts.partials.menu-link', ['rota' => 'os.relatorios.horas', 'rotulo' => 'Relatório de horas', 'icone' => 'relatorio'])
                @include('layouts.partials.menu-link', ['rota' => 'os.relatorios.setores', 'rotulo' => 'Horas por setor', 'icone' => 'relatorio'])
              @endif
              @if ($u->ehAdmin())
                @include('layouts.partials.menu-link', ['rota' => 'os.cadastros.areas', 'rotulo' => 'Áreas executantes', 'icone' => 'estrutura'])
                @include('layouts.partials.menu-link', ['rota' => 'os.cadastros.mantenedores', 'rotulo' => 'Mantenedores', 'icone' => 'usuarios', 'ativo' => 'os.cadastros.mantenedores*'])
                @include('layouts.partials.menu-link', ['rota' => 'os.cadastros.ferramentas', 'rotulo' => 'Equipamentos', 'icone' => 'caixa', 'ativo' => 'os.cadastros.ferramentas*'])
                @include('layouts.partials.menu-link', ['rota' => 'os.cadastros.ativos', 'rotulo' => 'Ativos', 'icone' => 'estrutura', 'ativo' => 'os.cadastros.ativos*'])
                @include('layouts.partials.menu-link', ['rota' => 'os.cadastros.locais', 'rotulo' => 'Locais', 'icone' => 'estrutura', 'ativo' => 'os.cadastros.locais*'])
                @include('layouts.partials.menu-link', ['rota' => 'os.cadastros.componentes', 'rotulo' => 'Componentes', 'icone' => 'estrutura', 'ativo' => 'os.cadastros.componentes*'])
                @include('layouts.partials.menu-link', ['rota' => 'os.cadastros.sugestoes', 'rotulo' => 'Sugestões de descrição', 'icone' => 'legenda'])
                {{-- Vindos de Administração (04/12/2026); também aparecem em Produção. --}}
                @include('layouts.partials.menu-link', ['rota' => 'admin.maquinas.index', 'rotulo' => 'Máquinas', 'icone' => 'maquina', 'ativo' => 'admin.maquinas.*'])
                @include('layouts.partials.menu-link', ['rota' => 'admin.estrutura', 'rotulo' => 'Plantas e linhas', 'icone' => 'estrutura', 'ativo' => 'admin.estrutura*'])
                @include('layouts.partials.menu-link', ['rota' => 'admin.calendarios.index', 'rotulo' => 'Calendários', 'icone' => 'calendario', 'ativo' => 'admin.calendarios.*'])
              @endif
            </div>
          </div>
        @endif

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

        {{-- Aba Tecnologia: só o Administrador de Tecnologia (pedido do usuário em 03/12/2026). Quem recebeu equipamento
             abre "Meus equipamentos" pelo Meu perfil, pelo aviso de termo no topo e pelo sino. --}}
        {{-- O Painel de TI (TV, 11/12/2026) também aparece para quem o recebeu por grupo ou direto e enxerga a Tecnologia. --}}
        @php($verPainelTi = \App\Services\Tecnologia\PainelTi::podeVer($u))
        @if ($u->ehAdminTecnologia() || $verPainelTi)
          @php($temMeusEquipamentos = $u->ehAdminTecnologia() && rescue(fn () => \App\Services\InventarioTi\TermosResponsabilidade::temEquipamentos($u), false, false))
          <div class="menu-bloco" data-bloco="tecnologia" @if (\App\Support\ModuloAtual::eh('tecnologia')) data-modulo-atual @endif>
            @include('layouts.partials.menu-secao', ['titulo' => 'Tecnologia'])
            <div class="menu-itens">
              @if ($verPainelTi)
                @include('layouts.partials.menu-link', ['rota' => 'painel-ti', 'rotulo' => 'Painel de TI (TV)', 'icone' => 'painel', 'ativo' => ['painel-ti']])
              @endif
              @if ($u->pode('inventario_ti'))
                @include('layouts.partials.menu-link', ['rota' => 'inventario-ti.index', 'rotulo' => 'Inventário de TI', 'icone' => 'caixa', 'ativo' => ['inventario-ti.index', 'inventario-ti.show', 'inventario-ti.create', 'inventario-ti.edit', 'inventario-ti.tipos', 'inventario-ti.descricoes']])
              @endif
              @if ($u->pode('estoque'))
                @include('layouts.partials.menu-link', ['rota' => 'estoque.index', 'rotulo' => 'Estoque', 'icone' => 'movimento', 'ativo' => ['estoque.*']])
              @endif
              @if ($temMeusEquipamentos)
                @include('layouts.partials.menu-link', ['rota' => 'inventario-ti.meus', 'rotulo' => 'Meus equipamentos', 'icone' => 'celular', 'ativo' => ['inventario-ti.meus', 'inventario-ti.termos.*']])
              @endif
            </div>
          </div>
        @endif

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

        {{-- Ferramentaria (17/12/2026, pedido do usuário): abaixo de Recursos humanos, para os perfis da Ferramentaria
             (permissão + a unidade Ferramentaria nos perfis: App\Support\AcessoFerramentaria). --}}
        @if (\App\Support\AcessoFerramentaria::habilitada($u) && ($u->pode('ferr_painel') || $u->pode('ferr_ferramentas') || $u->pode('ferr_componentes') || $u->pode('ferr_etapas')))
        <div class="menu-bloco" data-bloco="ferramentaria" @if (\App\Support\ModuloAtual::eh('ferramentaria')) data-modulo-atual @endif>
          @include('layouts.partials.menu-secao', ['titulo' => 'Ferramentaria'])
          <div class="menu-itens">
            @if ($u->pode('ferr_painel'))
              @include('layouts.partials.menu-link', ['rota' => 'ferramentaria.painel', 'rotulo' => 'Painel TV - Ferramentaria', 'icone' => 'painel', 'ativo' => 'ferramentaria.painel'])
            @endif
            @if ($u->pode('ferr_ferramentas'))
              @include('layouts.partials.menu-link', ['rota' => 'ferramentaria.ferramentas', 'rotulo' => 'Ferramentas / moldes', 'icone' => 'ferramenta', 'ativo' => 'ferramentaria.ferramentas*'])
            @endif
            @if ($u->pode('ferr_componentes'))
              @include('layouts.partials.menu-link', ['rota' => 'ferramentaria.componentes', 'rotulo' => 'Componentes', 'icone' => 'engrenagem', 'ativo' => 'ferramentaria.componentes*'])
            @endif
            @if ($u->pode('ferr_etapas'))
              @include('layouts.partials.menu-link', ['rota' => 'ferramentaria.etapas', 'rotulo' => 'Etapas', 'icone' => 'roteiro', 'ativo' => 'ferramentaria.etapas*'])
            @endif
          </div>
        </div>
        @endif
      </nav>
      <script>
        // Seções do menu (pedido do usuário em 30/11/2026): na página inicial todas fechadas; nas outras telas só a
        // seção do módulo da tela atual aberta. Abrir uma seção pelo clique fecha as outras (acordeão); nada é lembrado.
        (function () {
          try { localStorage.removeItem('oee-menu-secoes'); } catch (e) {} // escolha antiga de seções fechadas
          var blocos = Array.prototype.slice.call(document.querySelectorAll('.menu-bloco'));
          var aplicar = function (bloco, aberto) {
            bloco.classList.toggle('fechado', !aberto);
            bloco.querySelector('.menu-secao').setAttribute('aria-expanded', String(aberto));
          };
          // Meus favoritos (16/12/2026): copia para o grupo os links das telas favoritas, na ordem escolhida, e a
          // estrela liga/desliga sem recarregar a página (POST favoritos.alternar).
          var grupo = document.querySelector('[data-menu-favoritos]');
          var itens = grupo.querySelector('[data-menu-favoritos-itens]');
          var rotas = JSON.parse(grupo.getAttribute('data-rotas') || '[]');
          var original = function (rota) {
            return Array.prototype.find.call(document.querySelectorAll('.menu-bloco .menu-link'), function (l) { return l.getAttribute('data-rota') === rota; });
          };
          var marcar = function (rota, ligado) {
            document.querySelectorAll('.menu-favoritar').forEach(function (b) {
              if (b.getAttribute('data-favoritar') !== rota) return;
              var rotulo = b.parentNode.querySelector('.menu-rotulo').textContent;
              b.setAttribute('aria-pressed', String(ligado));
              b.setAttribute('aria-label', (ligado ? 'Tirar ' : 'Colocar ') + rotulo + (ligado ? ' dos favoritos' : ' nos favoritos'));
              b.title = ligado ? 'Tirar dos favoritos' : 'Colocar nos favoritos';
            });
          };
          var desenhar = function () {
            itens.innerHTML = '';
            rotas.forEach(function (rota) {
              var l = original(rota);
              if (!l) return; // tela que a pessoa não vê mais: não aparece
              var copia = l.cloneNode(true);
              copia.classList.add('favorita');
              itens.appendChild(copia);
            });
            grupo.hidden = itens.children.length === 0;
            rotas.forEach(function (rota) { marcar(rota, true); });
          };
          desenhar();
          document.querySelector('.menu-lateral nav').addEventListener('click', function (ev) {
            var botao = ev.target.closest('[data-favoritar]');
            if (!botao) return;
            ev.preventDefault();
            var rota = botao.getAttribute('data-favoritar');
            botao.disabled = true;
            fetch(grupo.getAttribute('data-url'), {
              method: 'POST', credentials: 'same-origin',
              headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': grupo.getAttribute('data-csrf') || '' },
              body: JSON.stringify({ rota: rota })
            }).then(function (r) {
              return r.json().then(function (d) { if (!r.ok) throw new Error((d.errors && d.errors.rota && d.errors.rota[0]) || d.message || 'Não foi possível salvar o favorito.'); return d; });
            }).then(function (d) {
              marcar(rota, d.favorito);
              rotas = d.rotas;
              desenhar();
              var foco = document.querySelector('.menu-bloco [data-favoritar="' + rota + '"]');
              if (foco && botao.closest('[data-menu-favoritos]')) foco.focus(); // a cópia sumiu: o foco vai para o original
            }).catch(function (e) { alert(e.message); }).finally(function () { botao.disabled = false; });
          });

          // "Meus favoritos" entra no acordeão, mas começa sempre fechado (a tela atual já abre a seção de origem dela).
          var secoes = blocos.concat([grupo]);
          secoes.forEach(function (bloco) {
            // Seção do módulo atual: tem o link da tela ou as rotas do módulo (data-modulo-atual, telas internas sem link).
            aplicar(bloco, bloco !== grupo && (bloco.querySelector('a.ativo') !== null || bloco.hasAttribute('data-modulo-atual')));
            bloco.querySelector('.menu-secao').addEventListener('click', function () {
              var abrir = bloco.classList.contains('fechado');
              secoes.forEach(function (b) { aplicar(b, b === bloco && abrir); });
            });
          });
        })();
      </script>
      <button type="button" class="menu-recolher" data-alternar-menu aria-expanded="true" title="Recolher ou expandir o menu">
        @include('layouts.partials.icone', ['nome' => 'recolher'])<span class="menu-rotulo">Recolher menu</span>
      </button>
    </aside>
    <label for="menu-aberto" class="menu-fundo" aria-hidden="true"></label>

    <div class="area-principal">
      <header class="topo">
        <button type="button" class="topo-icone so-desktop" data-alternar-menu aria-expanded="true" title="Recolher ou expandir o menu" aria-label="Recolher ou expandir o menu">@include('layouts.partials.icone', ['nome' => 'menu'])</button>
        <label for="menu-aberto" class="topo-icone so-celular" title="Abrir o menu" aria-label="Abrir o menu">@include('layouts.partials.icone', ['nome' => 'menu'])</label>
        @include('layouts.partials.marca')
        <span class="topo-espaco"></span>
        @include('layouts.partials.usuario')
      </header>
      <main>
        @include('layouts.partials.avisos')
        {{-- Sem perfil não há a aba Tecnologia: o link de "Meus equipamentos" continua aqui, como antes do menu. --}}
        @if (! $u->temAcesso() && ! request()->routeIs('inventario-ti.*') && rescue(fn () => \App\Services\InventarioTi\TermosResponsabilidade::temEquipamentos($u), false, false))
          <p><a href="{{ route('inventario-ti.meus') }}">Meus equipamentos</a></p>
        @endif
        @yield('conteudo')
      </main>
    </div>
  </div>
  <script>
    (function () {
      var botoes = document.querySelectorAll('[data-alternar-menu]');
      function marcar(recolhido) { botoes.forEach(function (b) { b.setAttribute('aria-expanded', String(!recolhido)); }); }
      marcar(document.documentElement.classList.contains('menu-recolhido'));
      botoes.forEach(function (b) {
        b.addEventListener('click', function () {
          var recolhido = document.documentElement.classList.toggle('menu-recolhido');
          marcar(recolhido);
          try { localStorage.setItem('oee-menu', recolhido ? 'recolhido' : 'aberto'); } catch (e) {}
        });
      });
    })();
  </script>
@else
  {{-- Visitante ou usuário bloqueado: sem menu (a tela de entrada não tem barra no topo) --}}
  @unless (! $u && request()->routeIs('inicio'))
  <header class="topo">
    @include('layouts.partials.marca', ['comMarca' => true])
    <span class="topo-espaco"></span>
    @if ($u)
      @include('layouts.partials.usuario')
    @elseif (! request()->routeIs('inicio'))
      <a class="botao" href="{{ route('login') }}">Entrar com Microsoft</a>
    @endif
  </header>
  @endunless
  <main class="sozinho">
    @include('layouts.partials.avisos')
    @if ($u)
      @if (! request()->routeIs('inventario-ti.*') && rescue(fn () => \App\Services\InventarioTi\TermosResponsabilidade::temEquipamentos($u), false, false))
        <p><a href="{{ route('inventario-ti.meus') }}">Meus equipamentos</a></p>
      @endif
    @endif
    @yield('conteudo')
  </main>
@endif
@if (isset($errors) && $errors->any())
  {{-- Erros de validação do servidor por campo: componentes.js mostra cada um embaixo do seu campo. --}}
  <script type="application/json" id="erros-campos">@json(collect($errors->getMessages())->map(fn ($m) => $m[0]))</script>
@endif
@include('layouts.partials.boas-vindas')
</body>
</html>
