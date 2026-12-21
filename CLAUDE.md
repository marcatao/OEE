# OEE Alumbra — instruções para o Claude

Portal Laravel 13 (PHP 8.3, versão do servidor) de dashboards de produção e cálculos de OEE. Login pelo Microsoft Entra ID, dados no
SQL Server. Escreva código, textos de tela, comentários e mensagens de commit em português do Brasil.

## Regras do projeto

- O **Entra ID só autentica** a entrada (`app/Services/EntraId.php`). O usuário é cadastrado no banco no primeiro
  login (`usuarios`, chave `entra_oid`, nunca o e-mail) e nasce **sem acesso** (sem perfil não vê nada: tela "Sem perfil cadastrado", `unidadesVisiveis()` = []); só os e-mails de `config('oee.admins')`
  (padrão `marcato@alumbra.com.br`) nascem `admin`. "Sem perfil" (aviso INFORMATIVO da tela Usuários, filtro e cartão do Produção › Início; 18/12/2026) = `Usuario::semPerfil()`: nem perfil próprio nem por grupo ativo — só veem as páginas públicas, não é pendência. Todo login vai para `registros_login`. **Sair** (pedido do usuário
  em 14/12/2026) encerra SÓ a sessão do portal e volta para `/intranet` (→ tela de entrada); NÃO chama o logout da
  Microsoft (a tela "Escolha uma conta" não aparece; a conta continua conectada no navegador). Importação de todas as contas do Entra ID
  (`App\Services\ImportadorUsuariosEntra`, botão em Segurança › Usuários e `usuarios:importar-entra` diário; permissão de
  APLICATIVO `User.Read.All`): só membros habilitados, novos nascem INATIVOS (bloqueados) e sem perfil; de quem existe só
  muda a SITUAÇÃO, e só com o espelho ligado (abaixo).
  **Sincronização Entra ID** (Segurança › Sincronização Entra ID, `admin.entra*`, `perfil:admin_tecnologia`; pedido do
  usuário em 18/12/2026): regra ÚNICA `App\Services\Entra\SincronizacaoEntra`. Agenda (`entra_sincronizacao_agenda`, UMA
  linha; sem linha = padrão do código: todo dia 04:47, contas + grupos, sem espelho = o de antes) com dias da semana e
  até 6 horários LOCAIS; o agendador `entra:sincronizar-agendada` (a cada minuto; substituiu os `dailyAt` de
  `usuarios:importar-entra`/`grupos:importar-entra`, que continuam como comandos) roda o horário que passou há até
  `TOLERANCIA_MIN` e ainda não rodou, ou o "Sincronizar agora" da tela (fila `executar_agora_em`; nunca dentro da
  requisição). Cada alteração da agenda = linha em `entra_sincronizacao_historico` (quem, quando, antes/depois, resumo);
  cada execução em `entra_sincronizacoes`; cada usuário/grupo ativado ou desativado em `entra_sincronizacao_mudancas`.
  **Entra → portal** (`espelhar_situacao`, nasce DESLIGADO): conta habilitada = ativo (contas novas também nascem ativas,
  sem perfil), desabilitada ou apagada (só id GUID e leitura inteira) = desativado + celulares desconectados; quem foi
  desativado à mão só no portal (`usuarios.bloqueado_no_portal_em`) não volta; trava: desativar mais que max(10, 20% dos
  ativos) de uma vez = nada desativado + aviso. `usuarios.entra_conta_habilitada|entra_situacao_em` sempre gravados.
  Grupo que some do Entra fica inativo (`grupos.desativado_pelo_entra_em`) e, se voltar, ativo de novo (o desativado à
  mão no portal não). Grupo com perfil NÃO desbloqueia conta desabilitada no Entra nem bloqueada no portal
  (`Usuario::scopePodeDesbloquearPorGrupo`). **Portal → Entra** (`refletir_no_entra`, nasce DESLIGADO): mudar a Situação
  no cadastro do usuário faz `PATCH /users/{oid}` `accountEnabled` (permissão de APLICATIVO
  `User.EnableDisableAccount.All`; `ImportadorUsuariosEntra::definirContaHabilitada`); nunca desabilita os e-mails de
  `oee.admins`; recusa do Entra = aviso na tela, `erro_no_entra` e bloqueio só no portal. "Última sincronização" e
  "Próxima" nas telas Usuários e Grupos (`cadastros._ultima-sincronizacao-entra`); "Conta no Entra ID" no cadastro.
- Três áreas (unidades): **Manutenção** (produção), **Tecnologia** e **Ferramentaria**. Acesso por **perfis** (vários
  por usuário, tabela `usuario_perfis`, definição em `config('oee.perfis_acesso')`: operador; solicitante, mantenedor e
  administrador de cada área — `solicitante_manutencao|tecnologia|ferramentaria`, `mantenedor_producao|tecnologia|
  ferramentaria`, `admin_producao|tecnologia|ferramentaria`; mapas `oee.admins_area` e `oee.mantenedores_area`; cada
  perfil com unidades e permissões de página) + **grupos** (somam páginas, `grupo_permissoes`, catálogo em
  `config('oee.permissoes')`, e, se o administrador marcar, PERFIS: `grupos.perfis` JSON; `Usuario::perfisAcesso()` =
  `perfisProprios()` + `perfisDosGrupos()` dos grupos ATIVOS; o cadastro do usuário mostra "pelo grupo" e grava só os
  próprios). **Grupos do Entra ID** (pedido do usuário em 30/11/2026): só GRUPOS DE SEGURANÇA (Microsoft 365/Unified
  fora), `App\Services\ImportadorGruposEntra` (botão em Segurança › Grupos — em ETAPAS JSON com progresso, estado no
  cache, membros por `$batch` de 20 grupos, cada grupo gravado numa transação, sumidos só desativados no fim e lista
  vazia = erro: parar no meio não apaga nada; a lista tem busca e filtros — + `grupos:importar-entra` diário 04:57;
  permissão de APLICATIVO `GroupMember.Read.All`); "Entra manda": membros (transitivos) só no Entra, copiados a cada
  importação (`grupos.entra_id`; nome/descrição do Entra; grupo que some = inativo e sem membros, nunca apagado); no
  portal o administrador só escolhe situação, páginas e perfis; quem ENTRA num grupo ativo que dá perfil (ou quando o
  administrador marca perfil no grupo) é desbloqueado (`ativo`); o cadastro do usuário não mexe nos grupos do Entra. **Módulos só com o perfil** (pedido do usuário em 03/12/2026; `oee.permissoes_exigem_perfil`, conferido em `Usuario::pode()`): Portaria (`portaria_*`, inclusive relatórios) só com o perfil `portaria`, Faturamento (`faturamento_*`) só com o perfil `faturamento` (área própria no cadastro do usuário; idem Gestão de RH: um perfil por tela, `rh_integra|rh_cardapio|rh_biblioteca|rh_aniversariantes`) e a aba Tecnologia (`inventario_ti`) só com `admin_tecnologia` — nem o `*` dos administradores, nem grupo, nem liberação direta abrem sem o perfil; "Meus equipamentos" fica no Meu perfil e no aviso do termo. Perfil NOVO em `perfis_acesso` = migração que refaz a regra CHECK `ck_usuario_perfis_perfil` do SQL Server (sem ela o cadastro do usuário dá erro 500 só no servidor; `RegraPerfisBancoTest` confere). Usuário sem linhas em `usuario_perfis` segue a coluna antiga `perfil` (admin = todos os
  perfis, operador = operador). Administrador de Tecnologia abre todas as PÁGINAS e é o único na aba **Segurança**
  (usuários, grupos, banco, aplicativo: `perfil:admin_tecnologia`; controle de acessos por permissão restrita, ver abaixo), mas DADOS só da Tecnologia: ninguém vê unidade que
  não está habilitada nos perfis dele (cadastros, filtros, listas, SS/OS, app; `AcessoOs::unidadesHabilitadas` =
  unidades dos perfis + as em que é Solicitante; `AcessoOs::filtrar` nunca passa delas); quem é APENAS solicitante vê só as SS/OS
  que abriu e as do seu centro de custo (`AcessoOs::centroCustoDo`, do Entra ID; sem centro de custo, só as suas), nas
  unidades em que é solicitante; cadastros = `perfil:admin_producao,admin_tecnologia,
  admin_ferramentaria`. Use `Usuario::pode()`, `ehAdmin()`, `podeSeguranca()`, `temPerfil()`, `areasAdministradas()` e
  `App\Support\Unidades::areas()` (nunca escreva a lista de áreas fixa no código).
- **Módulo OEE** (menu lateral, pedido do usuário em 21/12/2026): os antigos blocos Dashboards e Produção viraram UM
  bloco "OEE" (`layouts.partials.menu.oee`, `data-bloco="oee"`) com SUBMÓDULOS (subtítulos `.menu-subsecao`):
  Dashboards (Início, Dashboard por máquina, Timeline, Produção por hora), Produção (Apontamento real, Apontamentos OP,
  Ordens de produção, Empenhos OP, Falta de produtos, Estruturas, Roteiros, Ferramentas), Relatórios (Falta de produtos
  mensal — `falta-produtos.relatorio`, agora no menu — e Calculadora de OEE) e Cadastros (Máquinas, Plantas e linhas,
  Calendários, Legendas, Operadores, Mão de obra). Regra ÚNICA em `App\Support\MenuOee::submodulos` (submódulo sem link
  some). Só a organização mudou: ACESSOS IGUAIS (mesmas permissões/condições de cada link, rotas e endereços; pedido do
  usuário). `ModuloAtual` = chave `oee` ("Módulo OEE"); `MenusPermissoes` agrupa as páginas em "OEE". Página nova do
  OEE: acrescente em `MenuOee` e o padrão da rota em `ModuloAtual::MODULOS['oee']`.
- **Submódulos nos demais blocos** (pedido do usuário em 21/12/2026, "igual ao módulo OEE, separando por tipo de
  páginas"): partial ÚNICO `layouts.partials.menu.submodulos` (bloco + `.menu-subsecao`; item com `href` = link externo,
  o GRHNET). Chamados (Ordens de serviço, Manutenção, Ferramentaria, Tecnologia): `MenuOrdensServico::submodulos` agrupa
  os MESMOS `itens()` por `SUBMODULOS` (Dashboards · Chamados · Materiais e estoque · Equipamentos de TI · Relatórios ·
  Cadastros; item sem submódulo cai em Cadastros). Compras, Faturamento, Portaria, Recursos humanos, Webmaster e
  Segurança: `App\Support\MenuSubmodulos::submodulos($u, $bloco)` (`agrupar` tira item sem acesso e submódulo vazio;
  Portaria só aparece com alguma tela de registro/relatório, como antes). Acessos iguais. Página nova num bloco:
  acrescente no submódulo certo.
- **Controle de APIs** (Segurança › Controle de APIs, `admin.apis`, pedido do usuário em 21/12/2026; permissão RESTRITA
  `seguranca_apis`): as APIs que o portal OFERECE ficam em `config/apis.php` (catálogo por prefixo do NOME da rota:
  `api.app.`, `api.iot.`, `api.teams.`, `site.api.`); os endpoints são lidos das rotas (`ControleApis::endpoints`: método,
  endereço, token/perfil/permissão, throttle). Middleware `ControleApi` (prepend no grupo `api`; alias `controle-api` nas
  rotas de API fora dele, como as do site) recusa com 503 `{"erro":"api_suspensa"}` a API (`api:x`) ou endpoint
  (`rota:nome`) suspenso — antes do token e dos limites; cache `apis.segundos_cache` — e conta cada chamada em
  `uso_apis` (UMA linha por hora+rota+método+faixa 2xx..5xx, update incremental; nunca uma linha por chamada) e, se 4xx/5xx,
  o detalhe em `erros_apis` (usuário, IP, mensagem do JSON). Suspender exige motivo; `controle_apis` (situação atual) +
  `controle_apis_historico`. Retenção `apis:limpar` (diário 03:37; `apis.dias_erros` 30, `apis.dias_uso` 400; só essas
  tabelas). API NOVA: acrescente em `config/apis.php` e, fora do grupo `api`, ponha `controle-api` na rota.
- **Monitoramento de APIs** (Segurança › Monitoramento de APIs, `admin.monitor-apis*`, pedido do usuário em 21/12/2026:
  o projeto "Gerenciador de APIs da Intranet" do claude.ai trazido para o portal; mesma permissão `seguranca_apis`;
  emitir/revogar chave só `podeSeguranca()`): as APIs EXTERNAS (Protheus REST, Mercanet, site, portaria…), enquanto o
  Controle de APIs cuida das que o portal oferece. Regra ÚNICA `App\Services\Seguranca\MonitorApis` (verificação,
  incidentes, alertas, métricas, pontos de atenção, trilha, retenção) + `ChavesApis` (chaves e telemetria); modelos em
  `App\Models\MonitorApis`; config `apis.monitor`. Cadastro `monitor_apis` (código, origem, ambiente, situação rascunho |
  ativa | depreciada | desativada — desativada, nunca excluída —, criticidade, responsável = usuário do portal ou e-mail,
  LGPD, documentação/OpenAPI; credencial do monitor CIFRADA pela APP_KEY, nunca volta para a tela). Endereço recusado se
  não for http/https, tiver usuário/senha ou for metadados de nuvem/169.254.* (SSRF; também na hora de verificar, pelo
  DNS). Comando `apis:verificar` (a cada minuto, orçamento `orcamento_s`): endpoints ATIVOS das APIs ativa/depreciada
  no intervalo de cada um (`monitor_apis_endpoints`; removido = `excluido_em`), certificado TLS a cada 12 h; N falhas
  seguidas (`falhas_para_incidente`) = incidente (um aberto por API + tipo + endpoint), fecha sozinho na recuperação;
  certificado a `cert_alerta_dias` = incidente. Cada abertura/volta = linha em `monitor_apis_alertas` → gatilho do Teams
  `api_incidente` (e `api_resumo_semanal`, segunda 07:30) + e-mail ao responsável e `APIS_ALERTA_EMAILS` pelo
  `ServidorSmtp`, SÓ no comando (nunca na requisição). Chaves `alb_<8>_<40>` (`monitor_apis_chaves`: só o SHA-256; o valor
  aparece UMA vez, resposta `no-store`; consumo nasce com 1 ano; revogar = `revogada_em`). API sem login
  `/oee/api/monitor/v1/telemetria|chaves/validar` (`api.monitor.*`, no catálogo do Controle de APIs; chave de TELEMETRIA
  da própria API; query string descartada). Trilha `monitor_apis_eventos` (sem segredos, nunca apagada); retenção no
  `apis:limpar` (`dias_verificacoes` 90, `dias_requisicoes` 30). Testes: `MonitorApisTest`.
- **Controle de logins e acessos** (Segurança, pedido do usuário em 26/11/2026; dados PESSOAIS): Painel de logins
  (`cadastros.painel-acessos`, `App\Services\Seguranca\PainelAcessos`: entradas por dia/hora no fuso local, recusas por
  motivo, ativos hoje = login, página ou app, páginas mais abertas, último uso de cada usuário ativo com "nunca entrou" e
  "sem uso há N dias" para bloquear; o bloco "Último uso" começa RECOLHIDO e tem busca + a opção "Recusados na conexão" = `PainelAcessos::recusados`, um por e-mail, filtro motivo/dia; cada dia do gráfico e "Entradas hoje" abrem o Histórico daquele dia — 17/12/2026), Histórico de logins (`cadastros.acessos`, filtros período/usuário/e-mail/resultado/
  motivo/IP, sem CSV), Acesso às páginas (`cadastros.acessos-paginas`) e Sessões ativas (`cadastros.sessoes`,
  `SessoesAtivas`: tabela `sessions` com SESSION_DRIVER=database + tokens válidos do app; "Desconectar" apaga a sessão ou
  revoga o token; o id da sessão nunca vai para a tela, só o SHA-256). **Auditoria de acessos** (17/12/2026, prévia
  aprovada; `cadastros.auditoria`, permissão RESTRITA `seguranca_auditoria`, `AuditoriaAcessosController` + regra
  `App\Services\Seguranca\AuditoriaAcessos`, telas `cadastros.auditoria.*`, CSS `.aud-*`, cor `--aud-restrita`): o que
  cada usuário abre e DE ONDE vem (perfil próprio, perfil pelo grupo, grupo, liberação direta, todos os ativos), abas Por
  usuário · Por página · Matriz por módulo, indicadores-filtro, pontos de atenção (liberação direta e repetida, página
  restrita, "recebe e não abre" = exige perfil/sem perfil, sem uso há `DIAS_SEM_USO` 90 dias, mobile), CSV;
  **"recebe e não abre" só com concessão DE PROPÓSITO** (pedido do usuário em 18/12/2026): grupo, liberação direta ou
  perfil que CITA a página (`AuditoriaAcessos::origensExplicitas|semEfeito`; o texto diz a origem: "pelo grupo X; exige o
  perfil Y"); o "todas as páginas" (origem `amplo` do `RegraPermissao`: "*" dos administradores de área e Administrador
  de Tecnologia) num módulo que exige perfil próprio = `foraDoAlcance` (esperado, nunca ponto de atenção nem indicador
  nem "Quem recebe"): bloco cinza "Módulos que exigem perfil próprio" em "Informações" do detalhe (`fora_do_alcance`,
  agrupado pelo perfil exigido); `ATENCAO[...][2]` = nível `atencao` | `info` (mobile e bloqueado com perfil = Informações); detalhe no
  quadro do `[data-detalhe-url]` (`data-detalhe-rotulo`, `data-detalhe-abrir`); "Editar usuário" (só `podeSeguranca()`)
  leva `?voltar=auditoria` e o salvar volta com `?abrir=ID`. Não altera acesso nenhum. **Boas práticas** (pedido do
  usuário em 17/12/2026): REVISÃO PERIÓDICA (recertificação) por usuário (`acessos_revisoes`, `RevisaoAcesso`, rota
  `cadastros.auditoria.revisar`; resultado `adequado` | `ajustar` — ajustar exige observação; cada revisão = linha nova;
  ninguém revisa a si mesmo; só usuário ativo com perfil) com prazo `DIAS_REVISAO` 180 / `DIAS_REVISAO_PRIVILEGIADO` 90
  (administrador ou quem abre página restrita) e situação nunca | em_dia | atrasada | mudou (`impressao` = SHA-256 das
  CONCESSÕES — perfis efetivos, grupos ativos, páginas dos grupos e diretas; mudar o catálogo do config NÃO conta) |
  ajustar, indicador, filtro, coluna e CSV — **NENHUM ACESSO EXPIRA** (pedido do usuário em 17/12/2026): o prazo é só
  RECOMENDADO e a revisão (atrasada ou "ajustar") só avisa; o acesso do Administrador de Tecnologia e o concedido aos
  demais só mudam por alteração MANUAL dele no cadastro (`test_nenhum_acesso_expira_...`); ele vê todos os usuários; "desde … por …" de cada perfil próprio e liberação direta
  (`usuario_perfis|usuario_permissoes.criado_em/por`); exportação do CSV registrada em `acessos_auditoria_eventos` (sem
  retenção; lista "Exportações registradas" na tela); "Gerado em … por …" na tela/impressão; respostas com
  `Cache-Control: no-store`; o detalhe calcula SÓ aquele usuário (`AuditoriaAcessos::usuario`), a lista tudo em lote
  com o config lido uma vez (`RegraPermissao::configuracao`; ~150 ms para 500 usuários). **`Usuario::pode()` = regra ÚNICA
  `App\Support\RegraPermissao::avaliar`** (devolve também as origens e o motivo; `explicarPermissao`), a mesma da
  auditoria, que monta todos os usuários em lote (`Usuario::perfisGravados|juntarPerfis|unidadesDosPerfis`) — mudou uma
  regra de acesso? mude SÓ lá (`AuditoriaAcessosTest` confere portal × auditoria em todas as páginas). Permissões `seguranca_painel|historico|paginas|
  sessoes` são RESTRITAS (`oee.permissoes_restritas`): o `*` dos administradores de área NÃO as cobre; só o Administrador
  de Tecnologia ou quem as recebe num grupo ou DIRETO no usuário. Usuários e Grupos continuam `perfil:admin_tecnologia`.
  **Edição do usuário** (14/12/2026): Situação no topo (campo do form pelo atributo `form`); Grupos e Páginas recolhidos
  (`[data-selecao]`, item 10 de `componentes.js`: busca, filtro Selecionados/Não/Todos, marcados no topo), páginas agrupadas
  pelos menus (`App\Support\MenusPermissoes`: página nova de outro menu que não Produção = acrescente lá).
  **Liberação direta por usuário**: `usuario_permissoes` (Segurança › Usuários, "Páginas liberadas só para este usuário";
  `Usuario::permissoesDiretas`/`definirPermissoesDiretas`; `permissoes()` = grupos ativos + diretas; exige perfil, como
  os grupos). Middleware `RegistrarAcessoPagina` (grupo web) grava em `acessos_paginas` todo GET HTML 200 de usuário
  logado (não JSON/AJAX/`?parcial=1`/API) e `usuarios.ultimo_acesso_em` (no máx. a cada 5 min, direto na tabela);
  retenção `oee.acessos_paginas.dias_retencao` (180; 0 = para sempre) pelo `acessos:limpar-paginas` (diário 03:23, em
  lotes, apaga SÓ dessa tabela — `registros_login` nunca é apagado). Tela nova de Segurança com dados de pessoas: use
  `partials.usuario-seguranca` (link para o cadastro só para quem tem `podeSeguranca()`).
- **Mensagens pelo Microsoft Teams** (Segurança › Parâmetros do Teams, `admin.teams*`, `perfil:admin_tecnologia`;
  pedido do usuário em 09/12/2026): a Microsoft não deixa o aplicativo mandar chat sozinho, então as mensagens saem em
  nome de uma **conta remetente** do Office 365 (escolha do usuário; com licença do Teams) conectada UMA vez na tela por
  OAuth "authorization code" com o MESMO registro do Entra ID do login e permissões DELEGADAS
  (`ContaRemetenteTeams::ESCOPOS`: Chat.Create, ChatMessage.Send, ChannelMessage.Send, Team.ReadBasic.All,
  Channel.ReadBasic.All, Chat.ReadBasic, offline_access; consentimento do administrador) — o retorno
  `admin.teams.retorno` precisa estar nos URIs de redirecionamento (Web) do registro. `teams_conta` (uma linha; refresh
  e access token CRIPTOGRAFADOS pela APP_KEY, renovados sozinhos; desconectar apaga os tokens) e `teams_mensagens`
  (histórico de todo envio, com erro). Regra ÚNICA de envio `App\Services\Teams\MensageiroTeams`: para USUÁRIO do
  portal (ativo, que já entrou pelo Office 365: `ultimo_login_em` + `entra_oid`) = chat individual da conta remetente
  (`POST /chats` oneOnOne) + mensagem; para GRUPO DO TEAMS (escolha do usuário) = canal de equipe ou chat em grupo de
  que a conta remetente participa (`gruposDoTeams`, cache 10 min). Texto simples escapado (quebras = `<br>`), até
  `TEXTO_MAX`. Novos avisos SEMPRE pelo `MensageiroTeams`, nunca o Graph direto.
  **Gatilhos** (mesma tela, 09/12/2026): catálogo `App\Services\Teams\GatilhosTeams::CATALOGO` (linha em
  `teams_gatilhos` criada na 1ª vez, desligada); na tela cada gatilho liga/desliga e escolhe usuários e grupos do Teams
  (`teams_gatilho_destinos`; ligar sem destino é recusado). Comando `teams:gatilhos` (agendador, a cada minuto, NUNCA
  dentro da sincronização) detecta e envia: cada acontecimento vira UM aviso (`teams_gatilho_avisos`, chave única por
  gatilho = nunca avisa duas vezes; erro tenta de novo até `TENTATIVAS`, só para os destinos que faltaram, `enviados`);
  ao LIGAR, o que já existia não vira mensagem (`ultimo_id` / `ativado_em`); `teams_mensagens.gatilho_id` no histórico.
  `falta_produto_nova`: faltas (`faltas_produto`) com id > `ultimo_id` ainda em falta (P/A) — "O produto COD - DESC está
  em falta (N solicitadas), solicitada por ZB5_SOLICI em dd/mm/aaaa às HH:MM." (`solicitado_em` local).
  `falta_produto_atendida` ("Falta de produto atendida ou alterada"; refeito em 21/12/2026, pedido do usuário: TODA
  alteração da ZB5 vira aviso no grupo): compara cada falta com `sincronizado_em` desde o ligar (no máx. `DIAS_JANELA`)
  com o último estado visto (`teams_faltas_estado`, `EstadoFaltaTeams`: situação, quantidades, produto, pedido,
  excluída; a 1ª execução fotografa todas sem avisar) e lê SÓ as que não batem (antes pegava as 500 mais ANTIGAS da
  janela e as novas se perdiam): atendida parcial/total (chave antiga id + situação + quantidade atendida), cancelada,
  reaberta, excluída no Protheus ou alterada (quantidade solicitada, produto, pedido), com "**Alterações:** de → para".
  Todo aviso de falta traz "Falta nº" (ZB5_DOC) e "Pedido – cliente" (`c5_cliente` + cadastro `clientes`).
  Texto das mensagens (09/12/2026, "mais formal e bem formatado"; 10/12/2026 sem frase de abertura e sem rodapé, pedido
  do usuário): título em `**negrito**`, uma informação por linha com o rótulo em negrito (Produto, Quantidade,
  Solicitado/Atendido por, Data) e, por último, "**Mais informações:** <link da tela>" (gatilhos de falta =
  `route('falta-produtos.index')`, absoluto pelo APP_URL) (`GatilhosTeams::mensagem`); `MensageiroTeams::html` escapa
  TUDO e só depois converte `**…**` em `<strong>` e endereços http(s) em link clicável (pontuação final fora; vale também
  para a mensagem digitada na tela); `semMarcas` para listas.
  Topo da tela COMPACTO (título, conta remetente numa linha e botões; explicação e configuração do Entra ID no "Como
  funciona") e os blocos "Enviar mensagem", "Últimos avisos dos gatilhos" e "Mensagens enviadas" começam RECOLHIDOS
  (`<details data-teams-grupo>`, pedido do usuário em 16/12/2026; nada é lembrado; abre pelo `#id` do endereço — a
  paginação volta para ele — e o Enviar abre sozinho com erro do envio). As duas listas: uma linha por registro
  (`MensageiroTeams::resumo`; clique abre a mensagem inteira) e `TeamsController::POR_PAGINA` (10) por página, cada uma
  com o seu parâmetro (`?avisos=`, `?mensagens=`).
  Tela dos gatilhos = tabela compacta, um gatilho por linha (Gatilho · Usuários · Grupos do Teams · chave Ligado ·
  "Salvar alterações"), com busca e filtro de situação no navegador; em tela estreita cada linha vira cartão.
  Gatilho novo: entrada no `CATALOGO` (descrição CURTA, cabe na linha) + `detectar…` no `detectar()`.
  **Gatilhos Teams SS** (pedido do usuário em 16/12/2026; "Opção A", links; bot do Teams = depois, mesmos gatilhos e
  textos): nome "Gatilho Teams SS – …", `'destino' => 'solicitante'` no `CATALOGO` (`GatilhosTeams::paraSolicitante`:
  sem escolher usuários/grupos, liga sem destino), regra única `App\Services\Teams\GatilhosChamadosTeams`: lê o
  `os_historico` (`ACOES`: aprovada; rejeitada/cancelada da SS; aguardar_solicitante; concluir; cancelar) com id >
  `ultimo_id`, um aviso por linha para o SOLICITANTE do chamado (`teams_gatilho_avisos.usuario_id`); não avisa o que o
  próprio solicitante fez nem o usuário do IoT; solicitante inativo/que nunca entrou pelo Office 365 = aviso `ignorado`
  ("Não enviado" com o motivo, sem tentar de novo); lembrete único `DIAS_LEMBRETE` (2) dias depois da ÚLTIMA conclusão
  da OS ainda `concluida`. Conclusão e lembrete levam "**Como foi o atendimento?** [Ruim](…) · [Bom](…) · [Ótimo](…)"
  (links com nome do `MensageiroTeams::html`; Bom = `boa`, Ótimo = `excelente`): abrem a tela da OS com
  `?avaliacao=…&origem=teams#avaliar`, que SÓ marca a nota — grava o botão "Enviar avaliação" (o Safe Links do Defender
  abre os links sozinho; GET nunca avalia); `FluxoOrdemServico::avaliar(..., 'teams')` = histórico "(pelo Teams)". O
  sistema de avaliação não mudou (Ruim exige motivo e devolve a OS).
  **Bot do Teams = botões na avaliação** (pedido do usuário em 18/12/2026): com `services.teams_bot` configurado
  (`TEAMS_BOT_APP_ID|SEGREDO|CATALOGO_ID`; registro de aplicativo PRÓPRIO, locatário único, permissão de APLICATIVO
  `TeamsAppInstallation.ReadWriteSelfForUser.All` + recurso "Azure Bot" F0 com o canal Teams, ponto de extremidade
  `/oee/api/teams/bot`), a conclusão e o lembrete vão como CARTÃO do bot (`GatilhosTeams::enviarPeloBot`; falha do bot =
  erro no histórico e segue com os links): Ótimo/Bom (`Action.Execute`) gravam e encerram; Ruim abre a justificativa
  OBRIGATÓRIA (bloco explicativo, mínimo `JUSTIFICATIVA_MIN` 15 caracteres) no próprio cartão e devolve a OS — a mesma `FluxoOrdemServico::avaliar(..., 'teams')`, só quem
  `AcessoOs::podeAvaliar` (pelo `aadObjectId`), o cartão vira o resultado. Regras únicas: `App\Services\Teams\BotTeams`
  (token da Microsoft conferido — chaves publicadas, emissor, público, serviceUrl, endosso, SÓ o canal `msteams` (Direct Line/Web Chat recusados: o "from" é de quem chama), locatário —, token do bot,
  instalação pelo Graph, `teams_bot_conversas`) e `AvaliacaoPeloTeams` (cartões e clique); rota `TeamsBotController`
  (sem login, 401 sem token válido); pacote do app (manifest + ícones) em `admin.teams.bot.pacote` (`PacoteBotTeams`),
  tela: seção "Bot Intranet Alumbra" (UM bot para todos os serviços, decisão do usuário em 18/12/2026) com um cartão por
  serviço (`BotTeams::SERVICOS`, cada um implementa `ServicoBotTeams`: nome, descrição, interação, quem recebe, gatilhos,
  verbos, `responder`, indicadores de 30 dias via `BotTeams::panorama`); o clique vai ao serviço dono do verbo; gatilhos
  do bot com a etiqueta "Bot · serviço" e o filtro "Usam o bot"; remetente `BotTeams::NOME`. Serviço novo = classe +
  entrada em `SERVICOS`. A seção começa RECOLHIDA (abre por `#bot-intranet`). Ícones do app = o "A" da Alumbra em PNG
  (`resources/teams-bot/color.png` 192×192 e `outline.png` 32×32 transparente; trocou? suba `PacoteBotTeams::VERSAO` e
  carregue o pacote no Centro de administração do Teams). Destinos dos gatilhos (usuários e grupos) = botão compacto
  (iniciais + "N usuários") que abre o quadro `admin._teams-destinos` (busca, Selecionados | Todos, marcados no topo,
  Cancelar desfaz, Salvar envia o form). Teste `TeamsBotTest` (chave só de teste em `tests/fixtures`).
- Todo cadastro tem **unidade** (`manutencao` | `tecnologia` | `ferramentaria` | `ambos` = "Todas", trait
  `App\Models\Concerns\TemUnidade`): escopo global mostra ao usuário logado só as unidades dele + "ambos" (quem tem
  perfis das três unidades vê tudo; sem usuário logado, sem filtro). No formulário use `@include('partials.campo-unidade')` e
  `App\Support\Unidades::regras()` (cada área só para o administrador dela; "Todas" para quem administra mais de uma).
  Cadastro novo de qualquer tipo deve ganhar a coluna `unidade` (padrão `manutencao`) e o trait.
- Banco principal: **SQL Server** (`DB_CONNECTION=sqlsrv`, configurado no `.env`). Testes rodam em SQLite em memória:
  tudo precisa funcionar nos dois. Recursos só do SQL Server ficam atrás de `DB::getDriverName() === 'sqlsrv'`.
- Datas gravadas em **UTC** (`config/app.php` usa `UTC`) e exibidas no fuso local com `@dataHora($valor)`.
- Tabelas e colunas em português. Modelos de cadastro usam o trait `App\Models\Concerns\Auditavel`
  (`criado_em`, `criado_por_id`, `atualizado_em`, `atualizado_por_id`). Cadastros são desativados, não excluídos.
- Nome do portal: **OEE Alumbra**, em `config('oee.nome')` (nunca escreva o nome direto nas telas).
- Identidade visual em **tons de verde** (estilo da empresa): as cores ficam só nas variáveis do topo de
  `public/css/portal.css` (tema claro e escuro). Nunca use cores soltas nas telas. Contraste WCAG 2.2 AA (revisado em 26/11/2026): texto ≥ 4,5:1 e componentes/gráficos ≥ 3:1 nos dois
  temas (verde = identidade e ações; vermelho = erro; âmbar = alerta; azul = informação; cinza = neutro); campos de
  formulário usam `--borda-campo`; área com rolagem própria leva `tabindex="0"` + `role="region"` + `aria-label`.
  **Tema e notificações no topo** (26/11/2026; `layouts.partials.usuario`): botão claro/escuro (`[data-alternar-tema]`;
  sem escolha segue o sistema; a escolha fica em `localStorage` `oee-tema` e vira `data-tema` no `<html>` antes de
  desenhar; o tema escuro está em `@media (prefers-color-scheme: dark) :root:not([data-tema="claro"])` E em
  `:root[data-tema="escuro"]` — mude os DOIS; gráficos em canvas redesenham no evento `oee-tema`). Sino
  (`layouts.partials.notificacoes`, `[data-notificacoes]`): as notificações do usuário ficam SÓ nele, nunca em faixas no
  topo das páginas (mensagens de retorno de uma ação, `session('ok'|'erro')`, continuam na página). Fonte única
  `App\Services\Notificacoes\NotificacoesUsuario` (SS para atender, OS para avaliar, termos para assinar; id estável
  por item); rota `notificacoes` (JSON, SO_LOGIN) consultada a cada minuto; item novo com o navegador minimizado ou sem
  foco = pop-up do Windows (Notification API, permissão pelo botão "Avisar no Windows"; só com o portal aberto em
  alguma aba). Notificação nova no sistema? Acrescente em `NotificacoesUsuario`. **Sino vivo** (21/12/2026): mais novas em cima (`maisNovasPrimeiro`; sem data = "Agora", no topo), separadas por dia, com data e hora (`quando_texto`, fuso local, + "há N min" no navegador), a foto ou iniciais de QUEM GEROU (`pessoa`, último parâmetro do `item()`) e o selinho do tipo (`selo`); item = `layouts.partials.notificacao-item` = `desenharItem` do componentes.js (mude os dois). **Lâmpada de ideias** com contador (`sugestoesPendentes`: novas para quem gerencia + respostas não lidas do autor; vem no JSON do sino como `sugestoes`; dispensar o sino não zera). **Dispensar** (pedido do usuário em
  15/12/2026): cada item tem o "X" (excluir) e é clicável para abrir o lugar dele; as DUAS ações tiram o item da lista
  e atualizam o contador na hora (rota `notificacoes.dispensar`, POST, SO_LOGIN; `NotificacoesUsuario::dispensar`,
  tabela `notificacoes_dispensadas` por usuário + id do item, motivo `excluida` | `aberta`). O "X" mantém a janela do sino ABERTA; abrir o item vai para o destino. O id do item precisa ser
  estável: item que MUDA ganha id novo e volta.
- **Topo das páginas** (pedido do usuário em 11/12/2026): o alto do menu lateral mostra `config('oee.sigla')` =
  **INTRANET** (+ "Alumbra"); a barra do topo NÃO tem mais o logotipo branco da Alumbra nem "OEE · Eficiência Global dos
  Equipamentos": ao lado do botão do menu fica o MÓDULO da página ("Módulo Ordens de Serviço", "Módulo Produção"…;
  Meu perfil = "Meu perfil"). Regra ÚNICA `App\Support\ModuloAtual` (`MODULOS`: chave do bloco do menu → nome + padrões
  das rotas; `eh()` abre a seção do menu, `titulo()` o topo) — rota nova numa seção do menu: acrescente o padrão lá.
  Sem menu lateral (visitante ou usuário bloqueado) o topo mostra a marca INTRANET (`marca` com `comMarca`).
  **Menu para quem não tem perfil** (pedido do usuário em 16/12/2026): o menu lateral aparece para todo usuário ATIVO
  (`Usuario::temMenu()`; dados e telas continuam no `temAcesso()`); sem perfil ele mostra só os itens públicos
  (`oee.permissoes_todos_ativos`: Integra e Recursos humanos, com o GRHNET), porque cada item confere `pode()` — item
  novo no menu SEMPRE dentro do `@if ($u->pode(...))`. O aviso "Sem perfil cadastrado" continua no Integra. A tela para
  gerenciar quais páginas são públicas ficou para depois (hoje só no config).
