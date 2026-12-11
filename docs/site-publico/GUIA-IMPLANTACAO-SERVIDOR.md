# Guia de implantação no servidor (site + gerenciador)

Para quem executa: a TI da Alumbra (servidor SATURNO, Windows Server com IIS). Tempo total: 1 dia de trabalho, mais uma semana de observação antes de retirar o que é antigo.
Este guia dá a **ordem** e aponta o guia detalhado de cada peça. Leia-o inteiro antes de começar.

## 0. O que são as peças

| Peça | O que é | Roda PHP? |
|---|---|---|
| **Site** (`alumbra-site-visualizacao.zip`) | O que o visitante vê: HTML, CSS, JavaScript, imagens e uma pasta com `index.html` por endereço (`produtos/bliss-pro/`, `representantes/sp/`...). | Não |
| **Gerenciador** (`alumbra-cms-laravel.zip`) | Onde a equipe edita produtos, imagens, textos, representantes e redirecionamentos e **publica**. PHP 8.3, Laravel 13 e o SQL Server que a Alumbra já tem. | Sim |
| **Pasta de arquivos** (`alumbra-pasta-arquivos.zip`) | 33 PDFs (catálogos, manuais, relatório de transparência) que passam a ser servidos pelo site novo. | Não |
| **Importação de representantes** (`alumbra-representantes-importacao.zip`) | Planilha CSV e instruções para corrigir os representantes em lote. Opcional: a carga inicial já traz os 93. | Não |
| `termos-de-busca-catalogo-2026.csv` | Referência de textos de busca. Não vai para o servidor nem para o Google. | Não |

> **Não use** o arquivo `alumbra-cms-implantacao.zip`: é uma versão antiga, em outra tecnologia.

A cada publicação o gerenciador grava, para o site: o conteúdo (`config/atual.json`), as páginas com endereço real, `sitemap.xml`, `robots.txt` e `rewritemaps.config` (redirecionamentos). O Laravel **não roda quando alguém visita o site**.

## 1. Antes de começar (reúna)

| Item | Valor sugerido |
|---|---|
| Endereço do gerenciador | `https://gerenciador.alumbra.com.br` (DNS e certificado TLS) |
| Pasta do aplicativo | `C:\inetpub\alumbra-cms` |
| Pasta pública (config e imagens) | `D:\Alumbra\publico`, servida em `https://www.alumbra.com.br/cms/` |
| Pasta de arquivos (PDFs) | `D:\Alumbra\arquivos`, servida em `https://www.alumbra.com.br/arquivos/` |
| Site de teste | `C:\INTRANET4\public\sitealumbra\sitenovo` |
| Banco | SQL Server 2017 ou mais novo (a instância existente, ex.: `TERRA\SOLO`), banco novo `cms` com ordenação `Latin1_General_100_CI_AI` |
| PHP | **8.3 x64 Non Thread Safe** (só para o gerenciador), com ODBC Driver 18 e `pdo_sqlsrv` |
| Entra ID | Tenant, Client ID e Client Secret (veja o guia do gerenciador, passo 8) |
| E-mail | host, porta, usuário, senha e remetente (formulário "Fale conosco") |
| SQL Server | nome da instância, TCP/IP e SQL Server Browser (ou porta fixa), modo de autenticação misto, atualizações cumulativas aplicadas |

**Backup antes de tudo (Fase 1)**
1. Copie as pastas do site atual (`C:\INTRANET4\public`, inclusive `sitealumbra`, `web2`, `app` e `uploads`) para um local fora do IIS, por exemplo `D:\Backup\site-antigo-AAAA-MM-DD`. Guarde por 30 dias.
2. Exporte a configuração do IIS: `%windir%\system32\inetsrv\appcmd.exe add backup "antes-do-site-novo"`.

