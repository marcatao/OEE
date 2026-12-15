# Site público — documento "Projeto site novo – reestruturação TI Alumbra" (dez/2026)

Situação de cada ponto do documento depois dos ajustes de 14/12/2026 e o que ainda falta. Quando um material chegar,
risque a pendência e avise na conversa "Website".

## O que já foi corrigido

| Ponto do documento | O que foi feito |
|---|---|
| Site lento | As imagens das páginas escondidas e as que ficam abaixo da tela só carregam quando aparecem (a página inicial caiu de 3,3 MB para 1,7 MB). As imagens mais pesadas foram recomprimidas: as PNG/JPG de 240 a 780 KB viraram WebP de 14 a 145 KB, e as fotos do ECO e das folhas ficaram com uns 40% a menos. O css e o js saem com a versão do arquivo (`?v=`) e ficam 7 dias no navegador. |
| Banner principal maior e de ponta a ponta | O carrossel ocupa a largura inteira da tela (sem margem nas laterais) e ficou mais alto: até 46% da largura, sem passar da altura da tela. O produto recortado também aparece maior. |
| Filtros por linha no menu (como na Alumbra Store) | O "Menu" ganhou o bloco "Produtos por linha": cada categoria com todas as linhas dela. No computador fica tudo aberto; no celular, cada categoria abre e fecha. Linha nova no catálogo entra no menu sozinha. |
| Página do produto muito pequena | A janela do produto passou de 500 px para até 1180 px, com a galeria à esquerda e as informações à direita. A página própria de cada linha (`/produtos/<linha>/`) segue o mesmo desenho, e a lista de produtos ganhou imagens maiores. |
| Área de lançamentos | Seção "Lançamentos" na página inicial, logo abaixo do banner: Siena Matte, Murano, EV Charger e Vivax. |
| Contato com perfil + base de leads | Campo obrigatório "Você é" com as 6 opções do documento. Toda mensagem fica gravada na tabela `site_contatos` (perfil, nome, e-mail, telefone, cidade, assunto, mensagem, página de origem, data). **Antes, o formulário não enviava nada**: sem o endereço de envio configurado, ele respondia "envio ainda não está configurado". |
| Busca por nome, código e referência | A busca procura por nome, categoria, descrição e assunto, sem se importar com acentos. Agora também procura pela referência (Ref.) e pelo código de barras de 417 itens do Catálogo Geral 2026. Com 3 ou mais dígitos, mostra o item e abre o catálogo na página dele. |
| Testar em celulares e tablets | Testado em iPhone 13, Galaxy S9+, iPad Mini e iPad Pro (10 páginas cada): nenhuma página rola para o lado e não há erro de JavaScript. Corrigido: no tablet em pé (761–1020 px) não havia botão de busca no topo. |
| SEO, URLs e redirecionamentos | Conferidos: as 102 páginas estão no `sitemap.xml`, cada uma com endereço canônico, título, descrição e dados de compartilhamento. O `robots.txt` está certo e os 77 endereços antigos redirecionam (301). |
| Botão "Ver todos os produtos" (15/12/2026) | Na página inicial, ficou centralizado, verde da marca e com seta que anda ao passar o mouse. |
| Ícone do LinkedIn no lugar do ícone do site | Trocado no rodapé e nos dados para o Google (`sameAs`): https://www.linkedin.com/company/alumbra-br/ |

## Pendências que dependem do Marketing (imagens e arquivos)

### 1. Banners por linha (carrossel da página inicial)
Há dois formatos de banner. Mande um ou outro para cada linha.

- **Foto ambientada (ocupa o banner todo)**
  - Computador: **2400 × 1100 px**.
  - Celular: **1500 × 1125 px** (4:3), num arquivo separado.
  - Deixe os **45% da esquerda livres** para o título e os botões, e ponha o produto à direita.
  - O assunto principal deve ficar longe das bordas, porque a imagem é cortada conforme o tamanho da tela.
  - No celular, mantenha o produto no centro.
  - **Sem texto escrito na imagem**: o título, a descrição e os botões são do site.
  - Formato WebP ou JPG, até uns 350 KB (computador) e 150 KB (celular).