- Telas em Blade com `layouts.portal` e o CSS de `public/css/portal.css`. Sem etapa de build com Node.
  **Texto explicativo do topo** (pedido do usuário em 21/12/2026): os `<p>` (sem classe ou `.suave`) logo abaixo do
  `<h1>` da página viram "ⓘ Como funciona esta tela" fechado (`componentes.js` 14, `.como-funciona`; texto com menos de
  90 caracteres fica à mostra; `data-sem-recolher` no `<p>` ou `<h1>` deixa de fora). Espaçamento da página = `--respiro`.
  Listas longas (centro de custo, máquina, usuário, mantenedor): use `<select data-busca>` (lista com busca) e, para
  marcar vários, o partial `partials.escolha-multipla` (abre/fecha, com busca) — ambos em `public/js/componentes.js`.
  **Avisos de campo obrigatório** (pedido do usuário em 27/11/2026, usabilidade): todo `<form>` é validado pelo
  `componentes.js` (item 6; o formulário vira `novalidate` e o portal valida) — cada campo que falta (`required`, `min`,
  `max`…) ganha o aviso em vermelho embaixo dele (`.aviso-campo`, `.campo-invalido`), o primeiro recebe o foco, um resumo
  aparece junto do botão e o `confirm()` do formulário não abre; funciona na lista com busca (o `<select>` escondido,
  que o navegador não consegue avisar). Erros do servidor vão para o campo pelo `#erros-campos` (JSON do layout).
  Campo obrigatório novo: marque `required` no HTML (e valide no servidor); texto curto próprio para o campo vazio =
  `data-aviso-faltando` (ex.: "Informe o horário." no Cardápio); rótulo do aviso = `data-rotulo`,
  `aria-label` ou o `<label>`. Para ficar de fora: `novalidate` no form ou `formnovalidate` no botão.
- Toda rota interna fica no grupo `auth`. `tests/Feature/AcessoDiretoRotasTest.php` tenta TODAS as rotas sem a permissão (rota
  só com login precisa estar justificada em `SO_LOGIN`). Página nova: registre a chave em `config/oee.php` (`permissoes`), proteja a
  rota com `->middleware('permissao:chave')` e inclua o link no menu lateral (`layouts/portal.blade.php`) dentro de
  `@if ($u->pode('chave'))`. Páginas só de admin usam `->middleware('perfil:admin')`.
- **Dados existentes são intocáveis**: migrações NUNCA apagam nem alteram registros (nada de `DELETE`, `UPDATE`,
  `truncate`, `migrate:fresh`, nem trocar o significado de uma coluna com dados). Mudança de estrutura só ACRESCENTA
  (coluna nova, tabela nova). Se for preciso mexer em registros (converter, copiar, limpar), **pare e avise o
  usuário**, explicando o que mudaria, e só faça depois que ele decidir (de preferência num comando separado, nunca
  escondido numa migração).
- Mudou uma migração? Rode `php artisan banco:documentar` e faça commit de `docs/banco-de-dados.md` junto.
- **Código novo NUNCA acessa o Protheus direto** (pedido do usuário em 26/11/2026): cópias novas são feitas por
  procedure do banco do portal (MERGE; o PHP só chama). Os importadores PHP antigos abaixo continuam até serem migrados.
- Dados do Protheus são só **lidos** (conexão `protheus`, banco `Compras`): tabelas sincronizadas e importadores ficam
  em `config/protheus.php`; a sincronização (`App\Services\Protheus\SincronizadorProtheus`) grava o histórico em
  `sincronizacoes`. `centros_custo` é cópia da CTT; `maquinas` é **mista** com a SHB (código, nome e centro de custo
  vêm do Protheus só na primeira vez, chegam inativas; depois só a exclusão no Protheus altera — ver
  `ImportadorMaquinas`). Nas máquinas do Protheus esses três campos não se editam no portal. Campo do portal **Liberado para SS** (`maquinas.liberado_ss`, só nas do
  Protheus, nasce SIM): com SIM a máquina aparece para abrir SS e nos planos de preventiva mesmo INATIVA (`AcessoOs::maquinasParaChamado`,
  `Maquina::liberadaParaChamado`; nunca as excluídas no Protheus). `produtos_protheus`
  (SB1) e `ordens_producao` (SC2) são cópias (`ImportadorEspelho`: lê o Protheus em páginas por R_E_C_N_O_ e grava
  em lotes de `protheus.lote` linhas — nunca carregue uma tabela do Protheus inteira na memória); a OP tem o campo
  `status` (aberta | andamento | parada | fechada) calculado em `App\Services\StatusOrdemProducao` (fechada SÓ pelo
  `C2_DATRF` preenchido; vazio = aberta/andamento/parada). Toda sincronização atualiza qualquer campo da OP que mudou
  no Protheus e recalcula o status de TODAS as OPs, por lote (`StatusOrdemProducao::atualizarLote`, autorizado pelo
  usuário); recalcule também ao gravar/excluir apontamentos com OP. A tabela antiga `produtos` (Sistema OEE) não é a do Protheus.
- `empenhos_op` é cópia da SD4 (procedure `sp_sincronizar_empenhos_op`; PHP: `ImportadorEmpenhos`, por R_E_C_N_O_, lida inteira: o saldo D4_QUANT muda; tela
  Produção › Empenhos OP, permissão `empenhos_op`). A tela da OP é em ABAS (componente `[data-abas]` de
  `componentes.js`, aba no endereço `#aba-x`): OP (dados + custo), Apontamentos reais, Kardex, Empenhos, Estrutura,
  Roteiro e Ferramenta (cavidades ativas editáveis pelos administradores, volta para a OP), pelos relacionamentos do Protheus em `App\Services\EngenhariaOrdemProducao` (D4_OP = número da OP;
  SG1 por C2_PRODUTO vigente hoje e C2_REVISAO; SG2 por C2_PRODUTO + C2_ROTEIRO, em branco = "01"; G2_CTRAB = máquina;
  G2_FERRAM = SH4; SG1/SG2/SH4 na filial da OP ou em branco). `ordens_producao.c2_roteiro|c2_revisao` vêm da SC2.
- **Falta de produtos** (Produção › Falta de produtos, permissão `falta_produtos`): `faltas_produto` é cópia da ZB5
  (tabela customizada, só campos REAIS; `ZB5_DESCPR`/`ZB5_NOME` são virtuais), por `dbo.sp_sincronizar_faltas_produto`
  (MERGE da `ZB5010` inteira do servidor vinculado `[ALUMBRAPRD].[CMT8F4_145045_PR_PD]` por OPENQUERY, pelo R_E_C_N_O_; leitura vazia com faltas no portal = erro; PHP: `ImportadorFaltasProduto`); `solicitado_em`/`atendido_em` =
  data + hora do Protheus (Brasília) em UTC. Legendas `FaltaProduto::STATUS` (P pendente, A parcial, C concluída,
  D cancelada). `App\Services\FaltaProdutos\FaltaProdutos` cruza com a produção: em produção (apontamento real em
  aberto "produzindo" com OP do produto) > direcionada (OP atual de máquina) > com OP > sem OP. Filtro
  `FiltroFaltaProdutos` (padrão: P + A, sem limite de data; salvos em `filtros_usuarios`, tela `falta_produtos`).
  Cartão "Pedidos esperando": `ZB5_VLPED` já é o valor TOTAL do pedido, então soma UMA vez por pedido (filial +
  `zb5_pedido`, o maior valor visto; falta sem pedido entra sozinha) — várias faltas do mesmo pedido não somam de novo
  (pedido do usuário em 10/12/2026).
  **Relatório gerencial do mês** (pedido do usuário em 18/12/2026; "zb6" do pedido = a ZB5): clicar num mês do gráfico
  "Faltantes × atendidas" (ou no mês da tabela dele) abre `falta-produtos.relatorio` (`?mes=AAAA-MM`, FORA do menu, mesma
  permissão `falta_produtos`); regra única `App\Services\FaltaProdutos\RelatorioFaltasMes`: só os meses com faltas (mês
  LOCAL do `solicitado_em`), uma linha por PRODUTO (tipo da SB1 — produto BN mostra o `b1_tipobn` = B1_TIPOBN —, grupo =
  código + nome da SBM: cópia NOVA `grupos_produto` pela procedure `dbo.sp_sincronizar_grupos_produto` (item `grupos_produto`),
  origem importado = `b1_import` S ou `b1_origem` 1/2/6/7, nacional, ou "sem informação" antes da sincronização ler as
  colunas novas; faltas, em aberto, quantidades, % atendido, pedidos, valor dos pedidos = ZB5_VLPED uma vez por pedido
  em CADA agrupamento, valor do item = `c6_valor` dos `pedidos_venda` copiados, entrega média/maior = solicitação →
  atendimento, CLIENTE = `faltas_produto.c5_cliente|c5_lojacli` (a procedure das faltas lê o C5_CLIENTE da SC5010 pelo
  ZB5_FILIAL + ZB5_PEDIDO num UPDATE à parte que NÃO mexe no `sincronizado_em` — gatilho do Teams) ou o do pedido de
  venda copiado, com o NOME do cadastro `clientes` (SA1)), quadros do resumo em grade 2×2 de mesma altura, cartões, resumos (importado × nacional, tipo, 10 grupos, 10 clientes),
  filtro em CADA coluna no navegador (`public/oee/js/relatorio-faltas.js`: texto contém, lista igual, número "10" ">10"
  "<5" "10-20", tempo em horas, % 0–100; o total do rodapé soma cada pedido uma vez pelo `data-valores-pedidos`) e
  "Exportar para Excel" (`?formato=xlsx&c[coluna]=…`, `PlanilhaXlsx` com as abas Produtos e Resumo, os MESMOS filtros por
  `RelatorioFaltasMes::aplicar`). CSS `.frel-*`, cores `--frel-*`.
