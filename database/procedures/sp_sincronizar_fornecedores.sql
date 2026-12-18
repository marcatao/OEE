/*
 * Sincronização dos fornecedores: SA2010 do Protheus, no servidor vinculado [ALUMBRAPRD].[CMT8F4_145045_PR_PD] (só
 * LEITURA) → dbo.fornecedores (portal). EXEC dbo.sp_sincronizar_fornecedores (o portal chama assim, sem parâmetros);
 * EXEC dbo.sp_sincronizar_fornecedores @completa = 1 força a releitura da tabela inteira.
 * Pode ser rodada no SSMS, por um job do SQL Server Agent ou pelo portal (tela Banco de dados / periodicidade).
 * Instalada pelas migrações (só SQL Server); depois de mudar este arquivo, crie uma migração que chame
 * ProceduresBanco::instalar() ou rode "php artisan banco:procedures".
 *
 * Só o que MUDOU desde a última integração (pedido do usuário em 18/12/2026): a marca é a maior S_T_A_M_P_/I_N_S_D_T_
 * já gravada no portal e a consulta remota traz só as linhas alteradas ou incluídas depois dela, inclusive as excluídas
 * (D_E_L_E_T_ = '*'), que saem do portal (dbo.sp_protheus_filtro_alterados). Portal vazio, @completa = 1 ou SA2010 sem
 * as colunas de controle = carga COMPLETA: lê a tabela inteira não excluída e apaga do portal os que não vieram (por
 * segurança, leitura completa vazia com fornecedores no portal = erro e nada é apagado).
 * MERGE pelo R_E_C_N_O_ (só grava o que mudou). Fornecedor que sai solta antes os pedidos de compra ligados a ele.
 * No fim liga os pedidos de compra ainda sem fornecedor (pedidos_compra_protheus.fornecedor_id) pelo C7_FORNECE +
 * C7_LOJA: prefere a filial do pedido, depois a compartilhada (A2_FILIAL em branco), a filial "pai" e, por último, qualquer uma.
 * Devolve uma linha: lidos, novos, atualizados, excluidos, ignorados, ultimo_recno, modo, pedidos_ligados.
 */
