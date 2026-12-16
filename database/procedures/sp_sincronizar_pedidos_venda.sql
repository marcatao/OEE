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
 *   itens de outros tipos não vêm e saem do portal (os da janela).
 * - Itens antigos ainda sem C6_OPER no portal: a execução seguinte relê TUDO uma vez (carga completa com o filtro de
 *   tipos), e o histórico fica só com os tipos aceitos.
 * - Janela de 3 meses (pedido do usuário em 16/12/2026: era 6, ficou lento): só os pedidos com C5_EMISSAO nos últimos 3 meses são lidos, incluídos, alterados e apagados;
 *   os mais antigos ficam no portal como histórico, sem mexer. Com a tabela do portal VAZIA, faz a carga geral (tudo).
 * - A junção (item × cabeçalho × cliente) roda no servidor do Protheus (OPENQUERY): só vêm pela rede os itens não
 *   excluídos de pedidos não excluídos da janela, já com o cabeçalho;
 * - cliente: SA1 pelo C5_CLIENTE + C5_LOJACLI, na filial do pedido ou compartilhada (em branco); cliente_id = o
 *   cadastro em dbo.clientes (sp_sincronizar_clientes), ligado nos itens da janela;
 * - MERGE pelo R_E_C_N_O_ do item: inclui os novos e altera só os que mudaram algum campo;
 * - APAGA do portal os itens DA JANELA que não vieram (excluídos no Protheus, item ou cabeçalho, ou apagados de vez);
 * - situacao: eliminado (C6_BLQ = 'R', resíduo) > faturado (entregue >= vendido) > parcial (entregue > 0) > aberto.
 * Por segurança, leitura vazia com pedidos da janela no portal = erro (nada é apagado).
 * STATUS DO PEDIDO (pedido do usuário em 16/12/2026; substitui a SC9, D12, DCU e SD2, que NÃO são mais lidas): vem do
 *   próprio SC5, campo C5_XSTEX (AX carteira, AL expedição, EX separação, EC conferência, AT logística, AF aguardando
 *   faturamento, FT faturado, 996 cancelado), com a data de cada status (C5_XDTAX, C5_XDTAL, C5_XDTEX, C5_XDTEC,
 *   C5_XDTAT, C5_XDTAF, C5_XDTFT, C5_XDT996), copiados em cada item (pedidos_venda).
 * - Além dos emitidos nos últimos 3 meses, também vêm os pedidos de qualquer data ainda em aberto (C5_XSTEX AX, AL,
 *   EX, EC, AT ou AF) e os faturados ou cancelados nos últimos 3 meses (C5_XDTFT / C5_XDT996): o status de um pedido
 *   antigo nunca fica parado no portal. Itens desses pedidos que sumiram do Protheus também saem do portal.
 * ETAPAS: no fim, chama dbo.sp_calcular_etapas_pedidos_venda (resumo de cada pedido em dbo.pedidos_venda_etapas: status,
 * datas e valores). O portal NUNCA lê o Protheus direto e só faz EXEC desta procedure: tudo acontece aqui.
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
    -- Janela: pedidos emitidos a partir de hoje − 3 meses (AAAAMMDD, como o C5_EMISSAO). Portal vazio = carga geral.
    DECLARE @corte varchar(8) = CONVERT(varchar(8), DATEADD(MONTH, -3, CAST(GETDATE() AS date)), 112);
    IF NOT EXISTS (SELECT 1 FROM dbo.pedidos_venda) SET @corte = '00000000';
    -- Itens do portal ainda sem tipo de operação (gravados antes do filtro de C6_OPER): relê TUDO uma vez, para o
    -- histórico ficar só com os tipos aceitos (os de outros tipos saem do portal). Depois volta à janela de 3 meses.
    IF EXISTS (SELECT 1 FROM dbo.pedidos_venda WHERE c6_oper = '' AND c5_emissao >= '00000000') SET @corte = '00000000';
    DECLARE @lidos int, @ultimo int, @excluidos int = 0, @etapas int = 0;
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
        c5_xstex nvarchar(3) COLLATE DATABASE_DEFAULT NOT NULL,
        c5_xdtax nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        c5_xdtal nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        c5_xdtex nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        c5_xdtec nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        c5_xdtat nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        c5_xdtaf nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        c5_xdtft nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        c5_xdt996 nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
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
        + N'C6.C6_ITEMOP, C6.C6_PEDCLI, C6.C6_OPER, C5.C5_XSTEX, C5.C5_XDTAX, C5.C5_XDTAL, C5.C5_XDTEX, C5.C5_XDTEC, C5.C5_XDTAT, C5.C5_XDTAF, C5.C5_XDTFT, C5.C5_XDT996, '
        + N'C5.R_E_C_N_O_ AS C5_RECNO, C6.R_E_C_N_O_ AS C6_RECNO '
        + N'FROM CMT8F4_145045_PR_PD.dbo.SC6010 C6 '
        + N'JOIN CMT8F4_145045_PR_PD.dbo.SC5010 C5 ON C5.C5_FILIAL = C6.C6_FILIAL AND C5.C5_NUM = C6.C6_NUM AND C5.D_E_L_E_T_ = '' '' '
        + N'OUTER APPLY (SELECT TOP 1 A1_NOME FROM CMT8F4_145045_PR_PD.dbo.SA1010 SA1 '
        + N'WHERE SA1.A1_COD = C5.C5_CLIENTE AND SA1.A1_LOJA = C5.C5_LOJACLI AND SA1.D_E_L_E_T_ = '' '' '
        + N'AND (SA1.A1_FILIAL = C5.C5_FILIAL OR SA1.A1_FILIAL = '' '') ORDER BY SA1.A1_FILIAL DESC) A1 '
        + N'WHERE C6.D_E_L_E_T_ = '' '' AND C6.C6_OPER IN (' + @tipos + N') '
        + N'AND (C5.C5_EMISSAO >= ''' + @corte + N''' OR C5.C5_XDTFT >= ''' + @corte + N''' OR C5.C5_XDT996 >= ''' + @corte + N''' '
        + N'OR C5.C5_XSTEX IN (''AX'', ''AL'', ''EX'', ''EC'', ''AT'', ''AF''))';
    SET @sql = N'INSERT INTO #pv (c5_filial, c5_num, c5_tipo, c5_cliente, c5_lojacli, cliente_nome, c5_condpag, c5_emissao, '
        + N'c5_vend1, c5_transp, c5_nota, c5_serie, c5_liberok, c6_item, c6_produto, c6_descri, c6_um, c6_qtdven, c6_prcven, '
        + N'c6_valor, c6_qtdent, c6_entreg, c6_tes, c6_local, c6_nota, c6_serie, c6_datfat, c6_blq, c6_numop, c6_itemop, '
        + N'c6_pedcli, c6_oper, c5_xstex, c5_xdtax, c5_xdtal, c5_xdtex, c5_xdtec, c5_xdtat, c5_xdtaf, c5_xdtft, c5_xdt996, situacao, c5_recno, r_e_c_n_o_) '
        + N'SELECT LEFT(RTRIM(C5_FILIAL), 8), LEFT(RTRIM(C5_NUM), 10), LEFT(RTRIM(C5_TIPO), 1), LEFT(RTRIM(C5_CLIENTE), 10), '
        + N'LEFT(RTRIM(C5_LOJACLI), 4), LEFT(RTRIM(A1_NOME), 60), LEFT(RTRIM(C5_CONDPAG), 3), LEFT(RTRIM(C5_EMISSAO), 8), '
        + N'LEFT(RTRIM(C5_VEND1), 10), LEFT(RTRIM(C5_TRANSP), 10), LEFT(RTRIM(C5_NOTA), 9), LEFT(RTRIM(C5_SERIE), 3), '
        + N'LEFT(RTRIM(C5_LIBEROK), 1), LEFT(RTRIM(C6_ITEM), 4), LEFT(RTRIM(C6_PRODUTO), 30), LEFT(RTRIM(C6_DESCRI), 60), '
        + N'LEFT(RTRIM(C6_UM), 2), ISNULL(C6_QTDVEN, 0), ISNULL(C6_PRCVEN, 0), ISNULL(C6_VALOR, 0), ISNULL(C6_QTDENT, 0), '
        + N'LEFT(RTRIM(C6_ENTREG), 8), LEFT(RTRIM(C6_TES), 3), LEFT(RTRIM(C6_LOCAL), 4), LEFT(RTRIM(C6_NOTA), 9), '
        + N'LEFT(RTRIM(C6_SERIE), 3), LEFT(RTRIM(C6_DATFAT), 8), LEFT(RTRIM(C6_BLQ), 2), LEFT(RTRIM(C6_NUMOP), 10), '
        + N'LEFT(RTRIM(C6_ITEMOP), 4), LEFT(RTRIM(C6_PEDCLI), 20), LEFT(LTRIM(RTRIM(C6_OPER)), 2), '
        + N'LEFT(UPPER(LTRIM(RTRIM(ISNULL(C5_XSTEX, '''')))), 3), LEFT(UPPER(LTRIM(RTRIM(ISNULL(C5_XDTAX, '''')))), 8), LEFT(UPPER(LTRIM(RTRIM(ISNULL(C5_XDTAL, '''')))), 8), LEFT(UPPER(LTRIM(RTRIM(ISNULL(C5_XDTEX, '''')))), 8), LEFT(UPPER(LTRIM(RTRIM(ISNULL(C5_XDTEC, '''')))), 8), LEFT(UPPER(LTRIM(RTRIM(ISNULL(C5_XDTAT, '''')))), 8), LEFT(UPPER(LTRIM(RTRIM(ISNULL(C5_XDTAF, '''')))), 8), LEFT(UPPER(LTRIM(RTRIM(ISNULL(C5_XDTFT, '''')))), 8), LEFT(UPPER(LTRIM(RTRIM(ISNULL(C5_XDT996, '''')))), 8), '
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
        RAISERROR(N'A leitura da SC5010/SC6010 no ALUMBRAPRD não trouxe nenhum item dos últimos 3 meses, mas o portal tem: nada foi apagado. Confira o acesso ao servidor vinculado.', 16, 1);
        RETURN;
    END;

    BEGIN TRANSACTION;

    -- 2) Itens DA JANELA que não vieram (excluídos no Protheus, item ou cabeçalho, ou apagados de vez): apaga do portal.
    --    O histórico (antes do corte) não é tocado.
    DELETE t FROM dbo.pedidos_venda t
    WHERE (t.c5_emissao >= @corte OR EXISTS (SELECT 1 FROM #pv p WHERE p.c5_filial = t.c5_filial AND p.c5_num = t.c5_num))
      AND NOT EXISTS (SELECT 1 FROM #pv s WHERE s.r_e_c_n_o_ = t.r_e_c_n_o_);
    SET @excluidos = @@ROWCOUNT;

    -- 3) MERGE pelo R_E_C_N_O_ do item: novos e alterados (só os que mudaram algum campo).
    MERGE dbo.pedidos_venda WITH (HOLDLOCK) AS t
    USING #pv AS s ON t.r_e_c_n_o_ = s.r_e_c_n_o_
    WHEN MATCHED AND EXISTS (
        SELECT s.c5_filial, s.c5_num, s.c5_tipo, s.c5_cliente, s.c5_lojacli, s.cliente_nome, s.c5_condpag, s.c5_emissao,
               s.c5_vend1, s.c5_transp, s.c5_nota, s.c5_serie, s.c5_liberok, s.c6_item, s.c6_produto, s.c6_descri, s.c6_um,
               s.c6_qtdven, s.c6_prcven, s.c6_valor, s.c6_qtdent, s.c6_entreg, s.c6_tes, s.c6_local, s.c6_nota, s.c6_serie,
               s.c6_datfat, s.c6_blq, s.c6_numop, s.c6_itemop, s.c6_pedcli, s.c6_oper, s.situacao, s.c5_recno,
               s.c5_xstex, s.c5_xdtax, s.c5_xdtal, s.c5_xdtex, s.c5_xdtec, s.c5_xdtat, s.c5_xdtaf, s.c5_xdtft, s.c5_xdt996
        EXCEPT
        SELECT t.c5_filial, t.c5_num, t.c5_tipo, t.c5_cliente, t.c5_lojacli, t.cliente_nome, t.c5_condpag, t.c5_emissao,
               t.c5_vend1, t.c5_transp, t.c5_nota, t.c5_serie, t.c5_liberok, t.c6_item, t.c6_produto, t.c6_descri, t.c6_um,
               t.c6_qtdven, t.c6_prcven, t.c6_valor, t.c6_qtdent, t.c6_entreg, t.c6_tes, t.c6_local, t.c6_nota, t.c6_serie,
               t.c6_datfat, t.c6_blq, t.c6_numop, t.c6_itemop, t.c6_pedcli, t.c6_oper, t.situacao, t.c5_recno,
               t.c5_xstex, t.c5_xdtax, t.c5_xdtal, t.c5_xdtex, t.c5_xdtec, t.c5_xdtat, t.c5_xdtaf, t.c5_xdtft, t.c5_xdt996
    ) THEN UPDATE SET
        c5_filial = s.c5_filial, c5_num = s.c5_num, c5_tipo = s.c5_tipo, c5_cliente = s.c5_cliente, c5_lojacli = s.c5_lojacli,
        cliente_nome = s.cliente_nome, c5_condpag = s.c5_condpag, c5_emissao = s.c5_emissao, c5_vend1 = s.c5_vend1,
        c5_transp = s.c5_transp, c5_nota = s.c5_nota, c5_serie = s.c5_serie, c5_liberok = s.c5_liberok, c6_item = s.c6_item,
        c6_produto = s.c6_produto, c6_descri = s.c6_descri, c6_um = s.c6_um, c6_qtdven = s.c6_qtdven, c6_prcven = s.c6_prcven,
        c6_valor = s.c6_valor, c6_qtdent = s.c6_qtdent, c6_entreg = s.c6_entreg, c6_tes = s.c6_tes, c6_local = s.c6_local,
        c6_nota = s.c6_nota, c6_serie = s.c6_serie, c6_datfat = s.c6_datfat, c6_blq = s.c6_blq, c6_numop = s.c6_numop,
        c6_itemop = s.c6_itemop, c6_pedcli = s.c6_pedcli, c6_oper = s.c6_oper, situacao = s.situacao, c5_recno = s.c5_recno,
        c5_xstex = s.c5_xstex, c5_xdtax = s.c5_xdtax, c5_xdtal = s.c5_xdtal, c5_xdtex = s.c5_xdtex, c5_xdtec = s.c5_xdtec, c5_xdtat = s.c5_xdtat, c5_xdtaf = s.c5_xdtaf, c5_xdtft = s.c5_xdtft, c5_xdt996 = s.c5_xdt996, sincronizado_em = @agora
    WHEN NOT MATCHED BY TARGET THEN INSERT (
        c5_filial, c5_num, c5_tipo, c5_cliente, c5_lojacli, cliente_nome, c5_condpag, c5_emissao, c5_vend1, c5_transp,
        c5_nota, c5_serie, c5_liberok, c6_item, c6_produto, c6_descri, c6_um, c6_qtdven, c6_prcven, c6_valor, c6_qtdent,
        c6_entreg, c6_tes, c6_local, c6_nota, c6_serie, c6_datfat, c6_blq, c6_numop, c6_itemop, c6_pedcli, c6_oper, situacao,
        c5_xstex, c5_xdtax, c5_xdtal, c5_xdtex, c5_xdtec, c5_xdtat, c5_xdtaf, c5_xdtft, c5_xdt996, c5_recno, r_e_c_n_o_, sincronizado_em
    ) VALUES (
        s.c5_filial, s.c5_num, s.c5_tipo, s.c5_cliente, s.c5_lojacli, s.cliente_nome, s.c5_condpag, s.c5_emissao, s.c5_vend1,
        s.c5_transp, s.c5_nota, s.c5_serie, s.c5_liberok, s.c6_item, s.c6_produto, s.c6_descri, s.c6_um, s.c6_qtdven,
        s.c6_prcven, s.c6_valor, s.c6_qtdent, s.c6_entreg, s.c6_tes, s.c6_local, s.c6_nota, s.c6_serie, s.c6_datfat,
        s.c6_blq, s.c6_numop, s.c6_itemop, s.c6_pedcli, s.c6_oper, s.situacao, s.c5_xstex, s.c5_xdtax, s.c5_xdtal, s.c5_xdtex, s.c5_xdtec, s.c5_xdtat, s.c5_xdtaf, s.c5_xdtft, s.c5_xdt996,
        s.c5_recno, s.r_e_c_n_o_, @agora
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
        WHERE p.c5_emissao >= @corte OR EXISTS (SELECT 1 FROM #pv x WHERE x.c5_filial = p.c5_filial AND x.c5_num = p.c5_num)
    )
    UPDATE v SET cliente_id = novo FROM vinculo v
    WHERE ISNULL(v.cliente_id, 0) <> ISNULL(v.novo, 0);

    COMMIT TRANSACTION;

    -- 6) Etapas dos pedidos (Faturamento), em SQL, sem devolver linha (o resumo abaixo é a única linha da procedure).
    EXEC dbo.sp_calcular_etapas_pedidos_venda @devolver = 0, @alterados = @etapas OUTPUT;

    SELECT ISNULL(@lidos, 0) AS lidos,
           (SELECT COUNT(*) FROM @acoes WHERE acao = 'INSERT') AS novos,
           (SELECT COUNT(*) FROM @acoes WHERE acao = 'UPDATE') AS atualizados,
           @excluidos AS excluidos,
           0 AS ignorados,
           @ultimo AS ultimo_recno,
           @corte AS corte,
           @etapas AS etapas;
END