- **Faturamento › Pedidos de venda** (pedidos do usuário em 26/11 e 16/12/2026; permissões `faturamento_pedidos` e
  `faturamento_etapas`, só com o PERFIL Faturamento; seção "Faturamento" no menu): o portal **NUNCA acessa o Protheus
  direto** — tudo vem da MESMA procedure `dbo.sp_sincronizar_pedidos_venda` (item `pedidos_venda`, sem importador PHP),
  SÓ SC5 + SC6 (+ nome da SA1). **Status = o do próprio Protheus** (16/12/2026, "ficou muito ruim, vamos mudar a
  lógica"; substituiu as etapas calculadas pela SC9/D12/DCU/ZB5, que NÃO são mais lidas): campo `C5_XSTEX` com a data de
  cada status — AX em carteira (`C5_XDTAX`), AL em expedição (`C5_XDTAL`), EX em separação (`C5_XDTEX`), EC em
  conferência (`C5_XDTEC`), AT na logística (`C5_XDTAT`), AF aguardando faturamento (`C5_XDTAF`), FT faturado
  (`C5_XDTFT`), 996 cancelado (`C5_XDT996`) — copiados em cada item (`pedidos_venda.c5_xstex`, `c5_xdtax` … `c5_xdt996`;
  mapa ÚNICO em `EtapasPedidoVenda::ETAPAS`: código, campo e coluna). Leitura: emitidos nos últimos 3 meses + em aberto
  (AX…AF) de qualquer data + faturados/cancelados nos últimos 3 meses; MERGE pelo R_E_C_N_O_. No fim chama
  `dbo.sp_calcular_etapas_pedidos_venda` (SQL, só tabelas do portal; o PHP NÃO calcula, `EtapasPedidoVenda::recalcular`
  só faz o `EXEC`): `pedidos_venda_etapas` = um pedido por linha (MERGE) com `etapa`, `status_protheus`, `dt_ax` …
  `dt_996`, `etapa_desde` (data do status atual 00:00 de Brasília em UTC; sem data = emissão), valores (total, a faturar
  sem resíduo R, faturado) e `parcial`. Status em branco (pedidos antigos): sem saldo e entregue = faturado (dia =
  C6_DATFAT), sem saldo e nada entregue = cancelado, com saldo = carteira. Telas (`PainelPedidosVenda`,
  `FiltroPedidosVenda`; mês sempre abre no atual e não vai no filtro salvo): aba Etapas (8 cartões: pedidos e R$ por
  status — em aberto = agora, faturados e cancelados = data do status no mês —, clicáveis; lista com cliente, etapa e
  dias na etapa) e Movimento do dia (pedidos e R$ total que entraram em cada status, pela data `C5_XDT..`); página do
  pedido (`faturamento.pedidos.show`, `pedido/{numero}?filial=`): linha do tempo dos status com os dias em cada um
  (`PainelPedidosVenda::linhaDoTempo`) e itens (nota = C6_NOTA). Faturamento › Etapas dos pedidos: tabela do mapeamento,
  "Recalcular agora" (EXEC) e tipos de operação. As tabelas antigas (`pedidos_venda_liberacoes|wms|volumes|notas|partes|
  etapas_vistas|tempos|movimento_dia|produtividade`, `regras_etapa_pedido`) ficaram sem uso: apagar só à mão com
  `faturamento:remover-tabelas-wms --confirmar` (nunca em migração). Cores `--pv-*` (claro, escuro e `data-tema`;
  `--pv-cancelado`). Assistente: consulta `pedidos_venda`. Sem unidade.
- **Compras › Pedidos de compra** (pedido do usuário em 18/12/2026; seção "Compras" do menu, rotas `compras.pedidos.*`,
  `Compras\PedidoCompraController`, telas `compras.pedidos.*`, CSS `.pc-*` só com as variáveis do tema): permissão
  `compras_pedidos` que EXIGE o perfil `admin_tecnologia` (por enquanto só o Administrador de Tecnologia;
  `permissoes_exigem_perfil`). Cópias do servidor vinculado `[ALUMBRAPRD].[CMT8F4_145045_PR_PD]` SÓ por procedure (sem
  importador PHP): `fornecedores` = SA2010 (`dbo.sp_sincronizar_fornecedores`, item `fornecedores`, roda ANTES) e
  `pedidos_compra_protheus` = SC7010, um item por linha + `pedidos_compra_aprovacoes` = SCR010 (CR_TIPO PC/IP/AE) com o
  nome do aprovador da SAK010 (`dbo.sp_sincronizar_pedidos_compra`, item `pedidos_compra_protheus`). `pedidos_compra`
  (sem sufixo) é OUTRA tabela (pedidos gerados pelo portal na muro ZP1/ZP2). **Só o que mudou**: regra ÚNICA
  `dbo.sp_protheus_filtro_alterados` (marca = maior `s_t_a_m_p_`/`i_n_s_d_t_` já gravada no portal, margem de 10 min;
  confere pelo INFORMATION_SCHEMA se a tabela do Protheus tem as colunas de controle do DBAccess; a que falta vem
  NULL) → lê só os alterados/incluídos, inclusive os excluídos (`D_E_L_E_T_ = '*'` sai do portal); portal vazio,
  `@completa = 1` ou tabela sem as colunas = carga completa (apaga o que não veio; leitura completa vazia com dados =
  erro). MERGE pelo R_E_C_N_O_; fornecedor ligado por C7_FORNECE + C7_LOJA (filial do pedido ou compartilhada). Situação
  calculada na TELA, regra única `App\Services\Compras\PainelPedidosCompra`: item encerrado = C7_RESIDUO ou C7_ENCER 'E'
  ou C7_QUJE ≥ C7_QUANT; senão C7_CONAPRO B = aguardando aprovação, R = rejeitado, L/vazio = aprovado (atrasado com
  C7_DATPRF < hoje); pedido = aprovacao > aprovado/atrasado > rejeitado > encerrado. Cartões (`CARTOES`, clicáveis):
  Pendentes, Faltam aprovação, Aprovados, Atrasados (em aberto de qualquer data, valor = saldo a receber), Encerrados e
  Rejeitados (emitidos no período, `FiltroPedidosCompra`, padrão 90 dias); "Quem pode aprovar" = SCR CR_STATUS 02 dos
  pedidos aguardando, por aprovador (usuário do portal pelo `usuarios.id_protheus` = CR_USER); página do pedido com a
  alçada e os itens. **Fornecedor e centros de custo** (18/12/2026): nome = RAZÃO SOCIAL do cadastro `fornecedores`
  (`PainelPedidosCompra::fornecedoresDe`: vínculo da procedure ou C7_FORNECE + C7_LOJA, prefere a filial do pedido,
  a compartilhada, a filial "pai" e, por último, qualquer uma — as procedures ligam na mesma ordem); sem cadastro =
  "Fornecedor X (sem cadastro)". **Centros de custo** (informado pelo usuário em 18/12/2026): ORIGEM = `C7_CC`, DESTINO =
  `C7_CC_DES` (coluna `c7_cc_des`, lida só se existir na SC7010; NULL = ainda não lida → a procedure relê a SC7 inteira uma
  vez; a coluna antiga `c7_xccori` ficou sem uso), descrição pelo cadastro `centros_custo` (partial `compras.pedidos._cc`;
  vários CCs nos itens = "vários"). **Comprador** = nome do usuário do `C7_USER` (`comprador_nome`: SYS_USR USR_ID →
  USR_NOME, senão SY1 Y1_USER → Y1_NOME, cada uma só se existir; gravado só onde mudou), na lista, na busca e no pedido.
  **Visão por centro de custo** (item do menu abaixo de Pedidos de compra, rota `compras.centro-custo`, mesma permissão;
  regra única `App\Services\Compras\VisaoCentroCusto`, telas `compras.centro-custo.*`, CSS `.pcc-*`): abre no MÊS ATUAL e no
  CC da Tecnologia (`CC_PADRAO_TEXTO` na descrição); CC pela origem (padrão) ou destino; valor comprado = pedidos EMITIDOS
  no mês, sem rejeitados (C7_CONAPRO R), resíduo eliminado = só o entregue; cartões (comprado, média dos 12 meses
  anteriores com compra e variação, recebido, a receber, aguardando aprovação, total dos 13 meses), gráfico SVG do mês + 12
  anteriores (barra clicável abre o mês), 5 principais fornecedores, "Por apelido" e os pedidos do mês. **Apelidos**
  (pedido do usuário em 18/12/2026; ex.: CLARO S.A. + produto da conta = "Linhas de celular"): tabela do portal
  `compras_apelidos` (`App\Models\Compras\ApelidoCompra`, Auditavel) por FORNECEDOR + LOJA + PRODUTO (C7_FORNECE +
  C7_LOJA + C7_PRODUTO) → vale para todos os pedidos dessa combinação; regra única `App\Services\Compras\ApelidosCompras`
  (`mapa`, `doItem`, `itensParaEditar`, `salvar`: em branco = desativa, nunca apaga); partial `compras._apelidos`
  (etiquetas + "✎" que abre o `<dialog>` com um campo por produto do pedido; rota `compras.apelidos.salvar`, mesma
  permissão, volta para a tela de origem) na lista de pedidos, na página do pedido (topo + cada item) e na Visão por
  centro de custo; a busca da lista procura também no apelido. **Visão por CC refeita** (pedido do usuário em 18/12/2026):
  cada quadro na largura inteira e "Pedidos do mês" PRIMEIRO (depois Resumo, Mês a mês, Principais fornecedores, Por
  apelido); cada pedido num CARTÃO COMPACTO (`.pcc-ped`; "otimize a altura", 18/12/2026): cabeçalho numa linha (nº, emissão,
  situação · fornecedor + tags · Solicitante = `comprador_nome`, "Aprovado por" = SCR CR_STATUS 03, CC destino), uma faixa
  com Valor do pedido · NF lançada · Pago · A pagar + barra "% pago" + ações (Observação = C7_OBS, Notas e títulos em
  `<dialog>`, Abrir pedido) e a tabela baixa dos itens com o apelido de cada um; legenda e busca no navegador
  (`[data-pcc-filtro]`). **Apelido = do ITEM, tags = do PEDIDO** (pedido do usuário em 18/12/2026): o apelido
  (`compras_apelidos`, fornecedor + loja + produto, partial `compras._apelido-item`) fica só nas linhas dos itens (página do
  pedido e Visão por CC; a lista mostra os apelidos dos itens só para leitura); o pedido ganha TAGS incluídas uma a uma
  (`compras_pedido_tags` filial + número, `TagPedidoCompra`, regra única `App\Services\Compras\TagsPedidosCompra`: mesma tag
  sem diferença de maiúsculas/acentos não repete no pedido, a grafia já usada é reaproveitada, remover = `removido_em/por`;
  partial `compras._tags` + `compras._tags-sugestoes` (datalist + `public/oee/js/compras-tags.js`, JSON sem recarregar;
  sem JS volta para a tela); rotas `compras.tags.incluir|remover`) na lista, na página do pedido e na Visão por CC, busca
  da lista pela tag e quadro "Por tag" (pedido com várias tags conta em cada uma). Notas e
  títulos = cópias NOVAS pela procedure `dbo.sp_sincronizar_notas_pedidos_compra` (item `notas_pedidos_compra`, depois dos
  pedidos; só o que mudou como as outras): `notas_entrada_compra` = SD1010 com D1_PEDIDO + F1_PREFIXO/F1_DUPL da SF1010,
  `titulos_pagar_compra` = SE2010 com E2_ORIGEM MATA100/MATA103. Regra única `App\Services\Compras\NotasTitulosPedidos`:
  NF = D1_TOTAL + D1_VALIPI da mesma filial; títulos pela nota (prefixo, número, fornecedor, loja); pago = E2_VALOR −
  E2_SALDO; nota com vários pedidos = parte do pedido no valor da nota. **Aprovadores** (Compras › Aprovadores, pedido do usuário em 18/12/2026; rotas `compras.aprovadores|.vincular`,
  mesma permissão, `Compras\AprovadorCompraController`, tela `compras.aprovadores.index`, CSS `.pca-*`): lista os
  aprovadores das alçadas copiadas (SCR, chave = CR_APROV ou o CR_USER sem código) com pedidos esperando, aprovados e
  última aprovação, e vincula cada um a um USUÁRIO DO PORTAL (`compras_aprovadores`, `AprovadorCompra`, Auditavel; em
  branco = volta ao automático, a linha nunca é apagada). Regra ÚNICA `App\Services\Compras\AprovadoresCompras::usuariosDe`:
  vínculo da tela > `usuarios.id_protheus` = CR_USER; usada em "Quem pode aprovar" e na alçada da página do pedido.
  **Usuários do Protheus no cadastro** (pedido do usuário em 21/12/2026): a procedure dos pedidos copia a SYS_USR (USR_ID,
  USR_CODIGO = login, nome, e-mail, USR_MSBLQL; sem ela, os compradores da SY1) em `usuarios_protheus` (MERGE pelo código,
  nunca apaga); regra ÚNICA `App\Services\Compras\UsuariosProtheus`: vincular na tela Aprovadores (aprovador → CR_USER da
  alçada mais recente; seção **Compradores** = C7_USER, rota `compras.aprovadores.comprador`, em branco tira o ID) grava
  `usuarios.id_protheus` + `usuario_protheus` no usuário escolhido (explícito: quem tinha o mesmo ID perde, a tela avisa);
  depois de cada sincronização (`'depois'` do item em `config/protheus.php`, `SincronizadorProtheus::depoisDaProcedure`)
  `aplicarVinculos` só PREENCHE (ID vazio/igual e ninguém mais com ele) e atualiza o login; conflito = aviso na linha.
  Testes: `PedidosCompraProtheusTest`.
- `estruturas_produto` (SG1) e `roteiros_operacao` (SG2) são cópias (só consulta). `ferramentas` (SH4) é **mista**:
  campos `h4_*` vêm do Protheus a cada sincronização; `h4_qtdcavativas` (nasce = `h4_qtdcav`, nunca maior, editável
  pelos administradores), `unidade` e `disponivel` (nasce true; filtro Disponíveis/Indisponíveis na lista) são do portal
  e a sincronização NÃO os sobrepõe (`ImportadorFerramentas`).
- Máquina tem **situação** (`produzindo` | `parada`) e **OP atual** (`ordem_producao_id`) no cadastro; a Timeline lê
  daqui. O apontamento real MAIS RECENTE atualiza as duas (`App\Services\SituacaoMaquina`: tipo da legenda produzindo =
  produzindo, os outros = parada; apontamento sem OP desvincula); editar um antigo não muda; excluir o mais recente volta
  ao anterior. Apontamento novo já vem com a OP da máquina.
  OP fechada (ou excluída) no Protheus sai da máquina (`SituacaoMaquina::desvincularOpsFechadas`: a cada lote da
  sincronização das OPs e ao abrir a Timeline; os apontamentos ficam com a OP). Na Timeline, apontamento cuja legenda
  exige OP e está sem pisca "INFORMAR OP": abre a escolha (só OPs abertas) e grava no apontamento e na máquina
  (rota `apontamentos.informar-op`, JSON; `SituacaoMaquina::informarOp`). "Trocar OP" (texto ao lado da OP na
  Timeline e botão no app; rota `apontamentos.trocar-op`, JSON): escolhe a OP aberta e o modo — `atual` (o apontamento
  em andamento inteiro passa para a OP nova) ou `novo` (encerra agora com a OP anterior e começa outro na mesma
  legenda) — regra única em `App\Services\TrocaOpMaquina`. Parada sem motivo (legenda 98 do IoT): aviso no topo da
  Timeline no mesmo formato do de OP, 2 por vez (as mais antigas primeiro), e bloco piscando "INFORMAR MOTIVO"; troca a
  legenda só daquele apontamento por uma do tipo parada (rota `apontamentos.informar-motivo`, JSON) — regra única em
  `App\Services\MotivoParada` (a mesma do app).
- **Operador responsável** (pedido do usuário em 10/12/2026; regra ÚNICA `App\Services\OperadorResponsavel`, portal e
  app): cada máquina com a sua OP começa SEM responsável; quem tem o perfil `operador` e grava o primeiro apontamento real
  (ou altera um) do turno atual ASSUME (evento `saved` do `ApontamentoEstado`, origem `automatico`); depois disso editar
  ou apontar (qualquer pessoa) NÃO troca. Indicar à mão (origem `manual`) ou "Deixar sem responsável": aba "Operadores"
  da tela da OP (rota `ordens-producao.operador`, `permissao:apontamentos`) e app (`GET /api/app/maquinas/{id}/operadores`,
  `POST /api/app/maquinas/{id}/operador` com `usuario_id` ou null; detalhe da máquina: `operador_responsavel` e
  `pode_indicar_operador`); só pode ser indicado usuário ATIVO, com o perfil operador e que enxerga a máquina. Vale até
  o FIM DO TURNO da máquina (fora de turno: até o próximo turno do dia ou a meia-noite) e acaba quando a OP da máquina
  muda (a OP nova começa sem; o encerramento por troca de OP só acontece ao GRAVAR — `atual()` e telas só leem).
  Períodos em `operadores_responsaveis` (`PeriodoOperador`); cada apontamento grava `operador_responsavel_id` (o do
  início dele; o em aberto acompanha a indicação manual; sem período = vazio; os do IoT recebem no
  `/api/iot/apontamentos/processar`), além de quem criou/alterou (auditoria). Telas: Timeline (nome abaixo da OP),
  coluna "Operador" no Apontamento real e na aba da OP, aba "Operadores" da OP com resumo por operador e linha do tempo
  por máquina (`linhaDoTempo`: trechos da OP cortados pelos períodos, peças repartidas pelo tempo).
  **Operador como campo OPCIONAL ao informar apontamentos** (pedido do usuário em 11/12/2026): formulário do
  Apontamento real (`operador_responsavel_id`, `<select data-busca>`; em branco = "Automático"/"Manter como está") e, no
  app, `operador_id` opcional em `POST /api/app/apontamentos/{id}/motivo`, `.../apontamentos/{id}/op` e
  `.../maquinas/{id}/op` — regra única `OperadorResponsavel::informarNoApontamento` (conferido ANTES de gravar por
  `conferirOperador`; só conta quando MUDA o que o apontamento já tinha): o apontamento fica com esse operador e, se
  está EM ABERTO, ele vira o responsável da máquina (manual) até o fim do turno; encerrado = só no apontamento.
- **Cadastro de operadores** (Produção › Operadores, pedido do usuário em 12/12/2026; permissão `operadores`, incluir
  e editar só administradores; `OperadorController`, telas `operadores.*`, tabela `operadores`, modelo `App\Models\Operador`
  com TemUnidade + Auditavel): igual ao mantenedor — USUÁRIO do portal (único), unidade, matrícula, CC, calendário
  (obrigatório para ativar) e até 3 turnos por dia (`partials.turnos-semana`); desativado, nunca excluído. Turnos de
  PESSOA (operador ou mantenedor) pela regra única `App\Services\TurnosPessoa` (calendário pelo `DiasUteis::trabalha`).
  O `OperadorResponsavel` só aceita quem tem cadastro ATIVO da unidade da máquina (`podeSerOperador`/`cadastroDe`; lista
  `operadoresPara` = cadastrados; o perfil `operador` continua só para a função Máquinas do app) e a responsabilidade
  vai até o FIM DO TURNO DO OPERADOR (`fimDaResponsabilidade`: turno dele em curso; apontando até `TOLERANCIA_MIN` antes
  do turno = fim desse turno; fora disso, o turno da máquina). Calendário ganhou o tipo **`hora_extra`** ("Hora extra
  (dia todo)", útil + `acesso_livre`; CHECK do SQL Server refeito na migração).
- **Horário de acesso ao aplicativo** (mesmo pedido; regra única `App\Services\Aplicativo\HorarioAcessoApp`): quem tem
  cadastro ATIVO de operador ou mantenedor (e não é administrador de área) só usa o app do início de cada turno −
  `oee.app.tolerancia_horario_min` (120) até o fim + 120, nos dias em que trabalha pelo calendário, ou o dia todo em dia
  `hora_extra` do calendário dele. Fora disso o middleware `AutenticaAplicativo` REVOGA o token (401 `fora_do_horario`,
  com a mensagem de quando libera), a troca do código devolve 403 e o `/app/entrar` recusa. `/api/app/eu` traz
  `horario_acesso`. Testes que rodam em qualquer hora desligam com `tolerancia_horario_min = 0`.
- **Início e perfil do app** (0.27.0+, mesmo pedido): `GET /api/app/inicio` (`App\Services\Aplicativo\InicioAplicativo`:
  `oee` do dia pelo `PanoramaMaquinas` para quem tem `dashboard_maquina` ou é operador, cache 60 s por unidades; `os` =
  contagens e 3 recentes pelo `AcessoOs::filtrar`; `integra` = 4 postagens do `MuralIntegra::feed` sem HTML, com a 1ª
  imagem; `cardapio` = semana + prato light de hoje), `GET integra/{id}` e `integra/imagens/{id}` (regras do
  `IntegraController`), `cardapio/imagem`, `POST cardapio/light|light/cancelar`, `usuarios/{id}/foto`, `POST perfil` e
  `POST perfil/foto`. **Foto** = regra única `App\Services\FotoPerfil` (portal "Meu perfil" e app): JPEG quadrado de até
  648 px no portal + `PUT /users/{entra_oid}/photo/$value` no Graph com o token do APLICATIVO (permissão
  `ProfilePhoto.ReadWrite.All`; `ENTRA_ATUALIZAR_FOTO`); falha no Entra ID só devolve o aviso. **Recorte no portal** (16/12/2026): escolhida a foto (ou "Ajustar a foto atual"), o quadro `[data-recorte-dialogo]` (`public/oee/js/recorte-foto.js`, classes `.recorte-*`, variáveis `--recorte-*`) move, aproxima até 4× e gira; "Salvar foto" troca o arquivo por um JPEG quadrado de 800 px e envia o formulário. **Entra ID → portal**: `usuarios:sincronizar-fotos` (agendador, 30 min; `FotoPerfil::sincronizarDoEntra`, token do aplicativo) compara `usuarios.foto_entra_etag` com o `@odata.mediaEtag` de `GET /users/{oid}/photo` e baixa a que mudou (sem foto no Entra = não apaga; 1ª vez com foto no portal = só guarda a versão); o envio do portal grava a versão nova para não voltar.
  No app (0.27.0, build 46): pacote `inicio` (`DadosInicio`, `RepositorioInicio` = também `FonteImagens`, cache de
  imagens por caminho da API; `TelaPostagem`) e `perfil` (`TelaPerfil`/`ConteudoPerfil`, `TelaRecorteFoto` com
  `CalculoRecorte` testado: arrastar, zoom até 4×, girar, JPEG quadrado de 800 px); `TelaPrincipal` = topo com foto e
  faixa de situação (online, sincronização, "liberado até"); 0.28.0: visual revisto — seções com título fora do cartão
  (`Secao`), cartões planos com borda (`Painel`), números em faixas com divisórias (`FaixaNumeros`), atalhos em grade de
  dois, Integra = destaque + lista, Restaurante = cardápio em miniatura + prato de hoje (0.28.1: "Opções de prato", os outros dias no portal); o último início fica guardado
  (`Sessao.inicioGuardado`) para mostrar sem rede. Horário: `UsuarioApp.horarioAcesso` (de `/eu`); passou do `ate`, o app
  consulta `/eu` e, recusado ou sem rede, encerra a sessão com o aviso. Cores novas do tema: `info`, `fundoRecorte`,
  `mascaraRecorte` (`CoresOee`). Capturas em `CapturasInicioTest`.
- **Lista do Apontamento real** (pedido do usuário em 04/12/2026): filtros máquina (`<select data-busca>`), dia
  (`ApontamentoEstadoController::PERIODOS`: hoje, ontem, últimos 7/15/30 dias ou escolher a data; `?data=` sozinha
  ainda vale), OP (`partials.campo-op` com `vazio`/`compacto`) e legenda; títulos ordenam no SERVIDOR (lista paginada;
  `partials.th-ordenar`, `ORDENAVEIS`). Tabelas de apontamentos SEM paginação (tela da máquina, aba da OP) ordenam no
  navegador: `<table data-ordenavel>` (componentes.js 8; `data-valor` nas datas e durações).
  **Dividir em duas OPs** (mesmo pedido): editar um apontamento de legenda PRODUZINDO e ENCURTAR o horário final (já
  tinha fim; 1 min ou mais) exige "OP do restante" (`op_restante`) e cria outro apontamento colado (1 s depois, mesma
  legenda, até o fim antigo, observação "Troca de OP …" = ponto de corte do integrador) — regra única
  `App\Services\DivisaoApontamentoOp`: ciclos repartidos pelo tempo, peças/Contagem IoT das duas OPs, status das OPs, OP
  atual da máquina e metas por hora do dia (`ProducaoPorHora::montar` grava a `MetaPorHora`) refeitos. Parada encurtada
  continua virando 98 no buraco; encerrar um em aberto não divide.
- Horário do apontamento real (`App\Services\HorarioApontamento`): campos Dia + horário inicial/final (com segundos);
  um apontamento não passa de um dia (máx. 23:59:59). Se a máquina já tem apontamento no dia, o novo começa
  OBRIGATORIAMENTE 1 segundo depois do fim do último (campo travado; rota `apontamentos.proximo-inicio`); o primeiro do
  dia é livre. Em aberto é encerrado 1 s antes do novo, sem passar do dia dele; se o novo é de outro dia, os dias seguintes
  ganham CONTINUAÇÕES (mesma legenda/OP, `HorarioApontamento::encerrarAberto`, sem SS automática) — a madrugada não
  some. Buraco entre apontamentos (encurtar o fim para dividir uma parada, excluir um do meio) vira 98 "Parada sem
  motivo" (`HorarioApontamento::preencherBuracos`, ao salvar/excluir) para ser editado; o integrador mantém essas
  divisões manuais dentro das paradas do IoT (ponto de corte, como a "Troca de OP"). Só o apontamento MAIS RECENTE da máquina fica
  em aberto (`HorarioApontamento::fecharAbertosAnteriores`, ao salvar, no agendador `apontamentos:conferir-abertos`, 5 min, a cada aviso do integrador e ao abrir a Timeline e o Dashboard da máquina; o integrador também encerra os abertos anteriores a cada ciclo). VALIDAÇÃO: em aberto só o ÚLTIMO apontamento da máquina — criar, reabrir ou mover para trás um em aberto com outro depois é recusado (`HorarioApontamento::exigirUltimoSeAberto`, evento `saving` do modelo + formulário). Apontamento real só de máquina que o usuário enxerga (editar/excluir/próximo início: 404); a legenda do
  apontamento e da situação da máquina é lida sem escopo de unidade (`withoutGlobalScopes` na relação).
- **Desempenho e segurança para produção** (auditoria antes da publicação): apontamentos por período SEMPRE com o
  escopo `ApontamentoEstado::tocando($inicio, $fim)` (usa o índice; folga `DIAS_FOLGA_PERIODO`); o último apontamento de
  várias máquinas com `ApontamentoEstado::ultimosPorMaquina` (nada de NOT EXISTS correlacionado); chamados das máquinas
  com `ChamadoDaParada::dasMaquinas` (em lote). Listas de ids que podem passar de 2.100 (limite de parâmetros do SQL
  Server): `whereIntegerInRaw` com `(int)` ou subconsulta, nunca `whereIn` com milhares de ids. Cabeçalhos de segurança no
  middleware `CabecalhosSeguranca` (global); limites: `throttle` em `auth/*` (por IP), API do app (por usuário) e
  assistente (+ trava por usuário no limite diário). Token do app vale `oee.app.dias_validade_token` (30) dias desde o
  login; o administrador desconecta celulares em Segurança › Usuários ou › Sessões ativas. Locatário do Entra ID que não é GUID recusa todo
  login. Exportação CSV escapa células que começam com = + - @ TAB e CR. Revisão de segurança (11/12/2026): id vindo do app/tela é conferido pelo escopo de unidade (perda só em máquina que o usuário enxerga; plano de preventiva só com máquina e área visíveis); imagem do Integra por nome só se `origem` = intranet; erro do Entra ID na tela só com mensagem fixa + código AADSTS (nunca o texto da URL); `config/cors.php` sem rotas; IIS com `httpErrors` DetailedLocalOnly + PassThrough; pendente: `script-src` na CSP do portal (exige tirar os `<script>` inline das telas). Agendador (`routes/console.php`) roda no fuso LOCAL
  (`app.schedule_timezone`). Apontamento real que abriu SS/OS automática: ao excluir, o chamado vai junto
  (`App\Services\Manutencao\ExclusaoApontamento`, pedido do usuário em 23/11/2026): SS pendente e OS aberta sem
  atendimento são CANCELADAS, as que já tiveram atendimento só perdem o vínculo; histórico com o motivo; a tela de edição
  avisa antes (texto + confirmação); o integrador pede a exclusão dos trechos do IoT que corrigiu (campo `excluir` do
  `POST /api/iot/apontamentos/processar`, só apontamentos `[IoT]`). Troca de OP e
  continuações levam o chamado (`chamadoParaContinuar`) sem abrir outra SS.
- **Peças produzidas pelo IoT** (`App\Services\PecasProduzidas`): o Integrador MQTT grava em `apontamentos_estado.ciclos`
  os pulsos do contador nos apontamentos de PRODUÇÃO e avisa o portal (`producao` e `ops` no `POST /api/iot/apontamentos/
  processar`); peças = ciclos × cavidades ativas do molde da OP na máquina (`EngenhariaOrdemProducao::moldesDaMaquina`;
  sem molde = 1), cavidades congeladas no apontamento (`cavidades`; trocar a OP recalcula, evento `saved`);
  `ordens_producao.quantidade_real` = soma das peças da OP. Peças por minuto = 60 ÷ ciclo médio × cavidades (Timeline: na caixa da situação, "pç/min / meta" — o quadrado ao lado mostra o OEE (IoT) do período em medidor, ou o número da SS/OS com a máquina parada (pedido do usuário em 04/12/2026);
  app, campo `producao` do detalhe da máquina com `por_hora` do turno, repartido pelo tempo de
  cada apontamento). Meta em pç/min: ver **Meta de produção** (`meta_por_minuto`). Toda peça conta, em qualquer legenda (ciclo lento cai num 99), nas peças e na qualidade — na PERFORMANCE só as dos trechos Produzindo;
  `pecas:conferir` (agendador, 5 min) refaz as peças desatualizadas (aviso perdido). Card "Contagem IoT" na tela da OP e
  `contagem_iot` nos detalhes da OP do app (`PecasProduzidas::contagemDaOp`: total, ciclos, hoje, por máquina, última
  contagem — as mesmas peças da Produção por hora; acerta `quantidade_real` se estiver diferente). `quantidade_real`
  ("Contagem IoT" nas telas) é campo SÓ do portal: os campos da OP vindos do Protheus (C2_QUANT, C2_QUJE...) nunca mudam. A troca de OP no modo `novo` grava
  o apontamento com observação começando por "Troca de OP": o integrador corta o trecho ali e mantém a OP nova.
- **Meta de produção** (pç/min, `App\Services\MetaProducao`, scoped por requisição): vem do item do TIPO MO (B1_TIPO
  = 'MO' na SB1) da estrutura vigente da OP (`EngenhariaOrdemProducao::linhasVigentes`): G1_QUANT = horas CENTESIMAIS
  por peça para a quantidade base B1_QB, + o **fator de serviço** do MO (Produção › Mão de obra, `maos_de_obra` /
  `MaoDeObra`, 0 a 100%, nasce 0; `MaoDeObraController`, permissão `mao_obra`, administradores editam; MO novos entram
  com 0 ao abrir a tela). Fórmula do usuário (`MetaProducao::calcular`): horas por peça = ((G1_QUANT ÷ B1_QB) × (1 +
  fator%)) × 100 ÷ 1,6667; segundos por peça = × 60; meta = 60 ÷ segundos (0,00034 com 5% = 46,69 pç/min; com 0% =
  49,02). Mudar o fator = novo registro em `metas_producao` (coluna `fator_servico`), vale só dali para frente. Só um MO: com mais de um vale o PRIMEIRO (TRT, código), nunca soma; sem MO = sem meta. A meta é FIXA (não
  cai com cavidades desativadas): molde com ativas < H4_QTDCAV e pç/min abaixo da meta = "indicar para conserto"
  (`MetaProducao::moldeParaConserto`; Produção por hora, Dashboard por máquina e app `molde_conserto`; na Timeline SEM o texto: mostra a meta e o cartão fica amarelo, `tl-meta-amarelo`).
  REGISTRADA em `metas_producao` (modelo `MetaRegistrada`, por produto + C2_REVISAO): cada mudança da meta calculada
  ganha uma linha `vigente_desde` agora (estrutura sem MO = linha sem meta); o passado usa a meta vigente na época
  (`porMinuto($op, $em)`; antes do 1º registro, o 1º) — mudar a estrutura NUNCA muda a meta para trás. Registra ao
  calcular e pelo agendador `metas:registrar` (5 min, OPs atuais das máquinas). **Meta de cada HORA** pela OP de
  cada momento (`App\Services\MetaPorHora`): o turno é dividido nos trechos dos apontamentos (sem OP = a do trecho
  anterior; depois do último até o fim do turno = OP atual), meta do trecho = meta da OP no início do trecho × minutos;
  trocar a OP no meio da hora = proporcional, e só muda dali para frente. Meta e peças de cada hora por OP gravadas em
  `metas_producao_horas` (`MetaHora`; horas já começadas, só o que mudou; também pelo `metas:registrar`). App:
  `producao.por_hora[]` com `meta`, `meta_ate_agora`, `nivel` e `ops`, e `producao.meta_turno`. Produção por hora: barras pela meta
  até agora (`ProducaoPorHora::nivelMeta`: ≥ 90% verde, ≥ 50% amarela, abaixo vermelha; variáveis `--meta-*`).
  Performance (IoT) = peças reais ÷ (meta da época × tempo produzindo), SÓ nos trechos de legenda do tipo PRODUZINDO cuja OP tem meta, dos DOIS lados da conta (pedido do usuário em 04/12/2026: performance só enquanto a máquina trabalha; parada pesa só na disponibilidade; peça contada em parada fica fora da performance, mas conta nas peças e na qualidade; o gráfico de meta por hora não muda)
  (`CalculadoraOee::performancePelaMeta`, mostrada real, no OEE limitada a 100%). **Qualidade** (24/11/2026) = (peças do
  IoT − perdas apontadas) ÷ peças do IoT (`CalculadoraOee::qualidadePelasPerdas`; o contador conta TAMBÉM as peças
  perdidas, confirmado pelo usuário): perdas não excluídas da máquina com o dia no período (a perda tem só o dia; máquina
  obrigatória na perda). OEE (IoT) = D × P × Q (`CalculadoraOee::oeeIot`, `PanoramaMaquinas`); OEE da FÁBRICA pelas
  SOMAS de tempos e peças de todas as máquinas (`geral`), nunca a média dos OEEs. Telas: medidor do OEE em cada cartão do
  Dashboard por máquina (`pm-oee`), OEE da fábrica no topo dele e na página inicial ("OEE de hoje"); app: campo `oee` do
  detalhe da máquina (turno de hoje; `MaquinasAplicativo::oee`, cache 30 s).
- **Milissegundos** (23/11/2026, máquinas com mais de uma peça por segundo): micro/macro parada do cadastro em segundos
  com até 3 casas (0.5 = 500 ms) → `maquinas.micro_parada_ms|macro_parada_ms` (valem mais; `Maquina::microParadaSegundos()`)
  + as antigas `*_s` arredondadas (mín. 1, macro > micro) para integradores antigos (`MaquinaController::temposDeParada`).
  Ciclo médio: `apontamentos_estado.ciclo_medio_ms` (do integrador) vale mais que `ciclo_medio` (s inteiros):
  `ApontamentoEstado::cicloEmSegundos`; exibir com `App\Support\Segundos::ciclo` ("0,040 s"); pç/min =
  `PecasProduzidas::porMinuto` com segundos fracionados; API do app: `ciclo_medio` (int, antigo), `ciclo_medio_s` e
  `ciclo_medio_texto`. O integrador usa micro ≥ 1,5 × o intervalo entre leituras do aparelho (o `ts_unix` é de segundos).
- **Apontamento de perdas** (pedido do usuário em 24/11/2026; aba "Apontamento de perdas" da tela da OP e botão no app;
  permissão `perdas_op`, no perfil operador): regra única em `App\Services\PerdasOrdemProducao` — PU = `B1_PESO` da
  SB1 (`produtos_protheus.b1_peso`, lido pela sincronização se existir); quantidade ⇄ peso pelo PU (só peso sem PU =
  recusa); dia nunca no futuro; perdas em `perdas_op` (`PerdaOp`, PU usado gravado); total em
  `ordens_producao.quantidade_perda` (campo SÓ do portal; `C2_PERDA` nunca muda). Excluir NÃO apaga: `excluido_em/por`,
  sai do total e a lista mostra "Excluído por Fulano". Calculadora da tela: `[data-calculadora-pu]` em `componentes.js`.
  API do app: `GET|POST /api/app/ops/{id}/perdas`, `DELETE /api/app/perdas/{id}` (`PerdasAplicativoController`).
- **Link da OP**: onde aparece o número da OP (Timeline, Produção por hora, Dashboard por máquina) use
  `@include('partials.link-op', ['op' => $op])` — abre a tela da OP em NOVA aba (só para quem tem `ordens_producao`).
- **Previsão de término da OP** (pedido do usuário em 03/12/2026): regra ÚNICA `App\Services\PrevisaoTerminoOp`
  (scoped, memória por requisição; listas: `precarregar($ops)`): falta = C2_QUANT − max(C2_QUJE, `quantidade_real`);
  ritmo = meta pç/min (`MetaProducao`) × máquinas ATIVAS com a OP (`ordem_producao_id`); o tempo é encaixado só nos
  turnos e dias de trabalho da máquina (`TurnoDaMaquina::turnosQueComecamEm` + `DiasUteis::comMemoria()`), a partir de
  agora, até 366 dias. Sem máquina, sem meta, sem quantidade ou sem turnos = "indeterminado". Telas: partial
  `partials.previsao-op` (`forma` linha = cartões da Timeline, Produção por hora e Dashboard por máquina; `kpi` = tela
  da OP; coluna "Término estimado" na lista de OPs); app: campo `previsao_termino` (`paraApi`) da OP da máquina e dos
  detalhes da OP.
- **Busca de OP** (todas: lista de OPs, campo de OP do apontamento/máquina/Timeline e app): escopo
  `OrdemProducao::busca($termo)` — num campo só, cada palavra em qualquer parte do número, do SKU ou da descrição (SB1).
- **Ids no SQL Server chegam como TEXTO** (pdo_sqlsrv): compare chaves estrangeiras e `value('id')` sempre com
  `(int)` dos dois lados — `===` entre texto e número dá falso só no servidor (os testes em SQLite não pegam).
- Custo das OPs (`App\Services\CustoOrdemProducao`, com `ResumoCustoOp` e `TiposMovimento`): `movimentos_producao`
  (SD3 com OP, campo `protheus.sd3_campo_op` = D3_ORDEM) e `notas_fiscais_op` (SD2 com OP, `protheus.sd2_campo_op`)
  são cópias por R_E_C_N_O_; as telas só usam os não excluídos e, na SD3, não estornados (`D3_ESTORNO = 'S'`). O
  `tipo` vem do D3_CF (PR produção, RE baixa/consumo, DE devolução; legendas em `config/protheus.php`); SD2 = "Nota
  fiscal". O objetivo é o custo de **1 peça**. Valor do movimento = D3_CUSTO1 / D2_CUSTO1 quando > 0; senão quantidade ×
  custo médio de estoque (`custo_medio`, B2_CM1 da SB2, gravado a cada sincronização; a SB2 NÃO é copiada). Custo
  Protheus = valor das produções (PR) ÷ produzido; custo SIMULADO (OEE) = baixas (RE) da OP rateadas nas produções pela
  quantidade de peças (por peça: baixas ÷ produzido; `ResumoCustoOp::custoSimulado`/`rateioDaProducao`, coluna no
  kardex); DIVERGÊNCIA = (simulado − meta) ÷ meta; consumos líquidos (baixas + notas SD2 − devoluções) ÷ produzido
  ficam só de referência; `ordens_producao.custo_meta` = custo unitário do
  fechamento mais recente do produto na SB9, gravado a cada sincronização das OPs (a SB9 NÃO é copiada).
  A tela "Apontamento real" é a antiga "Apontamentos" (permissão `apontamentos`, a chave não muda); "Apontamentos OP" é a
  tela dos movimentos do Protheus (permissão `apontamentos_producao`).
- Sincronização sem estourar o tempo do IIS: o botão da tela Banco de dados usa `SincronizadorProtheus::iniciar()` +
  `continuar($registro, segundos)` em etapas (rota `admin.banco.sincronizar.etapa`, JSON; `protheus.segundos_por_etapa`),
  retomando de `sincronizacoes.ultimo_recno` (gravado a cada lote; a 1ª chamada só abre ou retoma a execução e devolve o
  id; etapa travada sem sinal há 75 s é assumida). Nunca rode uma sincronização inteira dentro de uma requisição web.
  Consultas ao Protheus devem usar os índices dele (ex.: SB9 sempre com `B9_FILIAL` na condição, sem subconsulta
  correlacionada, e com cache por produto durante a etapa). Meça partes lentas com `App\Support\Cronometro`: a
  etapa devolve os tempos e a tela mostra.
  Cada tabela de `config/protheus.php` tem `via` = `php` (importador) ou `procedure` (o PHP só chama a procedure do
  banco do portal; coluna "Sincronização" na tela). `ordens_producao` usa `dbo.sp_sincronizar_ordens_producao`, SEM
  parâmetros (`@completa = 1` relê tudo; `@dias`, `@dias_completa`): MERGE da `SC2010` do servidor vinculado `[ALUMBRAPRD].[CMT8F4_145045_PR_PD]` (OPENQUERY; desde 21/12/2026, pedido do usuário "melhorar a velocidade" — a SC2010 NÃO tem S_T_A_M_P_/I_N_S_D_T_: leitura PARCIAL padrão = só OPs em aberto (C2_DATRF vazio), fechadas/emitidas nos últimos `@dias` (60) e novas (R_E_C_N_O_ > maior do portal), inclusive excluídas; COMPLETA = portal vazio, `@completa = 1` ou última completa há mais de `@dias_completa` (7) dias, marca em `sincronizacoes_completas`; na parcial a linha excluída só vale para o registro do MESMO R_E_C_N_O_; status só das OPs não fechadas + as que mudaram; SB9 lida UMA vez, só dos produtos com OP e fora da transação; índice no `r_e_c_n_o_`; as colunas `s_t_a_m_p_|i_n_s_d_t_` ficaram sem uso; leitura COMPLETA vazia com OPs no portal = erro; custo meta ainda de `Compras.dbo.SB9`) (pelo R_E_C_N_O_; sem ele, pela chave da OP) com a mesma
  lógica do `ImportadorOrdensProducao` (status, custo meta da `Compras.dbo.SB9`, OPs fechadas fora das máquinas); pode
  rodar direto no banco. Texto em `database/procedures/*.sql` (começa com `ALTER PROCEDURE`; instalação por
  `App\Support\ProceduresBanco`). Mudou a lógica das OPs? Mude nos DOIS (o SQLite dos testes usa o PHP). Mudou um
  `.sql`? Crie uma migração que chame `ProceduresBanco::instalar()` (ou rode `php artisan banco:procedures`).
  **Periodicidade** por tabela (coluna da tela Banco de dados; `agendas_sincronizacao`, `App\Services\Protheus\
  AgendaSincronizacoes`): "a cada HH:MM a partir das HH:MM" (cada dia recomeça no início; roda enquanto couber um
  intervalo inteiro: 01:00 = 24x, 23:59 = 1x ao dia). O comando `protheus:sincronizar-agendadas` roda a cada minuto
  (agendador do Laravel, em segundo plano); no servidor, a tarefa do Windows de `scripts/windows/instalar-agendador.ps1`
  roda `schedule:run` a cada minuto, e a tela mostra se o agendador está vivo (cache `agendador.sinal`).
  `movimentos_producao` (Apontamentos OP) usa `dbo.sp_sincronizar_movimentos_producao`, SEM parâmetros: lê a
  `SD3010` do servidor vinculado `[ALUMBRAPRD].[CMT8F4_145045_PR_PD]` por OPENQUERY, só com OP (`D3_ORDEM`) e
  `D3_EMISSAO` > PENÚLTIMO fechamento da `SB9010` não excluída (relê o mês que acabou de fechar: recálculo do custo
  e virada), leitura vazia com dados no portal = erro sem apagar, MERGE pelo R_E_C_N_O_, custo médio da
  `SB2010`, e APAGA do portal os excluídos no Protheus e os do período aberto que sumiram (pedido do usuário).
  `empenhos_op` usa `dbo.sp_sincronizar_empenhos_op`, SEM parâmetros: a `SD4010` INTEIRA do mesmo servidor vinculado
  (só com `D4_OP`), sem o corte da SB9, MERGE pelo R_E_C_N_O_, apagando os excluídos e os que sumiram (para com erro
  se a leitura vier vazia e o portal tiver empenhos).
  `pedidos_venda` = SC5010 (cabeçalho) + SC6010 (itens) + nome do cliente (SA1010) numa tabela só, UMA linha por item
  (chave = R_E_C_N_O_ da SC6; `c5_recno` = do cabeçalho; `situacao` aberto | parcial | faturado | eliminado), SÓ pela
  procedure `dbo.sp_sincronizar_pedidos_venda` (junção no Protheus por OPENQUERY, MERGE, apaga os que não vieram; só os pedidos com C5_EMISSAO nos últimos 3 MESES (era 6), o resto fica como histórico; portal vazio = carga geral; sem
  importador em PHP: fora do SQL Server a sincronização é pulada com aviso). Só os itens com `C6_OPER` (tipo de operação,
  DJ da SX5) num tipo ATIVO de `tipos_operacao_pedido` (`App\Models\Faturamento\TipoOperacaoPedido`, código sem zeros à
  esquerda: "1" = "01"; tela Faturamento › Etapas dos pedidos, incluir/excluir = desativar; sem tipo ativo a procedure
  para com erro); itens de tipo excluído saem do portal (só os da janela); itens do portal sem `c6_oper` (gravados antes do filtro) = a execução seguinte relê TUDO uma vez com o filtro (o histórico fica só com os tipos aceitos).
  `clientes` = cópia da SA1010 do mesmo servidor vinculado, SÓ pela procedure `dbo.sp_sincronizar_clientes` (inteira,
  MERGE pelo R_E_C_N_O_, apaga os excluídos soltando os pedidos; leitura vazia = erro) — roda ANTES dos pedidos e liga
  `pedidos_venda.cliente_id` (C5_CLIENTE + C5_LOJACLI, filial do pedido ou compartilhada); a dos pedidos liga os da janela.
  SD2 (e a SD3 pelo PHP) são incrementais (`ImportadorEspelho::primeiroRecno`: novos + últimos `protheus.reler_dias` dias);
  `--completa` (e `protheus.agenda_completa`, semanal) relê tudo.
- **Regras de proteção da manutenção**: minutos normais + extras lançados à mão têm de somar a duração; cronômetro
  esquecido conta no máximo `oee.cronometro_max_horas` (12 h); cancelar a OS encerra os cronômetros abertos
  (cada um com a sua descrição); concluir exige o checklist respondido e (03/12/2026, portal e app,
  `FluxoOrdemServico::impedimentosConcluir`/`exigirPodeConcluir`, conferido ANTES de encerrar o cronômetro de quem
  conclui) NENHUM apontamento aberto de outro mantenedor e, com 2+ mantenedores na OS, todos com apontamento;
  "Remover" mantenedor só de quem não apontou (`FluxoOrdemServico::removerMantenedor`; principal removido = o próximo
  assume; "Salvar mantenedores" também não tira quem apontou); SS só se edita PENDENTE; material da OS só o
  almoxarifado ou quem aprova muda; aprovar SS relê com `lockForUpdate` (corrida portal × app); pedido de compra igual
  e ativo (mesma origem, tipo e itens, 10 min) não é gerado de novo. Almoço (`intervalo_min` do mantenedor): trabalhado dentro da jornada
  é hora NORMAL (nunca extra), mas sai das horas disponíveis. Horas extras e disponível seguem o calendário do
  mantenedor (feriado = tudo extra; compensação = dia com jornada).
- Estrutura da OP: por peça = G1_QUANT ÷ `produtos_protheus.b1_qb` (B1_QB, quantidade base; lido só se existir na SB1);
  necessidade × C2_QUANT ÷ (1 − G1_PERDA%); empenho casa pelo TRT. Custo Protheus = só o D3_CUSTO1 das produções
  (sem custo médio; `ResumoCustoOp::producaoSemCusto` avisa).
- **Pedidos e solicitações de compra** (Ordens de serviço): o administrador da unidade gera um pedido de compra (SC7,
  MATA120) ou uma solicitação de compra (SC1, MATA110) — `pedidos_compra.tipo` = pedido | solicitacao, `ZP1_TIPO` = PC |
  SC — dos itens APROVADOS de uma solicitação de material ou direto numa OS aberta (CC de origem e de destino). Vai para o Protheus por TABELAS MURO
  NATIVAS **ZP1** (cabeçalho) + **ZP2** (itens), criadas no dicionário pelo compatibilizador `U_OEEUPDPC` (conexão
  `muro` / `config/compras.php`): ÚNICA exceção ao "Protheus só leitura" — o portal grava SÓ nelas, como o Protheus
  (campos com prefixo do alias, `D_E_L_E_T_`, próximo `R_E_C_N_O_`, datas AAAAMMDD + hora). Fontes TLPP
  (`OEEUPDPC` dicionário; `OEEPCJOB` schedule, MATA120 por ExecAuto) em `integracao-protheus/pedido-compra/`.
  `App\Services\Compras\PedidoCompraMuro` grava e lê de volta (status, número, aprovador, conclusão, valores; horário
  local `compras.fuso_muro`); cópia no portal em `pedidos_compra` + `pedidos_compra_itens`. Mudou a muro? Mude os dois
  `.tlpp`, o LEIAME e `Tests\Concerns\TabelaMuroDeCompras`.
  Geração de preventivas (agendador × botão "Gerar agora") roda sob a trava `os-gerar-preventivas` e não duplica OS.
  Custo da OS (card na tela da OS): `App\Services\Manutencao\CustoOrdemServico`.
  **Compras no Protheus fora da tela da OS** (pedido do usuário em 04/12/2026, "não vamos usar"): `oee.os_compras_protheus`
  (env `OEE_OS_COMPRAS_PROTHEUS`, padrão false) esconde o box e recusa `os.pedidos-compra.da-ordem` (404); tabelas,
  pedidos já gerados e a solicitação de material continuam.
- **Menu sem "Administração"** (pedido do usuário em 04/12/2026): Máquinas, Plantas e linhas e Calendários aparecem em
  Produção E nos blocos de chamados (desde 18/12/2026: Máquinas e Plantas no bloco Manutenção, Calendários em Ordens de
  serviço e nos blocos de unidade; ver "Menu de chamados por unidade"); **Dispositivos IoT e Centros de custo** ficam na Segurança e as rotas `admin.iot.*`/`admin.centros-custo.*`
  são `perfil:admin_tecnologia` (o cadastro da máquina só mostra o link do IoT para quem tem `podeSeguranca()`).
- **Menu de chamados por unidade + escalonamento** (pedido do usuário em 18/12/2026, prévia aprovada): ordem do menu =
  Dashboards, Produção, Ordens de serviço, **Manutenção**, Ferramentaria, Tecnologia, Compras, Faturamento, Portaria,
  Recursos humanos, Webmaster, Segurança (blocos que não mudaram em `layouts.partials.menu.*`). Os quatro blocos de
  chamados = regra ÚNICA `App\Support\MenuOrdensServico` (`BLOCOS`/`ITENS`; mesmas rotas e permissões de antes, nada
  duplicado): nos blocos de unidade o link leva `?unidade=` (a tela abre filtrada; `partials.unidade-do-menu` mostra o
  filtro nas telas sem abas) e só aparece com a unidade habilitada nos perfis; cadastros do bloco = administrador DAQUELA
  unidade. `ModuloAtual::unidadeMenu()` (rota de chamados com `?unidade=` de uma unidade) abre o bloco e destaca o item
  certo (`menu-link` com `params`). "Meus equipamentos" (Tecnologia) para TODO usuário logado. Tela nova de chamados:
  acrescente em `MenuOrdensServico` e aceite `?unidade=`.
  **Perfis** `gestor_manutencao` (Gestor de Manutenção) e `diretor_industrial` (Diretor Industrial), bloco Manutenção do
  cadastro: veem as SS/OS da Manutenção (`AcessoOs::ehGestaoManutencao` no `filtrar`), painel, indicadores e tempo real.
  **Escalonamento** = regra ÚNICA `App\Services\Manutencao\EscalonamentoManutencao` (comando `os:escalonar`, a cada
  minuto): só unidade Manutenção e área com meta; ATENDIMENTO = SS sem 1º apontamento (pendente ou OS aberta sem
  apontamento) da abertura da SS; REPARO = OS aberta com apontamento e não concluída, do 1º apontamento (as contas do
  Painel). Passou a meta = aviso ao gestor; passado `os_areas_executantes.escalar_diretor_atendimento_min|reparo_min`
  DEPOIS desse aviso (vazio = não escala) = diretor. Tabelas `os_escalonamentos` (chave única por chamado + tipo + nível,
  `resolvido_em` quando atendida/concluída/cancelada; resolvido não volta) e `os_escalonamento_cientes`; aviso e "Ciente"
  no histórico da SS/OS. Web: quadro fixo `layouts.partials.escalonamentos` (+ `public/oee/js/escalonamento.js`, rotas
  `os.escalonamentos|.ciente`) e o sino; app 0.31.0+: `GET /api/app/escalonamentos`, `POST …/{id}/ciente`, `/eu`
  `alerta_escalonamento`; o `ServicoAlertas` toca até "Ciente" (botão na notificação) ou a lista vir vazia. Áreas executantes (21/12/2026): tela com resumo mensal (conta do Painel) e painel lateral; check por área `tocar_so_maquina_parada` (nasce marcado, salva sozinho em `os.cadastros.areas.tocar`) = o TOQUE no app (`alertasParaCelular`/`tocaNoCelular`) só para chamado com máquina parada; o portal mostra todos.
  **Apontamentos em tempo real** (`os.tempo-real`, permissão `os_tempo_real`; `TempoRealController` + regra
  `ApontamentosTempoReal`, telas `manutencao.tempo-real.*`, CSS `.tr-*`, JS `tempo-real.js`): sem período = só quem está
  apontando agora; com período = também os finalizados; atualiza a cada 30 s (`?parcial=1`).
  **Apontar horas**: o card "Apontar como" é janela NÃO modal (X e Esc; não trava o menu) e não abre com apontamento
  rodando; a fila aceita `unidade`. **Concluir OS**: só bloqueia apontamento RODANDO de outra pessoa (e componentes);
  mantenedor vinculado sem apontamento = aviso informativo (`FluxoOrdemServico::avisosConcluir`).
- **Indicadores da manutenção** (Ordens de serviço › Indicadores, permissão `os_indicadores` — administradores pelo
  `*`, demais por grupo/direto; pedido do usuário em 04/12/2026, a partir da apresentação da reunião setorial):
  `IndicadoresController` + regra única `App\Services\Manutencao\IndicadoresManutencao`, tela `manutencao.indicadores`
  (gráficos SVG `indicadores._meses` e `_rosca`, classes `ind-*`). Abas de unidade com padrão (`UnidadePadraoTela`,
  tela `os_indicadores`) e De/Até que SEMPRE abre no mês atual (até hoje; não é salvo). Resumo (OS emitidas/concluídas,
  backlog, horas homem × máquina, máquinas paradas, tempos médios e % na meta); horas apontadas por SETOR (linha,
  planta ou centro de custo da máquina da OS, `?setor=`): período, anterior (`periodoAnterior`: período em meses
  inteiros = os mesmos meses antes; senão os mesmos dias), média mensal dos 12 meses antes (só meses com apontamento),
  rosca das 3 máquinas que mais consumiram e as OS de cada uma; tempo de ATENDIMENTO e de REPARO por área mês a mês no
  ano do "Até" com a meta da área e a OS de maior tempo — a MESMA conta do Painel (`PainelManutencao::linhasDeTempo`,
  público); distribuição por área (dias úteis seg–sex sem `Feriados`, colaboradores = mantenedores ativos de hora
  homem da área, OS emitidas, OS por colaborador/dia/dia por colaborador, horas).
  **Ajustes de 15/12/2026** (pedido do usuário): card do setor com título SÓ do nome (`titulo`; por centro de custo, a
  descrição sem o código — o código fica na chave `nome`); rosca, legenda, filtro e coluna agrupam pelo **"Onde"**
  (`IndicadoresManutencao::onde`: máquina > item de TI > ativo > ferramenta/molde > serviço geral pelo local; sem local =
  "Serviço geral"; chave `maquina:id`, `item_ti:id`, `ativo:id`, `ferramenta:id`, `local:id`, `geral`). Tempos por
  área: caixa "Só máquina parada" (`?parada=1`, filtra só a consulta dos tempos; o Painel não muda) e "Média | Soma"
  (`?tempo=soma`: soma mensal e do ano, sem a meta e sem dentro/fora).
  **Pedido de 17/12/2026** (prévia aprovada): cards do resumo e da distribuição "neon/vidro" (`.ind-neon`, cores SÓ nas
  variáveis `--neon-*` dos dois temas; ícone e cor por área na distribuição); cada seção com os checks à direita da
  descrição (`.ind-sec-cab`), independentes na URL: horas por setor `?setor_parada=1` e `?setor_aprendizes=1`, tempos
  `?parada=1`, `?aprendizes=1` e Média|Soma, distribuição `dist_aprendizes` (MARCADO por padrão; `=0` desmarca).
  **Aprendizes** = mantenedores que atendem uma área executante com `IndicadoresManutencao::AREA_APRENDIZES` ("SENAI")
  no nome (`aprendizes()`); "Retirar" = os apontamentos deles não contam (tempos: `PainelManutencao::linhasDeTempo(...,
  $semMantenedores)`, o Painel não muda); na distribuição saem dos cards das OUTRAS áreas os aprendizes (colaboradores),
  as horas deles e as OS emitidas que só eles apontaram — o card da área deles fica com os próprios dados. Setor: números
  numa linha — "Horas (%)" (parte do setor no total do período), "Horas (%) <mês anterior ao do Até>" e "Média <ano
  anterior>" (parte do setor nas horas do ano anterior); `anterior`/`media` antigos continuam calculados.
- **Listas de OS e SS em painel** (pedido do usuário em 04/12/2026): sem rolagem lateral (`.tabela-chamados`,
  `table-layout:fixed`; em tela estreita cada linha vira cartão com `data-rotulo`), colunas Nº (OS + SS) · Título ·
  Solicitante (foto + setor, `partials.pessoa-cartao` = botão com cartão `popover` de detalhes; mantenedores em
  `mini`) · Máquina (só o nome, `manutencao._recurso-nome`) · Área · Emitida/Aberta ("há N d/h",
  `UnidadePadraoTela::ha`) · Prioridade · Situação (abreviada: `STATUS_CURTO`/`rotuloStatusCurto`, "Ag. avaliação");
  sem Tipo e Horas. Linha inteira clicável (`<tr data-href>`, componentes.js 9; clicar fora de um cartão aberto só o
  fecha). Títulos ordenam no servidor (`OrdemServicoController::ORDENAVEIS` + `ordenar()`, a mesma regra nas duas;
  sem coluna = a fila por prioridade). Abas de unidade "Todas" + as do usuário com "Usar como padrão"
  (`manutencao._abas-unidade`, `App\Support\UnidadePadraoTela`, telas `os_ordens`/`os_solicitacoes` em
  `filtros_usuarios`; rotas `os.ordens.padrao`/`os.solicitacoes.padrao`); a SS ganhou busca.
- **Componentes da OS** (pedido do usuário em 04/12/2026; SÓ no portal, o app não tem): cadastro Ordens de serviço ›
  Componentes ("submáquina": `os_componentes`, `ComponenteManutencao`, TemUnidade + Auditavel, código único, máquina
  opcional da mesma unidade, desativado nunca excluído; `ComponenteManutencaoController`, só administradores). Box
  "Componentes" na tela da OS (`manutencao.ordens._componentes`, `#componentes`; regra única
  `App\Services\Manutencao\ComponentesOrdemServico`, rotas `os.componentes-os.*` para quem executa a OS aberta):
  `os_ordem_componentes` (`ComponenteOs`) com prioridade Alta|Média|Baixa, prazo (data local), % de andamento (100% =
  concluído; menos volta a em andamento), cancelar com motivo/reativar, excluir só sem horas (`excluido_em/por`). Horas
  do componente = apontamento de horas da OS com `os_apontamentos_horas.ordem_componente_id` (somam no `total_minutos`,
  normal × extra pela jornada, entram nos relatórios), de mantenedor ATIVO da unidade da OS; o mantenedor entra na OS.
  OS com componentes só conclui com todos em 100% ou cancelados (`FluxoOrdemServico::impedimentosConcluir`, vale também
  para o cronômetro e o app). Prazo vencido = sino (`NotificacoesUsuario`, tipo `componente`) para os mantenedores da OS
  e os administradores da unidade. **Tipo de hora do mantenedor**: `os_mantenedores.tipo_hora` homem | maquina
  (`Mantenedor::TIPOS_HORA`, os antigos = homem pelo padrão da coluna); o box separa hora homem × hora máquina.
- **"O chamado é para:"** (pedido do usuário em 14/12/2026; regra ÚNICA no CÓDIGO `App\Support\RecursosChamado`, portal,
  validação e API do app 0.29.0+ `chamado_para`): select próprio numa faixa discreta de largura total (15/12/2026: fundo
  da página, borda fina, verde só no foco; etapa "2 Onde" com ícone e subtítulo, Local e Centro de custo lado a lado em
  `.ss-onde-dupla`), obrigatório e vazio (Tecnologia já vem com
  item de TI), campo `recurso` (maquina | ativo | ferramenta | item_ti | geral). Manutenção: máquina/componentes, ativo,
  serviço geral; Ferramentaria (17/12/2026): SÓ ferramenta/molde do portal (travado, sem Local); Tecnologia: item de TI e
  serviço geral (sem máquina, sem "Oferece risco à integridade" — gravado Não). A escolha descarta os campos das outras;
  "maquina" exige máquina OU componente; "geral" = só local + CC. Sem `recurso` (app antigo) vale o que veio preenchido;
  a opção que a SS já é continua aceita na revisão (`doChamado`). Item de TI = `AcessoOs::rotuloItemTi` (Tipo + Modelo +
  "de <responsável>" + "(está com você)"), busca por `buscaItemTi` (`data-busca-extra` na opção do `data-busca`).
  Os antigos `oee.os_unidades_ferramenta|ativo|item_ti` saíram do config (use `RecursosChamado::unidadesDo`).
- **Módulo Ferramentaria** (pedido do usuário em 17/12/2026, prévia aprovada; bloco "Ferramentaria" do menu abaixo de
  Recursos humanos, rotas `ferramentaria.*`, `ModuloAtual`/`MenusPermissoes` `ferramentaria`): permissões `ferr_painel|
  ferramentas|componentes|etapas` (perfis da Ferramentaria) + a unidade Ferramentaria habilitada (`App\Support\
  AcessoFerramentaria`: o `*` de admin de outra área não basta); incluir/editar só `admin_ferramentaria`. Cadastros:
  **Ferramentas / moldes** (`ferr_ferramentas`, `App\Models\Ferramentaria\FerramentaMolde`, do PORTAL — a SH4 continua só
  nas SS/OS antigas em `ferramenta_id`; tem `codigo()`/`h4_descri` para os partials `_maquina`/`_recurso-nome`),
  **Componentes** (o MESMO `ComponenteManutencaoController`, modo `routeIs('ferramentaria.*')` fixo na unidade) e **Etapas**
  (`ferr_etapas`, nascem as 9 iniciais; só as ATIVAS na 2ª aprovação e no painel, na `ordem`). Perfis novos
  `gestor_projetos` (1ª aprovação) e `gestor_ferramentaria` (2ª) — `ferr_aprovar_projetos|ferramentaria` em
  `permissoes_exigem_perfil` (nem admin aprova sem o check); mantenedor e administrador de Ferramentaria NÃO aprovam SS;
  gestores veem todas as SS/OS da Ferramentaria (`AcessoOs::ehGestorFerramentaria`). Bloco Ferramentaria do cadastro do
  usuário na 2ª linha (ao lado de Webmaster). **SS da Ferramentaria** (ajustes de 17/12/2026, prévia aprovada): "O chamado é
  para" TRAVADO em `ferramenta` (campo `ferramenta_molde_id`; `geral` saiu — a SS antiga que já é geral continua aceita na
  revisão), sem o campo Local (a SS antiga fica com o que tinha), Tipo = `SolicitacaoServico::TIPOS_FERRAMENTARIA`
  (Corretiva, Troca de formação, Andamento; `tiposDaUnidade`, `TIPOS_TODOS` = rótulos/filtros; CHECK do SQL Server
  refeito; as outras unidades seguem com `TIPOS`); passo "Qual o prazo para entrega?" (`prazo_entrega`, OPCIONAL, nunca no
  passado na abertura; editável nas aprovações; sem prazo = "—"); o app (0.32.0+) ABRE SS da Ferramentaria (`GET os/formulario?ferramentaria=1` traz
  `ferramentas_molde`, `tipos_por_unidade`, `prazo_entrega`, `sem_local`; apps antigos sem o parâmetro não recebem a
  unidade; a mesma `SolicitacaoController::abrir`), mas NÃO as aprova. **Aprovação em 2 níveis**: status continua `pendente`, `aprovacao_nivel` (vazio/1 = Projetos, 2 =
  Ferramentaria) e `rotuloStatus` "Ag. aprovação de Projetos|da Ferramentaria"; `AcessoOs::podeAprovar` desvia para
  `podeAprovarFerramentaria`; `SolicitacaoController::revisarEAprovar` → `aprovarFerramentaria`. Regra ÚNICA
  `App\Services\Ferramentaria\ComponentesFerramentaria`: 1º nível grava `ferr_componentes` (componente da Ferramentaria,
  imagem até 20 MB no disco local `ferramentaria/componentes/{ss}`, quantidade — SEM prioridade desde 21/12/2026: fica 0
  até a 2ª aprovação, que a exige em todos para gerar a OS; "Só salvar" aceita sem —, prioridade 1–50 ÚNICA entre os "em uso" =
  SS pendente ou OS aberta; escolher uma ocupada desce 1 a ocupada e as SEGUIDAS até a primeira livre, sem livre até 50 =
  recusa; trava `ferr-prioridades` + transação; OS finalizada/cancelada libera, ninguém sobe). **Imagem do componente**
  (17/12/2026; `ferramentaria._imagem-componente` + `public/oee/js/imagem-componente.js`): "Escolher arquivo", "Tirar
  print" (`getDisplayMedia`: a pessoa escolhe tela/janela/aba, quadro de recorte `.ferr-recorte`) ou colar com Ctrl+V (no
  quadro com foco ou o último usado); o arquivo entra no próprio `<input type=file>` (DataTransfer). **2º nível**
  (`ferramentaria._aprovacao-etapas`): card RESUMIDO por componente (`<details>`), clicar abre para EDITAR componente,
  imagem, quantidade, prioridade, remover (`itens[id][…]`) e incluir (`novos[n][…]`) — `aprovarFerramentaria(...,
  $edicao, $novos)`/`salvarNaFerramentaria` ("Só salvar"), histórico `componente_editado` — e o ROTEIRO
  (`ferramentaria._roteiro-ordenavel`: marcar entra pela ordem do cadastro, arrastar ou ↑ ↓ reordena; `etapas[chave][]` na
  ORDEM do envio = `ferr_componente_etapas.ordem`); gera a OS (`FluxoOrdemServico::aprovar`) com molde e prazo, cria o
  `os_ordem_componentes` de cada um (horas e regra de concluir a OS) e o LOTE inicial. **Lotes de peças** (17/12/2026,
  tabela `ferr_lotes`, `LoteFerramentaria`; regra ÚNICA `App\Services\Ferramentaria\LotesFerramentaria`): ao virar OS, 1 lote
  com todas as peças na 1ª etapa do roteiro (OS antiga sem lote = `garantir` cria na 1ª vez que abre, com a etapa e as
  concluídas do componente); "Dividir lote" = N peças (1 a qtd − 1) para outra etapa do roteiro ainda não feita por elas
  (nunca a atual); OK = conclui a etapa atual para as peças do lote e vai para a próxima não concluída do roteiro (a seguinte;
  depois as que ficaram para trás; o mantenedor pode escolher outra; sem nenhuma = lote concluído; na etapa nova o lote
  chega Pendente) — só sem OUTRA pessoa apontando no lote (o controlador encerra antes o apontamento de quem dá o OK);
  mesmo componente + mesma etapa + mesmas concluídas = JUNTAM sozinhos (o mais antigo fica, o outro `encerrado_em` +
  `juntado_no_id`, apontamentos abertos passam para ele; estado pela `LoteFerramentaria::PRECEDENCIA`). **Estado do lote**
  (18/12/2026, prévia aprovada; `LoteFerramentaria::ESTADOS`, coluna sem CHECK): Andamento · Pendente (todo lote que CHEGA
  numa etapa: inicial, dividido, OK) · Parado · Concluído (terminou a etapa, espera passar); o START do apontamento passa
  para Andamento (`LotesFerramentaria::aoIniciarApontamento`, chamado no `FluxoOrdemServico::iniciarApontamento`); os
  outros à mão (select no `_lote`, encerramento do painel). OK com `quantidade` menor que o lote ("Passar peças") = só
  essas peças concluem a etapa e vão num lote novo (`okParcial`; o resto fica, quem aponta nele continua).
  STATUS do componente = Σ (peças × etapas do roteiro concluídas) ÷ (peças × etapas) (`ComponenteFerramentaria::
  etapasPecas|percentual`, também o `ComponenteOs`); etapa do componente "✓" = todas as peças a fizeram. Histórico
  `lote_dividido|lote_ok|lote_estado|lotes_juntados` (quem, quando, de → para, qtd). Rotas `ferramentaria.lotes.estado|
  dividir|ok|passar` (quem executa a OS); `ferramentaria.componentes.prioridade` = Gestores + `admin_ferramentaria`
  (`ComponentesFerramentaria::gerePrioridades`; o mantenedor só vê). **Na OS** (`ferramentaria._componentes-os`, no lugar
  do box comum; SEM o quadro Estoque na Ferramentaria): roteiro, status e os lotes (`ferramentaria._lote`: "2 pç — CNC
  ACABAMENTO — Andamento", select do estado, Dividir lote e OK em `<dialog>`, Apontar horas). **Apontar horas**: OS com
  componentes exige o LOTE ao iniciar (`lote_id`; `componente_id` só vale com um lote aberto) — `os_apontamentos_horas.
  ferr_lote_id` + `ordem_componente_id`; `?ordem=&componente=&lote=` põe a OS no topo com os lotes
  (`ferramentaria._controles-apontar`; `&ok=1` abre o quadro do OK); o apontamento rodando tem "OK — etapa (N pç)" e
  (18/12/2026) foto, componente, lote, etapa e estado (`.ap-rodando-ferr`).
  **Painel TV** (`ferramentaria.painel`, `PainelFerramentaria`, tela cheia escura, `?parcial=1` a cada 30 s, classes
  `.ferr-*`, variáveis `--ferr-*`): cabeçalho com logo, "SISTEMA DE APONTAMENTOS KANBAN", "Ao vivo · atualizado às",
  relógio, "Tela cheia" e "Voltar ao portal"; uma coluna por etapa ativa com o contador, UM CARD POR LOTE pela prioridade
  do componente. Card (18/12/2026, prévia aprovada): FOTO do componente no topo de ponta a ponta (sem imagem = ⚙), sobre
  ela o selo "P#" (botão "⇅ Pn" com o seletor 1–50 — "em uso", `<dialog>` fora da área que atualiza, lista em
  `data-ferr-prioridades`, volta com `painel_ok` — só para quem `gerePrioridades`), "x/y pç" (componente em mais de um
  lote, + a mesma cor de borda `--ferr-lote-1..8`) e quem aponta; título (abre a OS), "OS nº", "Prazo" (vermelho vencido,
  "—" sem), estado do lote (`.ferr-estado-*`), barra com %, START e OK (Apontar horas com `&ok=1`). **Pop-ups no próprio
  painel** (`<dialog class="ferr-pop">` fora da área que atualiza, preenchidos pelo JSON `data-ferr-lote` =
  `PainelFerramentaria::cartao`): START = Tela 1 (OS, descrição, componente + foto, "Quem vai apontar": padrão = logado,
  lista `PainelFerramentaria::quemPodeApontar` = "Apontar como" do `FilaApontamento` só com os da Ferramentaria — outro só
  para quem aprova OS) → Tela 2 (peças do lote + "Apontar horas" = `os.apontamentos.iniciar` com `lote_id`,
  `mantenedor_id`, `voltar=painel`). Card com apontamento aberto (borda verde) = clicar abre o ENCERRAMENTO: dados + quem
  (os que apontam no lote; padrão = logado) + "Encerrar horas" (descrição + estado do lote depois →
  `os.apontamentos.encerrar` com `voltar=painel`) ou "Passar peças para outra etapa" (quantidade + etapa + descrição →
  `ferramentaria.lotes.passar`: encerra o apontamento de quem foi escolhido e dá o OK com a quantidade, numa transação).
  Testes: `FerramentariaTest`.
- **Abertura de SS**: em etapas (unidade → área executante → máquina/CC → o que precisa → descrição); a unidade só
  lista as liberadas ao login (`SolicitacaoController::unidadesPermitidas`) e filtra áreas e máquinas; recurso = MÁQUINA ou FERRAMENTA/MOLDE (SH4, `ferramenta_id` na SS e na OS, só nas unidades de
  `oee.os_unidades_ferramenta` = Manutenção e Ferramentaria, da mesma unidade; nunca os dois; `AcessoOs::ferramentas()`); flags "máquina
  parada" e **"oferece risco à integridade"**; prioridade só **Alta | Baixa** (SS, OS e planos de preventiva;
  `SolicitacaoServico::PRIORIDADES`; "urgente" e "média" antigas só aparecem com "(antiga)", plano antigo gera OS
  pela `prioridadeAtual`; painéis contam `PRIORIDADES_ALTAS`) (`risco_integridade`, copiado para a OS).
  **Ativos não produtivos** (pedido do usuário em 30/11/2026; ar-condicionado, compressor, empilhadeira…): cadastro
  Ordens de serviço › Ativos (`os_ativos`, `App\Models\Manutencao\AtivoManutencao`, TemUnidade + Auditavel, código único,
  tipo livre com sugestões, local, CC; desativado, nunca excluído; `AtivoManutencaoController`, rotas
  `os.cadastros.ativos*` só administradores). Na SS o recurso pode ser "Ativo (não produtivo)" (`ativo_manutencao_id` na SS
  e na OS, copiado na aprovação) só nas unidades de `oee.os_unidades_ativo` (Manutenção), da mesma unidade e ATIVO;
  nunca junto com máquina, ferramenta ou item de TI; sem CC informado vale o do ativo; "Abrir SS" no cadastro
  (`?ativo=`); listas em `AcessoOs::ativosManutencao()`; exibição no `manutencao._maquina` (`$ativoManutencao`).
  **Abertura da SS = regra ÚNICA** `SolicitacaoController::abrir($request, $origem)` (portal `store` e API do app): campo
  opcional `solicitante_id` (abrir em nome de outra pessoa — usuário ATIVO que é Solicitante da unidade,
  `App\Services\Manutencao\SolicitantesUnidade::podeSer`; quem está logado precisa ter cadastro de MANTENEDOR ATIVO
  na unidade (desde 15/12/2026 NÃO precisa ser Solicitante dela: `SolicitantesUnidade::unidadesMantenedorAtivo` =
  `unidadesQueTrocam|podeTrocar`; abre SS nas `unidadesParaAbrir` = Solicitante ∪ mantenedor ativo; onde não é
  Solicitante o campo é obrigatório — `unidades_eu_mesmo` no app 0.30.0+), regra
  única: campo "Solicitante" do portal só nessas unidades, `unidades_trocar_solicitante` no formulário do app 0.26.0+; o CC
  padrão passa a ser o do solicitante; histórico "Aberta por X em nome de Y") e `anexos[]` = **fotos e vídeos**
  (pedido do usuário em 03/12/2026; `App\Services\Manutencao\AnexosSolicitacao`: só imagem/vídeo, até `MAX_ARQUIVOS`,
  limite de upload do servidor; foto recompactada no servidor com GD — JPEG, lado maior `LADO_MAX`; tabela `ss_anexos`,
  disco privado `ss-anexos/{ss}`, rota `os.solicitacoes.anexo` só para quem vê a SS; campo só na criação, não na
  edição). Na APROVAÇÃO (`FluxoOrdemServico::aprovar`) os anexos viram uma **interação da OS** (mesmos arquivos, em
  nome do solicitante) + linha `anexos` no histórico. App (0.17.0+): `GET /api/app/os/formulario` traz o MESMO
  formulário do portal (unidades, áreas, máquinas, `recursos` por unidade, ferramentas, ativos, itens de TI, CC,
  sugestões, `solicitante` padrão, limites dos anexos); `GET /api/app/os/solicitantes?unidade=&q=` (busca, só nas
  unidades em que o logado é Solicitante) e `GET /api/app/os/usuarios/{id}/foto`; `POST /api/app/os/solicitacoes`
  multipart. No app, regras da tela em `EstadoAbrirSs` (espelho do JS do `_campos.blade.php`: mudou a regra do portal,
  mude os dois), combos com busca (`SeletorBusca`), fotos/vídeos compactados no celular (`MidiaSs`: foto 1600 px JPEG,
  vídeo até 45 s recompactado para 720p pelo Media3 Transformer). **SS automática**: legenda com
  "Abre SS" (`legendas.abre_ss_unidade` + `abre_ss_area_executante_id`) abre a SS ao ser apontada (portal, app ou IoT;
  evento `saved` de `ApontamentoEstado` → `App\Services\Manutencao\SsAutomatica`): título "OS automática — …", CC da
  máquina, solicitante = QUEM APONTOU (usuário logado no portal ou no app: criado_por/atualizado_por do apontamento);
  só apontamento do IoT sem usuário usa o usuário técnico inativo "IoT (automático)" + `origem_iot` (e aí a OS é avaliada
  pelo administrador da unidade); uma por apontamento e nenhuma nova com outra automática em aberto da mesma MÁQUINA
  (de qualquer área; trava por máquina; decidido em 23/11/2026) — nesse caso a SS/OS que já está em aberto fica VINCULADA ao apontamento (`apontamentos_estado.
  solicitacao_vinculada_id`) e a tela avisa o porquê (`SsAutomatica::mensagem`). O Integrador MQTT (repositório `marcatao/MQTT`)
  grava os apontamentos do IoT DIRETO no banco (sem eventos) e depois chama `POST /api/iot/apontamentos/processar`
  (token `IOT_TOKEN`, middleware `integrador`; `IntegradorIotController`) com os criados/legenda trocada: o portal roda a
  `SsAutomatica` (idempotente). `ss:conferir-automaticas` (agendador, 5 min) abre/vincula a SS das paradas EM ABERTO com legenda
  "Abre SS" que ficaram sem chamado (aviso perdido ou anterior à configuração). Máquina PARADA com SS/OS da parada
  atual (a vinculada ao apontamento atual ou a aberta na parada): número e situação no lugar da meta (Timeline e app;
  `App\Services\Manutencao\ChamadoDaParada`, campo `chamado` da API).