## 2. Fase 2: banco de dados (40 min)
Siga `docs/INSTALACAO-BANCO-DE-DADOS.md`: no SQL Server que já existe, cria o banco `cms` (separado do Protheus) e as contas `cms_migra` (cria tabelas) e `cms_app` (uso diário), cria as **33 tabelas** (pelo Laravel ou pelos scripts `database/sql/01` e `02`) e carrega o conteúdo atual do site (carga inicial: 45 linhas de produto, 93 imagens, 34 documentos, 93 representantes, 5.571 municípios, 67 redirecionamentos e a publicação nº 1). **Não se instala outro banco de dados.** O banco `cms` entra na rotina de backup da instância; confirme com a TI que ela cobre bancos novos e inclua as pastas `D:\Alumbra` na rotina de backup de arquivos.

## 3. Fase 3: gerenciador (2 a 3 h)
Siga `docs/INSTALACAO-GERENCIADOR-WINDOWS-IIS.md`. Em resumo: recursos do IIS (CGI, URL Rewrite) → PHP 8.3 com o ODBC Driver 18 e a extensão `pdo_sqlsrv` → Composer → copiar o aplicativo → `.env` → pastas e permissões → pool `Gerenciador` e site (caminho físico: a pasta `public`) → `migrate`/carga/`cms:areas`/`cms:templates` → grupos de acesso → login com o Entra ID.

No `.env` do gerenciador, além do que o guia pede, confira as três variáveis das páginas do site:
```ini
CMS_PASTA_SITE=C:\INTRANET4\public\sitealumbra\sitenovo
CMS_SITE_URL=https://www.alumbra.com.br/sitealumbra/sitenovo/
CMS_SITE_INDEXAVEL=false
```
`CMS_SITE_INDEXAVEL=false` mantém o teste fechado para o Google. **Só mude no lançamento (Fase 8).**

Conferência: `https://gerenciador.alumbra.com.br/saude` mostra `{"banco":true,"pasta_publica":true}`.

## 4. Fase 4: pastas de arquivos e PDFs (20 min)
1. Extraia `alumbra-pasta-arquivos.zip` e copie a pasta `arquivos` para `D:\Alumbra\arquivos` (ficam `catalogos` com 14 PDFs, `manuais` com 18 e `documentos` com 1; o `LEIA-ME.txt` do zip explica). Crie também `_versoes` dentro de cada uma (o guia do gerenciador mostra o comando) e dê **Modificar** ao pool `Gerenciador`.
2. No site `www.alumbra.com.br` do IIS, crie **dois diretórios virtuais**: `cms` → `D:\Alumbra\publico` e `arquivos` → `D:\Alumbra\arquivos`. A pasta `_versoes` deve ficar **bloqueada** para o público (Filtragem de solicitações > Segmentos ocultos > `_versoes`).
3. No `.env`: `CMS_PASTA_PUBLICA=D:\Alumbra\publico`, `CMS_URL_BASE_PUBLICA=https://www.alumbra.com.br/cms/`, `CMS_RAIZ_ARQUIVOS=D:\Alumbra\arquivos`, `CMS_URL_RAIZ_ARQUIVOS=https://www.alumbra.com.br/arquivos/`. Depois: `php artisan cms:areas --criar` (as 5 áreas devem aparecer com "Existe" e "Grava" = sim) e `php artisan config:cache`.
4. Teste no navegador: `https://www.alumbra.com.br/arquivos/catalogos/catalogo-geral.pdf` deve abrir o catálogo.

> Se preferir, durante o teste use `C:\INTRANET4\public\arquivos` (como no guia do gerenciador) e mova para `D:\Alumbra\arquivos` no lançamento, já que a pasta `C:\INTRANET4` sai do ar com a intranet. Ao mover: copie as pastas, ajuste o diretório virtual `arquivos` e `CMS_RAIZ_ARQUIVOS`, rode `php artisan cms:areas` e `php artisan config:cache`.

