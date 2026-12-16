/*
 * Sincronização dos pedidos de venda: SC5010 (cabeçalho) + SC6010 (itens) + SA1010 (nome do cliente) do Protheus, no
 * servidor vinculado [ALUMBRAPRD].[CMT8F4_145045_PR_PD] (só LEITURA) → dbo.pedidos_venda (portal), UMA linha por item.
 * Sem parâmetros: EXEC dbo.sp_sincronizar_pedidos_venda
 * Pode ser rodada no SSMS, por um job do SQL Server Agent ou pelo portal (tela Banco de dados / protheus:sincronizar /
 * periodicidade). Instalada pelas migrações (só SQL Server); depois de mudar este arquivo, crie uma migração que chame
 * ProceduresBanco::instalar() ou rode "php artisan banco:procedures".
 *
 * - TIPOS DE OPERAÇÃO: só os itens com C6_OPER num tipo ATIVO de dbo.tipos_operacao_pedido (tela Faturamento ›
 *   Etapas dos pedidos); "1" e "01" são o mesmo tipo (vão os dois formatos para o Protheus). O filtro roda no Protheus;
 *   itens de outros tipos não vêm e saem do portal (os da janela); as liberações (SC9) só dos itens que vieram.
 * - Itens antigos ainda sem C6_OPER no portal: a execução seguinte relê TUDO uma vez (carga completa com o filtro de
 *   tipos), e o histórico fica só com os tipos aceitos.
 * - Janela de 6 meses: só os pedidos com C5_EMISSAO nos últimos 6 meses são lidos, incluídos, alterados e apagados;
 *   os mais antigos ficam no portal como histórico, sem mexer. Com a tabela do portal VAZIA, faz a carga geral (tudo).
 * - A junção (item × cabeçalho × cliente) roda no servidor do Protheus (OPENQUERY): só vêm pela rede os itens não
 *   excluídos de pedidos não excluídos da janela, já com o cabeçalho;
 * - cliente: SA1 pelo C5_CLIENTE + C5_LOJACLI, na filial do pedido ou compartilhada (em branco); cliente_id = o
 *   cadastro em dbo.clientes (sp_sincronizar_clientes), ligado nos itens da janela;
 * - MERGE pelo R_E_C_N_O_ do item: inclui os novos e altera só os que mudaram algum campo;
 * - APAGA do portal os itens DA JANELA que não vieram (excluídos no Protheus, item ou cabeçalho, ou apagados de vez);
 * - situacao: eliminado (C6_BLQ = 'R', resíduo) > faturado (entregue >= vendido) > parcial (entregue > 0) > aberto.
 * Por segurança, leitura vazia com pedidos da janela no portal = erro (nada é apagado).
 * LIBERAÇÕES (SC9010 → dbo.pedidos_venda_liberacoes, Faturamento › Pedidos de venda, 26/11/2026), no MESMO sincronismo:
 * - as liberações não excluídas dos pedidos da janela (mesma filial e número, C5 não excluído), com o C5_EMISSAO;
 * - MERGE pelo R_E_C_N_O_ da SC9; APAGA do portal as liberações DA JANELA que não vieram (estornadas/excluídas);
 * - "extras" (JSON, FOR JSON: SQL Server 2016+): campos do WMS (C9_ORDSEP, C9_CARGA, C9_SEQCAR, C9_SERVIC, C9_STSERV,
 *   C9_ENDPAD = EtapasPedidoVenda::CAMPOS_WMS) e os das regras ativas de dbo.regras_etapa_pedido, só os que EXISTEM na
 *   SC9010 (nome validado: letras, números e _). As etapas são calculadas depois pelo PHP, só com as tabelas do portal.
 * WMS E NOTAS (16/12/2026), no MESMO sincronismo e na mesma janela, só dos itens que vieram:
 * - D12010 → dbo.pedidos_venda_wms: serviços do WMS (D12_ORIGEM = 'SC9'; D12_DOC = pedido, D12_SERIE = item; liga à
 *   liberação pelo D12_IDDCF = C9_IDDCF), com o nome do operador (DCD010.DCD_NOMFUN pelo D12_RECHUM);
 * - DCU010 → dbo.pedidos_venda_volumes: montagem de volumes / conferência (pelo DCU_PEDIDO, ou pela DCU_CARGA quando a
 *   montagem é por carga), com o embalador (DCU_OPERAD; nome da DCD010 — DCU_NOMOPE é virtual). Campos da DCU que
 *   não existem como coluna (virtuais) vêm vazios: a leitura confere o INFORMATION_SCHEMA antes;
 * - SD2010 → dbo.pedidos_venda_notas: itens faturados (D2_PEDIDO + D2_ITEMPV), para o faturado do dia.
 *   Cada uma: MERGE pelo R_E_C_N_O_; apaga as da janela que não vieram, só se a leitura trouxe alguma linha.
 * ETAPAS: no fim, chama dbo.sp_calcular_etapas_pedidos_venda (etapa de cada pedido em dbo.pedidos_venda_etapas, só com
 * as tabelas do portal). O portal NUNCA lê o Protheus direto e só faz EXEC desta procedure: tudo acontece aqui.
 * Devolve uma linha: lidos, novos, atualizados, excluidos, ignorados, ultimo_recno, corte (AAAAMMDD; 00000000 = tudo),
 * etapas (pedidos que mudaram de etapa, valor ou data).
 */
