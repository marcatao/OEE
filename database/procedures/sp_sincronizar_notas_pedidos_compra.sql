/*
 * Notas de entrada e títulos a pagar dos pedidos de compra (Compras › Visão por centro de custo, pedido do usuário em
 * 18/12/2026: "valor pago, se houver a NF lançada para aquele pedido" e "ver os títulos que geraram"). Do servidor
 * vinculado [ALUMBRAPRD].[CMT8F4_145045_PR_PD] (só LEITURA) para o portal —
 *   SD1010 (itens das notas de entrada COM pedido, D1_PEDIDO) + F1_PREFIXO/F1_DUPL da SF1010 → dbo.notas_entrada_compra;
 *   SE2010 gerados pela nota de entrada (E2_ORIGEM MATA100/MATA103)                         → dbo.titulos_pagar_compra.
 * EXEC dbo.sp_sincronizar_notas_pedidos_compra (o portal chama assim, sem parâmetros); @completa = 1 relê tudo.
 * Só o que MUDOU (regra em dbo.sp_protheus_filtro_alterados, como a dos pedidos): marca = maior S_T_A_M_P_/I_N_S_D_T_
 * já gravada; excluídos no Protheus (D_E_L_E_T_ = '*') saem do portal; portal vazio, @completa = 1 ou tabela sem as
 * colunas de controle = carga COMPLETA (apaga o que não veio; leitura completa vazia com dados no portal = erro).
 * O título liga à nota por E2_PREFIXO = F1_PREFIXO, E2_NUM = F1_DUPL, E2_FORNECE + E2_LOJA (feito na TELA,
 * App\Services\Compras\NotasTitulosPedidos). Valor pago = E2_VALOR − E2_SALDO.
 * Instalada pelas migrações (só SQL Server); mudou este arquivo? crie uma migração que chame ProceduresBanco::instalar().
 * Devolve uma linha: lidos, novos, atualizados, excluidos, ignorados, ultimo_recno, modo, titulos_lidos, titulos_novos,
 * titulos_atualizados, titulos_excluidos, modo_titulos.
 */