## 5. Fase 5: site de teste (1 h)
Siga `docs/INSTALACAO-SITE.md`, passos 1 a 3. Resumo:
1. Crie `C:\INTRANET4\public\sitealumbra\sitenovo`, extraia `alumbra-site-visualizacao.zip` e copie **todo o conteúdo** da pasta `alumbra-site` para ela (o `index.html` fica ao lado de `css`, `js`, `img`, `modelo.html` e `web.config`). Dê leitura a `IIS_IUSRS` e `IUSR`.
2. Abra `https://www.alumbra.com.br/sitealumbra/sitenovo/`.
3. Edite `sitenovo\js\00-config.js`: `window.ALUMBRA_CONFIG_URL = 'https://www.alumbra.com.br/cms/config/atual.json';`
4. No gerenciador, entre como publicador e **publique** uma vez. Isso grava o `atual.json` e gera as páginas, o `sitemap.xml`, o `robots.txt` e o `rewritemaps.config` dentro de `sitenovo`.
5. Confira: `?diagnostico=1` mostra "publicado pelo gerenciador"; `.../sitenovo/produtos/bliss-pro/`, `.../representantes/sp/` e `.../trabalhe-conosco/` abrem; `.../sitenovo/robots.txt` diz `Disallow: /`.
6. `php artisan cms:templates` registra os templates.

## 6. Fase 6: dados para conferir
- **Representantes:** a carga já traz 93 representantes, 261 contatos e 2.769 linhas de cobertura. As 198 cidades marcadas "a revisar" (nome que não existe no IBGE) precisam de correção pela equipe na tela **Representantes**; ou use a planilha do pacote de importação (tem simulação antes de gravar).
- **Garantia** das 4 linhas trazidas do site antigo (Tradicional, Infoline, Sensor de presença, Fita autofusão): informar na tela **Garantia e Selos**.
- **Segmentos** dos representantes: Construção civil e Material elétrico (confirmado).
- **Atalho `tinyurl.com/Alumbra2026`:** quem criou o atalho o aponta para `https://www.alumbra.com.br/arquivos/catalogos/catalogo-geral.pdf`.

## 7. Conferência do teste (checklist)
- [ ] `/saude` do gerenciador com banco e pasta pública verdadeiros; login com a conta Alumbra.
- [ ] Como editor, troque um texto e envie para aprovação; como publicador, publique; a tela **Publicações** mostra quem criou, salvou e publicou.
- [ ] O site de teste abre com carrossel, menu, produtos, rodapé e botão de WhatsApp; nenhuma imagem quebrada (F12 > Rede).
- [ ] Os endereços reais abrem, o botão Voltar do navegador funciona e a janela de produto abre direto pelo endereço.
- [ ] A política de privacidade abre em `/politica-privacidade-alumbra/`, `/politica-privacidad-alumbra/` e `/policy-privacy-alumbra/`; a do aplicativo em `/politica-de-privacidade-alumbra-smart-xcontrol/`.
- [ ] O formulário do site gera mensagem no gerenciador e e-mail.
- [ ] Os botões de catálogo e manuais baixam os PDFs de `www.alumbra.com.br/arquivos/...`.

## 8. Fase 8: lançamento (o site novo vira o `www.alumbra.com.br`)
Faça em horário de pouco movimento. **Não apague nada do site antigo nesta fase.**

