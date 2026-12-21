# Versões do aplicativo

## 0.33.0 (build 54)

- NOVO — **Detalhes da SS em qualquer situação**: em "Minhas solicitações" e em "Meus chamados", toque em qualquer SS
  (pendente, aprovada, concluída, rejeitada ou cancelada) para ver os dados, as fotos e vídeos, o histórico e a OS gerada,
  só para leitura. "Meus chamados" agora lista todas as solicitações.
- NOVO — **Concluir OS com data/hora**: ao concluir, o campo "Data/hora da conclusão" vem com agora e aceita uma data no
  passado (nunca no futuro, nem antes da abertura da OS ou do último apontamento).
- NOVO — **Minhas OS: "Todas as OS das minhas áreas executantes"**: mostra todas as OS das áreas em que o mantenedor
  está cadastrado.
- MUDANÇA — **Adicionar mantenedor**: lista os mantenedores de todas as áreas da unidade da OS, com busca por nome ou
  área. "Remover" de quem já apontou (ou está apontando) mostra o motivo.
- MUDANÇA — **Abrir SS**: o campo "Local" passa a "Local (opcional)", com a dica de que não é obrigatório.

## 0.32.1 (build 53)

- CORREÇÃO — **Sessão vencida com o app fechado**: quando o portal recusa o acesso (sessão vencida, desconectada,
  fora do horário ou "Permite mobile" desmarcado), o serviço de alertas encerra a sessão no celular e para de
  consultar o portal. Antes ele voltava a cada 15 minutos com o acesso recusado. Ao abrir o app, aparece o motivo
  na tela de entrada.
- CORREÇÃO — **Baixar a atualização**: o download do APK não é mais recusado por "muitas tentativas" logo depois
  de o app consultar o portal (correção no portal). Quando o portal pede para esperar, o aviso vem em português.

## 0.32.0 (build 52)

- NOVO — **Avaliar SS: "Só salvar as alterações"**, junto de "Aprovar e gerar a OS" e "Cancelar SS" (igual ao portal):
  grava os campos corrigidos (ficam no histórico) e a SS continua aguardando aprovação.
- NOVO — **Abrir SS da Ferramentaria**: "O chamado é para" fixo em Ferramenta / molde (com busca), tipos da
  Ferramentaria (Corretiva, Troca de formação, Andamento), sem o campo Local e o passo "Qual o prazo para entrega?"
  (opcional, nunca uma data que já passou). A aprovação dessas SS continua no portal.

## 0.31.0 (build 51)

- NOVO — **Escalonamento da Manutenção**: o Gestor de Manutenção recebe um alerta quando uma SS fica sem atendimento
  ou uma OS fica sem conclusão além da meta da área, e o Diretor Industrial depois do tempo de "Escalar diretor". O
  alerta toca com o app aberto ou fechado até tocar em **Ciente** (na notificação) ou o chamado ser atendido/concluído.

## 0.30.0 (build 50)

- MUDANÇA — **Alerta de SS só para mantenedor cadastrado e ativo**: o alerta (com o app aberto ou fechado) toca só para
  quem tem cadastro de mantenedor ATIVO e só para as SS da unidade desse cadastro. O sino do portal segue a mesma regra.
- NOVO — **Solicitante no app**: quem é só Solicitante de SS entra em "Meus chamados" — as SS e OS dele e as abertas no
  centro de custo dele (nas unidades em que é Solicitante), com o detalhe da OS — e abre chamados ("Abrir SS").
- MUDANÇA — **Abrir em nome de outra pessoa**: mantenedor com cadastro ativo escolhe o solicitante entre os Solicitantes
  ativos da unidade escolhida (mesmo onde ele mesmo não é Solicitante — aí a escolha é obrigatória). O solicitante
  escolhido recebe as notificações dele normalmente.

## 0.29.0 (build 49)

- MUDANÇA — **Abrir SS: "O chamado é para:"** (a mesma regra do portal): campo próprio, com realce, obrigatório e vazio
  (na Tecnologia já vem "Item do inventário de TI"). Cada unidade com as suas opções — Manutenção: Máquina / Componentes
  da máquina, Ativo / Equipamento na fábrica (não produtivo) e Serviço geral; Ferramentaria: Ferramenta / molde,
  Máquina / Componentes da máquina e Serviço geral; Tecnologia: Item do inventário de TI e Serviço geral (sem máquina e
  sem "Oferece risco à integridade"). Os campos de baixo mudam com a escolha; "Serviço geral" = só local e centro de
  custo; em "Máquina / Componentes" é preciso a máquina ou o componente.
- MUDANÇA — Item de TI aparece como **Tipo + Modelo + "de <responsável>"** ("(está com você)" quando é seu) e a busca
  acha pelo patrimônio, descrição e responsável.
- MUDANÇA — **Cores das situações da OS** iguais às do portal: Aberta vermelho claro, Ag. solicitante roxo claro,
  Ag. avaliação azul e Encerrada marrom.

## 0.28.1 (build 48)

- MUDANÇA — **"Prato light" virou "Opções de prato"**: o cartão do Início mostra o **Prato de hoje** (até as 08:30) e
  avisa que os outros dias da semana são pedidos no portal, módulo Cardápio (cada dia fecha às 08:30 do próprio dia).

