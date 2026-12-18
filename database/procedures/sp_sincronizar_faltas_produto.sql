/*
 * Sincronização da falta de produtos, inteira, direto no banco: [ALUMBRAPRD].[CMT8F4_145045_PR_PD].[dbo].[ZB5010]
 * (Protheus, servidor vinculado, só LEITURA, por OPENQUERY) →
 * dbo.faltas_produto (portal). Sem parâmetros: EXEC dbo.sp_sincronizar_faltas_produto
 * Pode ser rodada no SSMS, por um job do SQL Server Agent ou pelo portal (tela Banco de dados / protheus:sincronizar).
 * Instalada pelas migrações (só SQL Server); depois de mudar este arquivo, crie uma migração que chame
 * ProceduresBanco::instalar() ou rode "php artisan banco:procedures".
 *
 * Mesma lógica do ImportadorFaltasProduto (PHP, usado nos testes), com um único MERGE pelo R_E_C_N_O_:
 * - só os campos REAIS da ZB5 (ZB5_DESCPR e ZB5_NOME são virtuais no dicionário);
 * - texto sem espaços à direita; ZB5_DTSOLI + ZB5_HORINI e ZB5_DTATEN + ZB5_HORFIM (horário de Brasília, como o
 *   Protheus grava) viram solicitado_em / atendido_em em UTC; hora inválida ou vazia = 00:00:00;
 * - grava só o que mudou; nunca apaga: excluída no Protheus fica com d_e_l_e_t_ = '*' (e nem entra, se nunca veio);
 * - cliente do pedido (18/12/2026): C5_CLIENTE + C5_LOJACLI da SC5010 pelo ZB5_FILIAL + ZB5_PEDIDO (índice da SC5),
 *   em c5_cliente / c5_lojacli; gravados num UPDATE à parte que NÃO mexe em sincronizado_em (o gatilho do Teams de
 *   falta atendida lê essa data: mudar só o cliente não pode virar aviso).
 * Devolve uma linha: lidos, novos, atualizados, excluidos, ignorados, ultimo_recno.
 */