1. **Pasta do site novo, fora de `C:\INTRANET4`:** copie `sitenovo` para `C:\Sites\alumbra` (por exemplo). O que existe hoje na raiz é atendido por outro sistema (a intranet, em PHP), que não deve continuar na raiz do site público.
2. **Site no IIS:** aponte o site `www.alumbra.com.br` (ou crie um novo com os mesmos bindings, **https** com o certificado do domínio e também `alumbra.com.br`) para `C:\Sites\alumbra`. Recrie nele os diretórios virtuais `cms` → `D:\Alumbra\publico` e `arquivos` → `D:\Alumbra\arquivos`. O pool do site público **não precisa de PHP**: deixe sem mapeamento `*.php`.
3. **web.config:** confirme que `rewritemaps.config` está na raiz do site novo (veio da publicação de teste; sem ele o IIS dá erro 500.19). Na raiz do site novo, renomeie `web.config` para `web.config.teste` e `web.config.producao` para `web.config`. Ele faz HTTPS, endereço único com `www`, os redirecionamentos 301 (`rewritemaps.config`), 410 para os endereços de spam de apostas, a página 404 e os cabeçalhos de segurança, e **não** tem `noindex`. Exige o módulo URL Rewrite.
4. **`.env` do gerenciador:** `CMS_PASTA_SITE=C:\Sites\alumbra`, `CMS_SITE_URL=https://www.alumbra.com.br/` e `CMS_SITE_INDEXAVEL=true`. Em seguida `php artisan config:cache`. (Opcional, depois do lançamento: esvazie `CMS_CAMINHOS_PROIBIDOS`, pois o site antigo deixa de existir.)
5. **00-config.js:** em `C:\Sites\alumbra\js\00-config.js` confirme o endereço do `atual.json`.
6. **Publique** de novo no gerenciador (ou rode `php artisan cms:site-gerar`). Isso regera as páginas com os endereços definitivos, `robots.txt` aberto e `sitemap.xml`.
7. **Confira no navegador (aba anônima):**
   - `http://www.alumbra.com.br/` → vai para `https://www.alumbra.com.br/` (301); `alumbra.com.br` → com `www`.
   - `/produtos/bliss-pro/`, `/representantes/sp/`, `/trabalhe-conosco/`, `/robots.txt` (sem `Disallow: /`), `/sitemap.xml` (endereços `https://www.alumbra.com.br/...`).
   - Redirecionamentos: `/sitealumbra/produtos.php?ID=99` → `/produtos/bliss-pro/`; `/web2/docs/CATALOGOGERAL/CAT%202023.pdf` → `/arquivos/catalogos/catalogo-geral.pdf`; `/sitealumbra/trabalheConosco.php` → `/trabalhe-conosco/`.
   - Spam: `/?www.alumbra.com.br/Android?edu=bet-09` → 410. Página inexistente → 404 com links úteis.
   - F12 > Rede: cabeçalhos `Strict-Transport-Security`, `X-Content-Type-Options`, `X-Frame-Options`; sem `X-Powered-By`.
   - F12 > Console: sem avisos de `Content-Security-Policy-Report-Only` ao abrir a home, um produto e a página de contato. Se não houver nenhum, troque no `web.config` o nome do cabeçalho para `Content-Security-Policy` (política valendo de verdade). Se o formulário de contato apontar para outro endereço, inclua-o em `connect-src`.
8. **Se algo falhar:** volte o site do IIS para a pasta antiga (a cópia de backup da Fase 1 ainda está intacta) e investigue com calma.

## 9. Fase 9: Google (no dia do lançamento e nas semanas seguintes)
No Google Search Console, propriedade `alumbra.com.br`:
1. **Sitemaps** > digite `sitemap.xml` > Enviar.
2. **Inspeção de URL** na home e em `/produtos/bliss-pro/` > **Solicitar indexação**.
3. Semanalmente, por 4 a 8 semanas: **Indexação > Páginas** (as páginas novas entram e os endereços antigos caem), **Desempenho** (cliques por página) e **Segurança e ações manuais** (deve estar sem avisos).
4. Não envie o CSV de termos de busca: ele é só referência de texto.
Os endereços de apostas e jogos do relatório são links de spam de terceiros, não páginas do site; o 410 do passo 8 resolve.

