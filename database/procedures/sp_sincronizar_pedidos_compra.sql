/*
 * Sincronização dos pedidos de compra (módulo Compras, pedido do usuário em 18/12/2026): do servidor vinculado
 * [ALUMBRAPRD].[CMT8F4_145045_PR_PD] (só LEITURA) para o portal —
 *   SC7010 (itens dos pedidos de compra)          → dbo.pedidos_compra_protheus (uma linha por item);
 *   SCR010 (documentos com alçada: CR_TIPO PC, IP
 *          e AE) + nome do aprovador (SAK010)     → dbo.pedidos_compra_aprovacoes ("quem pode aprovar").
 * EXEC dbo.sp_sincronizar_pedidos_compra (o portal chama assim, sem parâmetros); @completa = 1 força a releitura inteira.
 * Pode ser rodada no SSMS, por um job do SQL Server Agent ou pelo portal (tela Banco de dados / periodicidade).
 * Instalada pelas migrações (só SQL Server); depois de mudar este arquivo, crie uma migração que chame
 * ProceduresBanco::instalar() ou rode "php artisan banco:procedures".
 *
 * Só o que MUDOU desde a última integração: a marca de cada tabela é a maior S_T_A_M_P_/I_N_S_D_T_ já gravada no portal
 * e a consulta remota traz só as linhas alteradas ou incluídas depois dela, inclusive as excluídas (D_E_L_E_T_ = '*'),
 * que saem do portal (regra em dbo.sp_protheus_filtro_alterados, margem de 10 minutos). Portal vazio, @completa = 1
 * ou tabela do Protheus sem as colunas de controle = carga COMPLETA (lê a tabela inteira não excluída e apaga do portal
 * o que não veio; leitura completa vazia com dados no portal = erro e nada é apagado).
 * MERGE pelo R_E_C_N_O_ (só grava o que mudou). A situação do pedido (aguardando aprovação, aprovado, atrasado,
 * encerrado, rejeitado) é calculada na TELA a partir dos campos (App\Services\Compras\PainelPedidosCompra).
 * No fim liga os itens novos/alterados e os ainda sem fornecedor ao cadastro de fornecedores (C7_FORNECE + C7_LOJA;
 * prefere a filial do pedido, depois a compartilhada, depois a filial "pai" e, por último, qualquer uma).
 * Centro de custo (informado pelo usuário em 18/12/2026): ORIGEM = C7_CC; DESTINO = C7_CC_DES (campo da SC7 da Alumbra,
 * lido só se existir na SC7010; senão fica vazio). Itens do portal com c7_cc_des NULL (gravados antes desse campo) = a
 * execução seguinte relê a SC7 inteira UMA vez. A antiga coluna c7_cc_des não é mais lida nem gravada.
 * Comprador: nome do usuário do Protheus do C7_USER — SYS_USR (USR_ID → USR_NOME) e, sem ele, o cadastro de compradores
 * SY1 (Y1_USER → Y1_NOME); cada tabela só se existir. Grava comprador_nome só onde mudou (não mexe nas marcas).
 * Usuários do Protheus (pedido do usuário em 21/12/2026): copia o cadastro SYS_USR (USR_ID = código usado no C7_USER e no
 * CR_USER, USR_CODIGO = login, USR_NOME, USR_EMAIL, USR_MSBLQL; colunas que faltarem vêm vazias) e, sem ele, os
 * compradores da SY1 → dbo.usuarios_protheus (MERGE pelo código; nunca apaga). O PHP usa para gravar o ID e o login do
 * Protheus no usuário do portal vinculado (App\Services\Compras\UsuariosProtheus).
 * Devolve uma linha: lidos, novos, atualizados, excluidos, ignorados, ultimo_recno, modo, aprovacoes_lidas,
 * aprovacoes_novas, aprovacoes_atualizadas, aprovacoes_excluidas, modo_aprovacoes, fornecedores_ligados.
 */
