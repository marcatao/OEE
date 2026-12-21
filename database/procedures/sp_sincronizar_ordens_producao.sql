/*
 * Sincronização das ordens de produção, direto no banco: [ALUMBRAPRD].[CMT8F4_145045_PR_PD].[dbo].[SC2010]
 * (Protheus, servidor vinculado, só LEITURA, por OPENQUERY) →
 * dbo.ordens_producao (portal). EXEC dbo.sp_sincronizar_ordens_producao (o portal chama assim); @completa = 1 relê tudo.
 *
 * Velocidade (pedido do usuário em 21/12/2026; a SC2010 NÃO tem S_T_A_M_P_/I_N_S_D_T_):
 * - leitura PARCIAL (padrão): só as OPs que ainda podem mudar — em aberto (C2_DATRF vazio), fechadas ou emitidas nos
 *   últimos @dias dias (60) e as novas (R_E_C_N_O_ maior que o maior do portal), inclusive as excluídas. OP fechada há
 *   mais tempo quase nunca muda; reaberta no Protheus, o C2_DATRF volta a ficar vazio e ela entra de novo;
 * - leitura COMPLETA (como antes): portal vazio, @completa = 1 ou a última completa há mais de @dias_completa dias (7;
 *   marca em dbo.sincronizacoes_completas) — pega o que a parcial não vê (ex.: OP antiga excluída);
 * - status recalculado só das OPs que NÃO estão fechadas e das que mudaram agora;
 * - custo meta: a SB9 é lida UMA vez (antes, duas), só dos produtos que têm OP e FORA da transação;
 * - índice no R_E_C_N_O_ das OPs do portal (chave do MERGE).
 * As colunas ordens_producao.s_t_a_m_p_|i_n_s_d_t_ (de 21/12/2026) ficaram sem uso.
 * Pode ser rodada no SSMS, por um job do SQL Server Agent ou pelo portal (tela Banco de dados / protheus:sincronizar).
 * Instalada pelas migrações (só SQL Server); depois de mudar este arquivo, rode "php artisan banco:procedures".
 *
 * Mesma lógica do ImportadorOrdensProducao (PHP), com um único MERGE:
 * - origem: as linhas lidas da SC2010, uma por OP (filial + número + item + sequência): a não excluída de R_E_C_N_O_
 *   mais recente (OP excluída e recriada no Protheus deixa duas linhas); na leitura parcial, uma linha excluída só vale
 *   para o registro do portal com o MESMO R_E_C_N_O_ (a OP recriada continua viva);
 * - chave: R_E_C_N_O_. OP do portal ainda sem esse R_E_C_N_O_ (gravada antes, ou recriada no Protheus) é achada pela
 *   chave do Protheus, que é única no portal;
 * - grava só o que mudou; nunca apaga: excluída no Protheus fica com d_e_l_e_t_ = '*' (e nem entra, se nunca veio);
 * - recalcula o status de TODAS as OPs (StatusOrdemProducao::regra), o custo meta (último fechamento do produto na
 *   SB9, CustoOrdemProducao) e tira das máquinas as OPs fechadas ou excluídas (SituacaoMaquina).
 * Devolve uma linha: lidos, novos, atualizados, excluidos, ignorados, ultimo_recno, modo. Datas em UTC.
 */