ALTER PROCEDURE dbo.sp_sincronizar_notas_pedidos_compra
    @completa bit = 0
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    DECLARE @agora datetime = GETUTCDATE();
    DECLARE @sql nvarchar(max), @remota nvarchar(max);
    DECLARE @marca datetime, @filtro nvarchar(400), @modo nvarchar(12), @colunas nvarchar(200);
    DECLARE @marcaE2 datetime, @filtroE2 nvarchar(400), @modoE2 nvarchar(12), @colunasE2 nvarchar(200);
    DECLARE @lidos int, @ultimo int, @excluidos int = 0, @ignorados int = 0, @lidosE2 int = 0, @excluidosE2 int = 0;
    DECLARE @acoes TABLE (acao nvarchar(10));
    DECLARE @acoesE2 TABLE (acao nvarchar(10));

    IF NOT EXISTS (SELECT 1 FROM sys.servers WHERE name = N'ALUMBRAPRD')
    BEGIN
        RAISERROR(N'O servidor vinculado ALUMBRAPRD não existe neste SQL Server (sys.servers). Peça ao TI para criá-lo, com acesso de leitura ao banco CMT8F4_145045_PR_PD.', 16, 1);
        RETURN;
    END;

    -- 0) Desde quando ler cada tabela (NULL = carga completa).
    IF @completa = 0 AND EXISTS (SELECT 1 FROM dbo.notas_entrada_compra)
        SELECT @marca = MAX(m) FROM (SELECT MAX(s_t_a_m_p_) AS m FROM dbo.notas_entrada_compra
                                     UNION ALL SELECT MAX(i_n_s_d_t_) FROM dbo.notas_entrada_compra) x;
    IF @completa = 0 AND EXISTS (SELECT 1 FROM dbo.titulos_pagar_compra)
        SELECT @marcaE2 = MAX(m) FROM (SELECT MAX(s_t_a_m_p_) AS m FROM dbo.titulos_pagar_compra
                                       UNION ALL SELECT MAX(i_n_s_d_t_) FROM dbo.titulos_pagar_compra) x;
    EXEC dbo.sp_protheus_filtro_alterados N'SD1010', @marca, @filtro OUTPUT, @modo OUTPUT, @colunas OUTPUT;
    EXEC dbo.sp_protheus_filtro_alterados N'SE2010', @marcaE2, @filtroE2 OUTPUT, @modoE2 OUTPUT, @colunasE2 OUTPUT;

    CREATE TABLE #sd1 (
        d1_filial nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        d1_doc nvarchar(12) COLLATE DATABASE_DEFAULT NOT NULL,
        d1_serie nvarchar(3) COLLATE DATABASE_DEFAULT NOT NULL,
        d1_fornece nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        d1_loja nvarchar(4) COLLATE DATABASE_DEFAULT NOT NULL,
        d1_item nvarchar(4) COLLATE DATABASE_DEFAULT NOT NULL,
        d1_cod nvarchar(30) COLLATE DATABASE_DEFAULT NOT NULL,
        d1_pedido nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        d1_itempc nvarchar(4) COLLATE DATABASE_DEFAULT NOT NULL,
        d1_quant float NOT NULL,
        d1_vunit float NOT NULL,
        d1_total float NOT NULL,
        d1_valipi float NOT NULL,
        d1_emissao nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        d1_dtdigit nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        f1_prefixo nvarchar(3) COLLATE DATABASE_DEFAULT NOT NULL,
        f1_dupl nvarchar(12) COLLATE DATABASE_DEFAULT NOT NULL,
        d_e_l_e_t_ nchar(1) COLLATE DATABASE_DEFAULT NOT NULL,
        s_t_a_m_p_ datetime NULL,
        i_n_s_d_t_ datetime NULL,
        r_e_c_n_o_ int NOT NULL PRIMARY KEY
    );

    CREATE TABLE #se2 (
        e2_filial nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        e2_prefixo nvarchar(3) COLLATE DATABASE_DEFAULT NOT NULL,
        e2_num nvarchar(12) COLLATE DATABASE_DEFAULT NOT NULL,
        e2_parcela nvarchar(3) COLLATE DATABASE_DEFAULT NOT NULL,
        e2_tipo nvarchar(3) COLLATE DATABASE_DEFAULT NOT NULL,
        e2_fornece nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        e2_loja nvarchar(4) COLLATE DATABASE_DEFAULT NOT NULL,
        e2_emissao nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        e2_vencrea nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        e2_baixa nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        e2_valor float NOT NULL,
        e2_saldo float NOT NULL,
        e2_hist nvarchar(40) COLLATE DATABASE_DEFAULT NOT NULL,
        e2_origem nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        d_e_l_e_t_ nchar(1) COLLATE DATABASE_DEFAULT NOT NULL,
        s_t_a_m_p_ datetime NULL,
        i_n_s_d_t_ datetime NULL,
        r_e_c_n_o_ int NOT NULL PRIMARY KEY
    );

    -- 1) SD1010 com pedido + prefixo/número dos títulos da nota (SF1010 da mesma nota).
    SET @remota = N'SELECT D1.*, ISNULL(F1.F1_PREFIXO, '''') AS F1_PREFIXO, ISNULL(F1.F1_DUPL, '''') AS F1_DUPL FROM ('
        + N'SELECT D1_FILIAL, D1_DOC, D1_SERIE, D1_FORNECE, D1_LOJA, D1_ITEM, D1_COD, D1_PEDIDO, D1_ITEMPC, D1_QUANT, '
        + N'D1_VUNIT, D1_TOTAL, D1_VALIPI, D1_EMISSAO, D1_DTDIGIT, D_E_L_E_T_, ' + @colunas + N', R_E_C_N_O_ '
        + N'FROM CMT8F4_145045_PR_PD.dbo.SD1010 WHERE D1_PEDIDO <> '' '' AND '
        + CASE WHEN @modo = N'incremental' THEN N'1 = 1' + @filtro ELSE N'D_E_L_E_T_ = '' ''' END
        + N') D1 OUTER APPLY (SELECT TOP 1 F1_PREFIXO, F1_DUPL FROM CMT8F4_145045_PR_PD.dbo.SF1010 F1 '
        + N'WHERE F1.D_E_L_E_T_ = '' '' AND F1.F1_FILIAL = D1.D1_FILIAL AND F1.F1_DOC = D1.D1_DOC AND F1.F1_SERIE = D1.D1_SERIE '
        + N'AND F1.F1_FORNECE = D1.D1_FORNECE AND F1.F1_LOJA = D1.D1_LOJA) F1';
    SET @sql = N'INSERT INTO #sd1 (d1_filial, d1_doc, d1_serie, d1_fornece, d1_loja, d1_item, d1_cod, d1_pedido, d1_itempc, '
        + N'd1_quant, d1_vunit, d1_total, d1_valipi, d1_emissao, d1_dtdigit, f1_prefixo, f1_dupl, d_e_l_e_t_, s_t_a_m_p_, '
        + N'i_n_s_d_t_, r_e_c_n_o_) '
        + N'SELECT LEFT(RTRIM(ISNULL(D1_FILIAL, '''')), 8), LEFT(RTRIM(ISNULL(D1_DOC, '''')), 12), LEFT(RTRIM(ISNULL(D1_SERIE, '''')), 3), '
        + N'LEFT(RTRIM(ISNULL(D1_FORNECE, '''')), 10), LEFT(RTRIM(ISNULL(D1_LOJA, '''')), 4), LEFT(RTRIM(ISNULL(D1_ITEM, '''')), 4), '
        + N'LEFT(RTRIM(ISNULL(D1_COD, '''')), 30), LEFT(RTRIM(ISNULL(D1_PEDIDO, '''')), 10), LEFT(RTRIM(ISNULL(D1_ITEMPC, '''')), 4), '
        + N'CAST(ISNULL(D1_QUANT, 0) AS float), CAST(ISNULL(D1_VUNIT, 0) AS float), CAST(ISNULL(D1_TOTAL, 0) AS float), '
        + N'CAST(ISNULL(D1_VALIPI, 0) AS float), LEFT(RTRIM(ISNULL(D1_EMISSAO, '''')), 8), LEFT(RTRIM(ISNULL(D1_DTDIGIT, '''')), 8), '
        + N'LEFT(RTRIM(ISNULL(F1_PREFIXO, '''')), 3), LEFT(RTRIM(ISNULL(F1_DUPL, '''')), 12), '
        + N'CASE WHEN D_E_L_E_T_ = ''*'' THEN ''*'' ELSE '' '' END, S_T_A_M_P_, I_N_S_D_T_, R_E_C_N_O_ '
        + N'FROM OPENQUERY(ALUMBRAPRD, ''' + REPLACE(@remota, N'''', N'''''') + N''')';
    EXEC sp_executesql @sql;

    -- 2) SE2010 gerados pelas notas de entrada.
    SET @remota = N'SELECT E2_FILIAL, E2_PREFIXO, E2_NUM, E2_PARCELA, E2_TIPO, E2_FORNECE, E2_LOJA, E2_EMISSAO, E2_VENCREA, '
        + N'E2_BAIXA, E2_VALOR, E2_SALDO, E2_HIST, E2_ORIGEM, D_E_L_E_T_, ' + @colunasE2 + N', R_E_C_N_O_ '
        + N'FROM CMT8F4_145045_PR_PD.dbo.SE2010 WHERE E2_ORIGEM IN (''MATA100'', ''MATA103'') AND '
        + CASE WHEN @modoE2 = N'incremental' THEN N'1 = 1' + @filtroE2 ELSE N'D_E_L_E_T_ = '' ''' END;
    SET @sql = N'INSERT INTO #se2 (e2_filial, e2_prefixo, e2_num, e2_parcela, e2_tipo, e2_fornece, e2_loja, e2_emissao, '
        + N'e2_vencrea, e2_baixa, e2_valor, e2_saldo, e2_hist, e2_origem, d_e_l_e_t_, s_t_a_m_p_, i_n_s_d_t_, r_e_c_n_o_) '
        + N'SELECT LEFT(RTRIM(ISNULL(E2_FILIAL, '''')), 8), LEFT(RTRIM(ISNULL(E2_PREFIXO, '''')), 3), LEFT(RTRIM(ISNULL(E2_NUM, '''')), 12), '
        + N'LEFT(RTRIM(ISNULL(E2_PARCELA, '''')), 3), LEFT(RTRIM(ISNULL(E2_TIPO, '''')), 3), LEFT(RTRIM(ISNULL(E2_FORNECE, '''')), 10), '
        + N'LEFT(RTRIM(ISNULL(E2_LOJA, '''')), 4), LEFT(RTRIM(ISNULL(E2_EMISSAO, '''')), 8), LEFT(RTRIM(ISNULL(E2_VENCREA, '''')), 8), '
        + N'LEFT(RTRIM(ISNULL(E2_BAIXA, '''')), 8), CAST(ISNULL(E2_VALOR, 0) AS float), CAST(ISNULL(E2_SALDO, 0) AS float), '
        + N'LEFT(RTRIM(ISNULL(E2_HIST, '''')), 40), LEFT(RTRIM(ISNULL(E2_ORIGEM, '''')), 10), '
        + N'CASE WHEN D_E_L_E_T_ = ''*'' THEN ''*'' ELSE '' '' END, S_T_A_M_P_, I_N_S_D_T_, R_E_C_N_O_ '
        + N'FROM OPENQUERY(ALUMBRAPRD, ''' + REPLACE(@remota, N'''', N'''''') + N''')';
    EXEC sp_executesql @sql;

    SELECT @lidos = COUNT(*), @ultimo = MAX(r_e_c_n_o_) FROM #sd1;
    SELECT @lidosE2 = COUNT(*) FROM #se2;

    IF @modo = N'completa' AND @lidos = 0 AND EXISTS (SELECT 1 FROM dbo.notas_entrada_compra)
    BEGIN
        RAISERROR(N'A leitura da SD1010 no ALUMBRAPRD não trouxe nenhuma nota com pedido, mas o portal tem notas: nada foi apagado. Confira o acesso ao servidor vinculado.', 16, 1);
        RETURN;
    END;
    IF @modoE2 = N'completa' AND @lidosE2 = 0 AND EXISTS (SELECT 1 FROM dbo.titulos_pagar_compra)
    BEGIN
        RAISERROR(N'A leitura da SE2010 no ALUMBRAPRD não trouxe nenhum título, mas o portal tem títulos: nada foi apagado. Confira o acesso ao servidor vinculado.', 16, 1);
        RETURN;
    END;

    -- Excluídos no Protheus que nunca vieram para o portal: só contam.
    DELETE s FROM #sd1 s
    WHERE s.d_e_l_e_t_ = '*' AND NOT EXISTS (SELECT 1 FROM dbo.notas_entrada_compra t WHERE t.r_e_c_n_o_ = s.r_e_c_n_o_);
    SET @ignorados = @@ROWCOUNT;
    DELETE s FROM #se2 s
    WHERE s.d_e_l_e_t_ = '*' AND NOT EXISTS (SELECT 1 FROM dbo.titulos_pagar_compra t WHERE t.r_e_c_n_o_ = s.r_e_c_n_o_);

    BEGIN TRANSACTION;

    -- 3) Saem do portal: os excluídos no Protheus e, na carga completa, os que não vieram.
    DELETE t FROM dbo.notas_entrada_compra t
    WHERE EXISTS (SELECT 1 FROM #sd1 s WHERE s.r_e_c_n_o_ = t.r_e_c_n_o_ AND s.d_e_l_e_t_ = '*')
       OR (@modo = N'completa' AND NOT EXISTS (SELECT 1 FROM #sd1 s WHERE s.r_e_c_n_o_ = t.r_e_c_n_o_));
    SET @excluidos = @@ROWCOUNT;
    DELETE FROM #sd1 WHERE d_e_l_e_t_ = '*';

    DELETE t FROM dbo.titulos_pagar_compra t
    WHERE EXISTS (SELECT 1 FROM #se2 s WHERE s.r_e_c_n_o_ = t.r_e_c_n_o_ AND s.d_e_l_e_t_ = '*')
       OR (@modoE2 = N'completa' AND NOT EXISTS (SELECT 1 FROM #se2 s WHERE s.r_e_c_n_o_ = t.r_e_c_n_o_));
    SET @excluidosE2 = @@ROWCOUNT;
    DELETE FROM #se2 WHERE d_e_l_e_t_ = '*';

    -- 4) MERGE das notas pelo R_E_C_N_O_ (só as que mudaram).
    MERGE dbo.notas_entrada_compra WITH (HOLDLOCK) AS t
    USING #sd1 AS s ON t.r_e_c_n_o_ = s.r_e_c_n_o_
    WHEN MATCHED AND EXISTS (
        SELECT s.d1_filial, s.d1_doc, s.d1_serie, s.d1_fornece, s.d1_loja, s.d1_item, s.d1_cod, s.d1_pedido, s.d1_itempc,
               s.d1_quant, s.d1_vunit, s.d1_total, s.d1_valipi, s.d1_emissao, s.d1_dtdigit, s.f1_prefixo, s.f1_dupl,
               s.s_t_a_m_p_, s.i_n_s_d_t_
        EXCEPT
        SELECT t.d1_filial, t.d1_doc, t.d1_serie, t.d1_fornece, t.d1_loja, t.d1_item, t.d1_cod, t.d1_pedido, t.d1_itempc,
               t.d1_quant, t.d1_vunit, t.d1_total, t.d1_valipi, t.d1_emissao, t.d1_dtdigit, t.f1_prefixo, t.f1_dupl,
               t.s_t_a_m_p_, t.i_n_s_d_t_
    ) THEN UPDATE SET
        d1_filial = s.d1_filial, d1_doc = s.d1_doc, d1_serie = s.d1_serie, d1_fornece = s.d1_fornece, d1_loja = s.d1_loja,
        d1_item = s.d1_item, d1_cod = s.d1_cod, d1_pedido = s.d1_pedido, d1_itempc = s.d1_itempc, d1_quant = s.d1_quant,
        d1_vunit = s.d1_vunit, d1_total = s.d1_total, d1_valipi = s.d1_valipi, d1_emissao = s.d1_emissao,
        d1_dtdigit = s.d1_dtdigit, f1_prefixo = s.f1_prefixo, f1_dupl = s.f1_dupl, s_t_a_m_p_ = s.s_t_a_m_p_,
        i_n_s_d_t_ = s.i_n_s_d_t_, sincronizado_em = @agora
    WHEN NOT MATCHED BY TARGET THEN INSERT (
        d1_filial, d1_doc, d1_serie, d1_fornece, d1_loja, d1_item, d1_cod, d1_pedido, d1_itempc, d1_quant, d1_vunit,
        d1_total, d1_valipi, d1_emissao, d1_dtdigit, f1_prefixo, f1_dupl, s_t_a_m_p_, i_n_s_d_t_, r_e_c_n_o_, sincronizado_em
    ) VALUES (
        s.d1_filial, s.d1_doc, s.d1_serie, s.d1_fornece, s.d1_loja, s.d1_item, s.d1_cod, s.d1_pedido, s.d1_itempc,
        s.d1_quant, s.d1_vunit, s.d1_total, s.d1_valipi, s.d1_emissao, s.d1_dtdigit, s.f1_prefixo, s.f1_dupl,
        s.s_t_a_m_p_, s.i_n_s_d_t_, s.r_e_c_n_o_, @agora
    )
    OUTPUT $action INTO @acoes (acao);

    -- 5) MERGE dos títulos pelo R_E_C_N_O_.
    MERGE dbo.titulos_pagar_compra WITH (HOLDLOCK) AS t
    USING #se2 AS s ON t.r_e_c_n_o_ = s.r_e_c_n_o_
    WHEN MATCHED AND EXISTS (
        SELECT s.e2_filial, s.e2_prefixo, s.e2_num, s.e2_parcela, s.e2_tipo, s.e2_fornece, s.e2_loja, s.e2_emissao,
               s.e2_vencrea, s.e2_baixa, s.e2_valor, s.e2_saldo, s.e2_hist, s.e2_origem, s.s_t_a_m_p_, s.i_n_s_d_t_
        EXCEPT
        SELECT t.e2_filial, t.e2_prefixo, t.e2_num, t.e2_parcela, t.e2_tipo, t.e2_fornece, t.e2_loja, t.e2_emissao,
               t.e2_vencrea, t.e2_baixa, t.e2_valor, t.e2_saldo, t.e2_hist, t.e2_origem, t.s_t_a_m_p_, t.i_n_s_d_t_
    ) THEN UPDATE SET
        e2_filial = s.e2_filial, e2_prefixo = s.e2_prefixo, e2_num = s.e2_num, e2_parcela = s.e2_parcela,
        e2_tipo = s.e2_tipo, e2_fornece = s.e2_fornece, e2_loja = s.e2_loja, e2_emissao = s.e2_emissao,
        e2_vencrea = s.e2_vencrea, e2_baixa = s.e2_baixa, e2_valor = s.e2_valor, e2_saldo = s.e2_saldo,
        e2_hist = s.e2_hist, e2_origem = s.e2_origem, s_t_a_m_p_ = s.s_t_a_m_p_, i_n_s_d_t_ = s.i_n_s_d_t_,
        sincronizado_em = @agora
    WHEN NOT MATCHED BY TARGET THEN INSERT (
        e2_filial, e2_prefixo, e2_num, e2_parcela, e2_tipo, e2_fornece, e2_loja, e2_emissao, e2_vencrea, e2_baixa,
        e2_valor, e2_saldo, e2_hist, e2_origem, s_t_a_m_p_, i_n_s_d_t_, r_e_c_n_o_, sincronizado_em
    ) VALUES (
        s.e2_filial, s.e2_prefixo, s.e2_num, s.e2_parcela, s.e2_tipo, s.e2_fornece, s.e2_loja, s.e2_emissao,
        s.e2_vencrea, s.e2_baixa, s.e2_valor, s.e2_saldo, s.e2_hist, s.e2_origem, s.s_t_a_m_p_, s.i_n_s_d_t_,
        s.r_e_c_n_o_, @agora
    )
    OUTPUT $action INTO @acoesE2 (acao);

    COMMIT TRANSACTION;

    SELECT ISNULL(@lidos, 0) AS lidos,
           (SELECT COUNT(*) FROM @acoes WHERE acao = 'INSERT') AS novos,
           (SELECT COUNT(*) FROM @acoes WHERE acao = 'UPDATE') AS atualizados,
           @excluidos AS excluidos,
           @ignorados AS ignorados,
           @ultimo AS ultimo_recno,
           @modo AS modo,
           ISNULL(@lidosE2, 0) AS titulos_lidos,
           (SELECT COUNT(*) FROM @acoesE2 WHERE acao = 'INSERT') AS titulos_novos,
           (SELECT COUNT(*) FROM @acoesE2 WHERE acao = 'UPDATE') AS titulos_atualizados,
           @excluidosE2 AS titulos_excluidos,
           @modoE2 AS modo_titulos;
END