ALTER PROCEDURE dbo.sp_sincronizar_pedidos_venda
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    DECLARE @agora datetime = GETUTCDATE();
    DECLARE @sql nvarchar(max), @remota nvarchar(max);
    -- Janela: pedidos emitidos a partir de hoje − 6 meses (AAAAMMDD, como o C5_EMISSAO). Portal vazio = carga geral.
    DECLARE @corte varchar(8) = CONVERT(varchar(8), DATEADD(MONTH, -6, CAST(GETDATE() AS date)), 112);
    IF NOT EXISTS (SELECT 1 FROM dbo.pedidos_venda) SET @corte = '00000000';
    -- Itens do portal ainda sem tipo de operação (gravados antes do filtro de C6_OPER): relê TUDO uma vez, para o
    -- histórico ficar só com os tipos aceitos (os de outros tipos saem do portal). Depois volta à janela de 6 meses.
    IF EXISTS (SELECT 1 FROM dbo.pedidos_venda WHERE c6_oper = '' AND c5_emissao >= '00000000') SET @corte = '00000000';
    DECLARE @lidos int, @ultimo int, @excluidos int = 0, @lidos9 int = 0;
    DECLARE @extras9 nvarchar(max), @rem9 nvarchar(max), @etapas int = 0;
    DECLARE @lidosD12 int = 0, @lidosDcu int = 0, @lidosD2 int = 0;
    DECLARE @acoes TABLE (acao nvarchar(10));

    IF NOT EXISTS (SELECT 1 FROM sys.servers WHERE name = N'ALUMBRAPRD')
    BEGIN
        RAISERROR(N'O servidor vinculado ALUMBRAPRD não existe neste SQL Server (sys.servers). Peça ao TI para criá-lo, com acesso de leitura ao banco CMT8F4_145045_PR_PD.', 16, 1);
        RETURN;
    END;

    -- Tipos de operação aceitos (C6_OPER): códigos ativos de 1 a 99, nos formatos "5" e "05".
    DECLARE @tipos nvarchar(max) = STUFF((
        SELECT N', ''' + v.codigo + N'''' FROM (
            SELECT CAST(TRY_CAST(t.codigo AS int) AS nvarchar(3)) AS codigo FROM dbo.tipos_operacao_pedido t
            WHERE t.ativo = 1 AND TRY_CAST(t.codigo AS int) BETWEEN 1 AND 99
            UNION
            SELECT RIGHT(N'0' + CAST(TRY_CAST(t.codigo AS int) AS nvarchar(3)), 2) FROM dbo.tipos_operacao_pedido t
            WHERE t.ativo = 1 AND TRY_CAST(t.codigo AS int) BETWEEN 1 AND 99
        ) v ORDER BY v.codigo FOR XML PATH(''), TYPE).value('.', 'nvarchar(max)'), 1, 2, N'');
    IF @tipos IS NULL
    BEGIN
        RAISERROR(N'Nenhum tipo de operação ativo em Faturamento › Etapas dos pedidos: nada foi sincronizado. Inclua os tipos de operação dos pedidos de venda.', 16, 1);
        RETURN;
    END;

    CREATE TABLE #pv (
        c5_filial nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        c5_num nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        c5_tipo nvarchar(1) COLLATE DATABASE_DEFAULT NOT NULL,
        c5_cliente nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        c5_lojacli nvarchar(4) COLLATE DATABASE_DEFAULT NOT NULL,
        cliente_nome nvarchar(60) COLLATE DATABASE_DEFAULT NOT NULL,
        c5_condpag nvarchar(3) COLLATE DATABASE_DEFAULT NOT NULL,
        c5_emissao nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        c5_vend1 nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        c5_transp nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        c5_nota nvarchar(9) COLLATE DATABASE_DEFAULT NOT NULL,
        c5_serie nvarchar(3) COLLATE DATABASE_DEFAULT NOT NULL,
        c5_liberok nvarchar(1) COLLATE DATABASE_DEFAULT NOT NULL,
        c6_item nvarchar(4) COLLATE DATABASE_DEFAULT NOT NULL,
        c6_produto nvarchar(30) COLLATE DATABASE_DEFAULT NOT NULL,
        c6_descri nvarchar(60) COLLATE DATABASE_DEFAULT NOT NULL,
        c6_um nvarchar(2) COLLATE DATABASE_DEFAULT NOT NULL,
        c6_qtdven float NOT NULL,
        c6_prcven float NOT NULL,
        c6_valor float NOT NULL,
        c6_qtdent float NOT NULL,
        c6_entreg nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        c6_tes nvarchar(3) COLLATE DATABASE_DEFAULT NOT NULL,
        c6_local nvarchar(4) COLLATE DATABASE_DEFAULT NOT NULL,
        c6_nota nvarchar(9) COLLATE DATABASE_DEFAULT NOT NULL,
        c6_serie nvarchar(3) COLLATE DATABASE_DEFAULT NOT NULL,
        c6_datfat nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        c6_blq nvarchar(2) COLLATE DATABASE_DEFAULT NOT NULL,
        c6_numop nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        c6_itemop nvarchar(4) COLLATE DATABASE_DEFAULT NOT NULL,
        c6_pedcli nvarchar(20) COLLATE DATABASE_DEFAULT NOT NULL,
        c6_oper nvarchar(2) COLLATE DATABASE_DEFAULT NOT NULL,
        situacao nvarchar(12) COLLATE DATABASE_DEFAULT NOT NULL,
        c5_recno int NULL,
        r_e_c_n_o_ int NOT NULL PRIMARY KEY
    );

    -- 1) Itens + cabeçalho + cliente, já juntos no servidor do Protheus. SQL dinâmico: a procedure instala mesmo onde
    --    o servidor vinculado não existe (ex.: outro ambiente).
    SET @remota = N'SELECT C5.C5_FILIAL, C5.C5_NUM, C5.C5_TIPO, C5.C5_CLIENTE, C5.C5_LOJACLI, ISNULL(A1.A1_NOME, '''') AS A1_NOME, '
        + N'C5.C5_CONDPAG, C5.C5_EMISSAO, C5.C5_VEND1, C5.C5_TRANSP, C5.C5_NOTA, C5.C5_SERIE, C5.C5_LIBEROK, '
        + N'C6.C6_ITEM, C6.C6_PRODUTO, C6.C6_DESCRI, C6.C6_UM, C6.C6_QTDVEN, C6.C6_PRCVEN, C6.C6_VALOR, C6.C6_QTDENT, '
        + N'C6.C6_ENTREG, C6.C6_TES, C6.C6_LOCAL, C6.C6_NOTA, C6.C6_SERIE, C6.C6_DATFAT, C6.C6_BLQ, C6.C6_NUMOP, '
        + N'C6.C6_ITEMOP, C6.C6_PEDCLI, C6.C6_OPER, C5.R_E_C_N_O_ AS C5_RECNO, C6.R_E_C_N_O_ AS C6_RECNO '
        + N'FROM CMT8F4_145045_PR_PD.dbo.SC6010 C6 '
        + N'JOIN CMT8F4_145045_PR_PD.dbo.SC5010 C5 ON C5.C5_FILIAL = C6.C6_FILIAL AND C5.C5_NUM = C6.C6_NUM AND C5.D_E_L_E_T_ = '' '' '
        + N'OUTER APPLY (SELECT TOP 1 A1_NOME FROM CMT8F4_145045_PR_PD.dbo.SA1010 SA1 '
        + N'WHERE SA1.A1_COD = C5.C5_CLIENTE AND SA1.A1_LOJA = C5.C5_LOJACLI AND SA1.D_E_L_E_T_ = '' '' '
        + N'AND (SA1.A1_FILIAL = C5.C5_FILIAL OR SA1.A1_FILIAL = '' '') ORDER BY SA1.A1_FILIAL DESC) A1 '
        + N'WHERE C6.D_E_L_E_T_ = '' '' AND C5.C5_EMISSAO >= ''' + @corte + N''' AND C6.C6_OPER IN (' + @tipos + N')';
    SET @sql = N'INSERT INTO #pv (c5_filial, c5_num, c5_tipo, c5_cliente, c5_lojacli, cliente_nome, c5_condpag, c5_emissao, '
        + N'c5_vend1, c5_transp, c5_nota, c5_serie, c5_liberok, c6_item, c6_produto, c6_descri, c6_um, c6_qtdven, c6_prcven, '
        + N'c6_valor, c6_qtdent, c6_entreg, c6_tes, c6_local, c6_nota, c6_serie, c6_datfat, c6_blq, c6_numop, c6_itemop, '
        + N'c6_pedcli, c6_oper, situacao, c5_recno, r_e_c_n_o_) '
        + N'SELECT LEFT(RTRIM(C5_FILIAL), 8), LEFT(RTRIM(C5_NUM), 10), LEFT(RTRIM(C5_TIPO), 1), LEFT(RTRIM(C5_CLIENTE), 10), '
        + N'LEFT(RTRIM(C5_LOJACLI), 4), LEFT(RTRIM(A1_NOME), 60), LEFT(RTRIM(C5_CONDPAG), 3), LEFT(RTRIM(C5_EMISSAO), 8), '
        + N'LEFT(RTRIM(C5_VEND1), 10), LEFT(RTRIM(C5_TRANSP), 10), LEFT(RTRIM(C5_NOTA), 9), LEFT(RTRIM(C5_SERIE), 3), '
        + N'LEFT(RTRIM(C5_LIBEROK), 1), LEFT(RTRIM(C6_ITEM), 4), LEFT(RTRIM(C6_PRODUTO), 30), LEFT(RTRIM(C6_DESCRI), 60), '
        + N'LEFT(RTRIM(C6_UM), 2), ISNULL(C6_QTDVEN, 0), ISNULL(C6_PRCVEN, 0), ISNULL(C6_VALOR, 0), ISNULL(C6_QTDENT, 0), '
        + N'LEFT(RTRIM(C6_ENTREG), 8), LEFT(RTRIM(C6_TES), 3), LEFT(RTRIM(C6_LOCAL), 4), LEFT(RTRIM(C6_NOTA), 9), '
        + N'LEFT(RTRIM(C6_SERIE), 3), LEFT(RTRIM(C6_DATFAT), 8), LEFT(RTRIM(C6_BLQ), 2), LEFT(RTRIM(C6_NUMOP), 10), '
        + N'LEFT(RTRIM(C6_ITEMOP), 4), LEFT(RTRIM(C6_PEDCLI), 20), LEFT(LTRIM(RTRIM(C6_OPER)), 2), '
        + N'CASE WHEN UPPER(RTRIM(C6_BLQ)) = ''R'' THEN ''eliminado'' '
        + N'WHEN ISNULL(C6_QTDVEN, 0) > 0 AND ISNULL(C6_QTDENT, 0) >= C6_QTDVEN THEN ''faturado'' '
        + N'WHEN ISNULL(C6_QTDENT, 0) > 0 THEN ''parcial'' ELSE ''aberto'' END, '
        + N'C5_RECNO, C6_RECNO '
        + N'FROM OPENQUERY(ALUMBRAPRD, ''' + REPLACE(@remota, N'''', N'''''') + N''')';
    EXEC sp_executesql @sql;

    SELECT @lidos = COUNT(*), @ultimo = MAX(r_e_c_n_o_) FROM #pv;

    -- Leitura vazia com pedidos da janela no portal: algo errado no servidor vinculado; não apaga nada.
    IF @lidos = 0 AND EXISTS (SELECT 1 FROM dbo.pedidos_venda WHERE c5_emissao >= @corte)
    BEGIN
        RAISERROR(N'A leitura da SC5010/SC6010 no ALUMBRAPRD não trouxe nenhum item dos últimos 6 meses, mas o portal tem: nada foi apagado. Confira o acesso ao servidor vinculado.', 16, 1);
        RETURN;
    END;

    -- 1b) Liberações (SC9010) dos pedidos da janela. Campos extras do WMS: os fixos + os das regras, se existirem.
    CREATE TABLE #colunas9 (coluna nvarchar(30) COLLATE DATABASE_DEFAULT);
    SET @remota = N'SELECT COLUMN_NAME FROM CMT8F4_145045_PR_PD.INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = ''SC9010''';
    SET @sql = N'INSERT INTO #colunas9 (coluna) SELECT UPPER(COLUMN_NAME) FROM OPENQUERY(ALUMBRAPRD, '''
        + REPLACE(@remota, N'''', N'''''') + N''')';
    EXEC sp_executesql @sql;

    CREATE TABLE #extras9 (campo nvarchar(10) COLLATE DATABASE_DEFAULT PRIMARY KEY);
    INSERT INTO #extras9 (campo)
    SELECT DISTINCT c.campo FROM (
        SELECT v.campo FROM (VALUES (N'C9_ORDSEP'), (N'C9_CARGA'), (N'C9_SEQCAR'), (N'C9_SERVIC'), (N'C9_STSERV'), (N'C9_ENDPAD')) v (campo)
        UNION
        SELECT UPPER(LTRIM(RTRIM(r.campo))) FROM dbo.regras_etapa_pedido r WHERE r.ativo = 1
    ) c
    WHERE c.campo LIKE N'C9[_]%' AND c.campo NOT LIKE N'%[^A-Za-z0-9_]%'
      AND EXISTS (SELECT 1 FROM #colunas9 k WHERE k.coluna = c.campo);
    SET @rem9 = ISNULL((SELECT N', C9.' + campo FROM #extras9 ORDER BY campo FOR XML PATH(''), TYPE).value('.', 'nvarchar(max)'), N'');
    SET @extras9 = STUFF((SELECT N', RTRIM(CONVERT(nvarchar(60), q.' + campo + N')) AS ' + campo FROM #extras9 ORDER BY campo
        FOR XML PATH(''), TYPE).value('.', 'nvarchar(max)'), 1, 2, N'');

    CREATE TABLE #sc9 (
        c9_filial nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        c9_pedido nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        c9_item nvarchar(4) COLLATE DATABASE_DEFAULT NOT NULL,
        c9_sequen nvarchar(3) COLLATE DATABASE_DEFAULT NOT NULL,
        c9_produto nvarchar(30) COLLATE DATABASE_DEFAULT NOT NULL,
        c9_qtdlib float NOT NULL,
        c9_prcven float NOT NULL,
        c9_datalib nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        c9_blest nvarchar(2) COLLATE DATABASE_DEFAULT NOT NULL,
        c9_blcred nvarchar(2) COLLATE DATABASE_DEFAULT NOT NULL,
        c9_nfiscal nvarchar(9) COLLATE DATABASE_DEFAULT NOT NULL,
        c9_serienf nvarchar(3) COLLATE DATABASE_DEFAULT NOT NULL,
        c9_blwms nvarchar(2) COLLATE DATABASE_DEFAULT NOT NULL,
        c9_iddcf nvarchar(6) COLLATE DATABASE_DEFAULT NOT NULL,
        c9_carga nvarchar(6) COLLATE DATABASE_DEFAULT NOT NULL,
        extras nvarchar(max) COLLATE DATABASE_DEFAULT NULL,
        c5_emissao nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        r_e_c_n_o_ int NOT NULL PRIMARY KEY
    );
    SET @remota = N'SELECT C9.C9_FILIAL, C9.C9_PEDIDO, C9.C9_ITEM, C9.C9_SEQUEN, C9.C9_PRODUTO, C9.C9_QTDLIB, C9.C9_PRCVEN, '
        + N'C9.C9_DATALIB, C9.C9_BLEST, C9.C9_BLCRED, C9.C9_NFISCAL, C9.C9_SERIENF, C9.C9_BLWMS AS BLWMS, C9.C9_IDDCF AS IDDCF, '
        + N'C9.C9_CARGA AS CARGA9, C5.C5_EMISSAO, C9.R_E_C_N_O_ AS C9_RECNO' + @rem9 + N' '
        + N'FROM CMT8F4_145045_PR_PD.dbo.SC9010 C9 '
        + N'JOIN CMT8F4_145045_PR_PD.dbo.SC5010 C5 ON C5.C5_FILIAL = C9.C9_FILIAL AND C5.C5_NUM = C9.C9_PEDIDO AND C5.D_E_L_E_T_ = '' '' '
        + N'WHERE C9.D_E_L_E_T_ = '' '' AND C5.C5_EMISSAO >= ''' + @corte + N'''';
    SET @sql = N'INSERT INTO #sc9 (c9_filial, c9_pedido, c9_item, c9_sequen, c9_produto, c9_qtdlib, c9_prcven, c9_datalib, '
        + N'c9_blest, c9_blcred, c9_nfiscal, c9_serienf, c9_blwms, c9_iddcf, c9_carga, extras, c5_emissao, r_e_c_n_o_) '
        + N'SELECT LEFT(RTRIM(q.C9_FILIAL), 8), LEFT(RTRIM(q.C9_PEDIDO), 10), LEFT(RTRIM(q.C9_ITEM), 4), LEFT(RTRIM(q.C9_SEQUEN), 3), '
        + N'LEFT(RTRIM(q.C9_PRODUTO), 30), ISNULL(q.C9_QTDLIB, 0), ISNULL(q.C9_PRCVEN, 0), LEFT(RTRIM(q.C9_DATALIB), 8), '
        + N'LEFT(RTRIM(q.C9_BLEST), 2), LEFT(RTRIM(q.C9_BLCRED), 2), LEFT(RTRIM(q.C9_NFISCAL), 9), LEFT(RTRIM(q.C9_SERIENF), 3), '
        + N'LEFT(RTRIM(ISNULL(q.BLWMS, '''')), 2), LEFT(RTRIM(ISNULL(q.IDDCF, '''')), 6), LEFT(RTRIM(ISNULL(q.CARGA9, '''')), 6), '
        + CASE WHEN @extras9 IS NULL THEN N'NULL' ELSE N'(SELECT ' + @extras9 + N' FOR JSON PATH, WITHOUT_ARRAY_WRAPPER)' END + N', '
        + N'LEFT(RTRIM(q.C5_EMISSAO), 8), q.C9_RECNO '
        + N'FROM OPENQUERY(ALUMBRAPRD, ''' + REPLACE(@remota, N'''', N'''''') + N''') q';
    EXEC sp_executesql @sql;
    -- Liberações só dos itens que vieram (tipos de operação aceitos).
    DELETE s FROM #sc9 s
    WHERE NOT EXISTS (SELECT 1 FROM #pv p WHERE p.c5_filial = s.c9_filial AND p.c5_num = s.c9_pedido AND p.c6_item = s.c9_item);
    SELECT @lidos9 = COUNT(*) FROM #sc9;

    -- 1c) Serviços do WMS (D12010) das liberações da janela, com o nome do operador (DCD010).
    CREATE TABLE #d12 (
        d12_filial nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL, d12_doc nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        d12_serie nvarchar(4) COLLATE DATABASE_DEFAULT NOT NULL, d12_produt nvarchar(30) COLLATE DATABASE_DEFAULT NOT NULL,
        d12_iddcf nvarchar(6) COLLATE DATABASE_DEFAULT NOT NULL, d12_idmov nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        d12_status nvarchar(1) COLLATE DATABASE_DEFAULT NOT NULL, d12_servic nvarchar(3) COLLATE DATABASE_DEFAULT NOT NULL,
        d12_tarefa nvarchar(3) COLLATE DATABASE_DEFAULT NOT NULL, d12_ativid nvarchar(3) COLLATE DATABASE_DEFAULT NOT NULL,
        d12_ordati nvarchar(2) COLLATE DATABASE_DEFAULT NOT NULL, d12_qtdori float NOT NULL, d12_qtdmov float NOT NULL,
        d12_dtgera nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL, d12_hrgera nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        d12_datini nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL, d12_horini nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        d12_datfim nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL, d12_horfim nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        d12_rechum nvarchar(6) COLLATE DATABASE_DEFAULT NOT NULL, recurso_nome nvarchar(30) COLLATE DATABASE_DEFAULT NOT NULL,
        d12_endori nvarchar(15) COLLATE DATABASE_DEFAULT NOT NULL, d12_enddes nvarchar(15) COLLATE DATABASE_DEFAULT NOT NULL,
        d12_carga nvarchar(6) COLLATE DATABASE_DEFAULT NOT NULL, c5_emissao nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        r_e_c_n_o_ int NOT NULL PRIMARY KEY
    );
    SET @remota = N'SELECT D12.D12_FILIAL, D12.D12_DOC, D12.D12_SERIE, D12.D12_PRODUT, D12.D12_IDDCF, D12.D12_IDMOV, D12.D12_STATUS, '
        + N'D12.D12_SERVIC, D12.D12_TAREFA, D12.D12_ATIVID, D12.D12_ORDATI, D12.D12_QTDORI, D12.D12_QTDMOV, D12.D12_DTGERA, '
        + N'D12.D12_HRGERA, D12.D12_DATINI, D12.D12_HORINI, D12.D12_DATFIM, D12.D12_HORFIM, D12.D12_RECHUM, '
        + N'ISNULL(F.DCD_NOMFUN, '''') AS NOMFUN, D12.D12_ENDORI, D12.D12_ENDDES, D12.D12_CARGA, C5.C5_EMISSAO, D12.R_E_C_N_O_ AS D12_RECNO '
        + N'FROM CMT8F4_145045_PR_PD.dbo.D12010 D12 '
        + N'JOIN CMT8F4_145045_PR_PD.dbo.SC5010 C5 ON C5.C5_FILIAL = D12.D12_FILIAL AND C5.C5_NUM = D12.D12_DOC AND C5.D_E_L_E_T_ = '' '' '
        + N'OUTER APPLY (SELECT TOP 1 DCD_NOMFUN FROM CMT8F4_145045_PR_PD.dbo.DCD010 DCD WHERE DCD.DCD_CODFUN = D12.D12_RECHUM '
        + N'AND D12.D12_RECHUM <> '' '' AND DCD.D_E_L_E_T_ = '' '' AND (DCD.DCD_FILIAL = D12.D12_FILIAL OR DCD.DCD_FILIAL = '' '') '
        + N'ORDER BY DCD.DCD_FILIAL DESC) F '
        + N'WHERE D12.D_E_L_E_T_ = '' '' AND D12.D12_ORIGEM = ''SC9'' AND C5.C5_EMISSAO >= ''' + @corte + N'''';
    SET @sql = N'INSERT INTO #d12 SELECT LEFT(RTRIM(D12_FILIAL), 8), LEFT(RTRIM(D12_DOC), 10), LEFT(RTRIM(D12_SERIE), 4), '
        + N'LEFT(RTRIM(D12_PRODUT), 30), LEFT(RTRIM(D12_IDDCF), 6), LEFT(RTRIM(D12_IDMOV), 10), LEFT(RTRIM(D12_STATUS), 1), '
        + N'LEFT(RTRIM(D12_SERVIC), 3), LEFT(RTRIM(D12_TAREFA), 3), LEFT(RTRIM(D12_ATIVID), 3), LEFT(RTRIM(D12_ORDATI), 2), '
        + N'ISNULL(D12_QTDORI, 0), ISNULL(D12_QTDMOV, 0), LEFT(RTRIM(D12_DTGERA), 8), LEFT(RTRIM(D12_HRGERA), 8), '
        + N'LEFT(RTRIM(D12_DATINI), 8), LEFT(RTRIM(D12_HORINI), 8), LEFT(RTRIM(D12_DATFIM), 8), LEFT(RTRIM(D12_HORFIM), 8), '
        + N'LEFT(RTRIM(D12_RECHUM), 6), LEFT(RTRIM(NOMFUN), 30), LEFT(RTRIM(D12_ENDORI), 15), LEFT(RTRIM(D12_ENDDES), 15), '
        + N'LEFT(RTRIM(D12_CARGA), 6), LEFT(RTRIM(C5_EMISSAO), 8), D12_RECNO '
        + N'FROM OPENQUERY(ALUMBRAPRD, ''' + REPLACE(@remota, N'''', N'''''') + N''')';
    EXEC sp_executesql @sql;
    DELETE s FROM #d12 s
    WHERE NOT EXISTS (SELECT 1 FROM #pv p WHERE p.c5_filial = s.d12_filial AND p.c5_num = s.d12_doc AND p.c6_item = s.d12_serie);
    SELECT @lidosD12 = COUNT(*) FROM #d12;

    -- 1d) Volumes / conferência (DCU010): pelo pedido ou, na montagem por carga, pela carga das liberações da janela.
    CREATE TABLE #dcu (
        dcu_filial nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL, dcu_pedido nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        dcu_carga nvarchar(6) COLLATE DATABASE_DEFAULT NOT NULL, dcu_codmnt nvarchar(6) COLLATE DATABASE_DEFAULT NOT NULL,
        dcu_codvol nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL, dcu_datini nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        dcu_horini nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL, dcu_datfim nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        dcu_horfim nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL, dcu_operad nvarchar(6) COLLATE DATABASE_DEFAULT NOT NULL,
        dcu_nomope nvarchar(30) COLLATE DATABASE_DEFAULT NOT NULL, dcu_stconf nvarchar(1) COLLATE DATABASE_DEFAULT NOT NULL,
        dcu_origem nvarchar(1) COLLATE DATABASE_DEFAULT NOT NULL, dcu_docto nvarchar(9) COLLATE DATABASE_DEFAULT NOT NULL,
        c5_emissao nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL, r_e_c_n_o_ int NOT NULL PRIMARY KEY
    );
    -- Campos da DCU010 que podem não existir como coluna (virtuais no dicionário, como DCU_NOMOPE): só os que existem;
    -- os outros vêm vazios. O nome do embalador vem da DCD010 pelo DCU_OPERAD (como o operador da D12).
    CREATE TABLE #colunasDcu (coluna nvarchar(30) COLLATE DATABASE_DEFAULT);
    SET @remota = N'SELECT COLUMN_NAME FROM CMT8F4_145045_PR_PD.INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = ''DCU010''';
    SET @sql = N'INSERT INTO #colunasDcu (coluna) SELECT UPPER(COLUMN_NAME) FROM OPENQUERY(ALUMBRAPRD, '''
        + REPLACE(@remota, N'''', N'''''') + N''')';
    EXEC sp_executesql @sql;
    DECLARE @dcuOpcionais nvarchar(max) = STUFF((
        SELECT N', ' + CASE WHEN EXISTS (SELECT 1 FROM #colunasDcu k WHERE k.coluna = v.campo) THEN N'DCU.' + v.campo ELSE N'''''' END + N' AS ' + v.campo
        FROM (VALUES (1, N'DCU_CODMNT'), (2, N'DCU_CODVOL'), (3, N'DCU_HORINI'), (4, N'DCU_DATFIM'), (5, N'DCU_HORFIM'),
                     (6, N'DCU_STCONF'), (7, N'DCU_ORIGEM'), (8, N'DCU_DOCTO')) v (ordem, campo)
        ORDER BY v.ordem FOR XML PATH(''), TYPE).value('.', 'nvarchar(max)'), 1, 2, N'');
    SET @remota = N'SELECT DCU.DCU_FILIAL, DCU.DCU_PEDIDO, DCU.DCU_CARGA, DCU.DCU_DATINI, DCU.DCU_OPERAD, ' + @dcuOpcionais + N', '
        + N'ISNULL(F.DCD_NOMFUN, '''') AS NOMOPE, ISNULL(P.C5_EMISSAO, K.C5_EMISSAO) AS EMISSAO, DCU.R_E_C_N_O_ AS DCU_RECNO '
        + N'FROM CMT8F4_145045_PR_PD.dbo.DCU010 DCU '
        + N'OUTER APPLY (SELECT TOP 1 DCD_NOMFUN FROM CMT8F4_145045_PR_PD.dbo.DCD010 DCD WHERE DCD.DCD_CODFUN = DCU.DCU_OPERAD '
        + N'AND DCU.DCU_OPERAD <> '' '' AND DCD.D_E_L_E_T_ = '' '' AND (DCD.DCD_FILIAL = DCU.DCU_FILIAL OR DCD.DCD_FILIAL = '' '') '
        + N'ORDER BY DCD.DCD_FILIAL DESC) F '
        + N'OUTER APPLY (SELECT TOP 1 C5.C5_EMISSAO FROM CMT8F4_145045_PR_PD.dbo.SC5010 C5 WHERE C5.C5_FILIAL = DCU.DCU_FILIAL '
        + N'AND C5.C5_NUM = DCU.DCU_PEDIDO AND DCU.DCU_PEDIDO <> '' '' AND C5.D_E_L_E_T_ = '' '') P '
        + N'OUTER APPLY (SELECT MAX(C5.C5_EMISSAO) AS C5_EMISSAO FROM CMT8F4_145045_PR_PD.dbo.SC9010 C9 '
        + N'JOIN CMT8F4_145045_PR_PD.dbo.SC5010 C5 ON C5.C5_FILIAL = C9.C9_FILIAL AND C5.C5_NUM = C9.C9_PEDIDO AND C5.D_E_L_E_T_ = '' '' '
        + N'WHERE DCU.DCU_CARGA <> '' '' AND C9.C9_FILIAL = DCU.DCU_FILIAL AND C9.C9_CARGA = DCU.DCU_CARGA AND C9.D_E_L_E_T_ = '' '') K '
        + N'WHERE DCU.D_E_L_E_T_ = '' '' AND ISNULL(P.C5_EMISSAO, K.C5_EMISSAO) >= ''' + @corte + N'''';
    SET @sql = N'INSERT INTO #dcu SELECT LEFT(RTRIM(DCU_FILIAL), 8), LEFT(RTRIM(DCU_PEDIDO), 10), LEFT(RTRIM(DCU_CARGA), 6), '
        + N'LEFT(RTRIM(DCU_CODMNT), 6), LEFT(RTRIM(DCU_CODVOL), 10), LEFT(RTRIM(DCU_DATINI), 8), LEFT(RTRIM(DCU_HORINI), 8), '
        + N'LEFT(RTRIM(DCU_DATFIM), 8), LEFT(RTRIM(DCU_HORFIM), 8), LEFT(RTRIM(DCU_OPERAD), 6), LEFT(RTRIM(NOMOPE), 30), '
        + N'LEFT(RTRIM(DCU_STCONF), 1), LEFT(RTRIM(DCU_ORIGEM), 1), LEFT(RTRIM(DCU_DOCTO), 9), LEFT(RTRIM(EMISSAO), 8), DCU_RECNO '
        + N'FROM OPENQUERY(ALUMBRAPRD, ''' + REPLACE(@remota, N'''', N'''''') + N''')';
    EXEC sp_executesql @sql;
    SELECT @lidosDcu = COUNT(*) FROM #dcu;

    -- 1e) Itens faturados (SD2010) dos pedidos da janela.
    CREATE TABLE #sd2 (
        d2_filial nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL, d2_pedido nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        d2_itempv nvarchar(4) COLLATE DATABASE_DEFAULT NOT NULL, d2_doc nvarchar(9) COLLATE DATABASE_DEFAULT NOT NULL,
        d2_serie nvarchar(3) COLLATE DATABASE_DEFAULT NOT NULL, d2_cod nvarchar(30) COLLATE DATABASE_DEFAULT NOT NULL,
        d2_emissao nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL, d2_quant float NOT NULL, d2_prcven float NOT NULL,
        d2_total float NOT NULL, c5_emissao nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL, r_e_c_n_o_ int NOT NULL PRIMARY KEY
    );
    SET @remota = N'SELECT D2.D2_FILIAL, D2.D2_PEDIDO, D2.D2_ITEMPV, D2.D2_DOC, D2.D2_SERIE, D2.D2_COD, D2.D2_EMISSAO, D2.D2_QUANT, '
        + N'D2.D2_PRCVEN, D2.D2_TOTAL, C5.C5_EMISSAO, D2.R_E_C_N_O_ AS D2_RECNO '
        + N'FROM CMT8F4_145045_PR_PD.dbo.SD2010 D2 '
        + N'JOIN CMT8F4_145045_PR_PD.dbo.SC5010 C5 ON C5.C5_FILIAL = D2.D2_FILIAL AND C5.C5_NUM = D2.D2_PEDIDO AND C5.D_E_L_E_T_ = '' '' '
        + N'WHERE D2.D_E_L_E_T_ = '' '' AND D2.D2_PEDIDO <> '' '' AND C5.C5_EMISSAO >= ''' + @corte + N'''';
    SET @sql = N'INSERT INTO #sd2 SELECT LEFT(RTRIM(D2_FILIAL), 8), LEFT(RTRIM(D2_PEDIDO), 10), LEFT(RTRIM(D2_ITEMPV), 4), '
        + N'LEFT(RTRIM(D2_DOC), 9), LEFT(RTRIM(D2_SERIE), 3), LEFT(RTRIM(D2_COD), 30), LEFT(RTRIM(D2_EMISSAO), 8), '
        + N'ISNULL(D2_QUANT, 0), ISNULL(D2_PRCVEN, 0), ISNULL(D2_TOTAL, 0), LEFT(RTRIM(C5_EMISSAO), 8), D2_RECNO '
        + N'FROM OPENQUERY(ALUMBRAPRD, ''' + REPLACE(@remota, N'''', N'''''') + N''')';
    EXEC sp_executesql @sql;
    DELETE s FROM #sd2 s
    WHERE NOT EXISTS (SELECT 1 FROM #pv p WHERE p.c5_filial = s.d2_filial AND p.c5_num = s.d2_pedido AND p.c6_item = s.d2_itempv);
    SELECT @lidosD2 = COUNT(*) FROM #sd2;

    BEGIN TRANSACTION;

    -- 2) Itens DA JANELA que não vieram (excluídos no Protheus, item ou cabeçalho, ou apagados de vez): apaga do portal.
    --    O histórico (antes do corte) não é tocado.
    DELETE t FROM dbo.pedidos_venda t
    WHERE t.c5_emissao >= @corte
      AND NOT EXISTS (SELECT 1 FROM #pv s WHERE s.r_e_c_n_o_ = t.r_e_c_n_o_);
    SET @excluidos = @@ROWCOUNT;

    -- 3) MERGE pelo R_E_C_N_O_ do item: novos e alterados (só os que mudaram algum campo).
    MERGE dbo.pedidos_venda WITH (HOLDLOCK) AS t
    USING #pv AS s ON t.r_e_c_n_o_ = s.r_e_c_n_o_
    WHEN MATCHED AND EXISTS (
        SELECT s.c5_filial, s.c5_num, s.c5_tipo, s.c5_cliente, s.c5_lojacli, s.cliente_nome, s.c5_condpag, s.c5_emissao,
               s.c5_vend1, s.c5_transp, s.c5_nota, s.c5_serie, s.c5_liberok, s.c6_item, s.c6_produto, s.c6_descri, s.c6_um,
               s.c6_qtdven, s.c6_prcven, s.c6_valor, s.c6_qtdent, s.c6_entreg, s.c6_tes, s.c6_local, s.c6_nota, s.c6_serie,
               s.c6_datfat, s.c6_blq, s.c6_numop, s.c6_itemop, s.c6_pedcli, s.c6_oper, s.situacao, s.c5_recno
        EXCEPT
        SELECT t.c5_filial, t.c5_num, t.c5_tipo, t.c5_cliente, t.c5_lojacli, t.cliente_nome, t.c5_condpag, t.c5_emissao,
               t.c5_vend1, t.c5_transp, t.c5_nota, t.c5_serie, t.c5_liberok, t.c6_item, t.c6_produto, t.c6_descri, t.c6_um,
               t.c6_qtdven, t.c6_prcven, t.c6_valor, t.c6_qtdent, t.c6_entreg, t.c6_tes, t.c6_local, t.c6_nota, t.c6_serie,
               t.c6_datfat, t.c6_blq, t.c6_numop, t.c6_itemop, t.c6_pedcli, t.c6_oper, t.situacao, t.c5_recno
    ) THEN UPDATE SET
        c5_filial = s.c5_filial, c5_num = s.c5_num, c5_tipo = s.c5_tipo, c5_cliente = s.c5_cliente, c5_lojacli = s.c5_lojacli,
        cliente_nome = s.cliente_nome, c5_condpag = s.c5_condpag, c5_emissao = s.c5_emissao, c5_vend1 = s.c5_vend1,
        c5_transp = s.c5_transp, c5_nota = s.c5_nota, c5_serie = s.c5_serie, c5_liberok = s.c5_liberok, c6_item = s.c6_item,
        c6_produto = s.c6_produto, c6_descri = s.c6_descri, c6_um = s.c6_um, c6_qtdven = s.c6_qtdven, c6_prcven = s.c6_prcven,
        c6_valor = s.c6_valor, c6_qtdent = s.c6_qtdent, c6_entreg = s.c6_entreg, c6_tes = s.c6_tes, c6_local = s.c6_local,
        c6_nota = s.c6_nota, c6_serie = s.c6_serie, c6_datfat = s.c6_datfat, c6_blq = s.c6_blq, c6_numop = s.c6_numop,
        c6_itemop = s.c6_itemop, c6_pedcli = s.c6_pedcli, c6_oper = s.c6_oper, situacao = s.situacao, c5_recno = s.c5_recno, sincronizado_em = @agora
    WHEN NOT MATCHED BY TARGET THEN INSERT (
        c5_filial, c5_num, c5_tipo, c5_cliente, c5_lojacli, cliente_nome, c5_condpag, c5_emissao, c5_vend1, c5_transp,
        c5_nota, c5_serie, c5_liberok, c6_item, c6_produto, c6_descri, c6_um, c6_qtdven, c6_prcven, c6_valor, c6_qtdent,
        c6_entreg, c6_tes, c6_local, c6_nota, c6_serie, c6_datfat, c6_blq, c6_numop, c6_itemop, c6_pedcli, c6_oper, situacao,
        c5_recno, r_e_c_n_o_, sincronizado_em
    ) VALUES (
        s.c5_filial, s.c5_num, s.c5_tipo, s.c5_cliente, s.c5_lojacli, s.cliente_nome, s.c5_condpag, s.c5_emissao, s.c5_vend1,
        s.c5_transp, s.c5_nota, s.c5_serie, s.c5_liberok, s.c6_item, s.c6_produto, s.c6_descri, s.c6_um, s.c6_qtdven,
        s.c6_prcven, s.c6_valor, s.c6_qtdent, s.c6_entreg, s.c6_tes, s.c6_local, s.c6_nota, s.c6_serie, s.c6_datfat,
        s.c6_blq, s.c6_numop, s.c6_itemop, s.c6_pedcli, s.c6_oper, s.situacao, s.c5_recno, s.r_e_c_n_o_, @agora
    )
    OUTPUT $action INTO @acoes (acao);

    -- 4) Liberações DA JANELA que não vieram (estornadas ou excluídas no Protheus): apaga do portal.
    DELETE t FROM dbo.pedidos_venda_liberacoes t
    WHERE t.c5_emissao >= @corte
      AND NOT EXISTS (SELECT 1 FROM #sc9 s WHERE s.r_e_c_n_o_ = t.r_e_c_n_o_);
    SET @excluidos += @@ROWCOUNT;

    -- 5) MERGE das liberações pelo R_E_C_N_O_ da SC9 (só as que mudaram).
    MERGE dbo.pedidos_venda_liberacoes WITH (HOLDLOCK) AS t
    USING #sc9 AS s ON t.r_e_c_n_o_ = s.r_e_c_n_o_
    WHEN MATCHED AND EXISTS (
        SELECT s.c9_filial, s.c9_pedido, s.c9_item, s.c9_sequen, s.c9_produto, s.c9_qtdlib, s.c9_prcven, s.c9_datalib,
               s.c9_blest, s.c9_blcred, s.c9_nfiscal, s.c9_serienf, s.c9_blwms, s.c9_iddcf, s.c9_carga, s.extras, s.c5_emissao
        EXCEPT
        SELECT t.c9_filial, t.c9_pedido, t.c9_item, t.c9_sequen, t.c9_produto, t.c9_qtdlib, t.c9_prcven, t.c9_datalib,
               t.c9_blest, t.c9_blcred, t.c9_nfiscal, t.c9_serienf, t.c9_blwms, t.c9_iddcf, t.c9_carga, t.extras, t.c5_emissao
    ) THEN UPDATE SET
        c9_filial = s.c9_filial, c9_pedido = s.c9_pedido, c9_item = s.c9_item, c9_sequen = s.c9_sequen, c9_produto = s.c9_produto,
        c9_qtdlib = s.c9_qtdlib, c9_prcven = s.c9_prcven, c9_datalib = s.c9_datalib, c9_blest = s.c9_blest, c9_blcred = s.c9_blcred,
        c9_nfiscal = s.c9_nfiscal, c9_serienf = s.c9_serienf, c9_blwms = s.c9_blwms, c9_iddcf = s.c9_iddcf, c9_carga = s.c9_carga,
        extras = s.extras, c5_emissao = s.c5_emissao, sincronizado_em = @agora
    WHEN NOT MATCHED BY TARGET THEN INSERT (
        c9_filial, c9_pedido, c9_item, c9_sequen, c9_produto, c9_qtdlib, c9_prcven, c9_datalib, c9_blest, c9_blcred, c9_nfiscal,
        c9_serienf, c9_blwms, c9_iddcf, c9_carga, extras, c5_emissao, r_e_c_n_o_, sincronizado_em
    ) VALUES (
        s.c9_filial, s.c9_pedido, s.c9_item, s.c9_sequen, s.c9_produto, s.c9_qtdlib, s.c9_prcven, s.c9_datalib, s.c9_blest,
        s.c9_blcred, s.c9_nfiscal, s.c9_serienf, s.c9_blwms, s.c9_iddcf, s.c9_carga, s.extras, s.c5_emissao, s.r_e_c_n_o_, @agora
    )
    OUTPUT $action INTO @acoes (acao);

    -- 5b) Serviços do WMS (D12): apaga os da janela que não vieram (só com leitura) e MERGE pelo R_E_C_N_O_.
    IF @lidosD12 > 0
    BEGIN
        DELETE t FROM dbo.pedidos_venda_wms t
        WHERE t.c5_emissao >= @corte AND NOT EXISTS (SELECT 1 FROM #d12 s WHERE s.r_e_c_n_o_ = t.r_e_c_n_o_);
        SET @excluidos += @@ROWCOUNT;
    END;
    MERGE dbo.pedidos_venda_wms WITH (HOLDLOCK) AS t
    USING #d12 AS s ON t.r_e_c_n_o_ = s.r_e_c_n_o_
    WHEN MATCHED AND EXISTS (
        SELECT s.d12_filial, s.d12_doc, s.d12_serie, s.d12_produt, s.d12_iddcf, s.d12_idmov, s.d12_status, s.d12_servic, s.d12_tarefa,
               s.d12_ativid, s.d12_ordati, s.d12_qtdori, s.d12_qtdmov, s.d12_dtgera, s.d12_hrgera, s.d12_datini, s.d12_horini,
               s.d12_datfim, s.d12_horfim, s.d12_rechum, s.recurso_nome, s.d12_endori, s.d12_enddes, s.d12_carga, s.c5_emissao
        EXCEPT
        SELECT t.d12_filial, t.d12_doc, t.d12_serie, t.d12_produt, t.d12_iddcf, t.d12_idmov, t.d12_status, t.d12_servic, t.d12_tarefa,
               t.d12_ativid, t.d12_ordati, t.d12_qtdori, t.d12_qtdmov, t.d12_dtgera, t.d12_hrgera, t.d12_datini, t.d12_horini,
               t.d12_datfim, t.d12_horfim, t.d12_rechum, t.recurso_nome, t.d12_endori, t.d12_enddes, t.d12_carga, t.c5_emissao
    ) THEN UPDATE SET
        d12_filial = s.d12_filial, d12_doc = s.d12_doc, d12_serie = s.d12_serie, d12_produt = s.d12_produt, d12_iddcf = s.d12_iddcf,
        d12_idmov = s.d12_idmov, d12_status = s.d12_status, d12_servic = s.d12_servic, d12_tarefa = s.d12_tarefa,
        d12_ativid = s.d12_ativid, d12_ordati = s.d12_ordati, d12_qtdori = s.d12_qtdori, d12_qtdmov = s.d12_qtdmov,
        d12_dtgera = s.d12_dtgera, d12_hrgera = s.d12_hrgera, d12_datini = s.d12_datini, d12_horini = s.d12_horini,
        d12_datfim = s.d12_datfim, d12_horfim = s.d12_horfim, d12_rechum = s.d12_rechum, recurso_nome = s.recurso_nome,
        d12_endori = s.d12_endori, d12_enddes = s.d12_enddes, d12_carga = s.d12_carga, c5_emissao = s.c5_emissao,
        sincronizado_em = @agora
    WHEN NOT MATCHED BY TARGET THEN INSERT (
        d12_filial, d12_doc, d12_serie, d12_produt, d12_iddcf, d12_idmov, d12_status, d12_servic, d12_tarefa, d12_ativid,
        d12_ordati, d12_qtdori, d12_qtdmov, d12_dtgera, d12_hrgera, d12_datini, d12_horini, d12_datfim, d12_horfim, d12_rechum,
        recurso_nome, d12_endori, d12_enddes, d12_carga, c5_emissao, r_e_c_n_o_, sincronizado_em
    ) VALUES (
        s.d12_filial, s.d12_doc, s.d12_serie, s.d12_produt, s.d12_iddcf, s.d12_idmov, s.d12_status, s.d12_servic, s.d12_tarefa,
        s.d12_ativid, s.d12_ordati, s.d12_qtdori, s.d12_qtdmov, s.d12_dtgera, s.d12_hrgera, s.d12_datini, s.d12_horini,
        s.d12_datfim, s.d12_horfim, s.d12_rechum, s.recurso_nome, s.d12_endori, s.d12_enddes, s.d12_carga, s.c5_emissao,
        s.r_e_c_n_o_, @agora
    )
    OUTPUT $action INTO @acoes (acao);

    -- 5c) Volumes / conferência (DCU).
    IF @lidosDcu > 0
    BEGIN
        DELETE t FROM dbo.pedidos_venda_volumes t
        WHERE t.c5_emissao >= @corte AND NOT EXISTS (SELECT 1 FROM #dcu s WHERE s.r_e_c_n_o_ = t.r_e_c_n_o_);
        SET @excluidos += @@ROWCOUNT;
    END;
    MERGE dbo.pedidos_venda_volumes WITH (HOLDLOCK) AS t
    USING #dcu AS s ON t.r_e_c_n_o_ = s.r_e_c_n_o_
    WHEN MATCHED AND EXISTS (
        SELECT s.dcu_filial, s.dcu_pedido, s.dcu_carga, s.dcu_codmnt, s.dcu_codvol, s.dcu_datini, s.dcu_horini, s.dcu_datfim,
               s.dcu_horfim, s.dcu_operad, s.dcu_nomope, s.dcu_stconf, s.dcu_origem, s.dcu_docto, s.c5_emissao
        EXCEPT
        SELECT t.dcu_filial, t.dcu_pedido, t.dcu_carga, t.dcu_codmnt, t.dcu_codvol, t.dcu_datini, t.dcu_horini, t.dcu_datfim,
               t.dcu_horfim, t.dcu_operad, t.dcu_nomope, t.dcu_stconf, t.dcu_origem, t.dcu_docto, t.c5_emissao
    ) THEN UPDATE SET
        dcu_filial = s.dcu_filial, dcu_pedido = s.dcu_pedido, dcu_carga = s.dcu_carga, dcu_codmnt = s.dcu_codmnt,
        dcu_codvol = s.dcu_codvol, dcu_datini = s.dcu_datini, dcu_horini = s.dcu_horini, dcu_datfim = s.dcu_datfim,
        dcu_horfim = s.dcu_horfim, dcu_operad = s.dcu_operad, dcu_nomope = s.dcu_nomope, dcu_stconf = s.dcu_stconf,
        dcu_origem = s.dcu_origem, dcu_docto = s.dcu_docto, c5_emissao = s.c5_emissao, sincronizado_em = @agora
    WHEN NOT MATCHED BY TARGET THEN INSERT (
        dcu_filial, dcu_pedido, dcu_carga, dcu_codmnt, dcu_codvol, dcu_datini, dcu_horini, dcu_datfim, dcu_horfim, dcu_operad,
        dcu_nomope, dcu_stconf, dcu_origem, dcu_docto, c5_emissao, r_e_c_n_o_, sincronizado_em
    ) VALUES (
        s.dcu_filial, s.dcu_pedido, s.dcu_carga, s.dcu_codmnt, s.dcu_codvol, s.dcu_datini, s.dcu_horini, s.dcu_datfim,
        s.dcu_horfim, s.dcu_operad, s.dcu_nomope, s.dcu_stconf, s.dcu_origem, s.dcu_docto, s.c5_emissao, s.r_e_c_n_o_, @agora
    )
    OUTPUT $action INTO @acoes (acao);

    -- 5d) Itens faturados (SD2).
    IF @lidosD2 > 0
    BEGIN
        DELETE t FROM dbo.pedidos_venda_notas t
        WHERE t.c5_emissao >= @corte AND NOT EXISTS (SELECT 1 FROM #sd2 s WHERE s.r_e_c_n_o_ = t.r_e_c_n_o_);
        SET @excluidos += @@ROWCOUNT;
    END;
    MERGE dbo.pedidos_venda_notas WITH (HOLDLOCK) AS t
    USING #sd2 AS s ON t.r_e_c_n_o_ = s.r_e_c_n_o_
    WHEN MATCHED AND EXISTS (
        SELECT s.d2_filial, s.d2_pedido, s.d2_itempv, s.d2_doc, s.d2_serie, s.d2_cod, s.d2_emissao, s.d2_quant, s.d2_prcven,
               s.d2_total, s.c5_emissao
        EXCEPT
        SELECT t.d2_filial, t.d2_pedido, t.d2_itempv, t.d2_doc, t.d2_serie, t.d2_cod, t.d2_emissao, t.d2_quant, t.d2_prcven,
               t.d2_total, t.c5_emissao
    ) THEN UPDATE SET
        d2_filial = s.d2_filial, d2_pedido = s.d2_pedido, d2_itempv = s.d2_itempv, d2_doc = s.d2_doc, d2_serie = s.d2_serie,
        d2_cod = s.d2_cod, d2_emissao = s.d2_emissao, d2_quant = s.d2_quant, d2_prcven = s.d2_prcven, d2_total = s.d2_total,
        c5_emissao = s.c5_emissao, sincronizado_em = @agora
    WHEN NOT MATCHED BY TARGET THEN INSERT (
        d2_filial, d2_pedido, d2_itempv, d2_doc, d2_serie, d2_cod, d2_emissao, d2_quant, d2_prcven, d2_total, c5_emissao,
        r_e_c_n_o_, sincronizado_em
    ) VALUES (
        s.d2_filial, s.d2_pedido, s.d2_itempv, s.d2_doc, s.d2_serie, s.d2_cod, s.d2_emissao, s.d2_quant, s.d2_prcven, s.d2_total,
        s.c5_emissao, s.r_e_c_n_o_, @agora
    )
    OUTPUT $action INTO @acoes (acao);

    -- Liga os itens da janela ao cliente (dbo.clientes, de dbo.sp_sincronizar_clientes), filial do pedido ou
    -- compartilhada; só os que mudaram. O pedido novo já nasce ligado; o histórico é ligado pela procedure dos clientes.
    WITH vinculo AS (
        SELECT p.id, p.cliente_id, c.id AS novo
        FROM dbo.pedidos_venda p
        OUTER APPLY (
            SELECT TOP 1 c.id FROM dbo.clientes c
            WHERE c.a1_cod = p.c5_cliente AND c.a1_loja = p.c5_lojacli AND (c.a1_filial = p.c5_filial OR c.a1_filial = '')
            ORDER BY c.a1_filial DESC
        ) c
        WHERE p.c5_emissao >= @corte
    )
    UPDATE v SET cliente_id = novo FROM vinculo v
    WHERE ISNULL(v.cliente_id, 0) <> ISNULL(v.novo, 0);

    COMMIT TRANSACTION;

    -- 6) Etapas dos pedidos (Faturamento), em SQL, sem devolver linha (o resumo abaixo é a única linha da procedure).
    EXEC dbo.sp_calcular_etapas_pedidos_venda @devolver = 0, @alterados = @etapas OUTPUT;

    SELECT ISNULL(@lidos, 0) + @lidos9 + @lidosD12 + @lidosDcu + @lidosD2 AS lidos,
           (SELECT COUNT(*) FROM @acoes WHERE acao = 'INSERT') AS novos,
           (SELECT COUNT(*) FROM @acoes WHERE acao = 'UPDATE') AS atualizados,
           @excluidos AS excluidos,
           0 AS ignorados,
           @ultimo AS ultimo_recno,
           @corte AS corte,
           @etapas AS etapas;
END