ALTER PROCEDURE dbo.sp_sincronizar_faltas_produto
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    DECLARE @agora datetime = GETUTCDATE();
    DECLARE @sql nvarchar(max), @remota nvarchar(max);
    DECLARE @lidos int, @ultimo int, @ignorados int;
    DECLARE @acoes TABLE (acao nvarchar(10), excluida nchar(1));

    IF NOT EXISTS (SELECT 1 FROM sys.servers WHERE name = N'ALUMBRAPRD')
    BEGIN
        RAISERROR(N'O servidor vinculado ALUMBRAPRD não existe neste SQL Server (sys.servers). Peça ao TI para criá-lo, com acesso de leitura ao banco CMT8F4_145045_PR_PD.', 16, 1);
        RETURN;
    END;

    -- ZB5010 como veio do Protheus (só os campos usados). SQL dinâmico: a procedure instala mesmo onde o servidor
    -- vinculado não existe (ex.: outro ambiente); a leitura roda no servidor do Protheus (OPENQUERY).
    CREATE TABLE #zb5_origem (
        ZB5_FILIAL nvarchar(20) COLLATE DATABASE_DEFAULT NULL,
        ZB5_DOC nvarchar(20) COLLATE DATABASE_DEFAULT NULL,
        ZB5_PRODUT nvarchar(40) COLLATE DATABASE_DEFAULT NULL,
        ZB5_QTDSOL float NULL,
        ZB5_QTDATE float NULL,
        ZB5_PEDIDO nvarchar(20) COLLATE DATABASE_DEFAULT NULL,
        ZB5_VLPED float NULL,
        ZB5_SOLICI nvarchar(40) COLLATE DATABASE_DEFAULT NULL,
        ZB5_DTSOLI nvarchar(20) COLLATE DATABASE_DEFAULT NULL,
        ZB5_HORINI nvarchar(20) COLLATE DATABASE_DEFAULT NULL,
        ZB5_DTATEN nvarchar(20) COLLATE DATABASE_DEFAULT NULL,
        ZB5_HORFIM nvarchar(20) COLLATE DATABASE_DEFAULT NULL,
        ZB5_ATENDI nvarchar(40) COLLATE DATABASE_DEFAULT NULL,
        ZB5_STATUS nvarchar(5) COLLATE DATABASE_DEFAULT NULL,
        D_E_L_E_T_ nvarchar(1) COLLATE DATABASE_DEFAULT NULL,
        R_E_C_N_O_ int NOT NULL,
        C5_CLIENTE nvarchar(20) COLLATE DATABASE_DEFAULT NULL,
        C5_LOJACLI nvarchar(10) COLLATE DATABASE_DEFAULT NULL
    );

    SET @remota = N'SELECT Z.ZB5_FILIAL, Z.ZB5_DOC, Z.ZB5_PRODUT, Z.ZB5_QTDSOL, Z.ZB5_QTDATE, Z.ZB5_PEDIDO, Z.ZB5_VLPED, '
        + N'Z.ZB5_SOLICI, Z.ZB5_DTSOLI, Z.ZB5_HORINI, Z.ZB5_DTATEN, Z.ZB5_HORFIM, Z.ZB5_ATENDI, Z.ZB5_STATUS, Z.D_E_L_E_T_, '
        + N'Z.R_E_C_N_O_, C5.C5_CLIENTE, C5.C5_LOJACLI '
        + N'FROM CMT8F4_145045_PR_PD.dbo.ZB5010 Z '
        + N'OUTER APPLY (SELECT TOP 1 C5_CLIENTE, C5_LOJACLI FROM CMT8F4_145045_PR_PD.dbo.SC5010 C5 '
        + N'WHERE C5.C5_FILIAL = Z.ZB5_FILIAL AND C5.C5_NUM = Z.ZB5_PEDIDO AND Z.ZB5_PEDIDO <> '' '' '
        + N'AND C5.D_E_L_E_T_ = '' '' ORDER BY C5.R_E_C_N_O_ DESC) C5';
    SET @sql = N'INSERT INTO #zb5_origem (ZB5_FILIAL, ZB5_DOC, ZB5_PRODUT, ZB5_QTDSOL, ZB5_QTDATE, ZB5_PEDIDO, ZB5_VLPED, '
        + N'ZB5_SOLICI, ZB5_DTSOLI, ZB5_HORINI, ZB5_DTATEN, ZB5_HORFIM, ZB5_ATENDI, ZB5_STATUS, D_E_L_E_T_, R_E_C_N_O_, '
        + N'C5_CLIENTE, C5_LOJACLI) '
        + N'SELECT ZB5_FILIAL, ZB5_DOC, ZB5_PRODUT, ZB5_QTDSOL, ZB5_QTDATE, ZB5_PEDIDO, ZB5_VLPED, ZB5_SOLICI, ZB5_DTSOLI, '
        + N'ZB5_HORINI, ZB5_DTATEN, ZB5_HORFIM, ZB5_ATENDI, ZB5_STATUS, D_E_L_E_T_, R_E_C_N_O_, C5_CLIENTE, C5_LOJACLI '
        + N'FROM OPENQUERY(ALUMBRAPRD, ''' + REPLACE(@remota, N'''', N'''''') + N''')';
    EXEC sp_executesql @sql;

    SELECT @lidos = COUNT(*), @ultimo = MAX(R_E_C_N_O_) FROM #zb5_origem;

    -- Leitura vazia com faltas no portal = problema no servidor vinculado: para sem mexer em nada.
    IF @lidos = 0 AND EXISTS (SELECT 1 FROM dbo.faltas_produto)
    BEGIN
        RAISERROR(N'A leitura da ZB5010 no ALUMBRAPRD não trouxe nenhuma falta de produto, mas o portal tem faltas: nada foi alterado. Confira o acesso ao servidor vinculado.', 16, 1);
        RETURN;
    END;

    -- 1) Origem tratada como no PHP.
    WITH z AS (
        SELECT
            LEFT(RTRIM(ZB5_FILIAL), 6) COLLATE DATABASE_DEFAULT AS zb5_filial,
            LEFT(RTRIM(ZB5_DOC), 10) COLLATE DATABASE_DEFAULT AS zb5_doc,
            LEFT(RTRIM(ZB5_PRODUT), 16) COLLATE DATABASE_DEFAULT AS zb5_produt,
            CAST(ISNULL(ZB5_QTDSOL, 0) AS float) AS zb5_qtdsol,
            CAST(ISNULL(ZB5_QTDATE, 0) AS float) AS zb5_qtdate,
            LEFT(RTRIM(ZB5_PEDIDO), 6) COLLATE DATABASE_DEFAULT AS zb5_pedido,
            CAST(ISNULL(ZB5_VLPED, 0) AS float) AS zb5_vlped,
            LEFT(RTRIM(ZB5_SOLICI), 19) COLLATE DATABASE_DEFAULT AS zb5_solici,
            LEFT(RTRIM(ZB5_DTSOLI), 8) COLLATE DATABASE_DEFAULT AS zb5_dtsoli,
            LEFT(RTRIM(ZB5_HORINI), 8) COLLATE DATABASE_DEFAULT AS zb5_horini,
            LEFT(RTRIM(ZB5_DTATEN), 8) COLLATE DATABASE_DEFAULT AS zb5_dtaten,
            LEFT(RTRIM(ZB5_HORFIM), 8) COLLATE DATABASE_DEFAULT AS zb5_horfim,
            LEFT(RTRIM(ZB5_ATENDI), 19) COLLATE DATABASE_DEFAULT AS zb5_atendi,
            CAST(LEFT(RTRIM(ZB5_STATUS), 1) AS nchar(1)) COLLATE DATABASE_DEFAULT AS zb5_status,
            CAST(CASE WHEN D_E_L_E_T_ = '*' THEN '*' ELSE ' ' END AS nchar(1)) COLLATE DATABASE_DEFAULT AS d_e_l_e_t_,
            R_E_C_N_O_ AS r_e_c_n_o_,
            NULLIF(LEFT(RTRIM(ISNULL(C5_CLIENTE, '')), 10), '') COLLATE DATABASE_DEFAULT AS c5_cliente,
            NULLIF(LEFT(RTRIM(ISNULL(C5_LOJACLI, '')), 4), '') COLLATE DATABASE_DEFAULT AS c5_lojacli
        FROM #zb5_origem
    )
    SELECT z.*,
        -- Data + hora local (Brasília) → UTC. Hora "HH:MM" ganha ":00"; inválida ou vazia = meia-noite.
        CAST(CAST(TRY_CONVERT(datetime, z.zb5_dtsoli + ' ' + CASE
                WHEN z.zb5_horini LIKE '[0-2][0-9]:[0-5][0-9]:[0-5][0-9]' THEN z.zb5_horini
                WHEN z.zb5_horini LIKE '[0-2][0-9]:[0-5][0-9]' THEN z.zb5_horini + ':00'
                ELSE '00:00:00' END) AS datetime2(0))
            AT TIME ZONE 'E. South America Standard Time' AT TIME ZONE 'UTC' AS datetime) AS solicitado_em,
        CAST(CAST(TRY_CONVERT(datetime, z.zb5_dtaten + ' ' + CASE
                WHEN z.zb5_horfim LIKE '[0-2][0-9]:[0-5][0-9]:[0-5][0-9]' THEN z.zb5_horfim
                WHEN z.zb5_horfim LIKE '[0-2][0-9]:[0-5][0-9]' THEN z.zb5_horfim + ':00'
                ELSE '00:00:00' END) AS datetime2(0))
            AT TIME ZONE 'E. South America Standard Time' AT TIME ZONE 'UTC' AS datetime) AS atendido_em
    INTO #zb5
    FROM z;

    -- Data vazia ou inválida: sem data (TRY_CONVERT devolve NULL, mas "        " + hora pode virar 1900-01-01).
    UPDATE #zb5 SET solicitado_em = NULL WHERE zb5_dtsoli NOT LIKE '[1-2][0-9][0-9][0-9][0-1][0-9][0-3][0-9]';
    UPDATE #zb5 SET atendido_em = NULL WHERE zb5_dtaten NOT LIKE '[1-2][0-9][0-9][0-9][0-1][0-9][0-3][0-9]';

    -- Excluída no Protheus e nunca veio para o portal.
    DELETE s FROM #zb5 s
    WHERE s.d_e_l_e_t_ = '*' AND NOT EXISTS (SELECT 1 FROM dbo.faltas_produto t WHERE t.r_e_c_n_o_ = s.r_e_c_n_o_);
    SET @ignorados = @@ROWCOUNT;

    BEGIN TRANSACTION;

    -- 2) MERGE pelo R_E_C_N_O_: novas e alteradas (só as que mudaram algum campo).
    MERGE dbo.faltas_produto WITH (HOLDLOCK) AS t
    USING #zb5 AS s ON t.r_e_c_n_o_ = s.r_e_c_n_o_
    WHEN MATCHED AND EXISTS (
        SELECT s.zb5_filial, s.zb5_doc, s.zb5_produt, s.zb5_qtdsol, s.zb5_qtdate, s.zb5_pedido, s.zb5_vlped, s.zb5_solici,
               s.zb5_dtsoli, s.zb5_horini, s.zb5_dtaten, s.zb5_horfim, s.zb5_atendi, s.zb5_status, s.d_e_l_e_t_,
               s.solicitado_em, s.atendido_em
        EXCEPT
        SELECT t.zb5_filial, t.zb5_doc, t.zb5_produt, t.zb5_qtdsol, t.zb5_qtdate, t.zb5_pedido, t.zb5_vlped, t.zb5_solici,
               t.zb5_dtsoli, t.zb5_horini, t.zb5_dtaten, t.zb5_horfim, t.zb5_atendi, t.zb5_status, t.d_e_l_e_t_,
               t.solicitado_em, t.atendido_em
    ) THEN UPDATE SET
        zb5_filial = s.zb5_filial, zb5_doc = s.zb5_doc, zb5_produt = s.zb5_produt, zb5_qtdsol = s.zb5_qtdsol,
        zb5_qtdate = s.zb5_qtdate, zb5_pedido = s.zb5_pedido, zb5_vlped = s.zb5_vlped, zb5_solici = s.zb5_solici,
        zb5_dtsoli = s.zb5_dtsoli, zb5_horini = s.zb5_horini, zb5_dtaten = s.zb5_dtaten, zb5_horfim = s.zb5_horfim,
        zb5_atendi = s.zb5_atendi, zb5_status = s.zb5_status, d_e_l_e_t_ = s.d_e_l_e_t_,
        solicitado_em = s.solicitado_em, atendido_em = s.atendido_em, sincronizado_em = @agora
    WHEN NOT MATCHED BY TARGET THEN INSERT (
        zb5_filial, zb5_doc, zb5_produt, zb5_qtdsol, zb5_qtdate, zb5_pedido, zb5_vlped, zb5_solici, zb5_dtsoli,
        zb5_horini, zb5_dtaten, zb5_horfim, zb5_atendi, zb5_status, d_e_l_e_t_, r_e_c_n_o_, solicitado_em, atendido_em,
        sincronizado_em, c5_cliente, c5_lojacli
    ) VALUES (
        s.zb5_filial, s.zb5_doc, s.zb5_produt, s.zb5_qtdsol, s.zb5_qtdate, s.zb5_pedido, s.zb5_vlped, s.zb5_solici,
        s.zb5_dtsoli, s.zb5_horini, s.zb5_dtaten, s.zb5_horfim, s.zb5_atendi, s.zb5_status, s.d_e_l_e_t_, s.r_e_c_n_o_,
        s.solicitado_em, s.atendido_em, @agora, s.c5_cliente, s.c5_lojacli
    )
    OUTPUT $action, inserted.d_e_l_e_t_ INTO @acoes (acao, excluida);

    -- 3) Cliente do pedido: só onde mudou, sem tocar em sincronizado_em.
    UPDATE t SET c5_cliente = s.c5_cliente, c5_lojacli = s.c5_lojacli
    FROM dbo.faltas_produto t
    JOIN #zb5 s ON s.r_e_c_n_o_ = t.r_e_c_n_o_
    WHERE ISNULL(t.c5_cliente, '') <> ISNULL(s.c5_cliente, '') OR ISNULL(t.c5_lojacli, '') <> ISNULL(s.c5_lojacli, '');

    COMMIT TRANSACTION;

    SELECT ISNULL(@lidos, 0) AS lidos,
           (SELECT COUNT(*) FROM @acoes WHERE acao = 'INSERT') AS novos,
           (SELECT COUNT(*) FROM @acoes WHERE acao = 'UPDATE' AND excluida <> '*') AS atualizados,
           (SELECT COUNT(*) FROM @acoes WHERE acao = 'UPDATE' AND excluida = '*') AS excluidos,
           @ignorados AS ignorados,
           @ultimo AS ultimo_recno;
END