## 0.28.0 (build 47)

- MUDANÇA — **Sem exigência da Wi-Fi da fábrica**: o app entra e sincroniza em qualquer conexão (Wi-Fi ou dados
  móveis) e não pede mais a permissão de localização. Quem pode usar o app agora é definido no portal: só os usuários
  com **"Permite mobile"** marcado no cadastro (Segurança › Usuários). Sem a marca, o login é recusado com o aviso e
  quem estava conectado sai na hora em que a marca é tirada.
- MUDANÇA — **Início com visual mais profissional**: topo verde compacto com a saudação e a situação numa faixa
  (online, sincronização, horário liberado); atalhos em grade com ícone, nome e descrição; seções com título fora dos
  cartões e "Ver todas"; números em faixas com divisórias (OEE e OS); Integra com a postagem em destaque e as outras em
  lista; Restaurante com o cardápio em miniatura (toque amplia) e o prato light logo abaixo.

## 0.27.0 (build 46)

- NOVO — **Início com painéis** (conforme o acesso de cada um): **OEE de hoje** da fábrica (medidor + disponibilidade,
  performance e qualidade, máquinas produzindo e paradas, peças), **Ordens de serviço** (na fila, em execução, aguardando,
  SS para avaliar e as 3 mais recentes), **Integra** (últimas postagens com imagem, autor, curtidas e comentários; toque
  abre a postagem) e **Cardápio da semana** (imagem ampliável e o pedido do **prato light** de hoje, até as 10:00). Sem
  rede, mostra os últimos painéis recebidos.
- NOVO — Visual mais corporativo: topo com a foto da pessoa, situação em pílulas (rede, sincronização, horário liberado),
  acesso rápido em ícones (Máquinas, Ordens de serviço, Abrir SS, Meu perfil).
- NOVO — **Meu perfil**: trocar a foto pela câmera ou galeria com **recorte, zoom e girar**; a foto vai para o portal e
  para o **Microsoft 365 (Entra ID)**. Cargo, setor, celular e e-mail de contato editáveis; perfis de acesso; Sair.
- NOVO — **Horário de acesso**: operador e mantenedor só usam o app do início do turno − 2 h até o fim + 2 h (ou o dia
  todo em dia de hora extra no calendário). Passou do horário, a sessão encerra e o login é recusado com o aviso de
  quando libera.

## 0.26.0 (build 45)

- MUDANÇA — Abrir SS: o **Solicitante** só pode ser trocado (abrir em nome de outra pessoa) por quem tem **cadastro de
  mantenedor ativo** na unidade escolhida. Nas outras unidades o campo fica travado com o seu nome e, ao trocar para uma
  delas, volta para você. A lista continua sendo a dos Solicitantes ativos da unidade. É a mesma regra do portal.

## 0.25.0 (build 44)

- NOVO — OS: quadro Estoque (incluir produto com baixa na hora; remover devolve) e Apontamento de horas com "Apontar
  como", Iniciar para o mantenedor escolhido e Lançar horas manualmente.
- NOVO — OS: "Ver imagens (N)" com as fotos e vídeos em tela cheia (zoom, deslizar) e "Ver chat" com as mensagens e o
  histórico, para escrever e anexar foto ou vídeo.
- NOVO — Minhas OS: "Apontar como" e filtros (emitida, situação, responsável).
- CORREÇÃO — Avaliar SS: mostra unidade e área; máquina de outra unidade fica com aviso, sem erro ao aprovar.
- CORREÇÃO — Sugestões do título só da unidade escolhida (e da máquina/local); "Sem componente"; botões de foto e vídeo
  sem quebrar o texto.

## 0.24.0 (build 43)

- **Operador responsável ao informar o apontamento** (campo opcional): ao escolher o **motivo da parada**, ao **trocar a
  OP da máquina** e ao **alterar a OP de um apontamento** (detalhe do apontamento real), a janela ganha o campo
  **Operador responsável (opcional)**. Em branco fica "Automático" — vale o operador responsável do turno, como antes.
  Tocando em **Escolher**, abre a mesma lista com busca do "Trocar operador"; o **X** (ou "Automático") limpa a escolha.
- Com um operador escolhido, o apontamento fica com ele e, se ainda estiver em andamento, ele passa a ser o operador
  responsável da máquina até o fim do turno. No detalhe do apontamento, a janela mostra o operador que o apontamento já
  tem ("No apontamento: Fulano"); o campo começa vazio e só muda o operador se for escolhido outro.
- Operador que não pode responder pela máquina: o portal recusa e a janela mostra o motivo, como nas outras ações.
- Publicada automaticamente no portal como atualização obrigatória.

## 0.23.0 (build 42)