- Filtros salvos das telas de relatório ficam em `filtros_usuarios` (por usuário e tela, com um "padrão"). Na
  Timeline: `App\Services\Filtros\FiltroTimeline` (De/Até padrão hoje 01:00–23:59; plantas, linhas e máquinas) e a
  área de resultado é trocada sem recarregar a página (`?parcial=1`). Os filtros podem ser escondidos (botão +
  linha de resumo; na Timeline SEMPRE começam escondidos) e se recolhem sozinhos após 3 minutos sem mexer na tela. A Timeline
  só mostra máquinas ATIVAS e com IoT cadastrado (dispositivo + canal, `Maquina::comIot()`; nos testes,
  `Tests\Concerns\IotDeTeste`). Novos
  relatórios seguem o mesmo padrão.
- **Produção por hora** (Dashboards › Produção por hora, permissão `producao_hora`, `ProducaoPorHoraController` +
  `App\Services\ProducaoPorHora`): máquina a máquina (as da Timeline), peças do IoT por hora do TURNO da máquina no dia
  (`App\Services\TurnoDaMaquina`, o mesmo do app; `PecasProduzidas::porHora`), total, média e melhor hora, OP atual e
  produto, OPs do turno e gráfico em SVG (`dashboard.producao-hora._grafico`); o operador vê (só as máquinas das unidades
  dos perfis dele, como no app); meta de cada hora pela OP de cada momento (`MetaPorHora`: linha tracejada, meta do turno e % por hora). Filtro `FiltroProducaoHora` (dia, plantas, linhas, máquinas; salvos na tela `producao_hora`).