- **Produto recortado (fundo colorido é do site)**
  - PNG ou WebP com **fundo transparente**, com **1800 px no lado maior**: produto deitado 1800 × 1300 px; produto em pé 1200 × 1800 px.
  - Corte rente ao produto, sem margem transparente sobrando.
  - Os recortes de hoje têm 1200 px e ficam um pouco borrados no banner novo, que é maior, em telas de alta resolução.

### 2. Fotos de produto em vários ângulos (galeria da página do produto)
- **1600 × 1200 px (4:3)**, fundo branco liso ou transparente, produto centralizado com uns 8% de margem.
- **3 a 6 fotos por linha**: frente, 45°, lateral, detalhe (tecla, textura, borne), ambientada e as cores disponíveis.
- As fotos de hoje têm 900 × 666 px. Na janela maior elas ficam pequenas ou borradas.

### 3. Fichas técnicas, manuais e catálogos por linha
- PDFs com o nome da linha (ex.: `ficha-tecnica-murano.pdf`) e uma lista dizendo a que linha cada um pertence.
- Os arquivos vão para a pasta de arquivos do site (`D:\Alumbra\arquivos`, publicada em `/arquivos/`), e a TI liga cada um à linha.

### 4. ~~Selos de garantia atualizados~~ — **feito em 15/12/2026**
- O Marketing mandou as artes oficiais, que estão em `public/img/selos/`: 1 ano, 2 anos, 2 anos para canaletas, 5 anos,
  5 anos com eletrônicos 1 ano, proteção UV, antichama e IP40.
- A regra de cada linha está em `SELOS_REGRA`, no `public/js/04-extras.js`:
  - **5 anos, eletrônicos 1 ano:** Murano, Siena Matte, Inova Pro Class, Gracia Fácil, Módulos Gracia e Gracia Maxx,
    Gracia, Gracia Maxx, Módulos Pro, Inova Pro, Bliss Pro, Bianco Pro, Pro Fácil, Móvel Pro, VDI, Siena, Bari, Smart
    Tec e Plugues e adaptadores;
  - **Proteção UV:** as mesmas, menos VDI, Siena, Bari, Smart Tec e Plugues;
  - **1 ano:** Vivax, Eletrônicos e sensores, Quadros (de embutir e sobrepor e de distribuição), Disjuntores ALBR3 e
    ALBR6, IDR, DPS, Chave de partida, Disjuntor caixa moldada, Barramentos, Caixa de proteção individual e Caixas de
    embutir;
  - **Antichama + IP40:** Quadros;
  - **2 anos para canaletas:** retirado do Pro Fácil em 15/12/2026 (pedido do usuário: só 5 anos + Proteção UV);
  - **2 anos:** EV Charger.
- As linhas fora da regra ficaram sem selo; o texto da garantia continua na página. São elas: Placas para condulete,
  Tradicional, Sensor de presença, Tampas e portas, Caixas de passagem, Contatores, Disjuntor motor, Relés térmicos,
  Infoline, Fitas isolantes, Fita autofusão e Abraçadeiras.

### 5. Lista oficial de códigos
- Planilha com **código/referência, código de barras (EAN), descrição e linha** de cada item.
- A lista de hoje (`public/dados/codigos-catalogo.json`) foi tirada automaticamente das tabelas do Catálogo Geral. Ela não tem as linhas cujo catálogo não traz tabela de códigos, como VDI, Vivax, EV Charger, comando e proteção, sensores e outras.
- Com a planilha, a busca passa a abrir a linha do produto, e não só a página do catálogo.

## Decisões (TI / Comercial)

- ~~**Quem recebe os leads.**~~ **Concluído em 14/12/2026** (decisão do usuário): os contatos ficam gravados em `site_contatos`.
- ~~**De onde vem o site daqui para a frente.**~~ **Decidido em 14/12/2026:** o site é mantido só no repositório do
  portal (OEE), que é o que está em produção. O repositório Site-Novo fica intacto e não é mais usado, e o script de
  cópia `copiar-site-novo.ps1` foi travado.
- **Google Search Console.** Confirmar que o domínio está verificado e enviar o `sitemap.xml` (https://www.alumbra.com.br/sitemap.xml).
- **Anti-robô no formulário (opcional).** Hoje há limite de 5 envios por minuto por endereço IP e um campo escondido contra robôs. O Cloudflare Turnstile já está previsto no código; para ligar, é preciso uma chave do Cloudflare.