ALTER PROCEDURE dbo.sp_sincronizar_ordens_producao
    @completa bit = 0,
    @dias int = 60,
    @dias_completa int = 7
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    DECLARE @agora datetime = GETUTCDATE();
    DECLARE @sql nvarchar(max), @remota nvarchar(max);
    DECLARE @modo nvarchar(12) = N'completa', @filtro nvarchar(400) = N'', @desde char(8), @maiorRecno int;
    DECLARE @lidos int, @ultimo int, @ignorados int;
    DECLARE @acoes TABLE (acao nvarchar(10), id bigint, excluida nchar(1));
    DECLARE @mudaram TABLE (id bigint);

    IF NOT EXISTS (SELECT 1 FROM sys.servers WHERE name = N'ALUMBRAPRD')
    BEGIN
        RAISERROR(N'O servidor vinculado ALUMBRAPRD não existe neste SQL Server (sys.servers). Peça ao TI para criá-lo, com acesso de leitura ao banco CMT8F4_145045_PR_PD.', 16, 1);
        RETURN;
    END;

    -- 0) Parcial ou completa? Completa = portal vazio, pedida, ou a última completa há mais de @dias_completa dias.
    IF @completa = 0 AND EXISTS (SELECT 1 FROM dbo.ordens_producao)
       AND EXISTS (SELECT 1 FROM dbo.sincronizacoes_completas
                   WHERE chave = N'ordens_producao' AND ultima_completa_em >= DATEADD(DAY, -@dias_completa, @agora))
    BEGIN
        SET @modo = N'parcial';
        SET @desde = CONVERT(char(8), DATEADD(DAY, -@dias, @agora), 112);
        SELECT @maiorRecno = ISNULL(MAX(r_e_c_n_o_), 0) FROM dbo.ordens_producao;
        -- Os filtros rodam no servidor do Protheus: só as linhas que passam atravessam o servidor vinculado.
        SET @filtro = N' WHERE (C2_DATRF = '' '' OR C2_DATRF >= ''' + @desde + N''' OR C2_EMISSAO >= ''' + @desde
            + N''' OR R_E_C_N_O_ > ' + CAST(@maiorRecno AS nvarchar(12)) + N')';
    END;

    -- 1) Origem: SC2010 tratada como no PHP (texto sem espaços à direita, no tamanho da coluna do portal).
    CREATE TABLE #sc2 (
        c2_filial nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        c2_num nvarchar(10) COLLATE DATABASE_DEFAULT NOT NULL,
        c2_item nvarchar(4) COLLATE DATABASE_DEFAULT NOT NULL,
        c2_sequen nvarchar(4) COLLATE DATABASE_DEFAULT NOT NULL,
        numero nvarchar(20) COLLATE DATABASE_DEFAULT NOT NULL,
        c2_produto nvarchar(30) COLLATE DATABASE_DEFAULT NOT NULL,
        c2_local nvarchar(4) COLLATE DATABASE_DEFAULT NOT NULL,
        c2_cc nvarchar(20) COLLATE DATABASE_DEFAULT NOT NULL,
        c2_um nvarchar(2) COLLATE DATABASE_DEFAULT NOT NULL,
        c2_quant float NOT NULL,
        c2_quje float NOT NULL,
        c2_perda float NOT NULL,
        c2_emissao nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        c2_datpri nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        c2_datprf nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        c2_datrf nvarchar(8) COLLATE DATABASE_DEFAULT NOT NULL,
        c2_tpop nvarchar(1) COLLATE DATABASE_DEFAULT NOT NULL,
        c2_status nvarchar(1) COLLATE DATABASE_DEFAULT NOT NULL,
        c2_obs nvarchar(120) COLLATE DATABASE_DEFAULT NOT NULL,
        c2_roteiro nvarchar(2) COLLATE DATABASE_DEFAULT NOT NULL,
        c2_revisao nvarchar(3) COLLATE DATABASE_DEFAULT NOT NULL,
        d_e_l_e_t_ nchar(1) COLLATE DATABASE_DEFAULT NOT NULL,
        r_e_c_n_o_ int NOT NULL,
        id bigint NULL,          -- registro do portal
        atual_recno int NULL     -- R_E_C_N_O_ gravado nesse registro
    );

    -- SQL dinâmico: a procedure instala mesmo onde o servidor vinculado não existe (ex.: outro ambiente); a leitura
    -- roda no servidor do Protheus (OPENQUERY) e traz só os campos usados.
    SET @remota = N'SELECT C2_FILIAL, C2_NUM, C2_ITEM, C2_SEQUEN, C2_PRODUTO, C2_LOCAL, C2_CC, C2_UM, '
        + N'C2_QUANT, C2_QUJE, C2_PERDA, C2_EMISSAO, C2_DATPRI, C2_DATPRF, C2_DATRF, C2_TPOP, C2_STATUS, C2_OBS, '
        + N'C2_ROTEIRO, C2_REVISAO, D_E_L_E_T_, R_E_C_N_O_ FROM CMT8F4_145045_PR_PD.dbo.SC2010' + @filtro;
    SET @sql = N'INSERT INTO #sc2 (c2_filial, c2_num, c2_item, c2_sequen, numero, c2_produto, c2_local, c2_cc, c2_um, '
        + N'c2_quant, c2_quje, c2_perda, c2_emissao, c2_datpri, c2_datprf, c2_datrf, c2_tpop, c2_status, c2_obs, '
        + N'c2_roteiro, c2_revisao, d_e_l_e_t_, r_e_c_n_o_) '
        + N'SELECT LEFT(RTRIM(ISNULL(C2_FILIAL, '''')), 8), LEFT(RTRIM(ISNULL(C2_NUM, '''')), 10), '
        + N'LEFT(RTRIM(ISNULL(C2_ITEM, '''')), 4), LEFT(RTRIM(ISNULL(C2_SEQUEN, '''')), 4), '
        + N'LEFT(RTRIM(ISNULL(C2_NUM, '''')) + RTRIM(ISNULL(C2_ITEM, '''')) + RTRIM(ISNULL(C2_SEQUEN, '''')), 20), '
        + N'LEFT(RTRIM(ISNULL(C2_PRODUTO, '''')), 30), LEFT(RTRIM(ISNULL(C2_LOCAL, '''')), 4), '
        + N'LEFT(RTRIM(ISNULL(C2_CC, '''')), 20), LEFT(RTRIM(ISNULL(C2_UM, '''')), 2), '
        + N'CAST(ISNULL(C2_QUANT, 0) AS float), CAST(ISNULL(C2_QUJE, 0) AS float), CAST(ISNULL(C2_PERDA, 0) AS float), '
        + N'LEFT(RTRIM(ISNULL(C2_EMISSAO, '''')), 8), LEFT(RTRIM(ISNULL(C2_DATPRI, '''')), 8), '
        + N'LEFT(RTRIM(ISNULL(C2_DATPRF, '''')), 8), LEFT(RTRIM(ISNULL(C2_DATRF, '''')), 8), '
        + N'LEFT(RTRIM(ISNULL(C2_TPOP, '''')), 1), LEFT(RTRIM(ISNULL(C2_STATUS, '''')), 1), '
        + N'LEFT(RTRIM(ISNULL(C2_OBS, '''')), 120), LEFT(RTRIM(ISNULL(C2_ROTEIRO, '''')), 2), '
        + N'LEFT(RTRIM(ISNULL(C2_REVISAO, '''')), 3), '
        + N'CASE WHEN D_E_L_E_T_ = ''*'' THEN ''*'' ELSE '' '' END, R_E_C_N_O_ '
        + N'FROM OPENQUERY(ALUMBRAPRD, ''' + REPLACE(@remota, N'''', N'''''') + N''')';
    EXEC sp_executesql @sql;

    SELECT @lidos = COUNT(*), @ultimo = MAX(r_e_c_n_o_) FROM #sc2;

    -- Leitura COMPLETA vazia com OPs no portal = problema no servidor vinculado: para sem mexer em nada.
    -- (Na leitura parcial, vazio = nenhuma OP em aberto ou recente: segue e recalcula status e custo meta.)
    IF @modo = N'completa' AND @lidos = 0 AND EXISTS (SELECT 1 FROM dbo.ordens_producao)
    BEGIN
        RAISERROR(N'A leitura da SC2010 no ALUMBRAPRD não trouxe nenhuma OP, mas o portal tem OPs: nada foi alterado. Confira o acesso ao servidor vinculado.', 16, 1);
        RETURN;
    END;

    DELETE FROM #sc2 WHERE c2_num = '';
    SET @ignorados = @@ROWCOUNT; -- sem número

    -- Uma linha por OP: a não excluída de R_E_C_N_O_ mais recente.
    WITH r AS (
        SELECT ROW_NUMBER() OVER (PARTITION BY c2_filial, c2_num, c2_item, c2_sequen
            ORDER BY CASE WHEN d_e_l_e_t_ = '*' THEN 1 ELSE 0 END, r_e_c_n_o_ DESC) AS rn
        FROM #sc2
    )
    DELETE FROM r WHERE rn > 1;
    SET @ignorados += @@ROWCOUNT;

    -- 2) Registro do portal de cada OP: pelo R_E_C_N_O_; senão, pela chave do Protheus.
    CREATE INDEX ix_sc2_recno ON #sc2 (r_e_c_n_o_);
    CREATE INDEX ix_sc2_chave ON #sc2 (c2_filial, c2_num, c2_item, c2_sequen);
    UPDATE s SET id = t.id, atual_recno = t.r_e_c_n_o_
    FROM #sc2 s JOIN dbo.ordens_producao t ON t.r_e_c_n_o_ = s.r_e_c_n_o_;
    UPDATE s SET id = t.id, atual_recno = t.r_e_c_n_o_
    FROM #sc2 s JOIN dbo.ordens_producao t
        ON t.c2_filial = s.c2_filial AND t.c2_num = s.c2_num AND t.c2_item = s.c2_item AND t.c2_sequen = s.c2_sequen
    WHERE s.id IS NULL;

    -- O R_E_C_N_O_ aponta para um registro, mas a chave já é de outro (mudou de número?): não mexe.
    DELETE s FROM #sc2 s
    WHERE EXISTS (SELECT 1 FROM dbo.ordens_producao t
        WHERE t.c2_filial = s.c2_filial AND t.c2_num = s.c2_num AND t.c2_item = s.c2_item AND t.c2_sequen = s.c2_sequen
          AND t.id <> s.id);
    SET @ignorados += @@ROWCOUNT;

    -- Duas OPs da origem no mesmo registro do portal: fica a do mesmo R_E_C_N_O_ (senão, a mais recente).
    WITH d AS (
        SELECT ROW_NUMBER() OVER (PARTITION BY id
            ORDER BY CASE WHEN atual_recno = r_e_c_n_o_ THEN 0 ELSE 1 END, r_e_c_n_o_ DESC) AS rn
        FROM #sc2 WHERE id IS NOT NULL
    )
    DELETE FROM d WHERE rn > 1;
    SET @ignorados += @@ROWCOUNT;

    -- Excluída no Protheus e nunca veio para o portal.
    DELETE FROM #sc2 WHERE id IS NULL AND d_e_l_e_t_ = '*';
    SET @ignorados += @@ROWCOUNT;

    -- Leitura parcial: a linha excluída de uma OP recriada no Protheus pode chegar sozinha (a viva, fechada há tempo, não
    -- entra no filtro); ela só vale para o registro do portal que tem o MESMO R_E_C_N_O_, senão marcaria a OP viva como
    -- excluída.
    IF @modo = N'parcial'
    BEGIN
        DELETE FROM #sc2 WHERE d_e_l_e_t_ = '*' AND id IS NOT NULL AND ISNULL(atual_recno, 0) <> r_e_c_n_o_;
        SET @ignorados += @@ROWCOUNT;
    END;
    CREATE INDEX ix_sc2_id ON #sc2 (id);

    -- Custo meta (passo 5), lido ANTES da transação para não segurar o bloqueio das OPs durante a leitura da SB9:
    -- custo unitário do fechamento mais recente de cada produto que tem OP no portal (ou que acabou de chegar). A SB9 é
    -- lida UMA vez (a data do último fechamento sai pela janela, sem reler a tabela).
    SELECT produto INTO #produtos FROM (
        SELECT RTRIM(c2_produto) AS produto FROM dbo.ordens_producao WHERE RTRIM(c2_produto) <> ''
        UNION
        SELECT c2_produto FROM #sc2 WHERE c2_produto <> ''
    ) p;
    CREATE UNIQUE INDEX ix_produtos ON #produtos (produto);

    WITH linhas AS (
        SELECT RTRIM(b.B9_FILIAL) COLLATE DATABASE_DEFAULT AS filial, RTRIM(b.B9_COD) COLLATE DATABASE_DEFAULT AS produto,
               b.B9_DATA, b.B9_QINI, b.B9_VINI1, b.B9_CM1,
               MAX(b.B9_DATA) OVER (PARTITION BY b.B9_FILIAL, b.B9_COD) AS ultima
        FROM Compras.dbo.SB9 b
        WHERE b.D_E_L_E_T_ <> '*'
          AND EXISTS (SELECT 1 FROM #produtos p WHERE p.produto = RTRIM(b.B9_COD) COLLATE DATABASE_DEFAULT)
    )
    SELECT filial, produto,
           CASE WHEN SUM(B9_QINI) > 0 THEN SUM(B9_VINI1) / SUM(B9_QINI)
                WHEN MAX(B9_CM1) > 0 THEN MAX(B9_CM1) ELSE 0 END AS custo
    INTO #sb9
    FROM linhas
    WHERE B9_DATA = ultima
    GROUP BY filial, produto;
    CREATE INDEX ix_sb9 ON #sb9 (produto, filial);

    BEGIN TRANSACTION;

    -- 3) MERGE: novas e alteradas (só as que mudaram algum campo).
    MERGE dbo.ordens_producao WITH (HOLDLOCK) AS t
    USING #sc2 AS s ON t.id = s.id
    WHEN MATCHED AND EXISTS (
        SELECT s.c2_filial, s.c2_num, s.c2_item, s.c2_sequen, s.numero, s.c2_produto, s.c2_local, s.c2_cc, s.c2_um,
               s.c2_quant, s.c2_quje, s.c2_perda, s.c2_emissao, s.c2_datpri, s.c2_datprf, s.c2_datrf, s.c2_tpop,
               s.c2_status, s.c2_obs, s.c2_roteiro, s.c2_revisao, s.d_e_l_e_t_, s.r_e_c_n_o_
        EXCEPT
        SELECT t.c2_filial, t.c2_num, t.c2_item, t.c2_sequen, t.numero, t.c2_produto, t.c2_local, t.c2_cc, t.c2_um,
               t.c2_quant, t.c2_quje, t.c2_perda, t.c2_emissao, t.c2_datpri, t.c2_datprf, t.c2_datrf, t.c2_tpop,
               t.c2_status, t.c2_obs, t.c2_roteiro, t.c2_revisao, t.d_e_l_e_t_, t.r_e_c_n_o_
    ) THEN UPDATE SET
        c2_filial = s.c2_filial, c2_num = s.c2_num, c2_item = s.c2_item, c2_sequen = s.c2_sequen, numero = s.numero,
        c2_produto = s.c2_produto, c2_local = s.c2_local, c2_cc = s.c2_cc, c2_um = s.c2_um, c2_quant = s.c2_quant,
        c2_quje = s.c2_quje, c2_perda = s.c2_perda, c2_emissao = s.c2_emissao, c2_datpri = s.c2_datpri,
        c2_datprf = s.c2_datprf, c2_datrf = s.c2_datrf, c2_tpop = s.c2_tpop, c2_status = s.c2_status, c2_obs = s.c2_obs,
        c2_roteiro = s.c2_roteiro, c2_revisao = s.c2_revisao, d_e_l_e_t_ = s.d_e_l_e_t_, r_e_c_n_o_ = s.r_e_c_n_o_,
        sincronizado_em = @agora
    WHEN NOT MATCHED BY TARGET THEN INSERT (
        c2_filial, c2_num, c2_item, c2_sequen, numero, c2_produto, c2_local, c2_cc, c2_um, c2_quant, c2_quje, c2_perda,
        c2_emissao, c2_datpri, c2_datprf, c2_datrf, c2_tpop, c2_status, c2_obs, c2_roteiro, c2_revisao, d_e_l_e_t_,
        r_e_c_n_o_, status, status_em, sincronizado_em
    ) VALUES (
        s.c2_filial, s.c2_num, s.c2_item, s.c2_sequen, s.numero, s.c2_produto, s.c2_local, s.c2_cc, s.c2_um, s.c2_quant,
        s.c2_quje, s.c2_perda, s.c2_emissao, s.c2_datpri, s.c2_datprf, s.c2_datrf, s.c2_tpop, s.c2_status, s.c2_obs,
        s.c2_roteiro, s.c2_revisao, s.d_e_l_e_t_, s.r_e_c_n_o_,
        -- OP nova ainda não tem apontamentos no portal: o status sai só dos dados do Protheus.
        CASE WHEN s.c2_datrf <> '' THEN 'fechada' WHEN s.c2_status = 'U' THEN 'parada'
             WHEN s.c2_quje > 0 THEN 'andamento' ELSE 'aberta' END,
        @agora, @agora
    )
    OUTPUT $action, inserted.id, inserted.d_e_l_e_t_ INTO @acoes (acao, id, excluida);

    -- 4) Status (mesma regra de StatusOrdemProducao::regra) das OPs não fechadas e das que mudaram agora: OP fechada
    --    só deixa de ser fechada quando o C2_DATRF muda no Protheus, e aí ela está entre as que mudaram.
    CREATE TABLE #recalcular (id bigint NOT NULL PRIMARY KEY);
    INSERT INTO #recalcular (id)
    SELECT id FROM dbo.ordens_producao WHERE status <> 'fechada'
    UNION
    SELECT id FROM @acoes;

    WITH emAberto AS (
        SELECT a.ordem_producao_id AS op, l.tipo,
               ROW_NUMBER() OVER (PARTITION BY a.ordem_producao_id ORDER BY a.inicio DESC, a.id DESC) AS rn
        FROM dbo.apontamentos_estado a
        JOIN dbo.legendas l ON l.id = a.legenda_id
        WHERE a.fim IS NULL AND a.ordem_producao_id IS NOT NULL
    ),
    calculo AS (
        SELECT o.id,
               CASE
                   WHEN RTRIM(o.c2_datrf) <> '' THEN 'fechada'
                   WHEN RTRIM(o.c2_status) = 'U' OR (ab.tipo IS NOT NULL AND ab.tipo <> 'produzindo') THEN 'parada'
                   WHEN ab.tipo IS NOT NULL OR o.c2_quje > 0
                        OR EXISTS (SELECT 1 FROM dbo.apontamentos_estado x WHERE x.ordem_producao_id = o.id) THEN 'andamento'
                   ELSE 'aberta'
               END AS novo
        FROM dbo.ordens_producao o
        JOIN #recalcular r ON r.id = o.id
        LEFT JOIN emAberto ab ON ab.op = o.id AND ab.rn = 1
    )
    UPDATE o SET status = c.novo, status_em = @agora
    OUTPUT inserted.id INTO @mudaram (id)
    FROM dbo.ordens_producao o JOIN calculo c ON c.id = o.id
    WHERE o.status <> c.novo;

    -- 5) Custo meta: custo unitário do fechamento mais recente do produto na SB9 (filial da OP; senão, filial em
    --    branco). Soma de B9_VINI1 ÷ soma de B9_QINI; sem saldo, o maior B9_CM1 (#sb9, montada antes da transação).

    WITH meta AS (
        SELECT o.id, o.custo_meta, ROUND(COALESCE(kf.custo, kb.custo), 6) AS novo
        FROM dbo.ordens_producao o
        LEFT JOIN #sb9 kf ON kf.filial = RTRIM(o.c2_filial) AND kf.produto = RTRIM(o.c2_produto)
        LEFT JOIN #sb9 kb ON kb.filial = N'' AND kb.produto = RTRIM(o.c2_produto)
        WHERE RTRIM(o.c2_produto) <> ''
    )
    UPDATE meta SET custo_meta = novo
    OUTPUT inserted.id INTO @mudaram (id)
    WHERE NOT (novo IS NULL AND custo_meta IS NULL)
      AND (novo IS NULL OR custo_meta IS NULL OR ABS(novo - ROUND(custo_meta, 6)) > 0.000001);

    -- 6) OP fechada ou excluída no Protheus sai da máquina (os apontamentos continuam com ela).
    UPDATE m SET ordem_producao_id = NULL
    FROM dbo.maquinas m
    JOIN dbo.ordens_producao o ON o.id = m.ordem_producao_id
    WHERE o.status = 'fechada' OR o.d_e_l_e_t_ = '*';

    -- Marca da leitura completa (a parcial só vale enquanto houver uma completa recente).
    IF @modo = N'completa'
    BEGIN
        UPDATE dbo.sincronizacoes_completas SET ultima_completa_em = @agora WHERE chave = N'ordens_producao';
        IF @@ROWCOUNT = 0
            INSERT INTO dbo.sincronizacoes_completas (chave, ultima_completa_em) VALUES (N'ordens_producao', @agora);
    END;

    COMMIT TRANSACTION;

    -- Resumo. Status ou custo meta que mudaram em OPs sem mudança no Protheus contam como atualizadas.
    SELECT ISNULL(@lidos, 0) AS lidos,
           (SELECT COUNT(*) FROM @acoes WHERE acao = 'INSERT') AS novos,
           (SELECT COUNT(*) FROM @acoes WHERE acao = 'UPDATE' AND excluida <> '*')
             + (SELECT COUNT(DISTINCT m.id) FROM @mudaram m WHERE NOT EXISTS (SELECT 1 FROM @acoes a WHERE a.id = m.id)) AS atualizados,
           (SELECT COUNT(*) FROM @acoes WHERE acao = 'UPDATE' AND excluida = '*') AS excluidos,
           @ignorados AS ignorados,
           @ultimo AS ultimo_recno,
           @modo AS modo;
END