- **Dashboard por máquina** (`DashboardController`): só máquinas ativas com IoT ATIVO (`Maquina::comIotAtivo()`).
  **Filtro diferente de "Hoje"** (pedido do usuário em 03/12/2026): os cartões (lista e tela da máquina) mostram TODAS as
  OPs apontadas no período (`DetalheCalculoMaquina::opsDoPeriodo`, pelos blocos da Timeline; a atual marcada), não só a
  OP atual; a Produção por hora de um turno já terminado mostra as "OPs do turno" no lugar da "OP atual".
  **"Como chegamos neste número"** (mesmo pedido): na tela da máquina, os valores (cartão, tempo por legenda, OEE D/P/Q,
  "Tempos e produção") e cada barra do gráfico da Produção por hora (também na tela Produção por hora) abrem um quadro
  com a explicação, a conta com os números e os registros um a um — calculado SÓ ao clicar (rota
  `dashboard.maquina.detalhe`, `permissao:dashboard_maquina,producao_hora`, HTML parcial `dashboard._detalhe`; JS
  `[data-detalhe-url]`, item 7 de `componentes.js`). Regra única `App\Services\DetalheCalculoMaquina`, com os MESMOS
  blocos e contas do `PanoramaMaquinas` (`pecasNoBloco`/`fimDoBloco` públicos) e da `MetaPorHora`: mudou a conta do
  cartão, o detalhe acompanha. A lista do Dashboard (cartões que já são links) e a Timeline não mudaram o clique. Tabelas do detalhe com o tempo EM SEGUNDOS (`Formato::segundos`) e "Peças do IoT" com a conta (ciclos × cavidades × parte no período); a edição do apontamento real mostra os ciclos registrados × cavidades = peças e o ciclo médio (14/12/2026). **Conferência ciclo a ciclo** (mesmo dia): "Ver os ciclos um a um" na edição do apontamento e "Ciclos" em cada linha do detalhe abrem o quadro `dashboard._ciclos-apontamento` (rota `dashboard.apontamento.ciclos`, `permissao:dashboard_maquina,producao_hora,apontamentos`, máquina não visível = 404; regra `CiclosIot::doApontamento`, mesma janela do integrador: início a fim INCLUSIVE, origem = dispositivo/canal gravados no apontamento ou o 1º canal de produção): cada mudança do contador com a data e HORA EXATA do aparelho (ts_unix), contador, pulsos, peças, intervalo, ciclo por peça e classificação normal/micro/parada grande; compara com os `ciclos` gravados; `?todas=1` = também as leituras sem mudança (até `LIMITE_LEITURAS`), `?formato=csv` baixa tudo.
  Panorama pelos APONTAMENTOS REAIS (`App\Services\PanoramaMaquinas`, sobre a `Timeline`): situação agora, OP,
  produto, molde e cavidades, tempos por tipo e disponibilidade (partial `dashboard._cartao-maquina`) + a timeline da máquina no período do filtro (todas as legendas; `timelineMaquina`) + engrenagem para o cadastro da máquina (só `ehAdmin()`) + o cartão da Produção por hora da máquina (partial `dashboard.producao-hora._maquina`, o mesmo da tela Produção por hora; turno de hoje ou do último dia do período). Legenda do tipo
  `desligada` = "Fora de turno": nunca conta como parada (nem na disponibilidade). Legenda com **Exibir em dashboards**
  = Não (`legendas.exibir_dashboards`, nasce Sim; pedido do usuário em 24/11/2026): fora do Dashboard por máquina —
  tempo por legenda, barra, maior parada, disponibilidade, performance e lista de apontamentos (`PanoramaMaquinas::exibe`);
  a Timeline continua mostrando tudo. A tela da máquina mostra o OEE (IoT) D × P × Q do período (medidor + barras e
  tempos/peças/perdas; sem OEE explica o que falta: apontamentos ou meta). O "OEE completo" antigo das tabelas de peças
  do sistema anterior (`apontamentos`, `paradas`) saiu da tela da máquina (continua só como bloco "tabelas antigas" na lista).
  **Ciclos da máquina** (26/11/2026, cartão acima de "Dispositivos IoT"; partial `dashboard._ciclos-iot`): ciclo a ciclo
  de UM dia lido DIRETO da `MQTT.dbo.IOT001` (só leitura; `config('oee.iot_leituras')`, o login do portal precisa de
  SELECT: `database/scripts/permissao_leitura_iot001.sql`; sem acesso = aviso, a tela não quebra) pelo 1º canal de
  produção da máquina (`App\Services\CiclosIot`): cada mudança do contador = barra; intervalo desde a mudança anterior
  (ts_unix), ciclo por peça = intervalo ÷ peças; micro efetiva ≥ 1,5 × passo das leituras (como o integrador), ≥ macro
  = parada grande (vermelha, cortada com ▲; escala pelo percentil 98 dos ciclos normais). Dia escolhido entre os do
  período (`?ciclos_dia=`); filtro de hora, dica e CSV no navegador (`[data-grafico-ciclos]` em `componentes.js`).
- Canais IoT da máquina usam `iotN_dispositivo_id` (FK para `dispositivos_iot`). As colunas antigas `iotN_id`
  (texto) só são lidas, para mostrar o valor antigo; não grave nelas. O canal é um dos 6 de `config('oee.iot_canais')`
  (chd1_value…chd6_value; dados virão de MQTT.dbo.IOT001). Dispositivo + canal só em UMA máquina (todas as unidades).
  Máquina da MANUTENÇÃO só fica ATIVA com pelo menos um canal com dispositivo ativo (`Maquina::exigeIotECalendario`;
  Tecnologia e Ferramentaria não exigem); sem canal ela é inativada (ao apagar os canais
  ou desativar o dispositivo: `App\Services\MaquinasSemIot`; em massa: `maquinas:desativar-sem-iot --confirmar`).
  A linha da máquina tem de ser de planta da MESMA unidade da máquina (ou planta "Todas"; máquina "Todas" aceita
  qualquer uma): a tela só lista essas e o servidor confere (`MaquinaController::conferirLinhaDaUnidade`).
- **Calendários** (Administração › Calendários, `calendarios` + `calendario_dias`, `App\Services\Calendario\DiasUteis` e
  `Feriados`): anuais, por unidade (TemUnidade), vários por unidade. Nascem com os feriados nacionais, de SP e de São
  Bernardo do Campo (Carnaval como ponto facultativo); só as EXCEÇÕES são gravadas (feriado, ponte, folga = não útil;
  compensação, útil = útil); o resto segue os dias da semana de quem usa. Máquina da Manutenção e mantenedor
  (`calendario_id`) só ficam ATIVOS com calendário e dias de trabalho, CADA DIA com o horário em que começa e termina
  (`App\Support\JornadaSemanal` + partial `partials.jornada-semanal`; coluna `horarios_semana` JSON; `dias_semana` e
  `jornada_inicio|fim` = dias marcados e horário do 1º dia, lidos quando não há `horarios_semana`). As horas normais ×
  extras do mantenedor (`HorasManutencao`) usam o horário de cada dia. Para saber se trabalha num dia: `DiasUteis::trabalha($maquinaOuMantenedor, $data)`.
  **Máquinas: até 3 turnos por dia** (25/11/2026; partial `partials.turnos-semana`, campos `turno[dia][n][inicio|fim]`,
  turno 1 obrigatório, sem sobreposição): `maquinas.turnos_semana` (JSON; `JornadaSemanal::turnos`, `turnosDoFormulario`,
  `colunasDosTurnos`), horas disponíveis = soma dos turnos; `horarios_semana` continua gravada como o ENVELOPE do dia
  (início do T1 ao fim do último) para quem só lê a jornada antiga. `TurnoDaMaquina`: período do dia = envelope,
  `intervalos()` = cada turno, `turnoEm()` = turno num instante; a meta da hora só conta DENTRO dos turnos
  (`MetaPorHora::completar(..., $turnos)`); o integrador lê `turnos_semana` e o intervalo entre turnos vira 96.
  **Mantenedor também com até 3 turnos** (27/11/2026; a MESMA grade `partials.turnos-semana`, `os_mantenedores.turnos_semana`;
  sem ela o horário antigo do dia é o turno 1): `HorasManutencao` conta hora NORMAL dentro de qualquer turno e EXTRA
  fora deles (inclusive entre turnos); disponível do dia = soma dos turnos − intervalo. Perda tem `turno` (portal: escolhido; app: `turnoEm` no
  horário do lançamento).
- **Inventário de TI** (Tecnologia › Inventário de TI, permissão `inventario_ti`, só do Administrador de Tecnologia;
  pedido do usuário em 25/11/2026): tudo cadastrado no portal (sem SN1). `ti_itens` (`App\Models\InventarioTi\ItemTi`,
  TemUnidade + Auditavel, unidade padrão `tecnologia`) em 3 categorias FIXAS — `hardware` (equipamento), `licenca`
  (licença de software, `ti_licenca_atribuicoes`: em um computador e/ou para uma pessoa, sem passar de
  `quantidade_licencas`) e `linha` (linha/chip, `vinculado_item_id` = aparelho) — e tipos editáveis em `ti_tipos`
  (categoria do tipo não muda). Situação `em_uso | estoque | manutencao | baixado` (nunca exclui; baixar exige motivo,
  tira o responsável e libera as licenças instaladas). Só o administrador da unidade do item edita (`ItemTi::podeEditar`).
  Toda gravação pela regra única `App\Services\InventarioTi\MovimentacaoInventario` (histórico em `ti_movimentacoes`:
  responsável, local, centro de custo, situação, aparelho, licença, termo). **Termo de responsabilidade** (`ti_termos`,
  `App\Services\InventarioTi\TermosResponsabilidade`; regras do usuário em 27/11/2026): SÓ o Administrador de TI
  (`TermosResponsabilidade::podeGerar`, perfil `admin_tecnologia`; rotas com `perfil:admin_tecnologia`) GERA o termo, na
  tela do item, escolhendo as DUAS testemunhas (usuários ativos, diferentes, nenhuma o comodatário; o formulário sugere as
  do último termo) e ANULA (cancelado com motivo, nada apagado; termo novo = gerar de novo). Trocar o responsável só
  cancela o pendente (não gera sozinho). CADA PESSOA ASSINA SÓ POR ELA MESMA, com o próprio login: o comodatário no lugar
  dele, cada testemunha (`ti_termo_testemunhas`) no dela; NÃO existe assinatura presencial no aparelho de outro (colunas
  `presencial` ficam só para registros antigos). Dados do item congelados em `conteudo`; o termo é o CONTRATO PARTICULAR
  DE COMODATO da empresa (texto em `App\Support\ContratoComodato` — NÃO no config, para não depender do `config:cache` do
  servidor: comodante, cláusulas — as de `telefonia` só para celular/tablet/linha —; objeto por
  `TermosResponsabilidade::descricaoComodato`); testemunha assina com RG; `completo()` = comodatário + 2. Descrição do
  item só das DESCRIÇÕES PADRÃO (`ti_descricoes`, `DescricaoItemTi`, tela Inventário › Descrições; com tipo = só daquele
  tipo, sem tipo = qualquer um; o item grava `descricao_id` + cópia do texto em `descricao`, renomear não muda itens;
  item antigo sem `descricao_id` pode manter a dele). Atributos
  livres do item (nome + valor, `ti_item_atributos`, `ItemTi::gravarAtributos`, busca da lista procura neles). Ao assinar
  o comodatário informa cargo, nacionalidade, RG, CPF (dígitos conferidos) e endereço (`conteudo.comodatario`, só no
  termo; o próximo termo dele já vem preenchido); **Dados para documentos** (14/12/2026): seção recolhida no cadastro do usuário
  (Segurança › Usuários, `#dados-documentos`; tabela `usuario_documentos`, `App\Models\UsuarioDocumentos`, RG/CPF/endereço
  CRIPTOGRAFADOS pela APP_KEY, dado pessoal) — na GERAÇÃO o termo congela em `conteudo` a qualificação do comodatário
  (`UsuarioDocumentos::paraTermo` + cargo do usuário), o RG das testemunhas (`ti_termo_testemunhas.rg`) e o TEXTO do
  contrato (`conteudo.contrato`, `TermosResponsabilidade::contratoAtual|contratoDo`; termo antigo sem ele = texto atual):
  mudar cadastro ou modelo depois não muda o termo. Dado que falta = linha em branco sem rótulo (`.termo-lacuna`) e aviso
  só para quem gera (`faltasDocumentos`, link para a seção); o formulário de assinatura vem preenchido (o que ele confirma
  completa o congelado). Impressão = UMA folha A4 (aprovado pelo usuário em 15/12/2026: Times 11,5 pt, espaçamento simples, recuo 1,25 cm, margens 2,5/2/2/2,5 cm DENTRO da `.termo-folha`, cláusulas numeradas só na tela/papel; `@page termo` com margem ZERO = Chrome/Edge não imprimem data, título, endereço nem "Página X de Y"; `componentes.js` 12 confere a altura e baixa a fonte até 11 pt só se passar; IP da assinatura só na tela; a tela mostra a folha como sai no papel). Fonte
  pelo Protheus (SRA) ainda NÃO existe: depende de o usuário confirmar a chave de ligação usuário ↔ funcionário. o responsável assina no
  portal (celular ou computador, quadro `[data-assinatura]` de `componentes.js`; PNG conferido por `App\Support\AssinaturaPng`,
  o mesmo do app). Aviso no topo de todas as telas
  (`inventario-ti._aviso-termos`) e "Meus equipamentos": rotas só com login (SO_LOGIN; quem recebe pode não ter perfil;
  o termo só abre para o responsável ou quem vê o inventário da unidade, o resto 404). **SS/OS para item de TI**:
  `item_ti_id` na SS e na OS, só nas unidades de `oee.os_unidades_item_ti` (Tecnologia), nunca junto com máquina ou
  ferramenta; sem CC informado vale o do item; "Abrir SS para este item" na tela do item (`?item_ti=`); a tela do item
  lista os chamados (`AcessoOs::filtrar`). Listas em `AcessoOs::itensTi()`.
