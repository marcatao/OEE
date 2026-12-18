/*
 * Sincronização dos grupos de produto: SBM010 do Protheus, no servidor vinculado [ALUMBRAPRD].[CMT8F4_145045_PR_PD]
 * (só LEITURA) → dbo.grupos_produto (portal). Sem parâmetros: EXEC dbo.sp_sincronizar_grupos_produto
 * Pode ser rodada no SSMS, por um job do SQL Server Agent ou pelo portal (tela Banco de dados / protheus:sincronizar /
 * periodicidade). Instalada pelas migrações (só SQL Server); depois de mudar este arquivo, crie uma migração que chame
 * ProceduresBanco::instalar() ou rode "php artisan banco:procedures".
 *
 * - Lê a SBM010 INTEIRA não excluída por OPENQUERY (BM_FILIAL, BM_GRUPO, BM_DESC);
 * - MERGE pelo R_E_C_N_O_: inclui os novos e altera só os que mudaram;
 * - APAGA do portal os grupos que não vieram (excluídos no Protheus).
 * Por segurança, leitura vazia com grupos no portal = erro (nada é apagado).
 * Devolve uma linha: lidos, novos, atualizados, excluidos, ignorados, ultimo_recno.
 */
ALTER PROCEDURE dbo.sp_sincronizar_grupos_produto
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    DECLARE @agora datetime = GETUTCDATE();
    DECLARE @sql nvarchar(max), @remota nvarchar(max);
    DECLARE @lidos int, @ultimo int, @excluidos int = 0;
    DECLARE @acoes TABLE (acao nvarchar(10));

    IF NOT EXISTS (SELECT 1 FROM sys.servers WHERE name = N'ALUMBRAPRD')
    BEGIN
        RAISERROR(N'O servidor vinculado ALUMBRAPRD não existe neste SQL Server (sys.servers). Peça ao TI para criá-lo, com acesso de leitura ao banco CMT8F4_145045_PR_PD.', 16, 1);
        RETURN;
    END;

    CREATE TABLE #sbm (
        bm_filial nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        bm_grupo nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        bm_desc nvarchar(60) COLLATE DATABASE_DEFAULT NOT NULL,
        r_e_c_n_o_ int NOT NULL PRIMARY KEY
    );

    -- 1) SBM010 não excluída. SQL dinâmico: a procedure instala mesmo onde o servidor vinculado não existe.
    SET @remota = N'SELECT BM_FILIAL, BM_GRUPO, BM_DESC, R_E_C_N_O_ '
        + N'FROM CMT8F4_145045_PR_PD.dbo.SBM010 WHERE D_E_L_E_T_ = '' ''';
    SET @sql = N'INSERT INTO #sbm (bm_filial, bm_grupo, bm_desc, r_e_c_n_o_) '
        + N'SELECT LEFT(RTRIM(ISNULL(BM_FILIAL, '''')), 8), LEFT(RTRIM(ISNULL(BM_GRUPO, '''')), 10), '
        + N'LEFT(RTRIM(ISNULL(BM_DESC, '''')), 60), R_E_C_N_O_ '
        + N'FROM OPENQUERY(ALUMBRAPRD, ''' + REPLACE(@remota, N'''', N'''''') + N''')';
    EXEC sp_executesql @sql;

    SELECT @lidos = COUNT(*), @ultimo = MAX(r_e_c_n_o_) FROM #sbm;

    IF @lidos = 0 AND EXISTS (SELECT 1 FROM dbo.grupos_produto)
    BEGIN
        RAISERROR(N'A leitura da SBM010 no ALUMBRAPRD não trouxe nenhum grupo, mas o portal tem grupos: nada foi apagado. Confira o acesso ao servidor vinculado.', 16, 1);
        RETURN;
    END;

    BEGIN TRANSACTION;

    -- 2) Grupos que não vieram (excluídos no Protheus): apaga do portal.
    DELETE g FROM dbo.grupos_produto g
    WHERE NOT EXISTS (SELECT 1 FROM #sbm s WHERE s.r_e_c_n_o_ = g.r_e_c_n_o_);
    SET @excluidos = @@ROWCOUNT;

    -- 3) MERGE pelo R_E_C_N_O_: novos e alterados.
    MERGE dbo.grupos_produto WITH (HOLDLOCK) AS t
    USING #sbm AS s ON t.r_e_c_n_o_ = s.r_e_c_n_o_
    WHEN MATCHED AND EXISTS (
        SELECT s.bm_filial, s.bm_grupo, s.bm_desc
        EXCEPT
        SELECT t.bm_filial, t.bm_grupo, t.bm_desc
    ) THEN UPDATE SET
        bm_filial = s.bm_filial, bm_grupo = s.bm_grupo, bm_desc = s.bm_desc, sincronizado_em = @agora
    WHEN NOT MATCHED BY TARGET THEN INSERT (bm_filial, bm_grupo, bm_desc, r_e_c_n_o_, sincronizado_em)
        VALUES (s.bm_filial, s.bm_grupo, s.bm_desc, s.r_e_c_n_o_, @agora)
    OUTPUT $action INTO @acoes (acao);

    COMMIT TRANSACTION;

    SELECT ISNULL(@lidos, 0) AS lidos,
           (SELECT COUNT(*) FROM @acoes WHERE acao = 'INSERT') AS novos,
           (SELECT COUNT(*) FROM @acoes WHERE acao = 'UPDATE') AS atualizados,
           @excluidos AS excluidos,
           0 AS ignorados,
           @ultimo AS ultimo_recno;
END