ALTER PROCEDURE dbo.sp_sincronizar_pedidos_compra
    @completa bit = 0
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    DECLARE @agora datetime = GETUTCDATE();
    DECLARE @sql nvarchar(max), @remota nvarchar(max);
    DECLARE @marca datetime, @filtro nvarchar(400), @modo nvarchar(12), @colunas nvarchar(200);
    DECLARE @marcaCr datetime, @filtroCr nvarchar(400), @modoCr nvarchar(12), @colunasCr nvarchar(200);
    DECLARE @lidos int, @ultimo int, @excluidos int = 0, @ignorados int = 0, @ligados int = 0;
    DECLARE @lidosCr int = 0, @excluidosCr int = 0, @temCcDes int = 0, @ccDes nvarchar(60);
    DECLARE @temSysUsr int = 0, @temSy1 int = 0, @compradores int = 0;
    DECLARE @temUsrCodigo int = 0, @temUsrEmail int = 0, @temUsrBlq int = 0, @usuariosProtheus int = 0;
    DECLARE @acoes TABLE (acao nvarchar(10), id bigint);
    DECLARE @acoesCr TABLE (acao nvarchar(10));

    IF NOT EXISTS (SELECT 1 FROM sys.servers WHERE name = N'ALUMBRAPRD')
    BEGIN
        RAISERROR(N'O servidor vinculado ALUMBRAPRD não existe neste SQL Server (sys.servers). Peça ao TI para criá-lo, com acesso de leitura ao banco CMT8F4_145045_PR_PD.', 16, 1);
        RETURN;
    END;

    -- Campo do CC de destino existe na SC7010?
    SET @remota = N'SELECT COLUMN_NAME FROM CMT8F4_145045_PR_PD.INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = ''SC7010'' AND COLUMN_NAME = ''C7_CC_DES''';
    SET @sql = N'SELECT @n = COUNT(*) FROM OPENQUERY(ALUMBRAPRD, ''' + REPLACE(@remota, N'''', N'''''') + N''')';
    EXEC sp_executesql @sql, N'@n int OUTPUT', @n = @temCcDes OUTPUT;
    SET @ccDes = CASE WHEN ISNULL(@temCcDes, 0) > 0 THEN N'C7_CC_DES' ELSE N''''' AS C7_CC_DES' END;

    -- Itens gravados antes do CC de destino: relê tudo uma vez.
    IF EXISTS (SELECT 1 FROM dbo.pedidos_compra_protheus WHERE c7_cc_des IS NULL)
        SET @completa = 1;

    -- 0) Desde quando ler cada tabela: a maior data de controle já gravada (NULL = carga completa).
    IF @completa = 0 AND EXISTS (SELECT 1 FROM dbo.pedidos_compra_protheus)
        SELECT @marca = MAX(m) FROM (SELECT MAX(s_t_a_m_p_) AS m FROM dbo.pedidos_compra_protheus
                                     UNION ALL SELECT MAX(i_n_s_d_t_) FROM dbo.pedidos_compra_protheus) x;
    IF @completa = 0 AND EXISTS (SELECT 1 FROM dbo.pedidos_compra_aprovacoes)
        SELECT @marcaCr = MAX(m) FROM (SELECT MAX(s_t_a_m_p_) AS m FROM dbo.pedidos_compra_aprovacoes
                                       UNION ALL SELECT MAX(i_n_s_d_t_) FROM dbo.pedidos_compra_aprovacoes) x;
    EXEC dbo.sp_protheus_filtro_alterados N'SC7010', @marca, @filtro OUTPUT, @modo OUTPUT, @colunas OUTPUT;
    EXEC dbo.sp_protheus_filtro_alterados N'SCR010', @marcaCr, @filtroCr OUTPUT, @modoCr OUTPUT, @colunasCr OUTPUT;

    CREATE TABLE #sc7 (
        c7_filial nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        c7_tipo nvarchar(1) COLLATE DATABASE_DEFAULT NOT NULL,
        c7_num nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        c7_item nvarchar(4) COLLATE DATABASE_DEFAULT NOT NULL,
        c7_produto nvarchar(30) COLLATE DATABASE_DEFAULT NOT NULL,
        c7_descri nvarchar(60) COLLATE DATABASE_DEFAULT NOT NULL,
        c7_um nvarchar(2) COLLATE DATABASE_DEFAULT NOT NULL,
        c7_quant float NOT NULL,
        c7_preco float NOT NULL,
        c7_total float NOT NULL,
        c7_quje float NOT NULL,
        c7_emissao nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        c7_datprf nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        c7_fornece nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        c7_loja nvarchar(4) COLLATE DATABASE_DEFAULT NOT NULL,
        c7_cond nvarchar(3) COLLATE DATABASE_DEFAULT NOT NULL,
        c7_cc nvarchar(20) COLLATE DATABASE_DEFAULT NOT NULL,
        c7_cc_des nvarchar(20) COLLATE DATABASE_DEFAULT NOT NULL,
        c7_local nvarchar(4) COLLATE DATABASE_DEFAULT NOT NULL,
        c7_obs nvarchar(120) COLLATE DATABASE_DEFAULT NOT NULL,
        c7_numsc nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        c7_conapro nvarchar(1) COLLATE DATABASE_DEFAULT NOT NULL,
        c7_aprov nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        c7_residuo nvarchar(1) COLLATE DATABASE_DEFAULT NOT NULL,
        c7_encer nvarchar(1) COLLATE DATABASE_DEFAULT NOT NULL,
        c7_user nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        c7_contato nvarchar(30) COLLATE DATABASE_DEFAULT NOT NULL,
        c7_moeda int NOT NULL,
        c7_vldesc float NOT NULL,
        c7_valipi float NOT NULL,
        d_e_l_e_t_ nchar(1) COLLATE DATABASE_DEFAULT NOT NULL,
        s_t_a_m_p_ datetime NULL,
        i_n_s_d_t_ datetime NULL,
        r_e_c_n_o_ int NOT NULL PRIMARY KEY
    );

    CREATE TABLE #scr (
        cr_filial nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        cr_num nvarchar(50) COLLATE DATABASE_DEFAULT NOT NULL,
        cr_tipo nvarchar(2) COLLATE DATABASE_DEFAULT NOT NULL,
        cr_nivel nvarchar(2) COLLATE DATABASE_DEFAULT NOT NULL,
        cr_user nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        cr_aprov nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        cr_grupo nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        cr_status nvarchar(2) COLLATE DATABASE_DEFAULT NOT NULL,
        cr_emissao nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        cr_datalib nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        cr_total float NOT NULL,
        cr_userlib nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        aprovador_nome nvarchar(60) COLLATE DATABASE_DEFAULT NOT NULL,
        d_e_l_e_t_ nchar(1) COLLATE DATABASE_DEFAULT NOT NULL,
        s_t_a_m_p_ datetime NULL,
        i_n_s_d_t_ datetime NULL,
        r_e_c_n_o_ int NOT NULL PRIMARY KEY
    );

    -- 1) SC7010 (incremental: alterados, inclusive excluídos; completa: só os não excluídos). SQL dinâmico: a procedure
    --    instala mesmo onde o servidor vinculado não existe, e os filtros rodam no servidor do Protheus.
    SET @remota = N'SELECT C7_FILIAL, C7_TIPO, C7_NUM, C7_ITEM, C7_PRODUTO, C7_DESCRI, C7_UM, C7_QUANT, C7_PRECO, C7_TOTAL, '
        + N'C7_QUJE, C7_EMISSAO, C7_DATPRF, C7_FORNECE, C7_LOJA, C7_COND, C7_CC, C7_LOCAL, C7_OBS, C7_NUMSC, C7_CONAPRO, '
        + N'C7_APROV, C7_RESIDUO, C7_ENCER, C7_USER, C7_CONTATO, C7_MOEDA, C7_VLDESC, C7_VALIPI, D_E_L_E_T_, ' + @ccDes + N', '
        + @colunas + N', R_E_C_N_O_ FROM CMT8F4_145045_PR_PD.dbo.SC7010 WHERE '
        + CASE WHEN @modo = N'incremental' THEN N'1 = 1' + @filtro ELSE N'D_E_L_E_T_ = '' ''' END;
    SET @sql = N'INSERT INTO #sc7 (c7_filial, c7_tipo, c7_num, c7_item, c7_produto, c7_descri, c7_um, c7_quant, c7_preco, '
        + N'c7_total, c7_quje, c7_emissao, c7_datprf, c7_fornece, c7_loja, c7_cond, c7_cc, c7_cc_des, c7_local, c7_obs, c7_numsc, '
        + N'c7_conapro, c7_aprov, c7_residuo, c7_encer, c7_user, c7_contato, c7_moeda, c7_vldesc, c7_valipi, d_e_l_e_t_, '
        + N's_t_a_m_p_, i_n_s_d_t_, r_e_c_n_o_) '
        + N'SELECT LEFT(RTRIM(ISNULL(C7_FILIAL, '''')), 8), LEFT(RTRIM(ISNULL(C7_TIPO, '''')), 1), LEFT(RTRIM(ISNULL(C7_NUM, '''')), 10), '
        + N'LEFT(RTRIM(ISNULL(C7_ITEM, '''')), 4), LEFT(RTRIM(ISNULL(C7_PRODUTO, '''')), 30), LEFT(RTRIM(ISNULL(C7_DESCRI, '''')), 60), '
        + N'LEFT(RTRIM(ISNULL(C7_UM, '''')), 2), CAST(ISNULL(C7_QUANT, 0) AS float), CAST(ISNULL(C7_PRECO, 0) AS float), '
        + N'CAST(ISNULL(C7_TOTAL, 0) AS float), CAST(ISNULL(C7_QUJE, 0) AS float), LEFT(RTRIM(ISNULL(C7_EMISSAO, '''')), 8), '
        + N'LEFT(RTRIM(ISNULL(C7_DATPRF, '''')), 8), LEFT(RTRIM(ISNULL(C7_FORNECE, '''')), 10), LEFT(RTRIM(ISNULL(C7_LOJA, '''')), 4), '
        + N'LEFT(RTRIM(ISNULL(C7_COND, '''')), 3), LEFT(RTRIM(ISNULL(C7_CC, '''')), 20), LEFT(RTRIM(ISNULL(C7_CC_DES, '''')), 20), LEFT(RTRIM(ISNULL(C7_LOCAL, '''')), 4), '
        + N'LEFT(RTRIM(ISNULL(C7_OBS, '''')), 120), LEFT(RTRIM(ISNULL(C7_NUMSC, '''')), 10), LEFT(RTRIM(ISNULL(C7_CONAPRO, '''')), 1), '
        + N'LEFT(RTRIM(ISNULL(C7_APROV, '''')), 10), LEFT(RTRIM(ISNULL(C7_RESIDUO, '''')), 1), LEFT(RTRIM(ISNULL(C7_ENCER, '''')), 1), '
        + N'LEFT(RTRIM(ISNULL(C7_USER, '''')), 10), LEFT(RTRIM(ISNULL(C7_CONTATO, '''')), 30), CAST(ISNULL(C7_MOEDA, 1) AS int), '
        + N'CAST(ISNULL(C7_VLDESC, 0) AS float), CAST(ISNULL(C7_VALIPI, 0) AS float), '
        + N'CASE WHEN D_E_L_E_T_ = ''*'' THEN ''*'' ELSE '' '' END, S_T_A_M_P_, I_N_S_D_T_, R_E_C_N_O_ '
        + N'FROM OPENQUERY(ALUMBRAPRD, ''' + REPLACE(@remota, N'''', N'''''') + N''')';
    EXEC sp_executesql @sql;

    -- 2) SCR010 dos pedidos de compra (PC), autorizações de entrega (AE) e pedidos por item (IP), com o nome do aprovador
    --    (SAK010 pelo CR_APROV, filial do documento ou compartilhada).
    SET @remota = N'SELECT CR.*, ISNULL(AK.AK_NOME, '''') AS AK_NOME FROM (SELECT CR_FILIAL, CR_NUM, CR_TIPO, CR_NIVEL, '
        + N'CR_USER, CR_APROV, CR_GRUPO, CR_STATUS, CR_EMISSAO, CR_DATALIB, CR_TOTAL, CR_USERLIB, D_E_L_E_T_, '
        + @colunasCr + N', R_E_C_N_O_ FROM CMT8F4_145045_PR_PD.dbo.SCR010 WHERE CR_TIPO IN (''PC'', ''IP'', ''AE'') AND '
        + CASE WHEN @modoCr = N'incremental' THEN N'1 = 1' + @filtroCr ELSE N'D_E_L_E_T_ = '' ''' END
        + N') CR OUTER APPLY (SELECT TOP 1 AK_NOME FROM CMT8F4_145045_PR_PD.dbo.SAK010 AK WHERE AK.D_E_L_E_T_ = '' '' '
        + N'AND AK.AK_COD = CR.CR_APROV AND RTRIM(AK.AK_FILIAL) IN (RTRIM(CR.CR_FILIAL), '''') ORDER BY AK.AK_FILIAL DESC) AK';
    SET @sql = N'INSERT INTO #scr (cr_filial, cr_num, cr_tipo, cr_nivel, cr_user, cr_aprov, cr_grupo, cr_status, cr_emissao, '
        + N'cr_datalib, cr_total, cr_userlib, aprovador_nome, d_e_l_e_t_, s_t_a_m_p_, i_n_s_d_t_, r_e_c_n_o_) '
        + N'SELECT LEFT(RTRIM(ISNULL(CR_FILIAL, '''')), 8), LEFT(RTRIM(ISNULL(CR_NUM, '''')), 50), LEFT(RTRIM(ISNULL(CR_TIPO, '''')), 2), '
        + N'LEFT(RTRIM(ISNULL(CR_NIVEL, '''')), 2), LEFT(RTRIM(ISNULL(CR_USER, '''')), 10), LEFT(RTRIM(ISNULL(CR_APROV, '''')), 10), '
        + N'LEFT(RTRIM(ISNULL(CR_GRUPO, '''')), 10), LEFT(RTRIM(ISNULL(CR_STATUS, '''')), 2), LEFT(RTRIM(ISNULL(CR_EMISSAO, '''')), 8), '
        + N'LEFT(RTRIM(ISNULL(CR_DATALIB, '''')), 8), CAST(ISNULL(CR_TOTAL, 0) AS float), LEFT(RTRIM(ISNULL(CR_USERLIB, '''')), 10), '
        + N'LEFT(RTRIM(ISNULL(AK_NOME, '''')), 60), CASE WHEN D_E_L_E_T_ = ''*'' THEN ''*'' ELSE '' '' END, S_T_A_M_P_, I_N_S_D_T_, R_E_C_N_O_ '
        + N'FROM OPENQUERY(ALUMBRAPRD, ''' + REPLACE(@remota, N'''', N'''''') + N''')';
    EXEC sp_executesql @sql;

    SELECT @lidos = COUNT(*), @ultimo = MAX(r_e_c_n_o_) FROM #sc7;
    SELECT @lidosCr = COUNT(*) FROM #scr;

    IF @modo = N'completa' AND @lidos = 0 AND EXISTS (SELECT 1 FROM dbo.pedidos_compra_protheus)
    BEGIN
        RAISERROR(N'A leitura da SC7010 no ALUMBRAPRD não trouxe nenhum pedido de compra, mas o portal tem pedidos: nada foi apagado. Confira o acesso ao servidor vinculado.', 16, 1);
        RETURN;
    END;
    IF @modoCr = N'completa' AND @lidosCr = 0 AND EXISTS (SELECT 1 FROM dbo.pedidos_compra_aprovacoes)
    BEGIN
        RAISERROR(N'A leitura da SCR010 no ALUMBRAPRD não trouxe nenhuma aprovação, mas o portal tem aprovações: nada foi apagado. Confira o acesso ao servidor vinculado.', 16, 1);
        RETURN;
    END;

    -- Excluídos no Protheus que nunca vieram para o portal: só contam.
    DELETE s FROM #sc7 s
    WHERE s.d_e_l_e_t_ = '*' AND NOT EXISTS (SELECT 1 FROM dbo.pedidos_compra_protheus t WHERE t.r_e_c_n_o_ = s.r_e_c_n_o_);
    SET @ignorados = @@ROWCOUNT;
    DELETE s FROM #scr s
    WHERE s.d_e_l_e_t_ = '*' AND NOT EXISTS (SELECT 1 FROM dbo.pedidos_compra_aprovacoes t WHERE t.r_e_c_n_o_ = s.r_e_c_n_o_);

    -- Nome dos compradores (C7_USER): SYS_USR e SY1, cada uma só se existir no banco do Protheus.
    CREATE TABLE #comp (codigo nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL, nome nvarchar(60) COLLATE DATABASE_DEFAULT NOT NULL, prioridade int NOT NULL);
    SET @remota = N'SELECT TABLE_NAME FROM CMT8F4_145045_PR_PD.INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME IN (''SYS_USR'', ''SY1010'')';
    SET @sql = N'SELECT @u = SUM(CASE WHEN TABLE_NAME = ''SYS_USR'' THEN 1 ELSE 0 END), '
        + N'@y = SUM(CASE WHEN TABLE_NAME = ''SY1010'' THEN 1 ELSE 0 END) FROM OPENQUERY(ALUMBRAPRD, ''' + REPLACE(@remota, N'''', N'''''') + N''')';
    EXEC sp_executesql @sql, N'@u int OUTPUT, @y int OUTPUT', @u = @temSysUsr OUTPUT, @y = @temSy1 OUTPUT;
    IF ISNULL(@temSysUsr, 0) > 0
    BEGIN
        SET @remota = N'SELECT USR_ID, USR_NOME FROM CMT8F4_145045_PR_PD.dbo.SYS_USR WHERE D_E_L_E_T_ = '' ''';
        SET @sql = N'INSERT INTO #comp (codigo, nome, prioridade) SELECT LEFT(RTRIM(USR_ID), 10), LEFT(RTRIM(USR_NOME), 60), 1 '
            + N'FROM OPENQUERY(ALUMBRAPRD, ''' + REPLACE(@remota, N'''', N'''''') + N''') WHERE RTRIM(ISNULL(USR_NOME, '''')) <> ''''';
        EXEC sp_executesql @sql;
    END;
    IF ISNULL(@temSy1, 0) > 0
    BEGIN
        SET @remota = N'SELECT Y1_USER, Y1_NOME FROM CMT8F4_145045_PR_PD.dbo.SY1010 WHERE D_E_L_E_T_ = '' ''';
        SET @sql = N'INSERT INTO #comp (codigo, nome, prioridade) SELECT LEFT(RTRIM(Y1_USER), 10), LEFT(RTRIM(Y1_NOME), 60), 2 '
            + N'FROM OPENQUERY(ALUMBRAPRD, ''' + REPLACE(@remota, N'''', N'''''') + N''') WHERE RTRIM(ISNULL(Y1_USER, '''')) <> '''' AND RTRIM(ISNULL(Y1_NOME, '''')) <> ''''';
        EXEC sp_executesql @sql;
    END;

    -- Cadastro dos usuários do Protheus (SYS_USR; sem ela, os compradores da SY1).
    CREATE TABLE #usr (codigo nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL, login nvarchar(25) COLLATE DATABASE_DEFAULT NULL,
        nome nvarchar(60) COLLATE DATABASE_DEFAULT NULL, email nvarchar(100) COLLATE DATABASE_DEFAULT NULL, bloqueado bit NULL);
    IF ISNULL(@temSysUsr, 0) > 0
    BEGIN
        SET @remota = N'SELECT COLUMN_NAME FROM CMT8F4_145045_PR_PD.INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = ''SYS_USR'' '
            + N'AND COLUMN_NAME IN (''USR_CODIGO'', ''USR_EMAIL'', ''USR_MSBLQL'')';
        SET @sql = N'SELECT @c = SUM(CASE WHEN COLUMN_NAME = ''USR_CODIGO'' THEN 1 ELSE 0 END), '
            + N'@e = SUM(CASE WHEN COLUMN_NAME = ''USR_EMAIL'' THEN 1 ELSE 0 END), '
            + N'@b = SUM(CASE WHEN COLUMN_NAME = ''USR_MSBLQL'' THEN 1 ELSE 0 END) '
            + N'FROM OPENQUERY(ALUMBRAPRD, ''' + REPLACE(@remota, N'''', N'''''') + N''')';
        EXEC sp_executesql @sql, N'@c int OUTPUT, @e int OUTPUT, @b int OUTPUT',
            @c = @temUsrCodigo OUTPUT, @e = @temUsrEmail OUTPUT, @b = @temUsrBlq OUTPUT;
        SET @remota = N'SELECT USR_ID, USR_NOME, '
            + CASE WHEN ISNULL(@temUsrCodigo, 0) > 0 THEN N'USR_CODIGO' ELSE N'CAST(NULL AS varchar(25)) AS USR_CODIGO' END + N', '
            + CASE WHEN ISNULL(@temUsrEmail, 0) > 0 THEN N'USR_EMAIL' ELSE N'CAST(NULL AS varchar(100)) AS USR_EMAIL' END + N', '
            + CASE WHEN ISNULL(@temUsrBlq, 0) > 0 THEN N'USR_MSBLQL' ELSE N'CAST(NULL AS varchar(1)) AS USR_MSBLQL' END
            + N' FROM CMT8F4_145045_PR_PD.dbo.SYS_USR WHERE D_E_L_E_T_ = '' ''';
        SET @sql = N'INSERT INTO #usr (codigo, login, nome, email, bloqueado) SELECT LEFT(RTRIM(USR_ID), 10), '
            + N'NULLIF(LEFT(RTRIM(ISNULL(USR_CODIGO, '''')), 25), ''''), NULLIF(LEFT(RTRIM(ISNULL(USR_NOME, '''')), 60), ''''), '
            + N'NULLIF(LEFT(RTRIM(ISNULL(USR_EMAIL, '''')), 100), ''''), '
            + N'CASE WHEN USR_MSBLQL IS NULL THEN NULL WHEN RTRIM(USR_MSBLQL) = ''1'' THEN 1 ELSE 0 END '
            + N'FROM OPENQUERY(ALUMBRAPRD, ''' + REPLACE(@remota, N'''', N'''''') + N''') WHERE RTRIM(ISNULL(USR_ID, '''')) <> ''''';
        EXEC sp_executesql @sql;
    END;
    INSERT INTO #usr (codigo, nome)
    SELECT c.codigo, MIN(c.nome) FROM #comp c
    WHERE c.prioridade = 2 AND NOT EXISTS (SELECT 1 FROM #usr u WHERE u.codigo = c.codigo)
    GROUP BY c.codigo;

    BEGIN TRANSACTION;

    -- 3) Saem do portal: os excluídos no Protheus e, na carga completa, os que não vieram.
    DELETE t FROM dbo.pedidos_compra_protheus t
    WHERE EXISTS (SELECT 1 FROM #sc7 s WHERE s.r_e_c_n_o_ = t.r_e_c_n_o_ AND s.d_e_l_e_t_ = '*')
       OR (@modo = N'completa' AND NOT EXISTS (SELECT 1 FROM #sc7 s WHERE s.r_e_c_n_o_ = t.r_e_c_n_o_));
    SET @excluidos = @@ROWCOUNT;
    DELETE FROM #sc7 WHERE d_e_l_e_t_ = '*';

    DELETE t FROM dbo.pedidos_compra_aprovacoes t
    WHERE EXISTS (SELECT 1 FROM #scr s WHERE s.r_e_c_n_o_ = t.r_e_c_n_o_ AND s.d_e_l_e_t_ = '*')
       OR (@modoCr = N'completa' AND NOT EXISTS (SELECT 1 FROM #scr s WHERE s.r_e_c_n_o_ = t.r_e_c_n_o_));
    SET @excluidosCr = @@ROWCOUNT;
    DELETE FROM #scr WHERE d_e_l_e_t_ = '*';

    -- 4) MERGE dos itens pelo R_E_C_N_O_ (só os que mudaram algum campo).
    MERGE dbo.pedidos_compra_protheus WITH (HOLDLOCK) AS t
    USING #sc7 AS s ON t.r_e_c_n_o_ = s.r_e_c_n_o_
    WHEN MATCHED AND EXISTS (
        SELECT s.c7_filial, s.c7_tipo, s.c7_num, s.c7_item, s.c7_produto, s.c7_descri, s.c7_um, s.c7_quant, s.c7_preco,
               s.c7_total, s.c7_quje, s.c7_emissao, s.c7_datprf, s.c7_fornece, s.c7_loja, s.c7_cond, s.c7_cc, s.c7_cc_des, s.c7_local,
               s.c7_obs, s.c7_numsc, s.c7_conapro, s.c7_aprov, s.c7_residuo, s.c7_encer, s.c7_user, s.c7_contato,
               s.c7_moeda, s.c7_vldesc, s.c7_valipi, s.s_t_a_m_p_, s.i_n_s_d_t_
        EXCEPT
        SELECT t.c7_filial, t.c7_tipo, t.c7_num, t.c7_item, t.c7_produto, t.c7_descri, t.c7_um, t.c7_quant, t.c7_preco,
               t.c7_total, t.c7_quje, t.c7_emissao, t.c7_datprf, t.c7_fornece, t.c7_loja, t.c7_cond, t.c7_cc, t.c7_cc_des, t.c7_local,
               t.c7_obs, t.c7_numsc, t.c7_conapro, t.c7_aprov, t.c7_residuo, t.c7_encer, t.c7_user, t.c7_contato,
               t.c7_moeda, t.c7_vldesc, t.c7_valipi, t.s_t_a_m_p_, t.i_n_s_d_t_
    ) THEN UPDATE SET
        c7_filial = s.c7_filial, c7_tipo = s.c7_tipo, c7_num = s.c7_num, c7_item = s.c7_item, c7_produto = s.c7_produto,
        c7_descri = s.c7_descri, c7_um = s.c7_um, c7_quant = s.c7_quant, c7_preco = s.c7_preco, c7_total = s.c7_total,
        c7_quje = s.c7_quje, c7_emissao = s.c7_emissao, c7_datprf = s.c7_datprf, c7_fornece = s.c7_fornece,
        c7_loja = s.c7_loja, c7_cond = s.c7_cond, c7_cc = s.c7_cc, c7_cc_des = s.c7_cc_des, c7_local = s.c7_local, c7_obs = s.c7_obs,
        c7_numsc = s.c7_numsc, c7_conapro = s.c7_conapro, c7_aprov = s.c7_aprov, c7_residuo = s.c7_residuo,
        c7_encer = s.c7_encer, c7_user = s.c7_user, c7_contato = s.c7_contato, c7_moeda = s.c7_moeda,
        c7_vldesc = s.c7_vldesc, c7_valipi = s.c7_valipi, s_t_a_m_p_ = s.s_t_a_m_p_, i_n_s_d_t_ = s.i_n_s_d_t_,
        sincronizado_em = @agora
    WHEN NOT MATCHED BY TARGET THEN INSERT (
        c7_filial, c7_tipo, c7_num, c7_item, c7_produto, c7_descri, c7_um, c7_quant, c7_preco, c7_total, c7_quje,
        c7_emissao, c7_datprf, c7_fornece, c7_loja, c7_cond, c7_cc, c7_cc_des, c7_local, c7_obs, c7_numsc, c7_conapro,
        c7_aprov, c7_residuo, c7_encer, c7_user, c7_contato, c7_moeda, c7_vldesc, c7_valipi, s_t_a_m_p_, i_n_s_d_t_, r_e_c_n_o_,
        sincronizado_em
    ) VALUES (
        s.c7_filial, s.c7_tipo, s.c7_num, s.c7_item, s.c7_produto, s.c7_descri, s.c7_um, s.c7_quant, s.c7_preco,
        s.c7_total, s.c7_quje, s.c7_emissao, s.c7_datprf, s.c7_fornece, s.c7_loja, s.c7_cond, s.c7_cc, s.c7_cc_des, s.c7_local,
        s.c7_obs, s.c7_numsc, s.c7_conapro, s.c7_aprov, s.c7_residuo, s.c7_encer, s.c7_user, s.c7_contato, s.c7_moeda,
        s.c7_vldesc, s.c7_valipi, s.s_t_a_m_p_, s.i_n_s_d_t_, s.r_e_c_n_o_, @agora
    )
    OUTPUT $action, inserted.id INTO @acoes (acao, id);

    -- 5) MERGE das aprovações pelo R_E_C_N_O_.
    MERGE dbo.pedidos_compra_aprovacoes WITH (HOLDLOCK) AS t
    USING #scr AS s ON t.r_e_c_n_o_ = s.r_e_c_n_o_
    WHEN MATCHED AND EXISTS (
        SELECT s.cr_filial, s.cr_num, s.cr_tipo, s.cr_nivel, s.cr_user, s.cr_aprov, s.cr_grupo, s.cr_status, s.cr_emissao,
               s.cr_datalib, s.cr_total, s.cr_userlib, s.aprovador_nome, s.s_t_a_m_p_, s.i_n_s_d_t_
        EXCEPT
        SELECT t.cr_filial, t.cr_num, t.cr_tipo, t.cr_nivel, t.cr_user, t.cr_aprov, t.cr_grupo, t.cr_status, t.cr_emissao,
               t.cr_datalib, t.cr_total, t.cr_userlib, t.aprovador_nome, t.s_t_a_m_p_, t.i_n_s_d_t_
    ) THEN UPDATE SET
        cr_filial = s.cr_filial, cr_num = s.cr_num, cr_tipo = s.cr_tipo, cr_nivel = s.cr_nivel, cr_user = s.cr_user,
        cr_aprov = s.cr_aprov, cr_grupo = s.cr_grupo, cr_status = s.cr_status, cr_emissao = s.cr_emissao,
        cr_datalib = s.cr_datalib, cr_total = s.cr_total, cr_userlib = s.cr_userlib, aprovador_nome = s.aprovador_nome,
        s_t_a_m_p_ = s.s_t_a_m_p_, i_n_s_d_t_ = s.i_n_s_d_t_, sincronizado_em = @agora
    WHEN NOT MATCHED BY TARGET THEN INSERT (
        cr_filial, cr_num, cr_tipo, cr_nivel, cr_user, cr_aprov, cr_grupo, cr_status, cr_emissao, cr_datalib, cr_total,
        cr_userlib, aprovador_nome, s_t_a_m_p_, i_n_s_d_t_, r_e_c_n_o_, sincronizado_em
    ) VALUES (
        s.cr_filial, s.cr_num, s.cr_tipo, s.cr_nivel, s.cr_user, s.cr_aprov, s.cr_grupo, s.cr_status, s.cr_emissao,
        s.cr_datalib, s.cr_total, s.cr_userlib, s.aprovador_nome, s.s_t_a_m_p_, s.i_n_s_d_t_, s.r_e_c_n_o_, @agora
    )
    OUTPUT $action INTO @acoesCr (acao);

    -- 6) Fornecedor dos itens novos/alterados e dos ainda sem fornecedor (só grava o vínculo que mudou).
    WITH vinculo AS (
        SELECT p.id, p.fornecedor_id, f.id AS novo
        FROM dbo.pedidos_compra_protheus p
        OUTER APPLY (
            SELECT TOP 1 f.id FROM dbo.fornecedores f
            WHERE f.a2_cod = p.c7_fornece AND f.a2_loja = p.c7_loja
            ORDER BY CASE WHEN f.a2_filial = p.c7_filial THEN 0 WHEN f.a2_filial = '' THEN 1
                          WHEN p.c7_filial LIKE f.a2_filial + '%' THEN 2 ELSE 3 END, f.a2_filial
        ) f
        WHERE p.fornecedor_id IS NULL OR p.id IN (SELECT id FROM @acoes)
    )
    UPDATE v SET fornecedor_id = novo FROM vinculo v
    WHERE ISNULL(v.fornecedor_id, 0) <> ISNULL(v.novo, 0);
    SET @ligados = @@ROWCOUNT;

    -- 7) Nome do comprador (só onde mudou; um nome por código, SYS_USR antes da SY1).
    WITH nomes AS (
        SELECT codigo, nome, ROW_NUMBER() OVER (PARTITION BY codigo ORDER BY prioridade, nome) AS ordem FROM #comp
    )
    UPDATE p SET comprador_nome = n.nome
    FROM dbo.pedidos_compra_protheus p JOIN nomes n ON n.ordem = 1 AND n.codigo = p.c7_user
    WHERE ISNULL(p.comprador_nome, N'') <> n.nome;
    SET @compradores = @@ROWCOUNT;

    -- 8) Cadastro dos usuários do Protheus (um por código; só grava o que mudou; nunca apaga).
    WITH origem AS (
        SELECT codigo, login, nome, email, bloqueado,
               ROW_NUMBER() OVER (PARTITION BY codigo ORDER BY CASE WHEN login IS NULL THEN 1 ELSE 0 END, nome) AS ordem
        FROM #usr
    )
    MERGE dbo.usuarios_protheus WITH (HOLDLOCK) AS t
    USING (SELECT codigo, login, nome, email, bloqueado FROM origem WHERE ordem = 1) AS s ON t.codigo = s.codigo
    WHEN MATCHED AND EXISTS (SELECT s.login, s.nome, s.email, s.bloqueado EXCEPT SELECT t.login, t.nome, t.email, t.bloqueado)
        THEN UPDATE SET login = s.login, nome = s.nome, email = s.email, bloqueado = s.bloqueado, sincronizado_em = @agora
    WHEN NOT MATCHED BY TARGET THEN INSERT (codigo, login, nome, email, bloqueado, sincronizado_em)
        VALUES (s.codigo, s.login, s.nome, s.email, s.bloqueado, @agora);
    SET @usuariosProtheus = @@ROWCOUNT;

    COMMIT TRANSACTION;

    SELECT ISNULL(@lidos, 0) AS lidos,
           (SELECT COUNT(*) FROM @acoes WHERE acao = 'INSERT') AS novos,
           (SELECT COUNT(*) FROM @acoes WHERE acao = 'UPDATE') AS atualizados,
           @excluidos AS excluidos,
           @ignorados AS ignorados,
           @ultimo AS ultimo_recno,
           @modo AS modo,
           ISNULL(@lidosCr, 0) AS aprovacoes_lidas,
           (SELECT COUNT(*) FROM @acoesCr WHERE acao = 'INSERT') AS aprovacoes_novas,
           (SELECT COUNT(*) FROM @acoesCr WHERE acao = 'UPDATE') AS aprovacoes_atualizadas,
           @excluidosCr AS aprovacoes_excluidas,
           @modoCr AS modo_aprovacoes,
           @ligados AS fornecedores_ligados,
           @compradores AS compradores_atualizados,
           @usuariosProtheus AS usuarios_protheus_atualizados;
END