- **Portaria** (pedido do usuário em 30/11/2026; seção "Portaria" do menu: Visitas, Frotas, Gestores e Notas fiscais
  + "… - Relatório" de cada; controladores em `App\Http\Controllers\Portaria`, rotas `portaria.*`, telas em
  `resources/views/portaria`; regra ÚNICA de toda entrada/saída/cadastro em `App\Services\Portaria\OperacaoPortaria`,
  que também grava quem fez cada operação em `portaria_eventos`; listas "Na empresa agora"/"Aguardando saída"/quadros da
  frota atualizam a cada minuto por `?parcial=1`; foto pela câmera do navegador = `partials` `portaria._foto`, por isso o
  `Permissions-Policy` libera `camera=(self)`; cadastro de veículo da frota só administradores; relatórios abrem no mês
  atual, com busca, paginação e CSV): tabelas com os MESMOS nomes, campos e tipos do sistema antigo da Intranet — `PORT001` visitantes,
  `PORT002` empresas (chave = NOME), `PORT003` visitas, `PORT004` veículos da frota, `PORT005` saídas da frota, `PORT006`
  gestores (único ID_FUNC + DT_IN), `PORT007` notas fiscais (`config/portaria.php`; sem unidade e sem as colunas de
  auditoria do portal). Toda PESSOA nelas é `usuarios.id` (nunca a GER001 da Intranet). Perfil **Portaria**
  (`portaria`, área própria no cadastro de usuários): `portaria_visitas|frotas|gestores|notas` — o operador SÓ registra
  entrada e saída, não edita cadastro nem movimento; a saída grava o horário do clique e o que não teve saída continua
  visível. Relatórios (`portaria_*_relatorio`) só por grupo/direto. Excluir NF (STATUS 9, nunca apagar) só o
  Administrador de Tecnologia. **Toda remoção na Portaria** (excluir NF, desativar/reativar veículo da frota, tirar veículo
  da lista do gestor; pedido do usuário em 14/12/2026) = permissão `portaria_remover`, que EXIGE o perfil `admin_tecnologia`
  (`permissoes_exigem_perfil`): operadores e administradores das outras áreas nunca removem, nem por grupo. A explicação
  aparece em Segurança › Grupos e no cadastro do usuário (`oee.permissoes_descricoes` + `partials.permissao-avisos`, que
  também mostra "só com o perfil …" de toda permissão de `permissoes_exigem_perfil`). Fornecedor da NF: segue o que já foi digitado (lista) e, se não existir, cadastra
  (sem vínculo com SA2). **Importação do histórico** (Segurança › Importar Portaria, `perfil:admin_tecnologia`,
  `App\Services\Portaria\ImportadorPortaria`, em etapas JSON como a sincronização, trava `portaria-importar`): lê a
  conexão `intranet` (só leitura; `INTRANET_DB_*`, padrão = servidor/usuário do portal, banco INTRANET), mantém o ID da
  Intranet (IDENTITY_INSERT), nunca duplica (ID; PORT002 pelo NOME; PORT006 pela entrada), pessoas pelo De-Para
  (`portaria_de_para_usuarios`, planilha `database/dados/portaria_de_para_usuarios.csv` + códigos incluídos na tela;
  sem De-Para = vazio, 0 nos NOT NULL; importar de novo completa só as vazias), datas locais → UTC, visita com STATUS 0
  e entrada antes de hoje = saída igual à entrada e STATUS 1; registro NÃO em andamento com a saída vazia ou
  1900-01-01 = saída igual à entrada (`fim` de cada tabela no config); em andamento (STATUS 0) fica como está;
  execuções em `portaria_importacoes`.
  **Cadastros** (usuário, 30/11/2026): visitante (`PORT001`, SEMPRE ligado a uma empresa pelo `ID_EMPRESA`), empresa
  (`PORT002`) e veículo da frota (`PORT004`) são cadastrados SÓ nas tabelas da Portaria; de `usuarios` vêm apenas o
  gestor (`PORT006.ID_FUNC`), o responsável pela visita (`PORT003.ID_RESPONSAVEL`) e quem registrou (porteiro logado:
  `RESP`, `RESPONSAVEL`, `USER_IN`, `USER_ALT`). **Motorista da nota fiscal** = cadastro da Portaria
  (`portaria_motoristas` + `portaria_motorista_veiculos`, tabelas NOVAS; `Motorista`/`VeiculoMotorista`; regra única
  `App\Services\Portaria\CadastroMotoristas`): RG (único, sem pontuação) + nome e UM OU MAIS veículos (descrição +
  placa antiga ou Mercosul; carreta = duas placas com "/"); veículo tirado = desativado; escolher motorista + veículo
  na NF preenche os textos da PORT007 (RG_MOTO, NOME_MOTORISTA, VEICULO, PLACA_VEICULO). No fim de cada importação o
  cadastro é montado das notas (`doHistorico`: um motorista por RG, nome mais recente, placas usadas; só acrescenta).
  Na importação, gestores sem De-Para (0) sem entrada (`DT_IN` vazio)
  repetem a chave `GESTOR_ENTRADA_DUP` e são pulados (contados em "duplicados").
  **Regras das telas novas (aceitas pelo usuário em 30/11/2026):** movimento só com TODOS os cadastros escolhidos do
  sistema (visita = visitante + empresa + funcionário visitado + motivo existentes; nada digitado solto) e sem duplicar
  (visitante pelo RG/nome, empresa pelo nome, visitante ou veículo ou gestor já "na empresa"/"fora" não entra de novo);
  cadastro de visitante exige nome e documento e avisa o que já existe; campos no tamanho do banco (50). **Entrada de NF** (11/12/2026, como o sistema antigo): escolhido o motorista, cada nota vem SÓ da chave da NF-e (editáveis só a chave e o "Responsável pela visita" = usuário, obrigatório; número e CNPJ da chave; fornecedor pelo CNPJ em `portaria_fornecedores`, ou o nome mais recente das notas antigas, e CNPJ novo exige o nome = cadastro; **nome do fornecedor corrigido UMA vez** (16/12/2026: "Corrigir nome" na linha da nota, `corrigir_nome`; o CNPJ nunca muda, vem da chave): depois fica confirmado (`portaria_fornecedores.nome_confirmado_em/por`; origem `portal` = digitado pelo porteiro = já confirmado, `FornecedorPortaria::confirmado`) e só quem tem `portaria_remover` corrige de novo, com motivo (`OperacaoPortaria::podeCorrigirFornecedor`/`gravarFornecedor`, cadastro travado na transação); vale para as notas NOVAS do CNPJ, as já gravadas (PORT007.FORNECEDOR) nunca mudam; a troca vai para `portaria_eventos`; sem dar entrada numa nota, o Administrador de Tecnologia corrige em **Portaria › Fornecedores das notas** (`portaria.fornecedores`, `permissao:portaria_remover`, `FornecedoresController`, `OperacaoPortaria::corrigirFornecedor`: sempre com motivo; CNPJ completo na busca acha também os que só estão nas notas antigas; link no bloco Portaria e botão "Fornecedores" na tela das notas); as telas EXIBEM o nome ATUAL do cadastro pelo CNPJ (pedido do usuário em 16/12/2026, regra única `App\Services\Portaria\NomesFornecedores`, scoped): Fluxo do dia com "(na nota: …)" e relatório de notas com a coluna "Fornecedor gravado na nota" (também no CSV), busca pelos dois nomes — o banco não muda; `OperacaoPortaria::consultarChave`, rota `portaria.notas.chave`, JSON); o motorista também vira VISITA (PORT003, motivo Entrega, empresa = fornecedor da 1ª nota; `portaria_nota_visitas`): a saída da visita fecha as notas e a saída no fluxo fecha a visita; notas abertas há mais de 24 h não travam nova entrada. **Nota fiscal em mãos** (14/12/2026): marcação na entrada (`em_maos`) = sem veículo, PORT007.VEICULO = `OperacaoPortaria::NF_EM_MAOS` e placa vazia, nota registrada na tabela NOVA `portaria_notas_em_maos`; motorista pode ser cadastrado sem veículo (`sem_veiculo`) e, sem veículo, a marcação já vem ligada. Busca AO DIGITAR (Notas e, desde 14/12/2026, **Visitas**: rota `portaria.visitas.visitantes.buscar`, parcial `_visitas-visitantes`; JS único `portaria._busca-ao-digitar`, `[data-busca-digitar]`/`[data-busca-item]`; "Na empresa agora" das Visitas ordenada pela chegada, padrão quem entrou por último, botão "Ordenar" escondido, `?ordem=` `VisitasController::ORDENS`). Busca do motorista AO DIGITAR (rota `portaria.notas.motoristas.buscar`, HTML parcial, lista com rolagem, clique na linha escolhe; quem ainda está na empresa aparece sem poder ser escolhido, `OperacaoPortaria::motoristasNaEmpresa`); motorista escolhido = topo compacto e Fluxo do dia recolhido (foco na NF), botão travado ao enviar e chaves conferidas de novo na transação. Embaixo só o "Fluxo do dia" (entradas de HOJE, resumo, notas recolhidas, 20 por vez com "Carregar mais", `NotasFiscaisController::POR_VEZ`); Frotas: cadastro do veículo recolhido no topo, sem foto. Melhorias
  aceitas: busca única (RG, nome, empresa), "Na empresa agora" com tempo e atualização a cada minuto, foto pela webcam
  do navegador (reduzida), Frotas em cartões por veículo (**Frota** — regras do usuário em 30/11/2026: mesmo padrão
  do sistema antigo, só veículos da frota `PORT004`, em dois quadros "Veículos da frota na empresa" e "Veículos da
  frota em serviço" — no lugar de "internos/externos"; motorista = funcionário da Alumbra (`usuarios`); o veículo e o
  motorista só têm UMA saída em aberto por vez: para sair de novo, registra a volta antes), **Gestores** (30/11/2026,
  "evitar erro de digitação, o mais seguro possível"): o porteiro só ESCOLHE como o gestor entra/sai —
  `OperacaoPortaria::MODOS_GESTOR`: veículo do gestor (cadastro `portaria_gestor_veiculos` / `VeiculoGestor`, placa
  conferida, os usados antes no histórico aparecem como "usado antes" e entram no cadastro ao escolher), sem veículo
  (grava "ACESSO S/" + "VEÍCULO", como o sistema antigo), carona com um funcionário ("CARONA C/" + nome) ou
  táxi/aplicativo; telas e relatório mostram `transporteGestor()`; registro aberto de antes da data de corte (histórico sem
  saída) não conta como "na empresa" nem aparece no fluxo do dia; saída no 1º minuto depois da entrada é recusada
  (clique duplo); **entrada/saída sem repetir** (pedido do usuário em 14/12/2026): o formulário manda a `acao` que a tela
  mostrou (`OperacaoPortaria::ACOES_GESTOR`) e `movimentoGestor` confere com a situação real — entrada só de quem está
  fora, saída só de quem está na empresa; o registro aberto conta desde a DATA DE CORTE 14/12/2026 (`OperacaoPortaria::CORTE_GESTORES`,
  `gestorNaEmpresa`; os abertos de antes são ignorados; o de mais de 24 h ganha aviso e aparece no fluxo do dia), "×" (SÓ com a permissão `portaria_remover`) tira o veículo da lista do gestor (`desativarVeiculoGestor`: o cadastrado fica inativo, o "usado antes" entra no cadastro já inativo e não volta pelo histórico; cadastrar a placa de novo reativa); **Frota** (14/12/2026): administradores corrigem nome/placa no MESMO registro (`editarVeiculo`) e desativam/reativam só com `portaria_remover` (`alternarVeiculoFrota`, tabela NOVA `portaria_frota_desativados`, a PORT004 não muda; desativado sai dos quadros e não sai em serviço; em serviço não desativa), placa antiga e Mercosul,
  placa antiga e Mercosul, NF pela chave de 44 dígitos (leitor do DANFE, DV conferido, número e CNPJ tirados da
  chave, várias NFs por entrada), registro de quem deu entrada e saída numa tabela própria (as PORT não mudam),
  relatórios no padrão do portal (mês atual, filtros salvos, paginação, permanência, totais, CSV) e consultas no
  assistente.
- **Integra** (mural da empresa; pedido do usuário em 04/12/2026, conceito aprovado com as sugestões — documento
  "Integra no portal"; origem: Intranet 4 em `\\192.168.100.7\c$\INTRANET4`, `IntegraController` e
  `app/Modulos/Integra`): tabelas com os MESMOS nomes e campos da Intranet — `REP001` postagens (`STATUS` 0 rascunho,
  1 publicada, 9 excluída só no portal; `ID_GRUPO` = texto da Intranet), `REP001_` grupos da Intranet de cada postagem,
  `REP002` tags, `REP003` curtidas, `REP004` comentários, `REP005` visualizações (modelos em `App\Models\Integra`);
  pessoas = `usuarios.id` (De-Para da Intranet = `portaria_de_para_usuarios`, o mesmo CD_FUNC); tipos lidos do código
  (confirmar com `Claude outputs/integra-mapear-tabelas.sql` antes da 1ª importação). O que é do portal fica em
  tabelas `integra_*`: `integra_postagens` (1:1, título, agendamento `publicar_em`, `fixado_ate`, editado/excluído),
  `integra_publicos` (público: grupo do portal ou `grupo_id` nulo = Todos), `integra_de_para_grupos` (PRT016 → grupo;
  `todos` = o 33 da Intranet), `integra_tags_desativadas`, `integra_comentarios` (comentário excluído = escondido),
  `integra_eventos` (quem fez cada operação), `integra_imagens` (disco privado, pasta `integra/`),
  `integra_importacoes`. Nada é apagado (curtida desfeita apaga a linha, como na Intranet). Configuração em
  `config/integra.php`. Acesso = regra ÚNICA `App\Services\Integra\AcessoIntegra`: `integra` vale para TODO usuário
  ATIVO, mesmo sem perfil (`oee.permissoes_todos_ativos`, conferido em `Usuario::pode()`): vê as postagens no ar do
  público dele (Todos ou grupo ATIVO de que é membro), curte e comenta; `integra_publicar` cria e mexe só nas SUAS;
  `integra_moderar` (RESTRITA) edita/exclui/fixa qualquer uma, exclui comentários e vê todas as publicadas; rascunho só o
  autor vê. **Importação do histórico** (fase 2, feita; Segurança › Importar Integra, `perfil:admin_tecnologia`, rotas
  `admin.integra.*`, `Admin\ImportacaoIntegraController`, tela `admin.integra-importacao`): regra única
  `App\Services\Integra\ImportadorIntegra`, no MESMO molde do `ImportadorPortaria` (etapas JSON, trava
  `integra-importar`, conexão `intranet` só leitura, `config('integra.tabelas')` na ordem REP002 → REP001 → REP001_ +
  etapas `publicos` e `imagens`; pedido do usuário em 11/12/2026: só a postagem — quem publicou, texto/imagens e data —,
  o assunto e os grupos; curtidas, comentários e visualizações da Intranet (REP003–REP005) NÃO são importados nem entram
  na planilha de usuários): mantém o ID (IDENTITY_INSERT), nunca duplica (REP001_ por ID_POST +
  ID_GRUPO), pessoas pelo De-Para da Portaria (vazio = recusa começar; sem De-Para = nulo; importar de novo completa só
  as vazias), datas locais → UTC, HTML e STATUS como vieram (rascunhos também), `integra_postagens` com `origem`
  intranet. Público = grupos da REP001_ + do texto `REP001.ID_GRUPO` pelo De-Para dos grupos (`prepararGruposDePara`:
  grupos usados entram com o nome da PRT016, o 33 = Todos, os outros ligados ao grupo do portal de MESMO nome; a tela
  troca por grupo/Todos/Nenhum); postagem sem NENHUM grupo com De-Para = SÓ moderadores (nem o autor vê:
  `AcessoIntegra::visiveis`). Imagens citadas
  (`…/intranet4/images/arquivo` ou `images/arquivo`, só o nome, sem "..") copiadas de `integra.pasta_imagens_origem`
  (o usuário do IIS precisa ler a pasta) para o disco `integra/intranet/`, uma vez por arquivo; a que falta só conta.
  Imagens COLADAS no texto (`data:image;base64`, só nas postagens NOVAS no portal) viram arquivo e o texto passa a citar
  `images/embutida-HASH.ext` (a exibição troca pela copiada). Toda imagem importada passa pela regra única
  `App\Services\Integra\CompactacaoImagem` (compactação máxima sem perda visível): lado maior até
  `integra.imagem_lado_max`, WebP qualidade `webp_qualidade_foto` (JPEG) ou sem perdas/`webp_qualidade_grafico`
  (PNG/GIF/BMP), EXIF girado, original quando já é menor, GIF animado como veio; o resumo mostra MB antes × depois.
  **Mural** (fase 3, feita; menu "Integra" logo abaixo de Início, rotas `integra.*` com `permissao:integra`,
  `IntegraController`, telas `integra/*`, JS `public/js/integra.js`, CSS `.integra-*`): regra única
  `App\Services\Integra\MuralIntegra` sobre o `AcessoIntegra::noMural` (publicadas, fora do agendamento, do público):
  feed fixadas primeiro e depois `DT_DESTAQUE`, 10 por vez com "Carregar mais" (`?parcial=1&pagina=`), filtros busca
  (texto, título e tag) / tag / ano (local) com contagens; postagem própria (`integra.show`); curtir liga e desliga
  (JSON, total do servidor); comentário = TEXTO (nunca HTML), Enter envia, até `COMENTARIO_MAX`; excluir comentário só
  quem escreveu ou o moderador (escondido, `integra_comentarios` + `integra_eventos`); visualização = 1ª vez que a
  postagem fica 1 s na tela (IntersectionObserver → `integra.visualizacoes`, só das que a pessoa vê); imagem pela rota
  `integra.imagem` só para quem vê a postagem. **Quem está SEM perfil** abre o Integra: `ExigePermissao` deixa passar
  as permissões de `oee.permissoes_todos_ativos` (o `AcessoDiretoRotasTest` pula essas rotas no teste "sem perfil"); a
  página inicial dele mostra o aviso "Sem perfil cadastrado" + o cartão `integra._inicio` (também na página inicial de
  quem tem perfil). HTML da postagem SEMPRE por `App\Services\Integra\HtmlPostagem::limpar` (lista de tags/atributos,
  sem script/estilo/eventos/`javascript:`, links externos em nova aba, imagem da Intranet 4 trocada pela copiada no
  portal ou retirada; `nomeImagemIntranet` é a regra única do nome, usada também na importação). Sino
  (`NotificacoesUsuario`, tipo `integra`): postagem nova dos últimos `DIAS_AVISO` dias que a pessoa não viu (não para o
  autor) e comentários de OUTRAS pessoas nas postagens que ela acompanha, como nas redes sociais (12/12/2026: o autor
  recebe todos; quem comentou, só os que vieram depois do 1º comentário dele; curtir NÃO faz acompanhar) depois da última
  leitura (`integra_leituras.comentarios_lidos_em`, gravada ao abrir os comentários); o aviso abre em `#comentarios-N`.
  **Publicação** (fase 4, feita; regra única `App\Services\Integra\PublicacaoIntegra`, `PublicacaoIntegraController`,
  rotas `integra.minhas|criar|editar|salvar|publicar|rascunho|excluir|imagens.enviar|previa|publico|tags.criar` com
  `permissao:integra_publicar,integra_moderar` e `integra.fixar|tags|tags.renomear|tags.alternar` com
  `permissao:integra_moderar`; `integra.audiencia` = quem curtiu/viu, só autor e moderadores): "Nova postagem" cria o
  rascunho (reaproveita o rascunho VAZIO do autor; público padrão Todos); editor `integra.editar` + `public/js/integra-editor.js`
  (contenteditable com barra simples — negrito, itálico, sublinhado, subtítulo, listas, citação, link, imagem, limpar —,
  imagens por botão/arrastar/colar → `enviarImagem`: só JPG/PNG/GIF/WebP até `integra.imagem_max_kb`, recompactada pela
  `AnexosSolicitacao::compactarImagem` (GIF fica como veio), disco privado `integra/portal/AAAA/MM/`; rascunho salvo
  sozinho 2 s depois de mexer — POST JSON em `integra.salvar`, sem `@method`; a publicada só salva no botão e ganha
  `editado_em/por` = "editada"); texto gravado LIMPO (`HtmlPostagem::limpar(..., paraGravar: true)`, mantém as imagens
  da Intranet; até `TEXTO_MAX`); público = Todos ou grupos ATIVOS (escolha-multipla, "Vão ver: N pessoas" =
  `tamanhoDoPublico`, usuários ativos sem repetição); publicar exige texto (ou imagem), assunto e público
  (`pendencias`); publicar agora ou agendar (`publicar_em`, até 1 ano; `DT_POST`/`DT_DESTAQUE` = o momento); agendada pode
  voltar para rascunho; excluir = STATUS 9 + `excluido_em/por` + motivo no evento; fixar até um dia (fim do dia local).
  Rascunho só o autor edita (nem o moderador). Assuntos: quem publica cria (mesmo nome sem diferença de maiúsculas =
  devolve o existente; desativado = recusa); o moderador renomeia e desativa/reativa (`integra_tags_desativadas`).
  "Minhas postagens" (`integra.minhas`): situação, busca, contagens; moderador vê "De todos". Cada operação em
  `integra_eventos`. E-mail a cada postagem NÃO existe (decisão: só o sino; `avisar_email` fica sem uso).
  **Só grupos do Entra ID** (pedido do usuário em 04/12/2026): no Integra (público do mural, escolha na publicação,
  De-Para dos grupos) valem SÓ os grupos com `entra_id` e ativos (`DeParaIntegra::gruposEntra()`,
  `AcessoIntegra::gruposDo`); grupo local do portal não dá acesso a postagem. Quem publica/modera = permissão
  `integra_publicar`/`integra_moderar` dada aos grupos em Segurança › Grupos (ou direto no usuário). **De-Para pela
  planilha** (Segurança › Importar Integra; regra única `App\Services\Integra\DeParaIntegra`, rotas
  `admin.integra.de-para.planilha|importar|aplicar`, `perfil:admin_tecnologia`): baixa CSV (`;`, BOM) de grupos da
  Intranet (PRT016 + membros PRT017 + postagens + páginas do Integra pela PRT019/PRT003; coluna `grupo_entra` = nome
  ou id do Entra, `TODOS` ou vazio), de usuários da Intranet (CD_FUNC dos grupos e do Integra, grupos, páginas pela
  PRT013, usuário do portal atual e os grupos do Entra dele; coluna `usuario_portal` = e-mail; nome/e-mail da GER001 SÓ
  na planilha, nada gravado) e dos grupos do Entra ID (com as permissões); a planilha preenchida volta pelo mesmo
  lugar (reconhecida pelo cabeçalho; vazio = não muda; linha com grupo local, nome repetido ou e-mail sem usuário =
  erro listado, o resto entra); usuários vão para `portaria_de_para_usuarios` (o mesmo da Portaria — faça ANTES de
  importar: a importação troca as pessoas e depois só completa as vazias). "Aplicar nas postagens"
  (`aplicarNasPostagens`) e a etapa `publicos` da importação usam `recalcularPublicos(..., substituir: true)`: o público
  das postagens da Intranet NÃO editadas no portal fica exatamente o do De-Para (evento `publico_de_para`); as editadas
  no portal ficam como estão (pedido do usuário: "realizar as devidas substituições do De-Para").
  **Antes da produção** (10/12/2026): tabelas da Intranet conferidas também na pasta antiga `INTRANET\INTEGRA\VIEWS`
  (Integra de 2015–2019): `REP006` = quem podia publicar (coluna `podia_publicar_rep006` na planilha de usuários; não é
  copiada), `REP007`/`REP008` = grupos e membros do Integra antigo (a Intranet 4 já usa PRT016/PRT017; não são copiadas),
  `REP001_` na Intranet é VIEW sobre o texto `REP001.ID_GRUPO`. Imagens em DUAS pastas (`integra.pastas_imagens_origem`:
  `INTRANET4\public\images` e `INTRANET\INTEGRA\VIEWS\images`; `HtmlPostagem::nomeImagemIntranet` aceita
  `…/intranet4/images/`, `…/INTEGRA/VIEWS/images/` e `images/`); só copia arquivo que é imagem de verdade
  (`getimagesize`). Link recusado pela limpeza vira só o conteúdo (sem `<a>` vazio; a imagem não é link, pedido do usuário em 11/12/2026 — desde 12/12/2026 o clique só AMPLIA a imagem na tela).
  **Conferir quem vê o quê** (`admin.integra.visibilidade`, `DeParaIntegra::compararVisibilidade`): para uma pessoa,
  as postagens publicadas que ela vê HOJE na Intranet (mesma regra: autor, `ID_GRUPO = '33'` ou membro pela PRT017 de
  um grupo da REP001_) × as do portal (`noMural`, só as vindas da Intranet), com o motivo de cada diferença. Roteiro de
  backup COPY_ONLY + conferência pós-importação + volta atrás em `Claude outputs/integra-backup-e-conferencia.sql`.
  **Cegonha** (pedido do usuário em 21/12/2026; o antigo post da Intranet com a foto do bebê de um colaborador): TIPO de
  postagem do MESMO editor do Integra (`integra.editar`, campo `tipo` comum|cegonha), para quem já publica
  (`integra_publicar`/`integra_moderar`; sem perfil novo). Regra única `App\Services\Integra\CegonhaIntegra` (scoped):
  `integra_cegonhas` (`App\Models\Integra\Cegonha`, 1 por `id_post`: nome do bebê, nascimento — nunca no futuro —,
  menino|menina, colaborador ATIVO = `usuario_id` pai|mãe, setor do cadastro dele); a FOTO é a 1ª imagem do texto (botão
  "Imagem"); assunto "Cegonha" e título "Bem-vindo(a), Fulano!" automáticos quando vazios; publicar exige nome,
  nascimento, colaborador e foto (`pendencias`); voltar a "Postagem" tira a linha. Mural/prévia: cartão animado
  `integra._cegonha` (cegonha batendo as asas com a trouxinha, nuvens, corações; faixa "Olá, eu sou o/a…", foto,
  quadros Nascimento e Pai/Mãe + setor; cores `--cegonha-*`, lilás menino / rosa menina; para com reduzir movimento)
  no lugar da 1ª imagem. O colaborador recebe no sino curtidas e comentários como o autor
  (`MuralIntegra::homenageadoEm` = aniversariantes + `CegonhaIntegra::postagensDe`).
  **Integra = página inicial do portal** (pedido do usuário em 10/12/2026): o 1º item do menu é "Integra" com o ícone
  da casa; `/` (rota `inicio`) leva quem está logado para `integra.index` (visitante vê a entrada). A tela tem a caixa de
  boas-vindas (`.heroi`: data, saudação, cargo/setor, "Nova postagem" e "Minhas postagens" SÓ para quem publica,
  "Meu perfil"; sem perfil = o aviso `partials.aguardando` logo abaixo) e a caixa do módulo (sem título) com o filtro
  ESCONDIDO por padrão, como na Timeline (botão "Mostrar filtros" `[data-alternar-filtros]`; com filtro aplicado, a
  linha "Filtrado por: …" abre o painel e "Limpar" volta; tecla "/" abre e vai para a busca); aberto, o filtro é NA
  HORIZONTAL no padrão `.filtros` (Buscar · Ano · Assunto `data-busca`; ano/assunto filtram ao escolher,
  `[data-filtro-auto]`) e as postagens ficam numa coluna (46rem). Assuntos com as contagens do ANO escolhido
  (`MuralIntegra::facetas($u, $ano)`); "quem vê" no cartão só para autor e moderadores. Rodapé do cartão: "Curtir" e
  "Comentar" com texto + número; o olho mostra as visualizações e SOBE na hora na 1ª vez (`integra.visualizacoes`
  devolve `ids`; `show` já conta quem abriu); para autor e moderadores o olho abre "Curtiram / Viram"
  (`[data-ver-audiencia]` → `integra.audiencia`). **O antigo Início** (OEE de hoje, máquinas, IoT, OPs abertas, atalhos,
  assistente) virou **Produção › Início** (1º item da seção, ícone `painel`; rota `producao.inicio`,
  `PortalController::producao`, tela `producao.inicio`, SEM a caixa de boas-vindas; abre com qualquer permissão de
  `oee.permissoes_inicio_producao`). Testes que conferem só o menu abrem `/integra`; os do painel, `/producao/inicio`.
  Textos das REP em `nvarchar` no SQL Server (migração `integra_textos_unicode`: MENSAGEM, ID_GRUPO, DN_COMENTARIO,
  NOME_TAG 255; só alarga o tipo); na importação, inteiro inválido = vazio (`inteiros` do config), data inválida =
  vazia e contada, postagens em lotes de 20 (blocos de 5).
  Fase seguinte: 5 assistente/app. HTML das postagens SEMPRE
  sanitizado na exibição; sem e-mail automático (só o sino; e-mail opcional por postagem, `avisar_email`).