## 10. Fase 10: retirar o que é antigo (uma semana depois, com tudo funcionando)
Só depois de uma semana sem problemas e com os redirecionamentos conferidos:
1. **Hoje mesmo, sem esperar:** apague `sitealumbra\phpinfo.php`, que mostra a configuração do servidor ao público.
2. Retire do ar `sitealumbra` (site antigo), `web2`, `app`, `uploads` e a **intranet** (descontinuada). Antes, confirme que os PDFs que dependiam deles estão em `D:\Alumbra\arquivos` e que os redirecionamentos os cobrem.
3. Desinstale o PHP 7.2/7.4 do servidor ou desative os mapeamentos FastCGI que ficaram. O único PHP que deve restar é o 8.3 do gerenciador.
4. Guarde o backup da Fase 1 por 30 dias e depois apague.
5. Quando a intranet sair, acrescente no `web.config` a resposta 410 para `/intranet4/*` e `/INTRANET/*` se quiser limpar o Google mais rápido (peça este ajuste).

## 11. Segurança (resumo para a TI)
- Site público: só arquivos; sem PHP, sem banco, sem jQuery/Bootstrap antigos; cabeçalhos de segurança no `web.config.producao`; HTTPS obrigatório.
- Gerenciador: endereço próprio (`gerenciador.alumbra.com.br`), HTTPS, login pelo Entra ID, `APP_DEBUG=false`, `CMS_AUTH_SIMULADA=false`, pasta `public` como raiz do site, conta `cms_app` só com leitura e gravação de dados (sem alterar estrutura), backups diários do banco `cms` (na rotina da instância) e de `D:\Alumbra`.
- SQL Server: aplicar as atualizações cumulativas do 2017 e planejar a atualização do Windows Server 2016 (suporte estendido até janeiro de 2027).
- `lp.alumbra.com.br` é gerenciado pela empresa de marketing e não depende deste servidor (avise-os de que ainda anunciam iluminação, que saiu do site novo).
- Atualize o PHP 8.3 do gerenciador a cada versão de segurança; o 8.3 recebe correções até o fim de 2027.
- Anote a **validade do segredo do Entra ID** e renove antes de vencer; senão o login para de funcionar.

## 12. Rotina depois do lançamento
- **Atualizar conteúdo:** editor altera → envia para aprovação → publicador publica. O site e as páginas se atualizam sozinhos.
- **Catálogo do ano:** tela **Catálogos e manuais** > **Substituir PDF** (o endereço continua o mesmo).
- **Catálogo ou manual descontinuado:** tela **Redirecionamentos** > novo redirecionamento do endereço antigo para o conteúdo mais recente, e publique.
- **Nome de linha de produto alterado:** o endereço da página muda e o gerenciador já cria o redirecionamento 301 do antigo para o novo (veja a tela Redirecionamentos). Dois nomes que dão o mesmo endereço são recusados.
- **Versão nova do site (HTML/CSS/JS):** copie os arquivos por cima, copie também o novo `index.html` para `modelo.html`, rode `php artisan cms:templates` e publique.

## 13. Problemas comuns
| Sintoma | O que fazer |
|---|---|
| Páginas de produto dão 404 | a pasta do produto não foi gerada: confirme `CMS_PASTA_SITE` e publique de novo (ou `php artisan cms:site-gerar`) |
| Todas as páginas saem com `noindex` | `CMS_SITE_INDEXAVEL` ainda é `false`; mude, rode `php artisan config:cache` e publique |
| Redirecionamentos não funcionam | URL Rewrite não instalado ou `web.config.producao` não está como `web.config`; confira `rewritemaps.config` na raiz |
| Erro 500.19 | `web.config` duplicado ou módulo URL Rewrite ausente |
| Imagens `.webp` quebradas | tipo MIME `.webp` ausente (já está no `web.config`) |
| Site mostra só conteúdo embutido | `00-config.js` sem o endereço do `atual.json`; veja `?diagnostico=1` |
| Mudou algo no gerenciador e o site não mudou | falta publicar (editar não basta) |
| Outros | veja as tabelas "Problemas comuns" de `INSTALACAO-GERENCIADOR-WINDOWS-IIS.md` e `INSTALACAO-SITE.md` |