- **Operador responsável da máquina**: na tela da máquina, logo abaixo da situação, o cartão **Operador responsável**
  mostra quem responde pela máquina no turno, desde quando e até quando ("desde 06:02 · até 14:00, fim do turno") e
  como assumiu ("Assumiu ao apontar" ou "Indicado por Fulano"). A OP começa sem operador: quem fizer o primeiro
  apontamento (ou alteração) assume; no fim do turno a máquina volta a ficar sem responsável ("Sem operador
  responsável — quem apontar primeiro assume").
- **Trocar operador** (para quem o portal permite): lista dos operadores com busca, atalho **Eu assumo** e **Deixar sem
  responsável** (com confirmação). Precisa da rede da fábrica, como as outras ações da máquina.
- A lista de máquinas mostra o operador responsável de cada uma; os apontamentos reais mostram o operador gravado neles
  (na lista da tela da máquina e no detalhe do apontamento, "Operador responsável").
- Publicada automaticamente no portal como atualização obrigatória.

## 0.22.0 (build 41)

- **Minhas OS — Apontar como e filtros** (a mesma regra da página "Apontar horas" do portal): no topo da aba, o
  mantenedor escolhido (padrão "Eu"; quem aprova OS escolhe outro mantenedor ativo das mesmas áreas), com a jornada e as
  horas de hoje dele; a lista passa a ser a dele. Filtros: emitida de/até, situação (Aberta, Em execução, Aguardando
  material, Aguardando solicitante) e responsável (Todas, Só as minhas, Sem responsável, Compartilhadas), com "N OS
  encontradas". Os cartões mostram a data de emissão e os mantenedores. Com outro mantenedor escolhido, o detalhe da OS
  mostra "Iniciar apontamento para Fulano" (o "lançado por" fica com quem está no celular).
- **Abrir SS e Avaliar SS — componente**: a opção padrão do campo Componente passa a ser só **"Sem componente"** (antes
  "Sem componente (máquina geral)"), igual ao portal.

## 0.21.0 (build 40)

- **Abrir SS — local**: na etapa "Onde", o campo **Local** (sala, banheiro, escritório…, cadastro do portal em Ordens
  de serviço › Locais) lista os locais ativos da unidade e os de "Todas" (código — nome, com tipo e edificação); padrão
  "Sem local específico". Vale em todas as unidades, sozinho (ex.: descarga do banheiro) ou junto da máquina, do ativo,
  da ferramenta ou do item de TI. Com local, o centro de custo sugerido é o dele quando não vem da máquina, do ativo ou
  do item de TI (pode trocar). Na aprovação, o local vai para a OS.
- **Avaliar SS**: mostra e mantém o local da SS (pode trocar ou tirar). Aparelhos com a versão anterior não enviam o
  campo e o portal mantém o local que a SS já tinha.

## 0.20.0 (build 39)

- **Abrir SS — componente**: na etapa "Onde", com "Máquina / equipamento", o campo **Componente** lista todos os
  componentes ativos da unidade (com onde cada um está hoje: "hoje em …" ou "avulso"), com ou sem a máquina
  escolhida; padrão "Sem componente (máquina geral)". Na aprovação, o componente entra no quadro "Componentes" da OS.
  "Avaliar SS" mostra e mantém o componente da SS (pode trocar ou tirar).
- **OS — Aguardando solicitante**: a OS em execução ganha a ação **Aguardando solicitante** (campo opcional com o que
  se espera dele), junto de "Aguardando material"; a OS nessa situação tem **Retomar execução**. O solicitante é avisado
  no sino do portal e, quando responde na conversa da OS, ela volta sozinha para "Em execução".

## 0.19.2 (build 38)

- **Apontar perdas — defeito da lista**: no lugar da observação digitada, o operador escolhe o **defeito** numa
  lista fixa (a mesma do portal): Falha, Cor, Rebarba, Pinta, Mancha, Umidade, Quebrada, Rechupe, Empenamento, Marca
  de extrator, Sujeira, Riscos, Queimada, Marca de trinca, Marca d'água e Dispersão do material. É obrigatório; a
  lista de perdas mostra o defeito de cada uma. As perdas antigas ficam sem defeito (com a observação de antes).
  O portal passa a exigir o defeito: os aparelhos com a versão anterior não conseguem apontar perda até atualizar.

## 0.19.1 (build 37)

- **Apontar consumo — editar**: no Histórico, **Editar** abre o apontamento na primeira aba (que vira "Editar") já
  preenchido; as quantidades salvas substituem as gravadas (produto deixado em branco sai do apontamento). Turno, data
  e responsável não mudam; a lista mostra "Editado por Fulano". API: `POST /api/app/consumos/{id}/editar`.
- **Envio ao Protheus sai do app**: agora é **aprovado no portal**, na tela da OP (aba Consumo manual). Cada apontamento
  mostra a situação: **Pendente** (pode editar e excluir) ou **Aprovado** (travado, com quem aprovou).
- **Encerrar apontamento de horas com outro mantenedor apontando junto**: antes, responder "Sim, concluir" com outro
  mantenedor ainda apontando fazia o portal recusar tudo, e o encerramento ficava preso no celular. Agora o SEU
  apontamento é sempre encerrado; só a OS continua aberta, com o aviso do que falta (ex.: "Pedro ainda está com o
  apontamento aberto"). O painel de encerrar explica isso.

## 0.19.0 (build 36)

- **Apontar consumo** (novo; substitui o papel "Requisição de Material"): botão na tela da máquina, no cartão da OP.
  A tela já vem com os **produtos do empenho da OP atual da máquina** (SD4; sem mão de obra) — o operador só digita
  as quantidades em kg de cada produto:
  - **Consumo do turno**: Material, Master, Aditivo e Moído;
  - **Saídas**: Descarte, Moído e Sobra final;
  - **Observação** (opcional).
  Responsável (quem está logado), data/hora (agora) e **turno** (o da máquina no horário, como nas perdas) são
  preenchidos sozinhos. Abas **Apontar · Resumo · Histórico**: o resumo mostra, por produto, (1º turno + 2º turno) −
  descarte − moído − sobra final = consumo líquido; o histórico lista os apontamentos da máquina na OP e permite
  **excluir** (não apaga: fica riscado com "Excluído por Fulano" e sai do resumo). O botão **Enviar resumo para o
  Protheus** aparece desabilitado ("em breve"). APIs: `GET|POST /api/app/maquinas/{id}/consumos`,
  `DELETE /api/app/consumos/{id}`.
- **Tela inicial nova**: topo com a marca OEE Alumbra, saudação pela hora ("Bom dia, Maria") e a data por extenso;
  rede e sincronização lado a lado em ladrilhos coloridos (verde = ok, âmbar = atenção, vermelho = bloqueado);
  funções em cartões maiores com o ícone no quadrado verde do topo e as pendências das OS em destaque âmbar.

## 0.18.0 (build 35)

- **Avaliar SS** (os mesmos passos do detalhe da SS no portal): na lista de solicitações o botão agora é
  **Visualizar** e abre a SS com todos os campos que o portal deixa alterar (unidade, área executante, máquina/ativo/
  ferramenta/item de TI, centro de custo, título, tipo, prioridade, máquina parada, risco, descrição — as mesmas
  regras da abertura), as **fotos e vídeos** da abertura (toque abre em tela cheia; o vídeo é baixado e toca no
  celular), quem mais vai atender e uma observação. **Aprovar e gerar a OS** (você entra como principal; os campos
  alterados vão para o histórico, como no portal) ou **Cancelar SS** (rejeita com o motivo, que vai para o
  solicitante). APIs: `GET /api/app/os/solicitacoes/{id}/revisao`, `POST .../aprovar`, `GET .../solicitacoes/anexos/{id}`.
- **Alerta de SS nova**: continua tocando igual, mas o botão **Assumir** virou **Visualizar** — abre a tela acima; o
  som e o aviso param enquanto você está avaliando. A notificação diz "toque para ver e avaliar".
- **Concluir a OS com vários mantenedores** (regra do portal e do app): só conclui sem apontamento aberto de outro
  mantenedor e, com dois ou mais na OS, com TODOS tendo apontado. O detalhe da OS e a tela do cronômetro mostram o
  que falta ("Pedro ainda está com o apontamento aberto…").
- **Remover mantenedor**: no detalhe da OS e na tela do cronômetro, "Remover" ao lado de quem ainda não apontou horas.
- **Tela do cronômetro**: o cartão "Mantenedores da OS" permite **incluir outro mantenedor** sem encerrar o apontamento.

## 0.17.1 (build 34)

- **Previsão de término da OP**: no cartão da OP da tela da máquina e em "Detalhes da OP", "Termina em ~2 dias e 5 h"
  com o dia e a hora ("qui 03/12 às 08:40"). Calculada pelo portal, a mesma das telas: falta produzir (quantidade
  da OP − o maior entre o apontado no Protheus e a Contagem IoT) ÷ meta em pç/min da OP, só nos turnos e dias de
  trabalho da máquina que está com a OP. OP sem máquina, sem meta ou sem turnos: "Prazo para terminar:
  indeterminado", com o motivo. Campo `previsao_termino` da OP nas APIs.

## 0.17.0 (build 33)

- **Abrir SS refeito**: o MESMO formulário do portal, em etapas (Quem pede e para quem → Onde → O que precisa →
  Conte o problema → Fotos e vídeos), com as mesmas regras e listas da API (`GET /api/app/os/formulario`).
  - Todo campo de lista é um **combo com busca** em tela cheia (cada palavra em qualquer parte, sem acento).
  - **Unidade**: só as em que o usuário é Solicitante; com uma só, já vem escolhida e o campo some. **Área
    executante**: a mesma coisa (uma só = escolhida e escondida).
  - **Solicitante** (novo): vem com quem está logado; dá para trocar por outro Solicitante da unidade, buscando por
    nome ou e-mail, com **foto de perfil** (ou iniciais) — `GET /api/app/os/solicitantes` e `.../usuarios/{id}/foto`.
    O portal confere se a pessoa é Solicitante da unidade e registra no histórico "Aberta por X em nome de Y".
  - **O chamado é para**: máquina/equipamento, ativo (não produtivo), ferramenta/molde ou inventário de TI — cada um
    só nas unidades que aceitam, como no portal. Centro de custo travado quando vem da máquina; sugerido pelo ativo,
    pelo item de TI ou pelo solicitante.
  - **Máquina parada** e **Oferece risco à integridade**, tipo, prioridade e sugestões de título, como no portal.
  - **Fotos e vídeos** (até 8): câmera (foto e vídeo de até 45 s) ou galeria. Compactados no celular: fotos com lado
    maior 1600 px (JPEG), vídeos recompactados para 720p (Media3 Transformer); mostra o tamanho e o limite. Vão
    junto com a SS (multipart, com barra de progresso) e, quando a SS é aprovada, aparecem nas **interações da OS** e
    no histórico.
  - Ao tocar em Enviar, cada campo que falta fica em vermelho, como no portal.

## 0.16.2 (build 32)

- Abrir SS: novo campo **Centro de custo (obrigatório)**, como no portal. Com máquina escolhida, vem do cadastro dela
  (travado); sem máquina (ou máquina sem CC), busca por código ou nome na lista e já sugere o do cadastro do usuário.
  Antes o servidor exigia o centro de custo mas a tela não tinha onde informá-lo. A API `GET /api/app/os/formulario`
  passou a trazer `centros_custo` e o `centro_custo` de cada máquina; `POST` envia `centro_custo`.

## 0.16.1 (build 31)

- OS preventiva: o detalhe mostra de qual **preventiva** (plano da PAMP) a OS veio, e o checklist é sempre o
  cadastrado naquele plano — itens incluídos no plano depois da OS gerada também aparecem enquanto ela está aberta (o
  portal copia os que faltam ao abrir a OS; nada já respondido muda).
- Preventiva sem checklist: aviso explicando o motivo (OS aberta por solicitação, sem plano; ou plano sem itens), no
  detalhe e na tela do cronômetro.

## 0.16.0 (build 30)

- Ordens de serviço, OS **preventiva**: o **checklist** do plano aparece no detalhe da OS e na tela travada do
  cronômetro (durante o apontamento). Cada item tem OK / Não OK / N/A e uma observação; "Salvar checklist" envia só os
  itens alterados (`POST /api/app/os/ordens/{id}/checklist`). O contador "X de Y" mostra o que falta: concluir a OS
  continua exigindo todos os itens respondidos (a mesma regra do portal).
- Em todas as OS abertas: seção **Mantenedores** (o principal marcado) e botão **"Adicionar mantenedor"**, que lista os
  mantenedores ativos da área executante da OS que ainda não estão nela. O escolhido passa a ver a OS em "Minhas OS"
  (`POST /api/app/os/ordens/{id}/mantenedores`); o histórico da OS registra quem incluiu.

## 0.15.0 (build 29)

- Tela da máquina, máquina **PARADA**: botão **"Trocar motivo"** (ou toque no motivo) no primeiro cartão. Depois da
  confirmação, a parada atual é encerrada agora (o tempo até aqui fica com o motivo anterior), começa uma nova parada
  98 "sem motivo" e o app já abre a escolha do motivo — dá para corrigir ou dividir a parada. Não aparece (e o portal
  recusa) quando o IoT está apontando produção normal. Essa parada aberta pelo operador pede o motivo sem o alarme.
- Tablet ou celular deitado: o primeiro cartão mostra, ao lado do termômetro do OEE, as barras de **Disponibilidade,
  Performance e Qualidade** com os percentuais (verde ≥ 85%, amarela ≥ 60%, vermelha abaixo).

## 0.14.2 (build 28)

- Perdas: cada perda da lista mostra o **turno** em que foi lançada ("T1", "T2", "T3" ou "fora de turno"). O turno
  é definido pelo portal pelo horário do lançamento (não se escolhe no app); a tela de apontar informa
  "Turno: definido pelo horário do lançamento".
- Máquinas com até 3 turnos por dia: o rótulo do período da linha do tempo ("T1 06:00–12:00 · T2 13:00–18:00 …")
  quebra em duas linhas sem cortar.

## 0.14.1 (build 27)

- Tela da máquina: **termômetro do OEE** no canto direito do primeiro cartão (o de Produzindo/Parada) — medidor
  circular com o % no meio, cor pelo nível do portal (bom ≥ 85% verde, médio ≥ 60% amarelo, ruim vermelho) e
  embaixo "D · P · Q". É o OEE (IoT) do turno de hoje (D × P × Q, com as perdas apontadas). Sem meta na OP: anel
  vazio com "—" e "sem meta".

## 0.14.0 (build 26)

- **Apontamento de perdas** (botão "Apontar perdas" no cartão da OP, na tela da máquina; perfil Operador, permissão
  "Perdas da OP"), com a mesma regra da aba da OP no portal:
  - resumo da OP: total de perdas em peças e kg, % da quantidade da OP e o PU (peso de 1 peça, B1_PESO);
  - calculadora pelo PU: digite a quantidade OU o peso e o outro é calculado na hora, com a conta embaixo
    ("40 pç × 0,0125 kg = 0,5 kg"); produto sem PU = só a quantidade (peso desabilitado, com aviso);
  - dia da perda em três botões (hoje, ontem, anteontem; nunca no futuro), observação opcional e a máquina da tela;
  - confirmação antes de gravar e antes de excluir;
  - lista das perdas da OP (mais recentes primeiro), com quem apontou, se foi pelo app ou pelo portal; as excluídas
    ficam riscadas com "Excluído por Fulano" e saem do total.
- Gravar e excluir precisam da rede da fábrica (a tela avisa).

## 0.13.2 (build 25)

- Produção do turno (tela da máquina): a meta agora é a de **cada hora**, mandada pelo portal (mesma regra da
  Produção por hora): segue a OP que a máquina tinha em cada momento — trocar a OP no meio da hora divide a meta
  daquela hora entre as duas OPs e só muda dali para frente; as horas que passaram não mudam.
  - traço tracejado da meta sobre cada barra (hora sem meta = sem traço) e "meta do turno" na legenda;
  - cor de cada barra pelo nível do portal (≥ 90% verde, ≥ 50% amarela, abaixo vermelha; na hora atual, a meta só
    até agora);
  - "% da meta até agora" = peças das horas com meta ÷ soma das metas até agora.
- Com o portal antigo (sem a meta por hora), o gráfico continua como na 0.12.5.

## 0.13.1 (build 24)

- Máquinas › tela da máquina: tocar num **apontamento real** abre o detalhe dele — legenda, dia, início, fim e
  duração; ordem de produção (número, produto, situação); produção do IoT (peças, ciclos, cavidades, ciclo médio);
  origem (IoT ou manual), quem apontou e quem alterou, com horário, referência e observação.
- O operador pode alterar **só a ordem de produção** do apontamento (busca ou código de barras; só OPs abertas) e, ao
  salvar, volta para a tela da máquina. Mesma regra da Timeline do portal: no apontamento mais recente a máquina passa
  para a OP nova; num antigo, só o apontamento muda. Peças e cavidades são refeitas pela OP nova.

## 0.13.0 (build 23)

- **Atualização pelo portal**: o app pergunta ao portal se há versão nova (ao abrir, ao sincronizar e a cada 30 min com
  o app aberto). Havendo, aparece o cartão "Atualização disponível" na tela inicial; "Atualizar agora" baixa o APK
  pelo portal (com o login do app, barra de progresso e conferência do SHA-256) e abre o instalador do Android — o
  usuário toca em **Instalar** (o Android não deixa instalar sem essa confirmação). Na primeira vez o Android pede
  "Permitir desta fonte" para o OEE Alumbra; ao voltar, a atualização continua sozinha.
- Versão marcada como **obrigatória** no portal: o app mostra só a tela "Atualize o aplicativo" até atualizar
  (o cronômetro de apontamento de horas em andamento continua tendo prioridade).
- As versões são publicadas em Segurança › Aplicativo, no portal (Administrador de Tecnologia).

## 0.12.5 (build 22)

- Produção do turno (tela da máquina), com a meta da OP (pç/min, do portal):
  - **% da meta até agora**: peças do turno ÷ (meta × minutos já passados do turno), com as peças e a meta até agora;
  - barras de peças por hora pela meta da hora (na hora atual, só até agora): **≥ 90% verde, ≥ 50% amarela, abaixo
    vermelha** (mesma regra da Produção por hora do portal); sem meta, a cor de antes;
  - aviso **"Molde … com X/Y cavidades e abaixo da meta: indicar para conserto"** quando o portal manda
    `molde_conserto` (cavidades desativadas e pç/min abaixo da meta).

## 0.12.4 (build 21)

- Máquinas rápidas (mais de uma peça por segundo): o ciclo médio aparece com milissegundos ("Ciclo 0,040 s"; acima de
  10 s, "32,0 s"), pelo `ciclo_medio_texto` do portal. Peças por minuto, meta e peças no turno com separador de milhar
  ("12.000,0 pç/min"); números grandes usam letra um pouco menor para não quebrar o cartão de produção.

## 0.12.3 (build 20)

- As peças do IoT passam a se chamar **Contagem IoT** em todo o app (cartão da OP na tela da máquina e Detalhes da
  OP), um campo a mais da OP. "Quantidade" (C2_QUANT) e "Produzido" (Protheus) continuam como vêm do Protheus,
  separados.

## 0.12.2 (build 19)

- Detalhes da OP › OP: cartão em destaque **Contagem IoT** — peças contadas pelo IoT na OP (as mesmas da Produção por
  hora), % da quantidade da OP com barra, peças de hoje, horário da última contagem e, com mais de uma máquina, as
  peças de cada máquina.

## 0.12.1 (build 18)

- Detalhes da OP › Engenharia: a estrutura do produto mostra a **vigência** (ex.: "Vigência: 15/03/2026 até
  31/12/2026", "sem limite") ao lado da revisão, e cada componente com data mostra a dele ("Vale de … até …").

## 0.12.0 (build 17)

- Máquinas: botão **Detalhes da OP** no cartão da OP (tela da máquina). Abre a OP em abas, com os mesmos dados da tela
  da OP no portal:
  - **OP**: situação, produzido × quantidade, quantidade real (IoT), datas, roteiro, revisão, armazém, centro de custo
    e custo por peça (simulado, meta, Protheus, divergência) com o consumo por componente;
  - **Kardex**: produções, baixas, devoluções e notas, do mais recente para o mais antigo (até 400);
  - **Empenhos**: empenhado, baixado, saldo e % atendido de cada componente;
  - **Engenharia**: estrutura padrão (por peça, necessidade, empenhado, diferença) e roteiro (máquina, molde e
    cavidades, tempos padrão).
- Sem rede, os detalhes da OP abrem com o último dado guardado no celular.

## 0.11.0 (build 16)

- Máquinas: novo cartão "Produção do turno" na tela da máquina, abaixo da linha do tempo — peças por minuto agora
  (em destaque), total de peças do turno, ciclo médio e cavidades, e gráfico de barras de peças por hora do turno
  (hora atual destacada). Quando o portal mandar a meta (pç/min), aparece a linha tracejada da meta por hora.
- Resumo da OP mostra a "Quantidade real (IoT)" e cada apontamento mostra as peças contadas.
- Sem rede ao abrir a máquina: mostra o último dado guardado no celular (apagado ao sair ou perder o acesso).

## 0.10.0 (build 15)
- **Acesso por perfil** (o app e a API do portal conferem igual):
  - **Máquinas**: só quem tem o perfil **Operador** no login;
  - **Ordens de serviço**: só quem tem um perfil de **Mantenedor** (de Produção, Tecnologia ou Ferramentaria).
- **Máquinas não alertam com o app fechado**: o alerta de parada sem motivo e de OP pendente só acontece com a tela
  daquela máquina aberta (como já fazia). O serviço em segundo plano fica só para as SS dos mantenedores (e só é
  ligado para eles); o cartão "Alarme com a tela apagada" aparece só para mantenedores.

## 0.9.0 (build 14)
- **Trocar OP** (tela da máquina): depois de escolher e confirmar a OP, o app pergunta como lançar —
  **"Trocar no apontamento atual"** (todo o apontamento em andamento passa para a OP nova) ou **"Novo apontamento a
  partir de agora"** (encerra o atual com a OP anterior até agora e começa outro na mesma legenda com a OP nova).
  Máquina sem OP (janela obrigatória) grava direto no apontamento atual. Mesma regra da Timeline do portal
  (`App\Services\TrocaOpMaquina`).

## 0.8.1 (build 13)
- Correção (portal): **Recusar** não funcionava no servidor — usava `insertOrIgnore`, que o SQL Server não tem (erro
  no portal). Agora confere e grava; o teste falha se voltar a usar "insert or ignore".
- Alarme com a **tela apagada e o app fechado** mais firme:
  - a vigia não morre com uma resposta inesperada do portal;
  - "despertador" do Android (a cada ~15 min, mesmo em economia) religa o serviço se o sistema o matar; o app
    também religa ao abrir;
  - cartão **"Alarme com a tela apagada"** na tela inicial: mostra o que falta liberar (notificações, fora da economia
    de bateria, tela cheia sobre o bloqueio, volume de alarme) e abre o ajuste de cada item;
  - botão **"Testar com a tela apagada"**: toca um alarme de teste 15 s depois (dá tempo de apagar a tela).

## 0.8.0 (build 12)
- **Alerta de SS**: a CADA toque o app confere no portal se a SS ainda está pendente para quem está tocando
  (`GET /api/app/os/alerta`, consulta leve). Se outro mantenedor assumiu, para de tocar na hora — com o app aberto ou
  fechado.
- Botão **Recusar** no alerta: só aquela SS deixa de tocar para quem recusou (as próximas SS tocam normalmente); a SS
  continua pendente para os outros e na lista dele, marcada "Você recusou" (ele ainda pode assumir). O histórico da SS
  registra **"SS não aceita por <nome> (aplicativo)"**. Portal: tabela nova `os_recusas_aplicativo`.

## 0.7.0 (build 11)
- **Máquinas**: com a máquina **parada** e uma SS aberta pelo apontamento de uma legenda que "abre SS", a lista e a
  tela da máquina mostram o **número da SS (ou da OS, depois de aprovada) e a situação dela** (aguardando análise,
  aberta, em execução, concluída…), para o operador acompanhar o desfecho. Some quando a máquina volta a produzir.
- Portal: a SS aberta pela legenda tem como solicitante o **usuário logado** que apontou (no app ou no portal).

## 0.6.1 (build 10)
- Correção (portal): encerrar o apontamento de horas respondia **403** no servidor. No SQL Server os ids chegam como
  texto e a conferência "o apontamento é deste mantenedor?" comparava texto com número. O mesmo cuidado foi aplicado
  ao "meu apontamento" da OS e à troca de OP da máquina. Teste novo simula os ids em texto.
- App: mostra a mensagem que o portal devolve (antes só "erro 403") e, se o portal recusar o encerramento, oferece
  "Desfazer o encerramento e voltar ao cronômetro" para não ficar preso na tela travada.

## 0.6.0 (build 9)
- **Alertas com o app fechado e a tela desligada**: serviço em primeiro plano (notificação fixa "OEE Alumbra")
  que consulta o portal a cada 20 s, mantendo CPU e Wi-Fi ligados:
  - mantenedor/aprovador: SS esperando alguém assumir — toca até o primeiro assumir; **SS de máquina parada** toca
    o alarme forte, acende a tela e abre o app por cima da tela de bloqueio;
  - operador: **parada sem motivo (98)** da máquina que ficou aberta no app.
  - Notificação com "Silenciar 3 min"; volta a vigiar sozinho quando o celular é religado.
- Na primeira vez o app pede: permitir notificações, ficar fora da economia de bateria e (Android 14+) abrir em tela
  cheia sobre o bloqueio.

## 0.5.1 (build 8)
- Correção: em aparelhos com Android mais antigo o app dizia "Portal sem resposta" mesmo com o portal abrindo no
  Chrome. O certificado do portal (Sectigo) termina na raiz "Sectigo Public Server Authentication Root R46", que esses
  Androids não têm de fábrica (o Chrome tem a lista própria). O app agora confia nessa raiz só para alumbra.com.br
  (`res/raw/sectigo_root_r46.pem` + `res/xml/network_security_config.xml`).
- Quando o portal não responde, o app mostra o motivo (certificado, DNS, tempo esgotado, conexão recusada).

## 0.5.0 (build 7)
- Função **Ordens de serviço** (mantenedor):
  - **Solicitações**: SS aguardando um mantenedor; **Assumir** = aprovar a SS e ficar como mantenedor principal da OS
    (o primeiro que assume leva; os outros veem "já assumida por …"). Também mostra as SS que o usuário abriu.
  - **Alerta de SS nova**: aviso no topo e toque em todos os mantenedores da área até alguém assumir; **vermelho e
    mais insistente** quando a máquina está parada; "Silenciar 3 min". (Por enquanto com o app aberto.)
  - **Abrir SS** (quem tem o perfil Solicitante): área executante, máquina da área, tipo, prioridade, máquina parada.
  - **Minhas OS** → detalhe com setor, centro de custo, solicitante, apontamentos; aguardando material / retomar /
    concluir.
  - **Apontamento com cronômetro**: ao iniciar, o app TRAVA na tela do cronômetro (voltar não sai) mostrando a OS, o
    setor, o centro de custo e o solicitante; só o botão deslizante **Encerrar apontamento** libera, pedindo o que foi
    feito, se conclui a OS e se a máquina estava/está parada. Sem rede, o fim fica guardado e é reenviado.
  - **Avaliar**: OS concluídas pelo mantenedor; o solicitante vê o resumo (pedido e o que foi feito), dá a nota
    (Excelente / Boa / Ruim — Ruim devolve a OS) e **assina com o dedo**.
- Tela da máquina: depois de 1 min sem toque a tela **escurece** (economia de bateria e menos calor); toque acende,
  e qualquer alerta (parada sem motivo, máquina sem OP) volta ao brilho total.

## 0.4.1 (build 6)
- Tela da máquina mostra só **HOJE** e só **dentro do turno da máquina** (horário de início e fim do dia de hoje na
  jornada do cadastro da máquina): a barra vai do início ao fim do turno, com a marca de "agora", e a lista traz só
  os apontamentos do turno de hoje. Sem jornada para hoje (ou fora do calendário), usa o padrão da Timeline do
  portal (01:00 às 23:59).

## 0.4.0 (build 5)
- Função **Máquinas** (operador):
  - lista das máquinas ATIVAS com IoT ATIVO (as que pedem ação primeiro), com busca, situação, legenda atual e OP;
    atualiza a cada 30 s;
  - tela da máquina sempre acesa, atualizada a cada 10 s: situação, barra das últimas 24 h com as cores das
    legendas, OP (produto e quantidade produzida), molde com cavidades ativas, roteiro (operação desta máquina em
    destaque) e os apontamentos reais das últimas 24 h;
  - apontamento com legenda **98 (sem motivo)**: faixa piscando, apito + vibração a cada 3 s e janela obrigatória
    para escolher o motivo (só legendas do tipo parada); troca a legenda só daquele apontamento;
  - máquina **sem OP**: faixa piscando, aviso sonoro e janela obrigatória para escolher a OP (só OPs abertas), por
    busca ou **leitura do código de barras**;
  - botão **Trocar OP** (produção mudou) e **Alterar cavidades ativas** do molde (0 até as cavidades do Protheus).

## 0.3.1 (build 4)
- Correção: o nome da rede da fábrica é `Wlan_alumbra` (com W maiúsculo). A comparação agora ignora maiúsculas e
  minúsculas, então o app reconhece a rede.

## 0.3.0 (build 3)
- Visual novo, mais limpo e amigável, no verde do portal (tema claro e escuro):
  - entrada com o logo no topo em degradê e um cartão com a situação da rede Wi-Fi e do portal (ícone, selo
    colorido e explicação), avisos coloridos e botão grande "Entrar pelo portal";
  - tela principal com as iniciais, o nome e os perfis no topo, cartão da sincronização ("há 5 min", rede, botão
    "Sincronizar agora" e aviso de bloqueio) e atalhos grandes para Máquinas e Ordens de serviço;
  - botões de 48–56 dp, bons para o chão de fábrica; ícones claros na barra de status.
- Capturas das telas sem celular (Paparazzi) em `android/app/src/test/snapshots/images/`.

## 0.2.0 (build 2)
- Login pelo portal: "Entrar pelo portal" abre o navegador do celular em /app/entrar; o portal entra pelo Entra ID
  (sempre pede a conta e a senha, porque o celular é compartilhado) e devolve um código de uso único ao app, que o
  troca por um token. Recusa quem nunca entrou no portal pelo computador e quem não tem acesso liberado.
- Só entra e sincroniza na rede `wlan_alumbra`.
- Tela principal com o nome, os perfis e os menus conforme as permissões do portal (Máquinas; Ordens de serviço — as
  telas chegam nas próximas versões).
- Bloqueio depois de 48 h sem sincronizar (ou se o relógio do celular voltar para trás); botão "Sincronizar agora".
- "Sair" apaga a sessão do celular e revoga o token no portal.

## 0.1.0 (build 1)
- Primeira versão para testar a instalação: tela inicial com o tema do portal, versão do app, verificação da rede
  Wi-Fi da fábrica (`wlan_alumbra`) e se o portal responde. O botão de entrar ainda está desativado.