- **Cardápio** (pedido do usuário em 12/12/2026; menu "Cardápio" logo abaixo do Integra + atalho no topo do mural;
  rotas `cardapio.*`, `CardapioController`, tela `cardapio.index`, CSS `.cardapio-*`): permissão `cardapio` de TODO
  usuário ativo (`oee.permissoes_todos_ativos`, como o Integra; sem unidade). Regra ÚNICA
  `App\Services\Cardapio\CardapioSemanal`: o cardápio da semana é uma IMAGEM (`cardapios`, uma linha por troca, a mais
  recente vale, nada apagado; arquivo no disco do Integra, pasta `cardapio/`, rota `cardapio.imagem`); quem publica no
  Integra (`integra_publicar`/`integra_moderar`, rotas com esse middleware) troca e, na mesma transação, sai a postagem
  "Cardápio" no Integra (`PublicacaoIntegra::publicarAutomatica`: postagem NOVA, imagem, assunto "Cardápio", público
  Todos, publicada na hora → o sino avisa todos). **Opções de prato** (nas telas; era "prato light", renomeado em
  14/12/2026 — tabelas/rotas/classes continuam `*_light`): opções em `cardapio_opcoes_light` (nascem Omelete,
  Omelete de frios, Filé de frango; quem gerencia inclui, desativa e EXCLUI — `excluido_em/por`, a linha fica para os
  pedidos antigos; nome repetido sem diferença de maiúsculas entre as não excluídas é recusado). **Dias da semana por
  opção** (pedido do usuário em 17/12/2026): `cardapio_opcoes_light.dias_semana` ("1,3" = seg e qua; VAZIO = todos,
  por isso as antigas continuam em todos os dias), editados na linha da opção (recolhida com os dias em pílulas; abre os
  checks seg–dom, ao menos um; pausar = Desativar). A pessoa só vê e só pede (servidor confere, `CardapioSemanal::
  pedir`) a opção nos dias marcados; dias visíveis (`diasVisiveis`, 18/12/2026) = só HOJE e os próximos da semana; seg–sáb sempre (sem opção nem pedido = bloco vermelho claro "Sem opção disponível neste dia", `sem_opcao`, `.sem-opcao`), domingo só com opção ou pedido; pedido já feito vale mesmo
  com o dia desmarcado depois; app = `opcoesDoDia()` de hoje. Datas especiais (Natal, feriado) ficam de fora. Cardápios
  anteriores = até 3, um por semana (o envio mais recente). Gestão (`cardapio._gestao-opcoes`, só quem gerencia, RECOLHIDA
  por padrão com o total de ativas/desativadas; opções em acordeão `details[name][data-acordeao]`: abrir uma fecha a outra) LOGO
  ABAIXO da imagem: resumo "O que os solicitantes veem em cada dia" + opções com "Marcar todos | Desmarcar todos"
  (`[data-marcar-todos]`); salvar volta ao mesmo lugar da página com as opções abertas (`[data-manter-posicao]` +
  `details[data-manter-aberto]`, componentes.js 13). Lista de pedidos: coluna "Último salvamento" = `atualizado_em`
  com data e hora completas (+ "Alterado · 1º pedido em …" = `criado_em`, `PedidoLight::foiAlterado`); cancelado sai
  da lista. **Prazo por opção** (pedido do usuário em 17/12/2026, "deixe mais simples"): cada opção tem SÓ o horário
  limite (`hora_limite`, vazio = padrão `OpcaoLight::HORA_PADRAO` 08:30 do próprio dia) e a marca **Premium**
  (`premium`: servido SÓ na sexta, `dias()` = [5], pedido até `HORA_PREMIUM` 11:00 de QUINTA, sempre na semana atual;
  os dias marcados ficam guardados em `diasMarcados`). Regra única `CardapioSemanal::prazoDaOpcao|opcaoAberta`:
  pedir, trocar e cancelar só no prazo da opção (trocar exige o prazo da atual E da nova); o servidor recusa.
  Gestão: "Prazo para pedir" em cada opção (`cardapio._prazo-opcao`: "Prato premium" sempre à mostra, o horário
  RECOLHIDO em "Alterar horário" — o RH quase não muda, 17/12/2026; `[data-premium]` desliga os dias,
  componentes.js 13); quem pede vê em cada dia SÓ as opções ativas nele, cada uma com o prazo (o quadro geral "Prazos para pedir" saiu em 18/12/2026, pedido do usuário)
  (encerrada = desabilitada). **Horário da refeição** (17/12/2026): `cardapio_pedidos_light.hora_refeicao` (HH:MM),
  OBRIGATÓRIO no pedido do portal (`pedir(..., exigirHora: true)`); a API do app aceita `hora_refeicao` opcional (sem =
  mantém o do pedido); coluna "Horário da refeição" ao lado da Observação na lista. Dia COM pedido: resumo em campos
  (prato, horário, observação) com "Cancelar pedido", o prazo para alterar em destaque (`textoPrazoAlteracao`: "até as
  08:30 do dia da refeição (sexta, 18/12)") e o formulário recolhido em "Alterar pedido". A lista de pedidos é SÓ de
  quem gerencia o cardápio e fica ACIMA das Opções de prato (aberta por padrão, "Esconder" `[data-recolher]`; trocar a
  data carrega sozinho, `[data-auto-enviar]`; escondida ainda sai na impressão, `[data-abrir-ao-imprimir]`). App: só as opções de hoje ainda no prazo. UM pedido por pessoa e dia LOCAL em
  `cardapio_pedidos_light` (`dia` texto AAAA-MM-DD; trocar/cancelar = `cancelado_em`) para QUALQUER dia da semana
  atual (segunda a domingo, `CardapioSemanal::semana`/`diasDaSemana`; a tela mostra os dias com opção, campo `dia` no
  pedir/cancelar do portal e da API — sem = hoje) e CADA DIA fecha às 08:30 do PRÓPRIO dia (`prazoAberto($dia)`: dia
  passado fechado, futuro aberto; pedido do usuário em 14/12/2026) — horário
  (08:30 desde 14/12/2026, constante `CardapioSemanal::LIGHT_ATE` no CÓDIGO — o `config:cache` do servidor guardava o antigo; portal, Integra, tour e API leem dela; o app lê da API, campo `ate`); lista do dia (com impressão) para quem publica; aviso no sino (`NotificacoesUsuario`,
  tipo `cardapio`, id muda a cada pedido) para quem postou o cardápio MAIS RECENTE.
  **Gestão de RH SEPARADA POR TELA** (pedido do usuário em 17/12/2026; substitui o perfil único `gestao_rh` de
  14/12/2026): no bloco "Gestão de RH" do cadastro do usuário (e dos grupos) há QUATRO perfis independentes — uma, várias
  ou nenhuma: **Gestão do Integra** `rh_integra` (`integra_publicar` + `integra_moderar`), **Controle do Cardápio**
  `rh_cardapio` (`cardapio_gerenciar`), **Controle da Biblioteca** `rh_biblioteca` (`biblioteca_gerenciar`) e
  **Controle dos Aniversariantes** `rh_aniversariantes` (`aniversariantes_gerenciar`). SÓ quem tem a opção entra no
  controle (`permissoes_exigem_perfil`: nem o "*" dos administradores, nem grupo, nem liberação direta, nem o
  Administrador de Tecnologia sem o check); `integra_publicar` também é RESTRITA (o "*" dos administradores de área não
  publica; grupo/direto continuam publicando as próprias). `CardapioSemanal::podeGerenciar` = só `cardapio_gerenciar`
  (publicar no Integra NÃO dá mais o cardápio; as rotas de gestão só têm `permissao:cardapio` e o serviço confere, 403
  com o motivo). O `gestao_rh` antigo ficou no config como `legado` (sem permissões; no cadastro só aparece para quem
  ainda o tem, para desmarcar; aceito na regra CHECK); `perfis:separar-gestao-rh [--confirmar]` (à mão, decisão do
  usuário) dá os quatro novos a quem (usuário ou grupo) tinha o antigo, sem tirar o antigo. A postagem do cardápio sai pelo
  `publicarAutomatica(..., autorizado: true)`, que libera SÓ aquela postagem (`postagemAutorizada`) — depois ela segue
  as regras do Integra.
  **Integra como rede social** (mesmo pedido): cartão no estilo Instagram (`integra._postagem`): pessoa + tempo
  relativo no topo, imagens tiradas do texto (`HtmlPostagem::separarImagens`) numa galeria de ponta a ponta (várias =
  carrossel com setas, contador e pontos, `[data-carrossel]` no `integra.js`), clique AMPLIA em tela cheia
  (`img[data-ampliar]` + `[data-ampliar-grupo]`, componentes.js 10, que também tem `form[data-confirmar-envio]` e
  `[data-imprimir]`), ações em ícones (coração/comentário/olho), título + texto recolhido com "ver mais", #assunto e
  "Ver os N comentários"; feed com 46rem (`--integra-largura`, 14/12/2026: +20%). Topo do mural numa linha só, na largura do feed (`.integra-topo`): "Mostrar filtros" à esquerda e os atalhos em pílula (`.integra-atalho`) do Cardápio e da Igualdade salarial à direita. Sino: postagem nova, comentário E agora CURTIDA de outra pessoa nas postagens
  do usuário (`MuralIntegra::curtidasNovas`, some quando o autor abre a postagem: `integra_leituras.curtidas_lidas_em`).
- **Igualdade salarial** (pedido do usuário em 14/12/2026; menu logo abaixo do Cardápio + atalho no Integra, abaixo do
  cartão do cardápio; ícone `balanca`): rota `igualdade-salarial` (`IgualdadeSalarialController`, tela
  `igualdade-salarial.index`, CSS `.igualdade-*`), permissão `igualdade_salarial` de TODO usuário ativo
  (`oee.permissoes_todos_ativos`). Mostra num `<iframe>` (mesma origem; a CSP tem `object-src 'none'`) o PDF do site
  `IgualdadeSalarialController::PDF` (`/arquivos/documentos/relatorio-de-transparencia-e-igualdade-salarial.pdf`, diretório
  virtual do IIS) + "Abrir em tela cheia" e "Baixar PDF"; relatório novo = trocar o arquivo no site.
- **GRHNET** (pedido do usuário em 15/12/2026): link EXTERNO no menu lateral logo abaixo da Biblioteca, para todos com menu,
  em nova aba (`config('oee.grhnet_url')`, env `GRHNET_URL`, padrão https://alumbra.dtm.com.br/grhnet/; ícone `relogio`) —
  portal de ponto e salário do colaborador. Igualdade salarial fica no bloco Recursos humanos (continua para todos).
- **Biblioteca** (pedido do usuário em 14/12/2026; menu logo abaixo da Igualdade salarial + atalho no Integra; ícone
  `livro`; rotas `biblioteca.*`, `BibliotecaController` (acervo, ficha, capa, reservas) e `BibliotecaGestaoController`
  (`biblioteca.gestao.*`: Balcão, Empréstimos, Novo livro, Cadastros), telas `biblioteca.*`, JS `public/oee/js/biblioteca.js`,
  CSS `.bib-*` + cores `--bib-capa-*`): a "Biblioteca Claudio Barberini" da Intranet antiga (`INTRANET/BIBLIOTECA`, PHP
  antigo; a Intranet 5 só listava e mandava e-mail de reserva). Permissão `biblioteca` de TODO usuário ativo (consulta,
  busca, reserva, "Meus livros"); `biblioteca_gerenciar` (cadastrar, emprestar, prorrogar, devolver) EXIGE o perfil
  `rh_biblioteca` = Controle da Biblioteca (`permissoes_exigem_perfil`: nem o Administrador de Tecnologia sem o perfil). Sem unidade. Tabelas NOVAS
  `biblioteca_livros` (`codigo` = CD_LIVRO da etiqueta, único; `ativo` false = fora do acervo com motivo),
  `biblioteca_autores|editoras|categorias|localizacoes|doadores` (= INF_BIBLI_AUTOR/EDITORA/CATEGORIA/CAMINHO/DOADOR;
  desativados, nunca excluídos; no cadastro do livro vêm pelo NOME, o que não existe é criado), `biblioteca_emprestimos`
  (= INF_BIBLI_MOVIMENTO; um em aberto por livro, livro travado na transação) e `biblioteca_reservas` (fila "Quero ler").
  Regra ÚNICA de gravação `App\Services\Biblioteca\GestaoBiblioteca`; prazos em `RegrasBiblioteca` (da Intranet:
  15 dias, devolução em dia útil — aprimorado: também pula feriado —, 1 prorrogação de +15 dias a partir da prevista,
  não prorroga atrasado nem com outra pessoa na fila; multa = R$ 1,00 no 1º dia de atraso + R$ 0,20 por dia seguinte, com
  dias abonados — a Intranet cobrava já no dia da devolução). **Decisão confirmada pelo usuário em 15/12/2026:
  empréstimo de 15 dias com UMA renovação de +15 dias** (`PRAZO_DIAS`, `PRORROGACAO_DIAS`, `MAX_PRORROGACOES`; teste
  `test_regra_confirmada_15_dias_mais_uma_renovacao_de_15`). Disponível = no acervo e sem empréstimo em aberto.
  **Busca** = regra única `BuscaAcervo` (índice montado em PHP, em cache até `esquecer()`; sem acento, começo de palavra,
  erro de digitação por levenshtein, todas as palavras em qualquer campo, relevância por campo, número/ISBN direto, "talvez"
  com alguma palavra); a tela troca só o resultado (`?parcial=1`). **Capa**: disco privado `biblioteca/capas/`
  (compactada pela `AnexosSolicitacao::compactarImagem`), rota `biblioteca.capa`; sem foto = capa "desenhada" com título.
  `CapaLivroWeb` busca capa e dados (Google Books, chave opcional `BIBLIOTECA_GOOGLE_BOOKS_CHAVE` — sem chave o Google
  costuma devolver 429 —, e Open Library) e só baixa de `biblioteca.hosts_capas` (também nos redirecionamentos);
  `BIBLIOTECA_BUSCA_WEB=false` nos testes. Livro NOVO cadastrado no portal = postagem "Livro novo na biblioteca" no
  Integra (`PublicacaoIntegra::publicarAutomatica`, que aceita postagem sem imagem; assunto "Biblioteca", público Todos,
  `autorizado: true`), com a capa; sem capa o portal tenta achar na web antes. Sino (`NotificacoesUsuario`, tipo
  `biblioteca`): leitor = reserva disponível para ele (1º da fila), devolução em até 2 dias ou atrasada; gestão = cada
  reserva esperando. **Avisos pelo Teams** (15/12/2026; SEM e-mail — o e-mail do pedido e o aviso semanal por e-mail
  saíram; a tabela `biblioteca_configuracao` ficou sem uso): gatilhos do `GatilhosTeams::CATALOGO` (Segurança › Parâmetros
  do Teams liga e escolhe os destinos) — `biblioteca_pedido` (um aviso por pedido feito depois de ligar: livro, nº, autor,
  onde está, quem pediu, data) e `biblioteca_atrasos_semanal` (segunda a partir de `ATRASOS_HORA` 08:00 local, um por
  semana, chave `atrasos-AAAA-Wnn`, só se houver atraso; lista de `GestaoBiblioteca::atrasados`). Balcão: cartão "Avisos
  pelo Teams" com a situação dos dois e o botão "Enviar agora o resumo dos atrasados" (rota `biblioteca.gestao.atrasos.enviar`,
  só a Gestão de RH; `GatilhosTeams::enviarAtrasosAgora`, exige o gatilho ligado e com destinos).
  **Importação** (Segurança › Importar Biblioteca, `perfil:admin_tecnologia`, rotas
  `admin.biblioteca.*`, `ImportacaoBibliotecaController`; comando `biblioteca:importar` [--sem-web] [--conferir]):
  regra única `ImportadorBiblioteca`, em etapas com estado no cache e trava `biblioteca-importar`, conexão `intranet` (só
  leitura); nunca duplica (cadastros por `intranet_id`, livros pelo `codigo`, empréstimos pelo CD_MOVIMENTO); pessoas pelo
  De-Para da Portaria (`portaria_de_para_usuarios`; sem De-Para = "Intranet nº CD_FUNC"); DN_STATUS diferente de
  DISPONIVEL/emprestado/reservado = fora do acervo com o status como motivo; CD_STS A/P = em aberto (P = prorrogado), I =
  devolvido; NR_ATRASO = dias abonados; dois em aberto do mesmo livro = o mais antigo encerrado na saída do mais novo;
  capas `{CD_LIVRO}.jpg|png|gif` de `biblioteca.pasta_capas_origem` (`C:\INTRANET\BIBLIOTECA\Uploads\CAPADELIVRO`) e, se
  marcado, as que faltarem buscadas na web (`biblioteca:buscar-capas` faz o mesmo depois).
- **Meus favoritos no menu** (pedido do usuário em 16/12/2026): estrela ao lado de cada tela do menu lateral (aparece
  ao passar o mouse; acesa = favorita; `layouts.partials.menu-link`, `favoritavel` false só no Integra) → grupo "Meus
  favoritos" logo abaixo do Integra, na ordem em que foram marcadas; segue a regra das outras seções (16/12/2026): começa FECHADO (só o título com a estrela), abre pela seta e entra no acordeão; nada é lembrado (a coluna `usuarios.menu_favoritos_recolhido` ficou sem uso). Regra ÚNICA
  `App\Services\Menu\FavoritosMenu` (scoped; tabela `usuario_favoritos` = usuário + NOME DA ROTA; tirar a estrela apaga a
  linha; até `MAXIMO` 20; só rota GET sem parâmetro obrigatório), rota `favoritos.alternar` (POST JSON, SO_LOGIN). NUNCA `insertOrIgnore` (o SQL Server não tem; erro de 16/12/2026): `insert` + `UniqueConstraintViolationException`, conferido por teste em todo o `app/`. O grupo
  é COPIADO no navegador dos links que o menu já desenhou (script do `layouts.portal`), então só mostra o que a pessoa
  pode abrir. Link novo no menu = use o `menu-link` e ele já ganha a estrela.
- **Postagem "Livro novo na biblioteca"** (16/12/2026, no molde da dos aniversariantes): o `integra._postagem` reconhece
  a postagem pelo `biblioteca_livros.id_post` (`App\Services\Biblioteca\PostagensLivro::livroDaPostagem`, scoped) e
  mostra `biblioteca._postagem-integra` no lugar da galeria (texto só para busca/leitor de tela): estante à noite, a luz
  de uma luminária sobre a capa (referência sutil à Alumbra = luz/energia), título em serifa (`bonito()`: texto TODO em
  maiúsculas vira "Título Bonito"), autor, categoria/editora/ano, "Quero ler" e assinatura com o símbolo da Alumbra;
  CSS `.bib-post-*` + variáveis `--bibp-*` (iguais nos dois temas), animações paradas com prefers-reduced-motion.
- **Recursos humanos** (pedido do usuário em 16/12/2026): Aniversariantes, Cardápio, Biblioteca, GRHNET e (mesmo dia) a Igualdade salarial agrupados no
  ÚLTIMO bloco do menu lateral (`data-bloco="recursos-humanos"`, Igualdade salarial por último; cada item com a MESMA
  permissão de antes, GRHNET para todos com menu); `ModuloAtual` `recursos-humanos` (rotas `aniversariantes.*`,
  `cardapio.*`, `biblioteca.*`, `igualdade-salarial`; sugestões antigas com módulo `cardapio`/`biblioteca`/`igualdade-salarial` só mostram o nome) e
  `MenusPermissoes` `recursos-humanos`. **Aniversariantes** (rotas `aniversariantes.*`, `AniversariantesController`,
  telas `aniversariantes.*`, CSS `.aniv-*` + cores `--aniv-*` iguais nos dois temas, ícone `bolo`; atalho no topo do
  Integra): permissão `aniversariantes` de TODO usuário ativo; `aniversariantes_gerenciar` EXIGE o perfil `rh_aniversariantes`
  (conferida no serviço, 403). Regra ÚNICA `App\Services\RecursosHumanos\Aniversariantes` (scoped): a Gestão de RH envia a
  planilha .xlsx do mês (ZipArchive + XML, sem pacote; TODAS as abas com o cabeçalho DATA + COLABORADOR + SETOR, REG
  opcional; a mesma pessoa em várias abas = uma, prefere a grafia com acento; mês escrito na planilha diferente do
  escolhido = recusa): tabelas `rh_aniversariantes_listas` (cada envio = lista nova, a mais recente do mês vale, nada
  apagado) e `rh_aniversariantes` (dia, nome, setor, registro, `usuario_id`, `vinculo` auto|manual). Vínculo com o login:
  REG = `usuarios.matricula`, senão o nome (`nomesCombinam`: 1º e último nome iguais, o resto contido, inicial "M." vale;
  ativos primeiro, setor desempata; só um candidato liga); o RH liga/desliga à mão (vale também na próxima planilha do mês)
  e "Procurar de novo". Página: capa festiva, "Hoje é aniversário de", dias em cartões com foto (rota
  `aniversariantes.foto`, a foto do login ligado) ou iniciais e o setor; impressão A4 para o mural (`@page aniv`, sem a
  gestão). **Postagem do dia no Integra**: `aniversariantes:postar` (agendador a cada 15 min 07:00–22:00 local, SEM runInBackground; a
  partir de `POSTAR_A_PARTIR_DE` 07:00; também ao abrir o Integra, a página e ao enviar a planilha — regra única
  `garantirPostagemDeHoje`: falha não quebra quem chama, vai para o log + cache e só tenta de novo sozinho após
  `ESPERA_APOS_ERRO_MIN`; a Gestão de RH vê `situacaoDeHoje` na página e tem "Publicar agora", rota
  `aniversariantes.publicar-hoje`, que mostra o erro; 16/12/2026: no 1º dia a postagem não saiu sozinha) publica UMA por dia (`rh_aniversarios_postagens`, dia único) por
  `publicarAutomatica(..., autorizado: true)`, assunto "Aniversariantes", público Todos, autor = a CONTA DA INTRANET (pedido
  do usuário em 16/12/2026: nunca o login de uma pessoa) = o usuário do portal da conta remetente do Teams
  (`Aniversariantes::contaIntranet`: `teams_conta.conta_oid` → `entra_oid`, depois o e-mail; sem cadastro = criado
  bloqueado e sem perfil); sem conta do Teams conectada, quem enviou a lista ou outro ativo da Gestão de RH; postagem que
  saiu com outro autor: botão "Assinar com …" (rota `aniversariantes.assinar-conta`, só muda o AUTOR, evento
  `trocar_autor`). Os ANIVERSARIANTES ligados ao login (`postagensDe`, lista que vale do mês) recebem no sino as
  curtidas e TODOS os comentários da postagem do dia deles, como o autor (`MuralIntegra::homenageadoEm`/
  `acompanhaCurtidas`); o `integra._postagem` reconhece a postagem (`diaDaPostagem`) e mostra o cartão animado
  `aniversariantes._postagem-integra` (confete, balões, bolo, fotos, setor; parado com prefers-reduced-motion) no lugar
  da galeria (o texto com a lista fica só para a busca/leitor de tela).
- **Webmaster** (pedido do usuário em 14/12/2026; seção "Webmaster" do menu, um item por PÁGINA do site — começou por
  Contato e Trabalhe conosco; rotas `webmaster.*`, controladores `App\Http\Controllers\Webmaster`, telas
  `resources/views/webmaster`, CSS `.wm-*`): área **Webmaster** no cadastro do usuário com UM PERFIL POR TELA (pedido do usuário em 18/12/2026; uma, as duas ou nenhuma; CHECK refeito): **Contato** `wm_contato`
  (`webmaster_contato`) e **Trabalhe conosco** `wm_trabalhe` (`webmaster_trabalhe`); o antigo `webmaster` é `legado` com `substituido_por` (ainda dá as duas; o cadastro do usuário/grupo já abre com os dois novos marcados, `App\Support\PerfisLegados::expandir`, e salvar troca). Permissões RESTRITAS (contatos e currículos = dados pessoais; o `*` dos
  administradores de área não cobre). **O que vem do banco entra no site ao servir** (os HTML das páginas não guardam
  assuntos nem vagas): `App\Services\Site\SiteDinamico` muda o HTML
  (`SiteController::html`; cache `CHAVE` 5 min, `esquecer()` a cada mudança; erro = página original) — JSON
  `#portal-site-dados` + `public/js/portal-formularios.js` (troca a lista "objetivo" do site e CAPTURA o envio do
  `#form`, que antes ia para o gerenciador), miolo do bloco `data-page="trabalhe"` (com ou sem `hidden`) =
  `site.trabalhe-conosco`, chamada no rodapé antes de `.legal`, `public/css/portal-site.css` (variáveis do site).
  Formulários do site sem sessão: `GET /site-api/formulario` (token assinado, `ProtecaoFormulario`: mín. 3 s, máx. 12 h;
  o JS espera e reenvia), campo armadilha `website` (finge sucesso), limite por IP (`site-contato` 5/10 min,
  `site-curriculo` 4/10 min, no AppServiceProvider), validação em português no serviço (422 `{erros: {campo}, itens}`).
  Contato = `POST /contato/enviar` (perfil "Você é", página de origem, assunto por id ou pelo texto); currículo =
  `POST /site-api/curriculo`. **Contato** (`App\Services\Site\ContatosSite`): a base de leads `site_contatos` (criada
  antes, em 2027_02_14; o atendimento só ACRESCENTOU colunas; `assunto` = texto, `criado_em` = recebido; mensagens antigas
  sem `assunto_id` não viram e-mail), assuntos `site_assuntos_contato` (nasceram
  os 9 do site; ordem, desativar = sai do site, excluir = `excluido_em`, nada apagado) e quem recebe
  (`site_destinatarios`, regra única `DestinatariosSite`: usuários do portal e/ou e-mails; origem assunto | oportunidade
  | curriculos = banco de talentos); mensagens em `site_contatos` (situação, responsável, anotações e resposta por e-mail
  em `site_eventos`). **Trabalhe conosco** (`App\Services\Site\TrabalheConosco`): vagas `site_oportunidades` (rascunho |
  publicada | encerrada, prazo `publicar_ate` local; vaga sem destinatário = banco de talentos) e `site_curriculos`
  (PDF/DOC/DOCX até 10 MB conferido pelos PRIMEIROS BYTES, disco local privado `curriculos/AAAA/MM/`, download com
  `nosniff`). **LGPD** (decisão do usuário em 14/12/2026, como promete o aviso do site): currículo com mais de
  `TrabalheConosco::DIAS_LGPD` (90) dias é APAGADO de vez (arquivo, histórico e linha) por `site:limpar-curriculos`
  (agendador diário 03:41, `apagarVencidos`; só no comando, nunca em migração); a tela mostra a data. Aviso por e-mail NUNCA na requisição do site: `site:enviar-avisos` (agendador, 1 min; `AvisosSite`: reply-to =
  quem escreveu, currículo anexado, `TENTATIVAS`, sem SMTP espera sem gastar tentativa). **SMTP** (Segurança › SMTP,
  `admin.smtp*`, `perfil:admin_tecnologia`): regra ÚNICA de e-mail `App\Services\Email\ServidorSmtp` (`smtp_configuracao`,
  senha `encrypted`, nunca volta para a tela; `Mail::build` na hora; "Enviar teste"); e-mail novo no portal = por ele
  (`enviar(para, assunto, view, dados, responderPara, anexos)`, layout `emails.layout`). Testes: `WebmasterTest` e o
  `Tests\Concerns\SmtpFalso`.
- **Tour de boas-vindas** (pedido do usuário em 12/12/2026: "wizard ensinando onde são os módulos, onde sair, onde trocar a
  foto, onde abrir chamado"): regra ÚNICA `App\Services\BoasVindas\TourBoasVindas` (`deveMostrar` + `passos`, que mudam
  com o acesso: com/sem menu, abre SS ou não), partial `layouts.partials.boas-vindas` (incluído no fim do
  `layouts.portal`) e `public/oee/js/boas-vindas.js` (destaque recortado sobre cada alvo — menu, Integra, Cardápio, SS,
  sino, tema, `.topo-usuario` = foto/Meu perfil, lâmpada `[data-tour="sugestoes"]`, sair `[data-tour="sair"]` —; sem
  alvo visível = cartão no centro; no celular abre/fecha o menu lateral; setas, Esc, Tab preso; variáveis `--tour-*`).
  Aparece sozinho UMA vez por pessoa (`usuarios.boas_vindas_em` vazio = todos veem no próximo acesso) e de novo por
  `?tour=1` ("Ver o tour de novo" em Meu perfil); concluir/pular = rota `boas-vindas.concluir` (SO_LOGIN). Passo novo:
  acrescente em `TourBoasVindas::passos` (alvo = seletores CSS).
- **Sugestões e melhorias** (mesmo pedido; lâmpada no topo, ao lado do sino; rotas `sugestoes.*`, `SugestaoController`,
  telas `sugestoes.*`, CSS `.sug-*`): permissão `sugestoes` de TODO usuário ativo (`oee.permissoes_todos_ativos`);
  `sugestoes_gerenciar` RESTRITA (Administrador de Tecnologia ou grupo/direto) vê todas ("Minhas | Todas"), muda a
  situação e responde. Regra ÚNICA `App\Services\Sugestoes\SugestoesMelhorias`: tabela `sugestoes` (tipo sugestão |
  melhoria | problema, módulo = chaves do `ModuloAtual` + geral/aplicativo/outro, imagem opcional no disco local
  `sugestoes/` compactada, página de onde veio só se for do portal; situação nova | em_analise | planejada | feita |
  recusada; nunca excluída). A lâmpada abre o formulário com o módulo da tela atual (`?modulo=&pagina=`). Sino
  (`NotificacoesUsuario`, tipo `sugestao`): quem gerencia vê as NOVAS de outras pessoas; o autor vê cada resposta ou
  mudança de situação (`respondido_em` > `autor_leu_em`) até abrir a sugestão. Gravar sem mudar nada não avisa.
- **Pedido de 21/12/2026 (prévia aprovada, `Claude outputs/previa-21-12-2026.html`)**: fotos/vídeos da abertura da SS
  também nas APROVAÇÕES (todas as unidades; partial `manutencao.solicitacoes._anexos`, logo abaixo de "Conte o problema",
  foto amplia por `img[data-ampliar]`, vídeo em `<dialog>`); "Selecionar todos" nos Mantenedores da aprovação
  (`partials.escolha-multipla` `todos`, `[data-escolha-todos]` em `componentes.js` 2; `_escolher-mantenedores`
  `todosMarcados`: Ferramentaria já marcado, Manutenção/Tecnologia desmarcado; fora da aprovação não aparece). **Painel TV
  da Ferramentaria**: START de quem JÁ aponta em qualquer OS = erro no próprio pop-up ("<nome> já está apontando na OS
  <nº> — <componente>. Para encerrar as horas ou concluir, use o OK dessa OS.", `PainelFerramentaria::mensagemJaApontando`,
  servidor confere de novo); OK do card = pop-up (Quem → "Encerrar horas" com tempo correndo, descrição obrigatória e
  "Concluir a OS" | "Passar peças": todas ou parte, próxima etapa = a do roteiro, descrição obrigatória, `reiniciar` =
  o apontamento da mesma pessoa recomeça no lote da etapa nova; `LotesFerramentaria::ok` devolve o lote de destino);
  envio por JSON (`expectsJson`), o pop-up fecha e os cards atualizam na hora; o "Quem" (`data-ferr-quem`) vem no
  `_conteudo` (atualiza a cada 30 s). **Lista de OS, aba Ferramentaria**: filtro Centro de custo (`?cc=`, com busca) e
  coluna Status (média do % dos `os_ordem_componentes` não cancelados). **Menu da Ferramentaria**: o solicitante vê só
  SS e OS (o perfil `solicitante_ferramentaria` só tem `os_solicitar`); o mantenedor vê o resto só para consulta (as
  telas já não deixam incluir/editar; os cadastros comuns Áreas, Mantenedores, Calendários e Sugestões continuam só do
  administrador). **Centro de custo MANUAL** do usuário (Segurança › Usuários › Dados para documentos, `usuarios.
  centro_custo_manual|_em|_por_id`): preenchido, vale no lugar do Entra ID em todo o portal (`Usuario::centroCustoTexto`/
  `temCentroCustoManual`, `AcessoOs::centroCustoDo`; a Identificação mostra qual vale); bloco Protheus recolhido
  (`#protheus`) e "Manutenção (produção)" na 2ª linha dos perfis (`.perfis-area-linha2`). **Inventário de TI**: novo
  item já vem com a unidade Tecnologia; "OS abertas" = `OrdemServico::STATUS_ABERTOS` (sem a concluída aguardando
  avaliação), item na OS ou só na SS de origem; o link abre a lista com `status=abertas` (mesma regra; o filtro
  `item_ti` da lista também acha pela SS). Testes: `FerramentariaTest`, `InventarioTiTest`, `CentroCustoManualTest`.
- **Pedido de 21/12/2026 (2º; prévia aprovada `Claude outputs/previa-21-12-2026-b.html`)**: SS com "Local (opcional)" +
  dica (portal e app). **Toque no celular**: `OrdensServicoAplicativo::pendentesParaCelular` (resumo `alerta` e
  `os/alerta`) = `pendentesParaAlerta` SEM as SS da Manutenção para Gestor de Manutenção/Diretor Industrial (para eles só
  o escalonamento toca; o sino do portal continua com tudo). **"Apontar como"** (`FilaApontamento::opcoes`): mantenedores
  ativos de TODAS as áreas das unidades do usuário (`unidadesDo`), ainda só para quem aprova OS; filtro `areas`
  ("Todas as OS das minhas áreas executantes", portal e app `?areas=1`) = todas as OS das áreas do mantenedor escolhido.
  **Mantenedores da OS**: incluir = `AcessoOs::mantenedoresDaUnidade` (qualquer área da unidade; área da OS não muda;
  "Salvar mantenedores", `adicionarMantenedor` e app); não sai quem aponta agora ou já apontou —
  `FluxoOrdemServico::motivoNaoRemover` (mensagem, botão apagado com o motivo, app `motivo_nao_remover`).
  **Data/hora da conclusão** (portal `concluida_em` datetime-local, app ISO): `executarAcao(..., $concluidaEm)` +
  `conferirDataConclusao` (nunca futuro, nem antes da abertura da OS ou do fim do último apontamento); null (cronômetro,
  apps antigos) = como antes; histórico "Concluída por …; conclusão informada …; lançada em …". **Logoff automático**
  (`usuarios.logoff_automatico` "HH:MM" local, Segurança › Usuários): regra ÚNICA `App\Services\Seguranca\LogoffAutomatico`
  — sessão do portal (`sessao_desde`, middleware `UsuarioAtivo`; o layout recarrega no horário) e token do app
  (`AutenticaAplicativo`, 401 `logoff_automatico`) abertos antes do último horário que passou saem; entrar de novo vale
  até o dia seguinte; `registros_login.evento` = `logoff_automatico` (fora das contas de entradas/recusas; filtro "Logoff
  automático" no Histórico). **App 0.33.0**: detalhe da SS só leitura `GET os/solicitacoes/{id}`
  (`OrdensServicoAplicativo::detalheSs`: a própria ou uma que o usuário vê; anexos, histórico, OS gerada) aberto de
  "Minhas solicitações" e "Meus chamados" (que agora lista todas as situações). Testes: `ChamadosApontamentoLogoffTest`.
- **Pedido de 10/12/2026 (blocos 1–12, feitos um por vez)**: **Preventivas** com VÁRIOS responsáveis
  (`os_plano_preventiva_responsaveis`, `PlanoPreventiva::responsaveis|definirResponsaveis`; `responsavel_id` = o
  principal; só mantenedores ativos da área, `AcessoOs::mantenedorAtendeArea`) e `centro_custo` (com máquina = o dela;
  sem máquina obrigatório); a OS gerada leva todos e o CC. Lista (refeita em 15/12/2026, pedido do usuário): abas de
  Unidade com "Usar como padrão" (`UnidadePadraoTela`, tela `os_preventivas`, rota `os.preventivas.padrao`); PAINEL
  (`SituacaoPreventiva::painel`: cards Em aberto = em aberto + programadas, Atrasadas, Concluídas no mês pela
  `concluida_em`, Vencem nos próximos `DIAS_VENCENDO` dias; gráfico de linhas dos últimos `MESES_EVOLUCAO` meses = OS
  previstas em cada mês pela situação de hoje, `preventivas._evolucao`; "Tudo em dia!" ou alerta das atrasadas) com o
  filtro Situação (`FILTROS_PAINEL`, padrão Em aberto + Atrasadas; `?sit=`) que vale para o painel e para as duas
  tabelas (na PAMP: preventivas com alguma OS do ano na situação; programação ainda sem OS conta como programada);
  depois "OS de preventiva" e por último a tabela PAMP com o filtro Mês —
  situações pela regra única `App\Services\Manutencao\SituacaoPreventiva` (feita, atrasada, programada = gerada antes e
  não começou, em aberto). **Apontar horas** (portal e "Minhas OS" do app): "Apontar como" e filtros pela regra única
  `App\Services\Manutencao\FilaApontamento` (quem aprova OS aponta pelos mantenedores das mesmas áreas; "lançado por" =
  quem está logado); desde 17/12/2026, ao entrar pelo menu (endereço sem nada) a tela abre antes o card "Apontar horas"
  (`dialog#ap-escolha`: jornada, "Hoje: X apontadas", opções com foto; confirmar = `?mantenedor=`, a tela filtrada) e o
  apontamento em andamento é o painel `.ap-rodando` (selo, OS, início, cronômetro hh:mm:ss no navegador, descrição com
  exemplo, "Concluir a OS também" ao lado). **Relatório de horas › Exportar PDF** (17/12/2026): `?formato=pdf` = página
  `manutencao.relatorios.horas-pdf` (A4 deitado, `@page rel-pdf`, cabeçalho Alumbra, data de geração, filtros, cards e
  tabela; abre a impressão para "Salvar como PDF", sem pacote novo). **Tela da OS** (17/12/2026): box "Componentes" fora
  da Tecnologia; no Equipamento o rótulo é "Máquina", "Ativo" ou "Ferramenta/molde" pelo que veio da SS (OS ou, se
  faltar, a SS) e "Inventário de TI" na Tecnologia (`_maquina` com `semEtiqueta`). **Nova SS**: o Tipo acompanha o "O
  chamado é para" (`data-tipo-automatico`: geral → Serviço geral; máquina/item de TI → Corretiva; só na criação e só
  quando a escolha muda). **Cadastro de componentes**: máquinas = `AcessoOs::maquinasParaChamado` (regra da SS) com
  "(ativa)"/"(inativa)" no nome. **Horas por setor**: impressão (`.relatorio-setores` no `@media print`) e planilha
  `App\Support\PlanilhaXlsx` (.xlsx pelo ZipArchive, sem pacote novo). **Tecnologia › Estoque** (permissão `estoque`,
  só com o perfil `admin_tecnologia`): consumíveis em `estoque_produtos` (TemUnidade, padrão Tecnologia) e histórico em
  `estoque_movimentacoes` (entrada, ajuste, saída por OS, devolução; saldo depois, OS, usuário) — a quantidade só muda
  pela regra única `App\Services\Estoque\MovimentacaoEstoque` (trava o produto, nunca negativa); separado de Materiais e
  do Inventário de TI. **Tela da OS** (bloco 7): ações em 2 linhas (Observação + "Concluir serviço"; depois Aguardando
  solicitante · Aguardando material · Cancelar OS), "Área executante que atendeu" num card abaixo do custo (`form="os-acoes"`);
  quadros em `.os-quadros` (flex + gap, NUNCA margem solta): Apontamento de horas · Estoque · Materiais · Componentes ·
  Interações; Estoque/Materiais/Componentes = `<details class="cartao os-quadro">` recolhidos (abrem com itens ou pelo
  `#id` do endereço). Quadro **Estoque** = `os_estoque_itens` (`ItemEstoqueOs`) pela regra única
  `App\Services\Estoque\EstoqueOrdemServico` (portal e app): produtos ativos da unidade da OS + "Todas", baixa na hora,
  remover ou cancelar a OS devolve (`removido_em`, nunca apaga), valor na linha "Estoque" do `CustoOrdemServico`.
  **App 0.25.0** (bloco 8): detalhe da OS com `apontar_como`, `pode_lancar_horas` e `estoque`; rotas `os/ordens/{id}/estoque`,
  `os/estoque/{item}/remover`, `os/ordens/{id}/horas`; lançamento manual = regra única `FluxoOrdemServico::lancarHoras`.
  **Sugestões do título** (bloco 9): `os_sugestoes_descricao.maquina_id|local_id` opcionais; regra única
  `SugestaoDescricao::escolher` (sem unidade nenhuma; da máquina/local primeiro; gerais da unidade + "Todas"; sem repetir
  texto) = JS do `_campos.blade.php` = `FormularioSs::sugestoesPara` no app (API `sugestoes_detalhe`; `sugestoes` só texto
  para apps antigos).
  **Avaliar SS com máquina de outra unidade** (bloco 10): a máquina que a SS JÁ TEM nunca bloqueia nem some (validação de
  `SolicitacaoController::salvar`, `$maquinaDaSs`); `avisoMaquina()` = só aviso (portal `.aviso-maquina-ss`; app
  `EstadoAbrirSs::avisoMaquina`); na lista ela vem `fixa` (portal `data-fixa`, app `RecursoForm.fixa`); trocar para OUTRA
  máquina de outra unidade continua recusado. Revisão no app: `aviso_maquina` e mantenedores com `areas`. SS automática
  = unidade/área da LEGENDA ("Abre SS"), máquina e CC do apontamento. `os:maquinas-perdidas` só LISTA as que perderam.
  **Lista de SS** (bloco 11): filtros de/até, prioridade (antigas: urgente = Alta, média = Baixa), área e solicitante na
  consulta-base (os chips contam com eles). **App: fotos e chat da OS** (bloco 12): `GET os/ordens/{id}/imagens`
  (anexos de imagem/vídeo das interações, inclusive os da SS), `GET|POST os/ordens/{id}/conversa` (a MESMA conversa do
  portal, `OrdemServicoController::conversa`; envio = regra única `InteracaoController::registrar`),
  `GET os/interacoes/anexos/{id}`; detalhe da OS com `imagens`. App: `GaleriaTelaCheia` (pager, zoom), `TelaImagensOs`,
  `TelaChatOs`. `os:anexos-ss {numero}` = diagnóstico só leitura dos anexos de uma SS/OS no servidor.
- **Limpeza dos chamados da Tecnologia** (pedido do usuário em 11/12/2026, para começar a Tecnologia em produção):
  comando `os:limpar-unidade tecnologia` (sem `--confirmar` só mostra quanto apagaria; com ele pede confirmação e
  APAGA) — regra em `App\Services\Manutencao\LimpezaChamadosUnidade` (só aceita `tecnologia`). Apaga as SS e OS da
  unidade e tudo o que depende delas (interações e anexos, histórico, assinaturas, horas, materiais, checklist,
  componentes, mantenedores e estoque da OS, recusas do app, anexos da SS, solicitações de material e pedidos de compra
  do portal; a muro do Protheus não muda) + os arquivos dos anexos; desvincula apontamentos reais e movimentações de
  estoque (saldo não muda). SS de TI cuja OS é de outra unidade fica. Cadastros nunca. Exceção autorizada à regra de
  dados intocáveis: só roda à mão, nunca em migração.
- **Plantas e linhas** (14/12/2026): lista de baixo em árvore recolhível Planta → Edificação → Linhas, "Editar" em
  janela (`[data-abrir-dialogo]`, item 11 de `componentes.js`; as mesmas rotas de atualização). Comando
  `estrutura:limpar` (pedido do usuário: dados de teste; sem `--confirmar` só LISTA plantas, edificações, linhas, máquinas e
  locais vinculados; com ele apaga as três e deixa máquinas sem linha e locais sem edificação) — regra em
  `App\Services\LimpezaEstrutura`. Exceção autorizada à regra de dados intocáveis: só à mão, nunca em migração.
- **Painel de TI para a TV** (Tecnologia › Painel de TI (TV), pedido do usuário em 11/12/2026, TV de 55"): rota
  `painel-ti` (`/oee/tecnologia/painel`, `permissao:painel_ti`; `Tecnologia\PainelTiController`), regra única
  `App\Services\Tecnologia\PainelTi` (`podeVer`: a permissão E enxergar a Tecnologia — o `*` de administrador de outra
  área não basta; o Administrador de TI tem pelo perfil, os demais por grupo ou direto, para a aba Tecnologia continuar
  só dele por padrão). Tela INTEIRA sem menu (`tecnologia.painel.index`, sempre escura, variáveis `--tv-*` e classes
  `.tv-*` do portal.css, tamanho em `em` pela largura da tela): indicadores (fila, em andamento, abertas hoje × ontem,
  concluídas, tempos médios do mês pela conta do Painel de OS, satisfação do mês), SS pendentes em destaque (alta pulsa,
  "nova" < 15 min, barra de espera × meta de atendimento da área), OS abertas (quem está com o cronômetro aberto
  primeiro), MANTENEDORES (16/12/2026; ativos da Tecnologia e "Todas", cada um com o atendimento aberto agora e as OS em
  aberto atribuídas a ele — principal ou equipe, `mantenedoresAtribuidos` — com o nº da SS; atendendo primeiro, livres no
  fim), AGENDA do Office 365 dos mantenedores (16/12/2026, `App\Services\Tecnologia\AgendaMantenedores`: Graph
  `calendarView` de hoje e amanhã com o token do APLICATIVO — permissão de aplicativo `Calendars.Read`, sem ela o painel
  mostra o aviso —; a mesma reunião, mesmo `iCalUId`, aparece UMA vez com todos os envolvidos; particular = "Compromisso
  particular" sem assunto/local; cancelado fora; cache de 5 min), gráfico de 14 dias e uma faixa COMPACTA de IoT ("2/2
  online" + só os com problema; TODOS os dispositivos ativos de qualquer unidade — a infraestrutura IoT é da TI). Grade de
  4 colunas (`.tv-layout`): indicadores (fila, em andamento, abertas hoje, concluídas; sem tempo médio e satisfação desde
  16/12/2026) sobre SS e Em andamento; Mantenedores e Agenda do topo ao fim. Música ambiente no topo (`PainelTi::RADIOS`,
  rádios SomaFM; estação/volume/ligada no `localStorage` da TV; o navegador pode exigir um clique para tocar). Atualiza só a área de dados a cada 30 s
  (`?parcial=1` = `_conteudo`), recarrega a cada 6 h, relógio no navegador, rola sozinha as listas que não cabem.
- **Pergunte para Alumbra** (box da página inicial, `partials.assistente` + `public/js/assistente.js`, permissão
  `assistente`): IA com a Claude (SDK `anthropic-ai/sdk`, `config/assistente.php`, chave `ANTHROPIC_API_KEY` só no
  `.env`). Só responde sobre o portal e só com os dados do usuário logado: as consultas ficam em
  `App\Services\Assistente\FerramentasAssistente` (SÓ LEITURA; cada uma exige a permissão da tela e passa pelos mesmos
  filtros das telas: escopo de unidade, `AcessoOs::filtrar`). Roda em ETAPAS curtas (uma chamada à Claude por
  requisição, rota `assistente.etapa`), como a sincronização. Histórico e tokens em `assistente_conversas` e
  `assistente_perguntas`. Tela nova com dados? Avalie criar a consulta correspondente no assistente.
- Fórmulas de OEE só em `app/Services/CalculadoraOee.php` (ou serviços irmãos), com testes.

- **Aplicativo Android** (`app-movel/`, Kotlin + Compose, pacote `br.com.alumbra.oee`): nativo, offline com banco
  local, distribuído só por APK. Desde a 0.28.0 (pedido do usuário em 12/12/2026) entra e sincroniza em QUALQUER
  conexão (Wi-Fi ou dados móveis; sem a Wi-Fi `Wlan_alumbra` e sem a permissão de localização; `EstadoRede` = tipo da
  conexão + portal respondendo). **Permite mobile** (`usuarios.permite_app`, nasce desmarcado; caixa "Aplicativo" no
  cadastro do usuário em Segurança › Usuários, filtro e etiqueta "Mobile" na lista): só quem tem a marca usa o app —
  regra no início do `HorarioAcessoApp::avaliar` (vale até para administrador; erro `app_nao_liberado`, os outros casos
  `fora_do_horario`), então login, troca do código e toda chamada da API recusam; desmarcar revoga os tokens na hora.
  Testes que criam token do app marcam `permite_app`. Usa uma API do portal (`/api/app/...`) com os
  MESMOS serviços, permissões e escopo de unidade das telas; conflito = vale a alteração mais recente pelo horário.
  A cada mudança no app: suba `codigo` (e ajuste `nome`) em `app-movel/android/versao.properties`, registre em
  `app-movel/VERSOES.md` e gere o APK. A chave em `app-movel/android/keystore/` fica no repositório com autorização do
  usuário (só assina o APK) e nunca deve ser trocada. Plano e regras em `app-movel/README.md`. Acesso no app (e na
  API): Máquinas SÓ com o perfil `operador`; Ordens de serviço com um perfil de `oee.mantenedores_area` OU de
  Solicitante (`OrdensServicoAplicativo::perfisComOs`; 15/12/2026). Quem é SÓ solicitante (`soSolicitante`: sem perfil de
  mantenedor, sem `os_aprovar`/`solicitacoes_manutencao`) vê "Meus chamados" (`GET /api/app/os/chamados`, pelo
  `AcessoOs::filtrar`: as dele e as do centro de custo) e abre SS. **Alerta de SS** (app e sino do portal, regra única
  `OrdensServicoAplicativo::pendentesParaAlerta`): só para quem tem cadastro de MANTENEDOR ATIVO e só as SS da unidade
  dele (`/eu` funcoes `ordens_servico`, `alerta_ss`, `so_solicitante`; `resumo.alerta`). Alertas com
  o app fechado: só SS para mantenedores; os das máquinas só com a tela daquela máquina aberta. Função Máquinas
  (operador): `App\Services\Aplicativo\MaquinasAplicativo` — máquinas ativas com IoT ativo, apontamento com legenda
  `oee.app.legenda_sem_motivo` (98, do IoT) obriga escolher um motivo do tipo parada (troca a legenda só dele), máquina
  sem OP obriga escolher a OP, troca de OP divide o apontamento em aberto, cavidades ativas editáveis pelo operador.
  "Detalhes da OP" (botão no cartão da OP; `GET /api/app/ops/{id}/detalhes`, permissão `ordens_producao`,
  `App\Services\Aplicativo\DetalhesOpAplicativo` sobre `CustoOrdemProducao::kardex` e `EngenhariaOrdemProducao::daOp`):
  abas OP (e custo), Kardex, Empenhos e Engenharia (estrutura e roteiro).
  Toque num apontamento real da tela da máquina = detalhe (`GET /api/app/apontamentos/{id}`,
  `MaquinasAplicativo::detalheApontamento`); o operador altera SÓ a OP dele (`POST /api/app/apontamentos/{id}/op`;
  regra única `App\Services\OpDoApontamento`, a mesma do "INFORMAR OP" da Timeline).
  Máquina PARADA: "Trocar motivo" (`POST /api/app/maquinas/{id}/dividir-parada`, regra única `App\Services\DivisaoParada`):
  encerra a parada em andamento 1 s antes de agora e abre um 98 (observação "Divisão da parada (aplicativo)", ponto de
  corte para o integrador; leva o chamado da parada) para escolher o motivo; recusado se o apontamento atual é de produção.
  Função Ordens de serviço (mantenedor): `App\Services\Aplicativo\OrdensServicoAplicativo` sobre `AcessoOs` e
  `FluxoOrdemServico` — **Avaliar SS** (app 0.18.0+, pedido do usuário em 03/12/2026; "Visualizar" na lista e no
  alerta de SS nova, que não assume mais direto): a MESMA revisão do detalhe da SS no portal — regra única
  `SolicitacaoController::revisarEAprovar` (+ `dadosRevisao`): campos da abertura editáveis (alterados no histórico),
  fotos/vídeos da abertura (`GET /api/app/os/solicitacoes/anexos/{id}`, a mesma regra do portal), mantenedores e
  observação; aprovar gera a OS com quem aprova como principal (`GET .../solicitacoes/{id}/revisao`, `POST .../aprovar`);
  "Cancelar SS" = rejeitar com motivo; "Só salvar as alterações" (0.32.0+, `POST .../salvar` = `revisarEAprovar` com
  `acao=salvar`, exige os campos) grava a revisão sem aprovar. No app: `TelaAvaliarSs` sobre o mesmo `ConteudoAbrirSs`/`EstadoAbrirSs::carregar`.
  O antigo `POST .../assumir` fica para apps antigos. Apontamento de
  horas com a tela travada no cronômetro (que também mostra os mantenedores: incluir/remover sem encerrar),
  avaliação do solicitante no celular do mantenedor com assinatura
  (`os_assinaturas`, PNG base64). Checklist da preventiva no detalhe da OS e na tela travada do cronômetro
  (`POST /api/app/os/ordens/{id}/checklist`) e "Adicionar mantenedor" em toda OS aberta (`POST .../mantenedores`: só
  mantenedor ATIVO da área da OS; entra em "Minhas OS" dele) — regras únicas em `FluxoOrdemServico::responderChecklist`
  e `adicionarMantenedor` (o checklist do portal usa a mesma). Plano de preventiva (pedido do usuário em 27/11/2026):
  responsável OBRIGATÓRIO; "Excluir" não apaga (`excluido_em/por`, inativa, some da lista e não gera OS; as OS já
  geradas ficam). Alerta de SS: a cada toque o app consulta `/api/app/os/alerta` (para quando outro
  assume); "Recusar" grava em `os_recusas_aplicativo` (só aquela SS para de tocar para ele) e no histórico
  (`nao_aceita`, "SS não aceita por …").
  **Atualização pelo portal** (app 0.13.0+): Segurança › Aplicativo (`perfil:admin_tecnologia`,
  `Admin\AplicativoController`) publica o APK em `versoes_aplicativo` (versão lida do arquivo por `App\Support\LeitorApk`;
  arquivo no disco `local`, pasta `aplicativo`; obrigatória/ativa; versão DESATIVADA pode ser EXCLUÍDA — apaga o .apk do servidor e a linha fica como histórico com `excluido_em/por`, sem baixar nem reativar, pedido do usuário em 27/11/2026); o app consulta `GET /api/app/versao` e baixa
  `GET /api/app/versao/apk` (`App\Services\Aplicativo\VersoesAplicativo`), confere o SHA-256 e abre o instalador.
  **Publicação AUTOMÁTICA** (pedido do usuário em 10/12/2026): o `assembleRelease` copia o APK assinado para
  `app-movel/apk/oee-alumbra.apk` (tarefa `copiarApkParaPublicacao` do Gradle; o APK vai no commit); no servidor, o
  comando `aplicativo:publicar-repositorio` (agendador, a cada minuto; `oee.app.apk_repositorio`) publica sozinho o build
  MAIOR que todos os publicados como ATIVA e OBRIGATÓRIA, com o texto da seção "## nome (build N)" do
  `app-movel/VERSOES.md` (`VersoesAplicativo::publicarDoRepositorio`; `criado_por` vazio = "Automático (repositório)").
  Gerou APK novo? Commit do `app-movel/apk/oee-alumbra.apk` junto.

## Git

- Trabalhe **sempre direto na branch `main`**: não crie outras branches nem pull requests. Faça commit e push em
  `main` (`git push origin main`). Isso vale para todos os repositórios do usuário.
- Nunca commite `.env` nem cópias dele (`.env.bak*`): têm segredos.

## Ambiente

- O servidor usa **PHP 8.3** e o `composer.lock` é gerado nele: não atualize pacotes para versões que exijam PHP 8.4+.
- **Site público na raiz + portal em `/oee`** (pedido do usuário em 11/12/2026): o IIS tem UMA aplicação na RAIZ de
  `https://www.alumbra.com.br` (caminho físico `C:\OEE\public`; `public/web.config`). A raiz é o **site público da
  Alumbra** (sem login, sem sessão; copiado do repositório `Lucasxnd/Site-Novo`, pasta `alumbra-site`): páginas em
  `resources/site/<endereço>/index.html` servidas por `routes/site.php` (`Site\SiteController`, middleware
  `SitePublico`: CSP do site, 410 para spam de apostas; `config/site.php`, `SITE_INDEXAVEL`), css/js/img/fonts/dados e
  `sitemap.xml` em `public/` (o IIS entrega direto), endereços antigos pelo `resources/site/rewritemaps.config` (301,
  formato do IIS gerado pelo gerenciador do site), PDFs no diretório virtual `/arquivos` do IIS. O **portal** fica TODO
  em `/oee`: rotas web com prefixo `oee` e API em `oee/api` (`bootstrap/app.php`), arquivos do portal em
  `public/oee/{css,js,img}` (`asset('oee/...')`), cookie da sessão só em `/oee`, `/OEE` (outra grafia) → `/oee`
  (`RaizDaSubpasta`); `/intranet` (qualquer grafia, endereço antigo de todos; 14/12/2026) → `/oee` (302; `/intranet/x` →
  `/oee/x` se a página existe no portal, senão `/oee`; `RaizDaSubpasta::APELIDOS`). `APP_URL=https://www.alumbra.com.br` (raiz; em HTTPS `aplicarEnderecoPublico()` força esse
  endereço) e `ENTRA_REDIRECT_URI=https://www.alumbra.com.br/oee/auth/callback` (o login recusa com explicação se o
  retorno não for `/oee/auth/callback`). Endereços públicos do portal, do app (`/oee/api/app`), do integrador
  (`/oee/api/iot`) e do Entra ID NÃO mudaram. Testes chamam o portal com `/oee/...` (`EnderecoPublicoTest`,
  `SitePublicoTest`). Rota nova do portal: em `routes/web.php` (o prefixo é automático); do site: `routes/site.php`.
  **O site é mantido SÓ AQUI** (decisão do usuário em 14/12/2026): TODA mudança do site é feita neste repositório; o
  repositório `Lucasxnd/Site-Novo` fica INTACTO (não é mais a origem, nunca escreva nele) e o gerenciador do site não
  publica. O `scripts/windows/copiar-site-novo.ps1` (cópia antiga Site-Novo → aqui) está TRAVADO: sobrescreveria as
  mudanças feitas aqui; só roda com `-ForcarSobrescrever` e com pedido expresso do usuário. O
  `scripts/windows/atualizar-oee-remoto.ps1` (roda da máquina do usuário) leva junto pelo `git pull` (arquivo do site alterado
  direto no servidor é copiado para `C:\OEE-backups\site` e volta ao do git antes do pull). Nunca edite o site só no
  servidor.
  **Atualização automática do servidor** (pedido do usuário em 15/12/2026): regra ÚNICA de atualização
  `scripts/windows/atualizar-oee-servidor.ps1` (roda NO servidor, sem senha: `git fetch`; só com commit novo na main —
  ou `-Sempre` — faz backup dos arquivos do site alterados no servidor, `git pull --ff-only`, `migrate --force`,
  `optimize:clear`, config/route/view cache, `optimize` e confere o site; trava `Global\OEEAlumbraAtualizacao`;
  registros em `C:\OEE-backups\logs`: `ultima-verificacao.txt`, `ultima-atualizacao.txt` OK|FALHOU e
  `atualizacao-AAAA-MM.log`; falha também no Log de Eventos, fonte "OEE Alumbra"). Tarefa do Windows "OEE Alumbra -
  Atualizacao automatica" pelo `instalar-atualizacao-automatica.ps1` (a cada `-Minutos`, padrão 10, com a conta que tem
  o acesso ao GitHub — nunca SYSTEM). O `atualizar-oee-remoto.ps1` só chama esse script no servidor com `-Sempre`.
  Consequência: commit na main entra no ar em até ~10 min, migrações incluídas.
  **Ajustes de 14/12/2026** (documento do usuário "Projeto site novo – reestruturação TI"; pendências em
  `docs/site-publico/PENDENCIAS-DEZ-2026.md`): feitos AQUI. Trocas
  iguais nas ~100 páginas (o HTML de cada uma repete o site inteiro). Banner de ponta a ponta, menu "Produtos por linha"
  (`megaLinhasHTML` no `04-extras.js`, das linhas de `P`), janela do produto até 1180 px, seção "Lançamentos" na página
  inicial, imagens com `loading=lazy` (`applyImages`), css/js com `?v=` automático (`SiteController::comVersao`, cache de
  7 dias no `web.config`), LinkedIn no lugar do ícone do site. **Contato = base de leads**: campo "Você é" (perfil) e
  `POST /contato/enviar` grava em `site_contatos` (`App\Models\Site\ContatoSite::PERFIS`); antes o formulário não
  enviava (sem gerenciador). Desde o Webmaster (mesmo dia) a rota é do `Site\FormulariosSiteController` e a regra única é
  `ContatosSite::receber` (ver **Webmaster**); o `ContatoSiteController` saiu. Busca por
  código: `public/dados/codigos-catalogo.json` (Ref. + EAN + página, tirados do Catálogo Geral; abre o PDF na página).
  CSS novo no FIM de `public/css/site.css` (bloco "Ajustes de dez/2026").
  **SEO** (revisão de 18/12/2026): toda página do site tem título, descrição única (≥ 50 caracteres), canônica, Open
  Graph com imagem 1200×630 que EXISTE (`public/img/compartilhar.jpg`; produto = `public/img/og/<foto>.jpg`, gerada da
  foto do produto), logotipo dos dados estruturados `/img/logo.webp`, ícones (`favicon.ico`, `img/icone-180|192.png`,
  `theme-color`) e entrada no `public/sitemap.xml`; políticas em inglês/espanhol com `lang` e `hreflang` próprios.
  `SitePublicoTest::test_seo_...` confere tudo: página nova = sitemap + esses itens. O JavaScript (`cabeca` no
  `04-extras.js`) mantém a descrição do HTML na página aberta direto (`DESC0`) e só troca ao navegar.
  **Selos oficiais** (15/12/2026, artes do Marketing em `public/img/selos/`): o selo de garantia é a ARTE para o prazo
  (`SELO_ARTE` no `seloSVG`: 12, 24, 60 e 60 + eletrônicos 12) e os extras (UV, antichama, IP40, 2 anos para canaletas)
  são `badges`; a regra por linha é `SELOS_REGRA` + `aplicarSelosOficiais` (fim do `applyProducts`, vale por cima do
  gerenciador; linha fora da regra = `semSelo`). Selos extras aparecem também nas fotos da lista. Tamanhos (15/12/2026,
  Marketing): garantia e Proteção UV lado a lado (UV 20% maior); 2 anos para canaletas = `SELO_REDONDO`, do tamanho do
  selo de garantia (o Pro Fácil NÃO usa mais: só 5 anos + UV, pedido do usuário em 15/12/2026); antichama/IP40 = `SELO_QUADRADO`.
- Nunca deixe em `public/` arquivos de diagnóstico como `phpinfo()`: o portal é público.
- A pasta `php8.3/` (PHP do servidor, php.ini e DLLs do SQL Server) fica versionada de propósito, para a equipe
  compartilhar a configuração do PHP. Nunca coloque segredos nela.

## Comandos

```sh
php artisan test           # testes (sempre antes de terminar)
vendor/bin/pint            # formatação do código
php artisan migrate        # aplica migrações
php artisan banco:testar   # confere a conexão com o banco
php artisan banco:documentar      # gera docs/banco-de-dados.md (diagrama e tabelas)
php artisan protheus:sincronizar  # sincroniza os dados do Protheus (centros de custo)
```

## Agentes especialistas (`.claude/agents/`)

- `especialista-portal-oee`: telas, dashboards, gráficos, relatórios, cadastros e tempo real.
- `especialista-sql-server`: tabelas, migrações, consultas, índices, permissões e desempenho no SQL Server.
- `especialista-entra-id`: login, sessão, segredos e segurança da integração com o Entra ID.
- `especialista-dados-oee`: regras de cálculo, agregações e análises de OEE.
- `especialista-custos-producao`: custo por OP e por peça (SD3, SD2, SB2, SB9), custo real × meta, divergências.
- `arquiteto-banco-dados`: estrutura do banco (tabelas, relacionamentos, PK/FK, índices), sugestões de modelagem e
  diagrama do banco (`docs/banco-de-dados.md`).