ALTER PROCEDURE dbo.sp_sincronizar_fornecedores
    @completa bit = 0
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    DECLARE @agora datetime = GETUTCDATE();
    DECLARE @sql nvarchar(max), @remota nvarchar(max);
    DECLARE @marca datetime, @filtro nvarchar(400), @modo nvarchar(12), @colunas nvarchar(200);
    DECLARE @lidos int, @ultimo int, @excluidos int = 0, @ignorados int = 0, @ligados int = 0;
    DECLARE @acoes TABLE (acao nvarchar(10));

    IF NOT EXISTS (SELECT 1 FROM sys.servers WHERE name = N'ALUMBRAPRD')
    BEGIN
        RAISERROR(N'O servidor vinculado ALUMBRAPRD não existe neste SQL Server (sys.servers). Peça ao TI para criá-lo, com acesso de leitura ao banco CMT8F4_145045_PR_PD.', 16, 1);
        RETURN;
    END;

    -- 0) Desde quando ler: a maior data de controle já gravada (NULL = carga completa).
    IF @completa = 0 AND EXISTS (SELECT 1 FROM dbo.fornecedores)
        SELECT @marca = MAX(m) FROM (SELECT MAX(s_t_a_m_p_) AS m FROM dbo.fornecedores
                                     UNION ALL SELECT MAX(i_n_s_d_t_) FROM dbo.fornecedores) x;
    EXEC dbo.sp_protheus_filtro_alterados N'SA2010', @marca, @filtro OUTPUT, @modo OUTPUT, @colunas OUTPUT;

    CREATE TABLE #sa2 (
        a2_filial nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        a2_cod nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        a2_loja nvarchar(4) COLLATE DATABASE_DEFAULT NOT NULL,
        a2_nome nvarchar(60) COLLATE DATABASE_DEFAULT NOT NULL,
        a2_nreduz nvarchar(40) COLLATE DATABASE_DEFAULT NOT NULL,
        a2_tipo nvarchar(1) COLLATE DATABASE_DEFAULT NOT NULL,
        a2_cgc nvarchar(20) COLLATE DATABASE_DEFAULT NOT NULL,
        a2_inscr nvarchar(20) COLLATE DATABASE_DEFAULT NOT NULL,
        a2_end nvarchar(80) COLLATE DATABASE_DEFAULT NOT NULL,
        a2_bairro nvarchar(40) COLLATE DATABASE_DEFAULT NOT NULL,
        a2_mun nvarchar(60) COLLATE DATABASE_DEFAULT NOT NULL,
        a2_est nvarchar(2) COLLATE DATABASE_DEFAULT NOT NULL,
        a2_cep nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        a2_ddd nvarchar(5) COLLATE DATABASE_DEFAULT NOT NULL,
        a2_tel nvarchar(30) COLLATE DATABASE_DEFAULT NOT NULL,
        a2_email nvarchar(255) COLLATE DATABASE_DEFAULT NOT NULL,
        a2_contato nvarchar(40) COLLATE DATABASE_DEFAULT NOT NULL,
        a2_msblql nvarchar(1) COLLATE DATABASE_DEFAULT NOT NULL,
        d_e_l_e_t_ nchar(1) COLLATE DATABASE_DEFAULT NOT NULL,
        s_t_a_m_p_ datetime NULL,
        i_n_s_d_t_ datetime NULL,
        r_e_c_n_o_ int NOT NULL PRIMARY KEY
    );

    -- 1) SA2010 (incremental: alterados, inclusive excluídos; completa: só os não excluídos). SQL dinâmico: a procedure
    --    instala mesmo onde o servidor vinculado não existe, e os filtros rodam no servidor do Protheus.
    SET @remota = N'SELECT A2_FILIAL, A2_COD, A2_LOJA, A2_NOME, A2_NREDUZ, A2_TIPO, A2_CGC, A2_INSCR, A2_END, A2_BAIRRO, '
        + N'A2_MUN, A2_EST, A2_CEP, A2_DDD, A2_TEL, A2_EMAIL, A2_CONTATO, A2_MSBLQL, D_E_L_E_T_, ' + @colunas + N', R_E_C_N_O_ '
        + N'FROM CMT8F4_145045_PR_PD.dbo.SA2010 WHERE '
        + CASE WHEN @modo = N'incremental' THEN N'1 = 1' + @filtro ELSE N'D_E_L_E_T_ = '' ''' END;
    SET @sql = N'INSERT INTO #sa2 (a2_filial, a2_cod, a2_loja, a2_nome, a2_nreduz, a2_tipo, a2_cgc, a2_inscr, a2_end, '
        + N'a2_bairro, a2_mun, a2_est, a2_cep, a2_ddd, a2_tel, a2_email, a2_contato, a2_msblql, d_e_l_e_t_, s_t_a_m_p_, '
        + N'i_n_s_d_t_, r_e_c_n_o_) '
        + N'SELECT LEFT(RTRIM(ISNULL(A2_FILIAL, '''')), 8), LEFT(RTRIM(ISNULL(A2_COD, '''')), 10), LEFT(RTRIM(ISNULL(A2_LOJA, '''')), 4), '
        + N'LEFT(RTRIM(ISNULL(A2_NOME, '''')), 60), LEFT(RTRIM(ISNULL(A2_NREDUZ, '''')), 40), LEFT(RTRIM(ISNULL(A2_TIPO, '''')), 1), '
        + N'LEFT(RTRIM(ISNULL(A2_CGC, '''')), 20), LEFT(RTRIM(ISNULL(A2_INSCR, '''')), 20), LEFT(RTRIM(ISNULL(A2_END, '''')), 80), '
        + N'LEFT(RTRIM(ISNULL(A2_BAIRRO, '''')), 40), LEFT(RTRIM(ISNULL(A2_MUN, '''')), 60), LEFT(RTRIM(ISNULL(A2_EST, '''')), 2), '
        + N'LEFT(RTRIM(ISNULL(A2_CEP, '''')), 10), LEFT(RTRIM(ISNULL(A2_DDD, '''')), 5), LEFT(RTRIM(ISNULL(A2_TEL, '''')), 30), '
        + N'LEFT(RTRIM(ISNULL(A2_EMAIL, '''')), 255), LEFT(RTRIM(ISNULL(A2_CONTATO, '''')), 40), LEFT(RTRIM(ISNULL(A2_MSBLQL, '''')), 1), '
        + N'CASE WHEN D_E_L_E_T_ = ''*'' THEN ''*'' ELSE '' '' END, S_T_A_M_P_, I_N_S_D_T_, R_E_C_N_O_ '
        + N'FROM OPENQUERY(ALUMBRAPRD, ''' + REPLACE(@remota, N'''', N'''''') + N''')';
    EXEC sp_executesql @sql;

    SELECT @lidos = COUNT(*), @ultimo = MAX(r_e_c_n_o_) FROM #sa2;

    IF @modo = N'completa' AND @lidos = 0 AND EXISTS (SELECT 1 FROM dbo.fornecedores)
    BEGIN
        RAISERROR(N'A leitura da SA2010 no ALUMBRAPRD não trouxe nenhum fornecedor, mas o portal tem fornecedores: nada foi apagado. Confira o acesso ao servidor vinculado.', 16, 1);
        RETURN;
    END;

    -- Excluído no Protheus que nunca veio para o portal: só conta.
    DELETE s FROM #sa2 s
    WHERE s.d_e_l_e_t_ = '*' AND NOT EXISTS (SELECT 1 FROM dbo.fornecedores t WHERE t.r_e_c_n_o_ = s.r_e_c_n_o_);
    SET @ignorados = @@ROWCOUNT;

    BEGIN TRANSACTION;

    -- 2) Saem do portal: os excluídos no Protheus e, na carga completa, os que não vieram. Solta os pedidos antes.
    SELECT t.id INTO #sair FROM dbo.fornecedores t
    WHERE EXISTS (SELECT 1 FROM #sa2 s WHERE s.r_e_c_n_o_ = t.r_e_c_n_o_ AND s.d_e_l_e_t_ = '*')
       OR (@modo = N'completa' AND NOT EXISTS (SELECT 1 FROM #sa2 s WHERE s.r_e_c_n_o_ = t.r_e_c_n_o_));

    UPDATE p SET fornecedor_id = NULL
    FROM dbo.pedidos_compra_protheus p JOIN #sair x ON x.id = p.fornecedor_id;

    DELETE t FROM dbo.fornecedores t JOIN #sair x ON x.id = t.id;
    SET @excluidos = @@ROWCOUNT;
    DELETE FROM #sa2 WHERE d_e_l_e_t_ = '*';

    -- 3) MERGE pelo R_E_C_N_O_: novos e alterados (só os que mudaram algum campo).
    MERGE dbo.fornecedores WITH (HOLDLOCK) AS t
    USING #sa2 AS s ON t.r_e_c_n_o_ = s.r_e_c_n_o_
    WHEN MATCHED AND EXISTS (
        SELECT s.a2_filial, s.a2_cod, s.a2_loja, s.a2_nome, s.a2_nreduz, s.a2_tipo, s.a2_cgc, s.a2_inscr, s.a2_end,
               s.a2_bairro, s.a2_mun, s.a2_est, s.a2_cep, s.a2_ddd, s.a2_tel, s.a2_email, s.a2_contato, s.a2_msblql,
               s.s_t_a_m_p_, s.i_n_s_d_t_
        EXCEPT
        SELECT t.a2_filial, t.a2_cod, t.a2_loja, t.a2_nome, t.a2_nreduz, t.a2_tipo, t.a2_cgc, t.a2_inscr, t.a2_end,
               t.a2_bairro, t.a2_mun, t.a2_est, t.a2_cep, t.a2_ddd, t.a2_tel, t.a2_email, t.a2_contato, t.a2_msblql,
               t.s_t_a_m_p_, t.i_n_s_d_t_
    ) THEN UPDATE SET
        a2_filial = s.a2_filial, a2_cod = s.a2_cod, a2_loja = s.a2_loja, a2_nome = s.a2_nome, a2_nreduz = s.a2_nreduz,
        a2_tipo = s.a2_tipo, a2_cgc = s.a2_cgc, a2_inscr = s.a2_inscr, a2_end = s.a2_end, a2_bairro = s.a2_bairro,
        a2_mun = s.a2_mun, a2_est = s.a2_est, a2_cep = s.a2_cep, a2_ddd = s.a2_ddd, a2_tel = s.a2_tel,
        a2_email = s.a2_email, a2_contato = s.a2_contato, a2_msblql = s.a2_msblql,
        s_t_a_m_p_ = s.s_t_a_m_p_, i_n_s_d_t_ = s.i_n_s_d_t_, sincronizado_em = @agora
    WHEN NOT MATCHED BY TARGET THEN INSERT (
        a2_filial, a2_cod, a2_loja, a2_nome, a2_nreduz, a2_tipo, a2_cgc, a2_inscr, a2_end, a2_bairro, a2_mun, a2_est,
        a2_cep, a2_ddd, a2_tel, a2_email, a2_contato, a2_msblql, s_t_a_m_p_, i_n_s_d_t_, r_e_c_n_o_, sincronizado_em
    ) VALUES (
        s.a2_filial, s.a2_cod, s.a2_loja, s.a2_nome, s.a2_nreduz, s.a2_tipo, s.a2_cgc, s.a2_inscr, s.a2_end, s.a2_bairro,
        s.a2_mun, s.a2_est, s.a2_cep, s.a2_ddd, s.a2_tel, s.a2_email, s.a2_contato, s.a2_msblql, s.s_t_a_m_p_,
        s.i_n_s_d_t_, s.r_e_c_n_o_, @agora
    )
    OUTPUT $action INTO @acoes (acao);

    -- 4) Liga os pedidos de compra ainda sem fornecedor (filial do pedido ou compartilhada).
    UPDATE p SET fornecedor_id = f.id
    FROM dbo.pedidos_compra_protheus p
    CROSS APPLY (
        SELECT TOP 1 f.id FROM dbo.fornecedores f
        WHERE f.a2_cod = p.c7_fornece AND f.a2_loja = p.c7_loja
        ORDER BY CASE WHEN f.a2_filial = p.c7_filial THEN 0 WHEN f.a2_filial = '' THEN 1
                      WHEN p.c7_filial LIKE f.a2_filial + '%' THEN 2 ELSE 3 END, f.a2_filial
    ) f
    WHERE p.fornecedor_id IS NULL;
    SET @ligados = @@ROWCOUNT;

    COMMIT TRANSACTION;

    SELECT ISNULL(@lidos, 0) AS lidos,
           (SELECT COUNT(*) FROM @acoes WHERE acao = 'INSERT') AS novos,
           (SELECT COUNT(*) FROM @acoes WHERE acao = 'UPDATE') AS atualizados,
           @excluidos AS excluidos,
           @ignorados AS ignorados,
           @ultimo AS ultimo_recno,
           @modo AS modo,
           @ligados AS pedidos_ligados;
END
