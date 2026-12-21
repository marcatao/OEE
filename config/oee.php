<?php

return [
    // Nome do portal exibido nas telas (não depende do APP_NAME do .env).
    'nome' => 'OEE Alumbra',

    // Nome curto do sistema, exibido ao lado do logotipo da Alumbra no topo e no menu lateral.
    // GRHNET (15/12/2026): portal externo de ponto e salário do colaborador, link no menu lateral (logo abaixo da Biblioteca).
    'grhnet_url' => env('GRHNET_URL', 'https://alumbra.dtm.com.br/grhnet/'),
    'sigla' => 'INTRANET', // marca no alto do menu lateral (pedido do usuário em 11/12/2026; era OEE)
    'descricao' => 'Eficiência Global dos Equipamentos',

    // E-mails que NASCEM administradores no primeiro login. Todos os outros nascem "sem acesso" e um
    // administrador libera pelo menu Administração > Logins > Usuários.
    // Aplicativo Android (app-movel/): login pelo portal e API /api/app.
    // Integrador MQTT (repositório marcatao/MQTT): depois de gravar os apontamentos reais direto no banco, ele chama
    // POST /api/iot/apontamentos/processar com este token (Authorization: Bearer) para o portal abrir a SS automática.
    // Vazio = rota desligada. Gere com: php -r "echo bin2hex(random_bytes(32));" e ponha o MESMO valor no integrador.
    'iot' => [
        'token' => env('IOT_TOKEN', ''),
        'max_apontamentos' => 100, // por chamada (cada SS automática pode esperar a trava da máquina)
    ],

    'app' => [
        'minutos_codigo' => 3,  // validade do código de uso único que o portal devolve ao app no login
        'dias_sem_uso' => 7,    // token sem uso por mais dias que isso deixa de valer (o app bloqueia antes: 48 h)
        'dias_validade_token' => 30, // validade máxima do token desde o login (celular perdido não vale para sempre)
        'horas_offline' => 48,  // o app bloqueia se ficar mais que isso sem sincronizar com o portal
        // Tela da máquina (operador): legenda do apontamento "sem motivo" que o IoT grava e que o operador tem de
        // trocar por um motivo; tipos de legenda oferecidos como motivo; até quantos dias para trás a pendência vale.
        'legenda_sem_motivo' => env('APP_LEGENDA_SEM_MOTIVO', '98'),
        'tipos_legenda_motivo' => ['parada'],
        'dias_pendencia_sem_motivo' => 7,
        'segundos_atualizacao' => 10, // de quanto em quanto tempo a tela da máquina se atualiza
        'pacote' => 'br.com.alumbra.oee', // só APK deste pacote pode ser publicado em Segurança › Aplicativo
        // APK publicado SOZINHO (aplicativo:publicar-repositorio, a cada minuto) como atualização obrigatória quando o
        // build dele é maior que os publicados; o Gradle copia o APK assinado para cá no assembleRelease.
        'apk_repositorio' => env('OEE_APP_APK_REPOSITORIO', 'app-movel/apk/oee-alumbra.apk'),
        'tamanho_max_apk_mb' => 20, // upload_max_filesize do php.ini do servidor (php8.3/php.ini) é 20M
        // Horário de acesso (12/12/2026): operadores e mantenedores (com cadastro ativo) só usam o app dentro dos turnos
        // deles com esta tolerância antes e depois (minutos), ou em dia "Hora extra (dia todo)" no calendário.
        // Administradores de área não têm o limite. 0 = desliga a regra.
        'tolerancia_horario_min' => (int) env('OEE_APP_TOLERANCIA_HORARIO_MIN', 120),
    ],

    'admins' => array_values(array_filter(array_map(
        fn ($e) => strtolower(trim($e)),
        explode(',', (string) env('PORTAL_ADMINS', 'marcato@alumbra.com.br'))
    ))),

    // Botão "Importar grupos do Entra ID": cada etapa (requisição JSON) trabalha no máximo estes segundos, abaixo do
    // tempo limite do FastCGI do IIS. A tela chama as etapas até terminar (App\Services\ImportadorGruposEntra).
    'entra_grupos_segundos_por_etapa' => (int) env('ENTRA_GRUPOS_SEGUNDOS_POR_ETAPA', 20),

    // Catálogo de permissões (telas) que os grupos ou o próprio usuário (liberação direta, `usuario_permissoes`) podem
    // dar. Ao criar uma tela nova, acrescente aqui e proteja a rota com ->middleware('permissao:chave'). O administrador
    // sempre tem todas (exceto as de 'permissoes_restritas', só do Administrador de Tecnologia).
    'permissoes' => [
        'dashboard_maquina' => 'Dashboard por máquina',
        'timeline' => 'Timeline das máquinas',
        'producao_hora' => 'Produção por hora (peças por hora do turno, meta, OP e produto, máquina a máquina)',
        'apontamentos' => 'Apontamento real (registrar estados das máquinas)',
        'apontamentos_producao' => 'Apontamentos OP (produções, baixas e notas das OPs no Protheus)',
        'ordens_producao' => 'Ordens de produção (consulta, custos e kardex)',
        'perdas_op' => 'Apontamento de perdas (registrar e excluir perdas das OPs, no portal e no aplicativo)',
        'consumo_materiais_aprovar' => 'Consumo manual: aprovar o envio ao Protheus do consumo de materiais apontado no aplicativo (aba da OP)',
        'empenhos_op' => 'Empenhos OP (SD4: materiais reservados para cada OP, consulta)',
        'falta_produtos' => 'Falta de produtos (ZB5: produtos faltando, com OP, máquina e apontamento real; painéis)',
        'estruturas' => 'Estruturas de produto (SG1, consulta)',
        'roteiros' => 'Roteiros de operação (SG2, consulta)',
        'ferramentas' => 'Ferramentas (SH4: consulta; administradores editam as cavidades ativas)',
        'mao_obra' => 'Mão de obra (SB1 tipo MO: consulta; administradores editam o fator de serviço da meta de produção)',
        'operadores' => 'Operadores (cadastro de produção: usuário, calendário e turnos; administradores incluem e editam)',
        'calculadora' => 'Calculadora de OEE',
        // Faturamento
        'faturamento_pedidos' => 'Faturamento: pedidos de venda (SC5/SC6/SC9 do Protheus por etapa: carteira, expedição, separação, conferência, logística, aguardando faturamento, faturados)',
        'faturamento_etapas' => 'Faturamento: etapas dos pedidos (regras dos status do WMS que definem separação, conferência, logística e aguardando faturamento)',
        'compras_pedidos' => 'Compras: pedidos de compra (SC7 do Protheus: aguardando aprovação, aprovados, atrasados, encerrados e quem pode aprovar)',
        'assistente' => 'Pergunte para Alumbra (assistente de IA na página inicial; responde só com os dados que o usuário pode ver)',
        // Ordens de serviço (manutenção de produção e de tecnologia; cada um vê a fila da sua unidade)
        'os_material' => 'Ordens de serviço: solicitação de material (mantenedores pedem; o administrador da área aprova item a item)',
        'os_painel' => 'Ordens de serviço: painel da área (chamados, OS por mantenedor, mensagens sem resposta)',
        'os_indicadores' => 'Ordens de serviço: indicadores da manutenção (horas por setor, tempos de atendimento e reparo, distribuição por área)',
        'os_tempo_real' => 'Ordens de serviço: apontamentos em tempo real (quem está apontando agora e os apontamentos do período)',
        'os_solicitar' => 'Ordens de serviço: abrir solicitações de serviço (SS) e acompanhar as suas',
        'os_aprovar' => 'Ordens de serviço: analisar SS (aprovar/rejeitar), distribuir e editar OS',
        'solicitacoes_manutencao' => 'Ordens de serviço: executar OS (apontar horas, materiais, checklist e concluir)',
        'os_almoxarifado' => 'Ordens de serviço: atender requisições de material (almoxarifado e compras)',
        'os_preventivas' => 'Ordens de serviço: preventivas (PAMP, planos e checklist)',
        'os_relatorios' => 'Ordens de serviço: relatórios de horas (intranet, contabilidade e diretoria)',
        // Portaria (perfil "Portaria": só entrada e saída; os relatórios são liberados por grupo ou direto no usuário)
        'portaria_visitas' => 'Portaria: visitas (cadastro do visitante, entrada e saída)',
        'portaria_frotas' => 'Portaria: frotas (saída e retorno dos veículos da empresa)',
        'portaria_gestores' => 'Portaria: gestores (entrada e saída de gestores e coordenadores)',
        'portaria_notas' => 'Portaria: notas fiscais (entrada e saída de motoristas com notas fiscais)',
        'portaria_visitas_relatorio' => 'Portaria: relatório de visitas',
        'portaria_frotas_relatorio' => 'Portaria: relatório de frotas',
        'portaria_gestores_relatorio' => 'Portaria: relatório de gestores',
        'portaria_notas_relatorio' => 'Portaria: relatório de notas fiscais',
        'portaria_remover' => 'Portaria: remover cadastros (desativar/reativar veículo da frota, tirar veículo da lista do gestor, excluir nota fiscal) e corrigir o nome do fornecedor das notas',
        // Integra (mural da empresa; tabelas REP001–REP005 da Intranet 4). "integra" vale para todo usuário ativo, mesmo sem
        // perfil ('permissoes_todos_ativos'); quem publica e quem modera vem de grupo ou liberação direta.
        'integra' => 'Integra: ver o mural da empresa, curtir e comentar',
        'integra_publicar' => 'Integra: criar postagens e editar ou excluir as suas',
        'integra_moderar' => 'Integra: moderar (editar, excluir e fixar qualquer postagem, excluir comentários, tags, De-Para dos grupos)',
        // Cardápio (12/12/2026): todo usuário ativo vê o cardápio da semana e pede o prato; quem publica no Integra
        // troca a imagem e vê a lista de pedidos.
        'cardapio' => 'Cardápio: ver o cardápio da semana e pedir o prato de cada dia da semana',
        // Gestão do cardápio (14/12/2026): perfil Gestão de RH (ou grupo/direto) troca a imagem, as opções de prato e
        // vê a lista de pedidos, sem precisar publicar no Integra.
        'cardapio_gerenciar' => 'Cardápio: trocar o cardápio da semana, as opções de prato e ver os pedidos do dia',
        // Igualdade salarial (14/12/2026): todo usuário ativo vê o Relatório de Transparência e Igualdade Salarial (Lei 14.611/2023).
        'igualdade_salarial' => 'Igualdade salarial: ver o Relatório de Transparência e Igualdade Salarial',
        // Biblioteca (14/12/2026): todo usuário ativo consulta o acervo e reserva; cadastrar, emprestar e devolver é só da
        // gestão da biblioteca (perfil Gestão de RH).
        'biblioteca' => 'Biblioteca: consultar o acervo, ver os livros disponíveis, reservar e acompanhar os seus empréstimos',
        'biblioteca_gerenciar' => 'Biblioteca: cadastrar livros, emprestar, prorrogar e devolver (gestão da biblioteca)',
        // Recursos humanos › Aniversariantes (16/12/2026): todos veem; a Gestão de RH envia a planilha do mês.
        'aniversariantes' => 'Aniversariantes: ver os aniversariantes do mês (por dia, com o setor) e imprimir para o mural',
        'aniversariantes_gerenciar' => 'Aniversariantes: enviar a planilha do mês e ligar cada pessoa ao login do portal (Gestão de RH)',
        // Sugestões e melhorias (12/12/2026): todo usuário ativo envia e acompanha as suas; quem gerencia vê todas e responde.
        'sugestoes' => 'Sugestões e melhorias: enviar ideias, melhorias e problemas e acompanhar as respostas',
        'sugestoes_gerenciar' => 'Sugestões e melhorias: ver todas, mudar a situação e responder (aviso no sino a cada nova)',
        // Webmaster (14/12/2026): edita partes do site público (www.alumbra.com.br) pelo portal. Contatos e currículos são
        // dados PESSOAIS: restritas (o "*" dos administradores de área não cobre).
        'webmaster_contato' => 'Webmaster › Contato: assuntos do formulário do site, quem recebe cada um e as mensagens recebidas',
        'webmaster_trabalhe' => 'Webmaster › Trabalhe conosco: oportunidades publicadas no site e currículos recebidos',
        // Tecnologia
        'inventario_ti' => 'Inventário de TI (equipamentos, licenças e linhas; consulta — os administradores da unidade cadastram)',
        'painel_ti' => 'Painel de TI para a TV (SS abertas, OS em andamento, indicadores e dispositivos IoT da Tecnologia)',
        'estoque' => 'Estoque de consumíveis (toner, cabos…; consulta e histórico — os administradores da unidade cadastram e movimentam)',
        // Ferramentaria (pedido do usuário em 17/12/2026): consulta para os perfis da Ferramentaria; só o Administrador de
        // Ferramentaria inclui e edita. As aprovações das SS da Ferramentaria exigem o PERFIL (Gestor de Projetos / Gestor da
        // Ferramentaria): nem o "*" dos administradores, nem grupo, nem liberação direta aprovam sem ele.
        'ferr_painel' => 'Ferramentaria › Painel TV (Kanban dos componentes por etapa)',
        'ferr_ferramentas' => 'Ferramentaria › Ferramentas / moldes (consulta — o Administrador de Ferramentaria cadastra)',
        'ferr_componentes' => 'Ferramentaria › Componentes (consulta — o Administrador de Ferramentaria cadastra)',
        'ferr_etapas' => 'Ferramentaria › Etapas (consulta — o Administrador de Ferramentaria cadastra)',
        'ferr_aprovar_projetos' => 'Ferramentaria: 1ª aprovação das SS (componentes e quantidade) — só com o perfil Gestor de Projetos',
        'ferr_aprovar_ferramentaria' => 'Ferramentaria: 2ª aprovação das SS (prioridade e etapas de cada componente; gera a OS) — só com o perfil Gestor da Ferramentaria',
        // Segurança › controle de acessos (dados PESSOAIS: veja 'permissoes_restritas'). O Administrador de Tecnologia
        // sempre vê; os outros só com a permissão marcada num grupo ou direto no usuário.
        'seguranca_painel' => 'Segurança: painel de logins (entradas, usuários ativos, sem uso, páginas mais abertas)',
        'seguranca_historico' => 'Segurança: histórico de logins (todas as tentativas de entrada, com filtros)',
        'seguranca_paginas' => 'Segurança: acesso às páginas (quem abriu qual tela e quando)',
        'seguranca_sessoes' => 'Segurança: sessões ativas (quem está conectado no portal e no app; desconectar)',
        // Auditoria de acessos (17/12/2026): o que cada usuário abre e de onde vem cada acesso (só leitura; editar o
        // usuário continua só para o Administrador de Tecnologia).
        'seguranca_auditoria' => 'Segurança: auditoria de acessos (o que cada usuário abre e por quê: perfil, grupo, liberação direta)',
        // Controle de APIs (21/12/2026): consultar as APIs que o portal oferece (endpoints, uso, erros) e suspender/reativar.
        'seguranca_apis' => 'Segurança: controle e monitoramento de APIs (endpoints, uso, erros, suspender; APIs externas, incidentes, consumidores)',
    ],

    // Explicação mostrada embaixo da permissão em Segurança › Grupos (e no cadastro do usuário), para o administrador
    // ver o que ela libera e quem pode tê-la.
    'permissoes_descricoes' => [
        'seguranca_apis' => 'Abre Segurança › Controle de APIs: as APIs que o portal oferece (aplicativo, integrador IoT, bot do Teams, formulários do site), com os endpoints, o uso por dia, os erros (com usuário e IP) e o botão para SUSPENDER ou reativar uma API inteira ou um endpoint. Suspender derruba quem usa aquela API na hora. Também abre Segurança › Monitoramento de APIs (APIs externas: cadastro, verificação, incidentes e consumidores; emitir e revogar chaves só o Administrador de Tecnologia). O Administrador de Tecnologia sempre tem; os outros só por grupo ou liberação direta (os administradores das áreas não têm pelo perfil).',
        'portaria_remover' => 'Remoções na Portaria (pedido do usuário em 14/12/2026): SÓ o Administrador de Tecnologia. Os operadores da portaria e os administradores das outras áreas não removem nem desativam nada cadastrado; nada é apagado do banco (desativado, ou STATUS 9 na nota fiscal) e o histórico continua nos relatórios. Também abre Portaria › Fornecedores das notas (corrigir o nome do fornecedor, com motivo; o CNPJ nunca muda). Marcar num grupo não libera para quem não tem o perfil Administrador de Tecnologia.',
    ],

    // Permissões que o "*" dos perfis de administrador de área NÃO cobre: só o Administrador de Tecnologia (que pode
    // tudo) ou quem as recebe num grupo ou direto no usuário (`usuario_permissoes`).
    'permissoes_restritas' => ['seguranca_painel', 'seguranca_historico', 'seguranca_paginas', 'seguranca_sessoes', 'seguranca_auditoria', 'seguranca_apis', 'integra_moderar',
        'integra_publicar', // 17/12/2026: publicar no Integra só pelo perfil Gestão do Integra, grupo ou liberação direta (o * dos administradores não cobre)
        'sugestoes_gerenciar', 'webmaster_contato', 'webmaster_trabalhe'],

    // Permissões de TODO usuário ATIVO, mesmo sem perfil (o resto do portal continua fechado para ele): o mural da
    // empresa (Integra) é para todos. Usuario::pode().
    'permissoes_todos_ativos' => ['integra', 'cardapio', 'sugestoes', 'igualdade_salarial', 'biblioteca', 'aniversariantes'],

    // "Início" da Produção (o antigo painel da página inicial: OEE de hoje, máquinas, OPs, assistente; pedido do usuário
    // em 10/12/2026, a página inicial do portal passou a ser o Integra): abre para quem tem qualquer uma destas.
    'permissoes_inicio_producao' => ['dashboard_maquina', 'timeline', 'producao_hora', 'apontamentos', 'apontamentos_producao',
        'empenhos_op', 'falta_produtos', 'ordens_producao', 'estruturas', 'roteiros', 'ferramentas', 'mao_obra', 'operadores', 'calculadora', 'assistente'],

    // Módulos que só abrem para quem tem o PERFIL do módulo (pedido do usuário em 03/12/2026): a permissão vale apenas
    // junto com o perfil — nem o "*" dos administradores, nem grupo, nem liberação direta abrem sem ele (os relatórios
    // da Portaria continuam liberados por grupo, mas só para quem também tem o perfil Portaria). Usuario::pode().
    'permissoes_exigem_perfil' => [
        'portaria_visitas' => 'portaria', 'portaria_frotas' => 'portaria', 'portaria_gestores' => 'portaria', 'portaria_notas' => 'portaria',
        'portaria_visitas_relatorio' => 'portaria', 'portaria_frotas_relatorio' => 'portaria',
        'portaria_gestores_relatorio' => 'portaria', 'portaria_notas_relatorio' => 'portaria',
        'faturamento_pedidos' => 'faturamento', 'faturamento_etapas' => 'faturamento',
        // Módulo Compras (18/12/2026): por enquanto só o Administrador de Tecnologia.
        'compras_pedidos' => 'admin_tecnologia',
        // Aba Tecnologia (Inventário de TI): só o Administrador de Tecnologia.
        'inventario_ti' => 'admin_tecnologia',
        // Tecnologia › Estoque (10/12/2026): na mesma aba, com a mesma regra.
        'estoque' => 'admin_tecnologia',
        // Remoções na Portaria (14/12/2026): só o Administrador de Tecnologia.
        'portaria_remover' => 'admin_tecnologia',
        // Controles da Gestão de RH (17/12/2026: um perfil por tela; só quem tem a opção entra no controle).
        'biblioteca_gerenciar' => 'rh_biblioteca',
        'aniversariantes_gerenciar' => 'rh_aniversariantes',
        'cardapio_gerenciar' => 'rh_cardapio',
        'integra_moderar' => 'rh_integra',
        // Aprovações das SS da Ferramentaria (17/12/2026): só com o check do perfil, mesmo sendo administrador.
        'ferr_aprovar_projetos' => 'gestor_projetos',
        'ferr_aprovar_ferramentaria' => 'gestor_ferramentaria',
    ],

    // Prioridades da solicitação de material (código => descrição), na ordem da lista. "nivel" pinta a prioridade na tela:
    // critica (vermelho), alta (laranja) ou normal.
    'prioridades_material' => [
        'AD' => ['descricao' => 'Atendimento administrativo prioritário', 'nivel' => 'alta'],
        'AL' => ['descricao' => 'Atendimento à legislação', 'nivel' => 'alta'],
        'DG' => ['descricao' => 'Solicitado por diretoria/gerência — prioritário', 'nivel' => 'alta'],
        'IO' => ['descricao' => 'Impede a operação com contorno', 'nivel' => 'alta'],
        'IP' => ['descricao' => 'Iminente paralisação de máquina', 'nivel' => 'critica'],
        'MP' => ['descricao' => 'Máquina parada', 'nivel' => 'critica'],
        'NO' => ['descricao' => 'Normal', 'nivel' => 'normal'],
        'PD' => ['descricao' => 'Projeto e desenvolvimento', 'nivel' => 'normal'],
        'PF' => ['descricao' => 'Paralisa faturamento', 'nivel' => 'critica'],
        'PU' => ['descricao' => 'Manutenção predial de urgência', 'nivel' => 'critica'],
        'RI' => ['descricao' => 'Risco à integridade física', 'nivel' => 'critica'],
        'SE' => ['descricao' => 'Sem estoque', 'nivel' => 'alta'],
    ],

    // Custo da OP × custo meta (SB9): divergência dentro desta faixa (0,05 = ±5%) fica neutra; acima, em vermelho;
    // abaixo, em verde.
    'custo_tolerancia' => (float) env('OEE_CUSTO_TOLERANCIA', 0.05),

    // Cronômetro de horas da manutenção esquecido rodando: ao encerrar, conta no máximo estas horas (o resto, à mão).
    'cronometro_max_horas' => (int) env('OEE_CRONOMETRO_MAX_HORAS', 12),

    // Canais de cada dispositivo IoT. Os dados das máquinas virão da tabela MQTT.dbo.IOT001 (integração futura):
    // cada máquina usa dispositivo + canal, e um mesmo dispositivo + canal não pode estar em duas máquinas.
    // Leituras do IoT gravadas pelo Integrador MQTT (gráfico de ciclos do Dashboard por máquina; só leitura). No SQL
    // Server é outro banco da mesma instância: o login do portal precisa de SELECT nela
    // (database/scripts/permissao_leitura_iot001.sql). Conexão vazia = a padrão do portal.
    'iot_leituras' => [
        'conexao' => env('IOT_LEITURAS_CONEXAO'),
        'tabela' => env('IOT_LEITURAS_TABELA', 'MQTT.dbo.IOT001'),
    ],

    'iot_canais' => ['chd1_value', 'chd2_value', 'chd3_value', 'chd4_value', 'chd5_value', 'chd6_value'],

    // Perfis de acesso (um usuário pode ter vários). "area" = em que área o perfil aparece no cadastro de usuários;
    // "unidades" = ambientes dos cadastros que o perfil enxerga; "solicita" = áreas para as quais pode ABRIR SS (os
    // Solicitantes e os Administradores, cada um para a sua área); "permissoes" = telas ('*' = todas). Os grupos
    // continuam somando permissões. Três áreas: Manutenção, Tecnologia e Ferramentaria. O Administrador de Tecnologia vê
    // tudo de tudo, inclusive a Segurança.
    // "O chamado é para:" de cada unidade (máquina, ativo, ferramenta/molde, item de TI, serviço geral): regra única no
    // CÓDIGO, App\Support\RecursosChamado (14/12/2026; não depende do config:cache do servidor).
    // "Compras no Protheus" (pedido/solicitação de compra pela tabela muro) na tela da OS: desligado por enquanto (pedido
    // do usuário em 04/12/2026, não vão usar). As tabelas, rotas e pedidos já gerados continuam; true volta o box.
    'os_compras_protheus' => (bool) env('OEE_OS_COMPRAS_PROTHEUS', false),

    'perfis_acesso' => [
        // ----- Área Manutenção (produção) -----
        'operador' => [
            'rotulo' => 'Operador',
            'area' => 'manutencao',
            'descricao' => 'Informa o apontamento real, vê as ordens de produção e a produção por hora das máquinas da unidade.',
            'unidades' => ['manutencao'],
            'permissoes' => ['apontamentos', 'ordens_producao', 'producao_hora', 'perdas_op'],
        ],
        'solicitante_manutencao' => [
            'rotulo' => 'Solicitante de Manutenção',
            'area' => 'manutencao',
            'descricao' => 'Abre solicitações de serviço (SS) para as áreas da Manutenção e acompanha as suas e as do seu centro de custo.',
            'unidades' => [],
            'solicita' => ['manutencao'],
            'permissoes' => ['os_solicitar'],
        ],
        'mantenedor_producao' => [
            'rotulo' => 'Mantenedor de Produção',
            'area' => 'manutencao',
            'descricao' => 'Vê, aprova e executa as SS/OS das áreas executantes dele e as máquinas de manutenção nos dashboards.',
            'unidades' => ['manutencao'],
            'permissoes' => ['dashboard_maquina', 'timeline', 'producao_hora', 'solicitacoes_manutencao', 'os_aprovar', 'os_painel', 'os_material'],
        ],
        'admin_producao' => [
            'rotulo' => 'Administrador de Produção',
            'area' => 'manutencao',
            'descricao' => 'Vê e cadastra tudo da produção/manutenção (abre e vê todas as SS/OS da Manutenção), exceto a Segurança.',
            'unidades' => ['manutencao'],
            'solicita' => ['manutencao'],
            'permissoes' => ['*'],
        ],
        // Escalonamento (pedido do usuário em 18/12/2026): recebem os alertas de SS sem atendimento e de OS sem conclusão
        // além da meta da área (App\Services\Manutencao\EscalonamentoManutencao) e veem as SS/OS da Manutenção.
        'gestor_manutencao' => [
            'rotulo' => 'Gestor de Manutenção',
            'area' => 'manutencao',
            'descricao' => 'Recebe o alerta (portal e aplicativo) das SS sem atendimento e das OS sem conclusão além da meta da área; vê as SS/OS da Manutenção, o painel, os indicadores e os apontamentos em tempo real.',
            'unidades' => ['manutencao'],
            'permissoes' => ['os_solicitar', 'os_painel', 'os_indicadores', 'os_tempo_real'],
        ],
        'diretor_industrial' => [
            'rotulo' => 'Diretor Industrial',
            'area' => 'manutencao',
            'descricao' => 'Recebe o alerta quando a SS/OS continua sem atendimento ou sem conclusão depois do aviso ao Gestor de Manutenção (tempo "Escalar diretor" da área); vê as SS/OS da Manutenção, o painel, os indicadores e os apontamentos em tempo real.',
            'unidades' => ['manutencao'],
            'permissoes' => ['os_solicitar', 'os_painel', 'os_indicadores', 'os_tempo_real'],
        ],
        // ----- Área Tecnologia -----
        'solicitante_tecnologia' => [
            'rotulo' => 'Solicitante de Tecnologia',
            'area' => 'tecnologia',
            'descricao' => 'Abre solicitações de serviço (SS) para as áreas de Tecnologia e acompanha as suas e as do seu centro de custo.',
            'unidades' => [],
            'solicita' => ['tecnologia'],
            'permissoes' => ['os_solicitar'],
        ],
        'mantenedor_tecnologia' => [
            'rotulo' => 'Mantenedor de Tecnologia',
            'area' => 'tecnologia',
            'descricao' => 'Vê, aprova e executa as SS/OS das áreas executantes dele e vê equipamentos, o inventário de TI e dashboards de tecnologia.',
            'unidades' => ['tecnologia'],
            'permissoes' => ['dashboard_maquina', 'timeline', 'producao_hora', 'solicitacoes_manutencao', 'os_aprovar', 'os_painel', 'os_material'],
        ],
        'admin_tecnologia' => [
            'rotulo' => 'Administrador de Tecnologia',
            'area' => 'tecnologia',
            'descricao' => 'Vê e cadastra tudo da tecnologia (abre e vê todas as SS/OS da Tecnologia) e cuida da Segurança (usuários, grupos, acessos e banco de dados). Outras unidades só com os perfis delas.',
            'unidades' => ['tecnologia'],
            'solicita' => ['tecnologia'],
            'permissoes' => ['*'],
        ],
        // ----- Área Ferramentaria -----
        'solicitante_ferramentaria' => [
            'rotulo' => 'Solicitante de Ferramentaria',
            'area' => 'ferramentaria',
            'descricao' => 'Abre solicitações de serviço (SS) para a Ferramentaria e acompanha as suas e as do seu centro de custo.',
            'unidades' => [],
            'solicita' => ['ferramentaria'],
            // Menu (21/12/2026): o solicitante vê só Solicitações (SS) e Ordens de serviço da Ferramentaria.
            'permissoes' => ['os_solicitar'],
        ],
        'mantenedor_ferramentaria' => [
            'rotulo' => 'Mantenedor de Ferramentaria',
            'area' => 'ferramentaria',
            'descricao' => 'Executa as OS da Ferramentaria e aponta horas. Não aprova SS (as aprovações são dos Gestores de Projetos e da Ferramentaria).',
            'unidades' => ['ferramentaria'],
            'permissoes' => ['dashboard_maquina', 'timeline', 'producao_hora', 'solicitacoes_manutencao', 'os_aprovar', 'os_painel', 'os_material',
                'ferr_painel', 'ferr_ferramentas', 'ferr_componentes', 'ferr_etapas'],
        ],
        'admin_ferramentaria' => [
            'rotulo' => 'Administrador de Ferramentaria',
            'area' => 'ferramentaria',
            'descricao' => 'Cadastra tudo da Ferramentaria (ferramentas/moldes, componentes, etapas…) e vê todas as SS/OS dela, exceto a Segurança. Não aprova SS só por ser administrador.',
            'unidades' => ['ferramentaria'],
            'solicita' => ['ferramentaria'],
            'permissoes' => ['*'],
        ],
        // Aprovação das SS da Ferramentaria em 2 níveis (pedido do usuário em 17/12/2026): só quem tem o check aprova.
        'gestor_projetos' => [
            'rotulo' => 'Gestor de Projetos',
            'area' => 'ferramentaria',
            'descricao' => 'Faz a 1ª aprovação das SS da Ferramentaria: componentes, imagem e quantidade a fabricar.',
            'unidades' => ['ferramentaria'],
            'permissoes' => ['os_solicitar', 'ferr_aprovar_projetos', 'ferr_painel', 'ferr_ferramentas', 'ferr_componentes', 'ferr_etapas'],
        ],
        'gestor_ferramentaria' => [
            'rotulo' => 'Gestor da Ferramentaria',
            'area' => 'ferramentaria',
            'descricao' => 'Faz a 2ª aprovação das SS da Ferramentaria: prioridade e etapas de cada componente; gera a OS.',
            'unidades' => ['ferramentaria'],
            'permissoes' => ['os_solicitar', 'ferr_aprovar_ferramentaria', 'ferr_painel', 'ferr_ferramentas', 'ferr_componentes', 'ferr_etapas'],
        ],
        // ----- Portaria (fora das três áreas: as tabelas da Portaria não têm unidade) -----
        'portaria' => [
            'rotulo' => 'Portaria',
            'area' => 'portaria',
            'descricao' => 'Registra a entrada e a saída de visitas, frotas, gestores e notas fiscais (não edita cadastros nem movimentos). Os relatórios são liberados por grupo.',
            'unidades' => [],
            'permissoes' => ['portaria_visitas', 'portaria_frotas', 'portaria_gestores', 'portaria_notas'],
        ],
        // ----- Faturamento (fora das três áreas: os pedidos de venda não têm unidade) -----
        'faturamento' => [
            'rotulo' => 'Faturamento',
            'area' => 'faturamento',
            'descricao' => 'Vê o menu Faturamento: pedidos de venda por etapa e as regras das etapas dos pedidos.',
            'unidades' => [],
            'permissoes' => ['faturamento_pedidos', 'faturamento_etapas'],
        ],
        // ----- Gestão de RH (fora das três áreas) — separada por tela em 17/12/2026 (pedido do usuário): cada controle é
        // uma opção própria; a pessoa pode ter uma, várias ou nenhuma, e SÓ quem tem a opção entra no controle
        // (`permissoes_exigem_perfil`: nem o "*" dos administradores, nem grupo, nem liberação direta sem o perfil). -----
        'rh_integra' => [
            'rotulo' => 'Gestão do Integra',
            'area' => 'rh',
            'descricao' => 'Gerencia as postagens do Integra: cria postagens e edita, exclui e fixa qualquer uma, exclui comentários e cuida dos assuntos (moderação).',
            'unidades' => [],
            'permissoes' => ['integra_publicar', 'integra_moderar'],
        ],
        'rh_cardapio' => [
            'rotulo' => 'Controle do Cardápio',
            'area' => 'rh',
            'descricao' => 'Troca o cardápio da semana, cuida das opções de prato (dias, prazo, premium) e vê os pedidos do dia.',
            'unidades' => [],
            'permissoes' => ['cardapio_gerenciar'],
        ],
        'rh_biblioteca' => [
            'rotulo' => 'Controle da Biblioteca',
            'area' => 'rh',
            'descricao' => 'Cadastra e edita livros, autores, editoras e categorias, empresta, prorroga e devolve; recebe os avisos dos atrasados.',
            'unidades' => [],
            'permissoes' => ['biblioteca_gerenciar'],
        ],
        'rh_aniversariantes' => [
            'rotulo' => 'Controle dos Aniversariantes',
            'area' => 'rh',
            'descricao' => 'Envia a planilha do mês, liga cada pessoa ao login do portal e publica a postagem do dia no Integra.',
            'unidades' => [],
            'permissoes' => ['aniversariantes_gerenciar'],
        ],
        // Perfil ANTIGO (14/12/2026), substituído pelos quatro acima: não dá mais acesso a nada e não aparece no cadastro
        // (as linhas de quem o tinha continuam no banco; `perfis:separar-gestao-rh` copia para os novos, se o usuário decidir).
        'gestao_rh' => [
            'rotulo' => 'Gestão de RH (antigo)',
            'area' => 'rh',
            'legado' => true,
            'descricao' => 'Substituído por Gestão do Integra, Controle do Cardápio, Controle da Biblioteca e Controle dos Aniversariantes.',
            'unidades' => [],
            'permissoes' => [],
        ],
        // ----- Webmaster (fora das três áreas: o site público não tem unidade; pedido do usuário em 14/12/2026) —
        // separado por tela em 18/12/2026 (pedido do usuário): Contato e Trabalhe conosco são opções próprias; a pessoa
        // pode ter uma, as duas ou nenhuma. -----
        'wm_contato' => [
            'rotulo' => 'Contato',
            'area' => 'webmaster',
            'descricao' => 'Webmaster › Contato: assuntos do formulário de contato do site, quem recebe cada um e as mensagens recebidas.',
            'unidades' => [],
            'permissoes' => ['webmaster_contato'],
        ],
        'wm_trabalhe' => [
            'rotulo' => 'Trabalhe conosco',
            'area' => 'webmaster',
            'descricao' => 'Webmaster › Trabalhe conosco: oportunidades publicadas no site e currículos recebidos.',
            'unidades' => [],
            'permissoes' => ['webmaster_trabalhe'],
        ],
        // Perfil ANTIGO (14/12/2026), substituído pelos dois acima: continua dando as duas telas a quem ainda o tem, mas
        // não aparece no cadastro; ao abrir o cadastro do usuário (ou do grupo) os dois novos já vêm marcados no lugar
        // dele (`substituido_por`, `App\Support\PerfisLegados`), então salvar troca o antigo pelos novos sem perder acesso.
        'webmaster' => [
            'rotulo' => 'Webmaster (antigo)',
            'area' => 'webmaster',
            'legado' => true,
            'substituido_por' => ['wm_contato', 'wm_trabalhe'],
            'descricao' => 'Substituído por Contato e Trabalhe conosco.',
            'unidades' => [],
            'permissoes' => ['webmaster_contato', 'webmaster_trabalhe'],
        ],
    ],

    // Unidades (áreas) dos cadastros. "ambos" (valor gravado) = cadastro de TODAS as áreas.
    'unidades' => [
        'manutencao' => 'Manutenção',
        'tecnologia' => 'Tecnologia',
        'ferramentaria' => 'Ferramentaria',
        'ambos' => 'Todas',
    ],

    // Perfil de administrador de cada área (cadastros da área, aprovações e tudo o que é da área).
    'admins_area' => [
        'manutencao' => 'admin_producao',
        'tecnologia' => 'admin_tecnologia',
        'ferramentaria' => 'admin_ferramentaria',
    ],

    // Perfil de mantenedor de cada área.
    'mantenedores_area' => [
        'manutencao' => 'mantenedor_producao',
        'tecnologia' => 'mantenedor_tecnologia',
        'ferramentaria' => 'mantenedor_ferramentaria',
    ],

    // Hora em que o "dia de produção" começa na Timeline (o dia vai desta hora até a mesma hora do dia seguinte).
    'timeline_inicio_dia' => env('TIMELINE_INICIO_DIA', '06:00'),

    // Dispositivo IoT sem sinal há mais que estes minutos aparece como "sem sinal".
    'iot_minutos_sem_sinal' => (int) env('IOT_MINUTOS_SEM_SINAL', 5),

    // Datas ficam em UTC no banco e são exibidas neste fuso.
    'fuso_exibicao' => env('FUSO_EXIBICAO', 'America/Sao_Paulo'),

    // Controle de acessos (Segurança): cada página aberta no portal vai para `acessos_paginas`. Linhas mais antigas que
    // `dias_retencao` são apagadas pelo `acessos:limpar-paginas` (diário; 0 = guarda para sempre). `minutos_ultimo_acesso`:
    // de quanto em quanto tempo, no máximo, `usuarios.ultimo_acesso_em` é regravado. `dias_sem_uso`: padrão do painel.
    'acessos_paginas' => [
        'registrar' => (bool) env('ACESSOS_PAGINAS_REGISTRAR', true),
        'dias_retencao' => (int) env('ACESSOS_PAGINAS_DIAS_RETENCAO', 180),
        'minutos_ultimo_acesso' => 5,
        'dias_sem_uso' => 60,
    ],
];
