/*
 * Etapas, indicadores e tempos dos pedidos de venda (Faturamento › Pedidos de venda), em SQL, só com tabelas do portal
 * (gravadas por dbo.sp_sincronizar_pedidos_venda, que chama esta no fim; a tela só lê o resultado).
 * Regras do usuário (16/12/2026), POR PARTE DE ITEM (um item pode estar parte em cada etapa):
 * - Liberação (SC9) com nota (C9_NFISCAL) = FATURADO (dia da nota pela SD2; sem SD2, C6_DATFAT);
 * - C9_BLWMS = '05' e C5_TRANSP preenchido = AGUARDANDO FATURAMENTO;
 * - com serviço do WMS (D12 pelo C9_IDDCF, não estornado) e conferência em andamento no pedido (DCU com DCU_DATINI
 *   preenchido e ainda não concluída: algum volume sem DCU_STCONF = '2' e sem DCU_DATFIM) = EM CONFERÊNCIA;
 * - C9_BLWMS = '05' e C5_TRANSP vazio = NA LOGÍSTICA;
 * - com serviço do WMS (D12) = EM SEPARAÇÃO;
 * - liberação sem D12 = EM EXPEDIÇÃO;
 * - saldo do item sem liberação (C6_QTDVEN − liberado − faturado sem SC9; resíduo C6_BLQ = 'R' encerra) = EM CARTEIRA,
 *   ou AGUARDANDO FALTAS se há falta aberta na ZB5 (dbo.faltas_produto: mesmo pedido e produto, status P/A/branco).
 * Grava: pedidos_venda_partes (quanto de cada item em cada etapa, valor e desde quando), pedidos_venda_etapas (resumo
 * do pedido: etapa do item mais atrasado), pedidos_venda_etapas_vistas (primeira/última vez visto em cada etapa),
 * pedidos_venda_tempos (início/fim de cada etapa por item e pedido), pedidos_venda_movimento_dia (liberado = C9_DATALIB;
 * separado = movimento da D12 concluído, status 1 em todas as atividades, pelo D12_DATFIM; conferido = início da
 * conferência do pedido, DCU_DATINI; faturado = SD2 pelo D2_EMISSAO) e pedidos_venda_produtividade (separação: operador
 * da última atividade do movimento, D12_RECHUM / DCD; embalagem: DCU_OPERAD, volumes, R$ do pedido rateado pelos volumes).
 * Datas do Protheus no horário de Brasília → UTC. As tabelas compiladas são refeitas a cada execução (as vistas e o
 * "desde" do pedido são preservados).
 * Parâmetros opcionais: @devolver = 0 não devolve linha; @alterados OUTPUT = pedidos que mudaram no resumo.
 * Depois de mudar este arquivo: migração com ProceduresBanco::instalar() ou "php artisan banco:procedures".
 */
ALTER PROCEDURE dbo.sp_calcular_etapas_pedidos_venda
    @devolver bit = 1,
    @alterados int = NULL OUTPUT
AS
BEGIN
    SET NOCOUNT ON;
    SET XACT_ABORT ON;

    DECLARE @agora datetime2(0) = SYSUTCDATETIME();
    DECLARE @fuso sysname = N'E. South America Standard Time'; -- America/Sao_Paulo
    DECLARE @acoes TABLE (acao nvarchar(10));

    -- 1) Faltas abertas na ZB5 (pedido + produto) e itens (preço, saldo, transportadora do pedido e falta aberta).
    SELECT RTRIM(f.zb5_pedido) AS pedido, RTRIM(f.zb5_produt) AS produto, MIN(f.solicitado_em) AS desde
    INTO #faltas
    FROM dbo.faltas_produto f
    WHERE f.d_e_l_e_t_ <> '*' AND RTRIM(f.zb5_pedido) <> '' AND UPPER(LTRIM(RTRIM(f.zb5_status))) IN ('', 'P', 'A')
    GROUP BY RTRIM(f.zb5_pedido), RTRIM(f.zb5_produt);
    CREATE CLUSTERED INDEX ix_faltas ON #faltas (pedido, produto);

    SELECT RTRIM(i.c5_filial) AS filial, RTRIM(i.c5_num) AS pedido, LTRIM(RTRIM(i.c6_item)) AS item, RTRIM(i.c6_produto) AS produto,
           i.c6_qtdven AS qtdven, i.c6_qtdent AS qtdent, i.c6_prcven AS preco,
           CASE WHEN UPPER(LTRIM(RTRIM(i.c6_blq))) = 'R' THEN 1 ELSE 0 END AS residuo,
           CASE WHEN LTRIM(RTRIM(i.c5_transp)) <> '' THEN 1 ELSE 0 END AS transp,
           i.c5_emissao AS emissao, i.c6_datfat AS datfat, i.c6_entreg AS entreg,
           i.c5_cliente, i.c5_lojacli, i.cliente_nome,
           CASE WHEN fa.pedido IS NOT NULL THEN 1 ELSE 0 END AS falta,
           fa.desde AS falta_desde
    INTO #itens
    FROM dbo.pedidos_venda i
    LEFT JOIN #faltas fa ON fa.pedido = RTRIM(i.c5_num) AND fa.produto = RTRIM(i.c6_produto);
    CREATE CLUSTERED INDEX ix_itens ON #itens (filial, pedido, item);

    -- 2) Serviços do WMS (D12) por liberação (C9_IDDCF): início (geração), fim (todas executadas).
    SELECT RTRIM(w.d12_filial) AS filial, RTRIM(w.d12_iddcf) AS iddcf,
           MIN(CAST(TRY_CONVERT(datetime2(0), CASE WHEN w.d12_dtgera LIKE '[12][0-9][0-9][0-9][01][0-9][0-3][0-9]' THEN w.d12_dtgera END + ' ' + CASE WHEN w.d12_hrgera LIKE '[0-2][0-9]:[0-5][0-9]:[0-5][0-9]' THEN w.d12_hrgera WHEN w.d12_hrgera LIKE '[0-2][0-9]:[0-5][0-9]%' THEN LEFT(w.d12_hrgera, 5) + ':00' ELSE '00:00:00' END) AT TIME ZONE @fuso AT TIME ZONE 'UTC' AS datetime2(0))) AS inicio,
           CASE WHEN SUM(CASE WHEN w.d12_status = '1' THEN 0 ELSE 1 END) = 0 THEN MAX(CAST(TRY_CONVERT(datetime2(0), CASE WHEN w.d12_datfim LIKE '[12][0-9][0-9][0-9][01][0-9][0-3][0-9]' THEN w.d12_datfim END + ' ' + CASE WHEN w.d12_horfim LIKE '[0-2][0-9]:[0-5][0-9]:[0-5][0-9]' THEN w.d12_horfim WHEN w.d12_horfim LIKE '[0-2][0-9]:[0-5][0-9]%' THEN LEFT(w.d12_horfim, 5) + ':00' ELSE '00:00:00' END) AT TIME ZONE @fuso AT TIME ZONE 'UTC' AS datetime2(0))) END AS fim
    INTO #d12lib
    FROM dbo.pedidos_venda_wms w
    WHERE w.d12_status <> '0' AND RTRIM(w.d12_iddcf) <> ''
    GROUP BY RTRIM(w.d12_filial), RTRIM(w.d12_iddcf);
    CREATE CLUSTERED INDEX ix_d12lib ON #d12lib (filial, iddcf);

    -- 3) Conferência (DCU) por grupo: pelo pedido (DCU_PEDIDO) ou pela carga (montagem por carga).
    SELECT RTRIM(v.dcu_filial) AS filial,
           CASE WHEN RTRIM(v.dcu_pedido) <> '' THEN 'P' + RTRIM(v.dcu_pedido) ELSE 'C' + RTRIM(v.dcu_carga) END AS chave,
           MIN(CASE WHEN RTRIM(v.dcu_datini) <> '' THEN CAST(TRY_CONVERT(datetime2(0), CASE WHEN v.dcu_datini LIKE '[12][0-9][0-9][0-9][01][0-9][0-3][0-9]' THEN v.dcu_datini END + ' ' + CASE WHEN v.dcu_horini LIKE '[0-2][0-9]:[0-5][0-9]:[0-5][0-9]' THEN v.dcu_horini WHEN v.dcu_horini LIKE '[0-2][0-9]:[0-5][0-9]%' THEN LEFT(v.dcu_horini, 5) + ':00' ELSE '00:00:00' END) AT TIME ZONE @fuso AT TIME ZONE 'UTC' AS datetime2(0)) END) AS inicio,
           MIN(CASE WHEN RTRIM(v.dcu_datini) <> '' THEN v.dcu_datini END) AS dia_inicio,
           MAX(CAST(TRY_CONVERT(datetime2(0), CASE WHEN v.dcu_datfim LIKE '[12][0-9][0-9][0-9][01][0-9][0-3][0-9]' THEN v.dcu_datfim END + ' ' + CASE WHEN v.dcu_horfim LIKE '[0-2][0-9]:[0-5][0-9]:[0-5][0-9]' THEN v.dcu_horfim WHEN v.dcu_horfim LIKE '[0-2][0-9]:[0-5][0-9]%' THEN LEFT(v.dcu_horfim, 5) + ':00' ELSE '00:00:00' END) AT TIME ZONE @fuso AT TIME ZONE 'UTC' AS datetime2(0))) AS ultimo_fim,
           SUM(CASE WHEN RTRIM(v.dcu_datini) <> '' THEN 1 ELSE 0 END) AS iniciados,
           SUM(CASE WHEN v.dcu_stconf = '2' OR RTRIM(v.dcu_datfim) <> '' THEN 0 ELSE 1 END) AS abertos,
           COUNT(*) AS volumes
    INTO #conf
    FROM dbo.pedidos_venda_volumes v
    WHERE RTRIM(v.dcu_pedido) <> '' OR RTRIM(v.dcu_carga) <> ''
    GROUP BY RTRIM(v.dcu_filial), CASE WHEN RTRIM(v.dcu_pedido) <> '' THEN 'P' + RTRIM(v.dcu_pedido) ELSE 'C' + RTRIM(v.dcu_carga) END;
    CREATE CLUSTERED INDEX ix_conf ON #conf (filial, chave);

    -- 4) Cada liberação (SC9) com a etapa.
    SELECT RTRIM(l.c9_filial) AS filial, RTRIM(l.c9_pedido) AS pedido, LTRIM(RTRIM(l.c9_item)) AS item, l.r_e_c_n_o_ AS recno,
           l.c9_qtdlib AS qtd, CASE WHEN l.c9_prcven > 0 THEN l.c9_prcven ELSE ISNULL(it.preco, 0) END AS preco,
           l.c9_datalib AS datalib, CAST(TRY_CONVERT(datetime2(0), CASE WHEN l.c9_datalib LIKE '[12][0-9][0-9][0-9][01][0-9][0-3][0-9]' THEN l.c9_datalib END) AT TIME ZONE @fuso AT TIME ZONE 'UTC' AS datetime2(0)) AS lib_ts,
           CASE WHEN LTRIM(RTRIM(l.c9_nfiscal)) <> '' THEN 1 ELSE 0 END AS faturada,
           RTRIM(l.c9_nfiscal) AS nota, RTRIM(l.c9_serienf) AS serie, RTRIM(l.c9_carga) AS carga,
           CASE WHEN LTRIM(RTRIM(l.c9_blwms)) = '05' THEN 1 ELSE 0 END AS wms_ok,
           ISNULL(it.transp, 0) AS transp,
           d.inicio AS sep_inicio, d.fim AS sep_fim,
           COALESCE(cp.inicio, cc.inicio) AS conf_inicio,
           CASE WHEN COALESCE(cp.iniciados, cc.iniciados, 0) > 0 AND COALESCE(cp.abertos, cc.abertos, 0) = 0
                THEN COALESCE(cp.ultimo_fim, cc.ultimo_fim) END AS conf_fim,
           CASE WHEN COALESCE(cp.iniciados, cc.iniciados, 0) > 0 AND COALESCE(cp.abertos, cc.abertos, 0) > 0 THEN 1 ELSE 0 END AS em_conf
    INTO #lib
    FROM dbo.pedidos_venda_liberacoes l
    LEFT JOIN #itens it ON it.filial = RTRIM(l.c9_filial) AND it.pedido = RTRIM(l.c9_pedido) AND it.item = LTRIM(RTRIM(l.c9_item))
    LEFT JOIN #d12lib d ON d.filial = RTRIM(l.c9_filial) AND d.iddcf = RTRIM(l.c9_iddcf) AND RTRIM(l.c9_iddcf) <> ''
    LEFT JOIN #conf cp ON cp.filial = RTRIM(l.c9_filial) AND cp.chave = 'P' + RTRIM(l.c9_pedido)
    LEFT JOIN #conf cc ON cc.filial = RTRIM(l.c9_filial) AND cc.chave = 'C' + RTRIM(l.c9_carga) AND RTRIM(l.c9_carga) <> '';

    SELECT l.*,
           CASE WHEN l.faturada = 1 THEN 'faturado'
                WHEN l.wms_ok = 1 AND l.transp = 1 THEN 'aguardando_faturamento'
                WHEN l.sep_inicio IS NOT NULL AND l.em_conf = 1 THEN 'conferencia'
                WHEN l.wms_ok = 1 THEN 'logistica'
                WHEN l.sep_inicio IS NOT NULL THEN 'separacao'
                ELSE 'expedicao' END AS etapa,
           n.dia_nota, n.nota_ts
    INTO #libe
    FROM #lib l
    OUTER APPLY (SELECT MIN(x.d2_emissao) AS dia_nota, MIN(CAST(TRY_CONVERT(datetime2(0), CASE WHEN x.d2_emissao LIKE '[12][0-9][0-9][0-9][01][0-9][0-3][0-9]' THEN x.d2_emissao END) AT TIME ZONE @fuso AT TIME ZONE 'UTC' AS datetime2(0))) AS nota_ts FROM dbo.pedidos_venda_notas x
                 WHERE l.faturada = 1 AND RTRIM(x.d2_filial) = l.filial AND RTRIM(x.d2_doc) = l.nota AND RTRIM(x.d2_serie) = l.serie
                   AND RTRIM(x.d2_pedido) = l.pedido AND LTRIM(RTRIM(x.d2_itempv)) = l.item) n;
    CREATE CLUSTERED INDEX ix_libe ON #libe (filial, pedido, item);

    -- 5) Partes de cada item: as liberações + o saldo sem liberação (carteira / aguardando faltas) + faturado sem SC9.
    SELECT it.filial, it.pedido, it.item,
           it.qtdven - ISNULL(lb.liberado, 0) - CASE WHEN it.qtdent > ISNULL(lb.faturado, 0) THEN it.qtdent - ISNULL(lb.faturado, 0) ELSE 0 END AS sem_lib,
           CASE WHEN it.qtdent > ISNULL(lb.faturado, 0) + 0.00001 THEN it.qtdent - ISNULL(lb.faturado, 0) ELSE 0 END AS fat_sem_sc9
    INTO #saldo
    FROM #itens it
    OUTER APPLY (SELECT SUM(x.qtd) AS liberado, SUM(CASE WHEN x.faturada = 1 THEN x.qtd ELSE 0 END) AS faturado
                 FROM #libe x WHERE x.filial = it.filial AND x.pedido = it.pedido AND x.item = it.item) lb;

    CREATE TABLE #partes (filial nvarchar(8) COLLATE DATABASE_DEFAULT, pedido nvarchar(10) COLLATE DATABASE_DEFAULT,
        item nvarchar(4) COLLATE DATABASE_DEFAULT, etapa varchar(30), quantidade float, valor float, desde datetime2(0) NULL,
        dia_referencia char(8));
    INSERT INTO #partes
    SELECT x.filial, x.pedido, x.item, x.etapa, SUM(x.qtd), ROUND(SUM(x.qtd * x.preco), 2),
           MIN(CASE x.etapa WHEN 'faturado' THEN COALESCE(x.nota_ts, x.lib_ts)
                            WHEN 'expedicao' THEN x.lib_ts
                            WHEN 'separacao' THEN x.sep_inicio
                            WHEN 'conferencia' THEN x.conf_inicio
                            WHEN 'logistica' THEN COALESCE(x.conf_fim, x.sep_fim) END),
           CASE WHEN x.etapa = 'faturado' THEN ISNULL(x.dia_nota, ISNULL(it.datfat, '')) ELSE '' END
    FROM #libe x
    LEFT JOIN #itens it ON it.filial = x.filial AND it.pedido = x.pedido AND it.item = x.item
    GROUP BY x.filial, x.pedido, x.item, x.etapa, CASE WHEN x.etapa = 'faturado' THEN ISNULL(x.dia_nota, ISNULL(it.datfat, '')) ELSE '' END;

    INSERT INTO #partes
    SELECT it.filial, it.pedido, it.item, CASE WHEN it.falta = 1 THEN 'aguardando_faltas' ELSE 'carteira' END, s.sem_lib,
           ROUND(s.sem_lib * it.preco, 2),
           CASE WHEN it.falta = 1 THEN CAST(it.falta_desde AS datetime2(0)) ELSE CAST(TRY_CONVERT(datetime2(0), CASE WHEN it.emissao LIKE '[12][0-9][0-9][0-9][01][0-9][0-3][0-9]' THEN it.emissao END) AT TIME ZONE @fuso AT TIME ZONE 'UTC' AS datetime2(0)) END, ''
    FROM #itens it JOIN #saldo s ON s.filial = it.filial AND s.pedido = it.pedido AND s.item = it.item
    WHERE it.residuo = 0 AND s.sem_lib > 0.00001;

    INSERT INTO #partes
    SELECT it.filial, it.pedido, it.item, 'faturado', s.fat_sem_sc9, ROUND(s.fat_sem_sc9 * it.preco, 2), CAST(TRY_CONVERT(datetime2(0), CASE WHEN it.datfat LIKE '[12][0-9][0-9][0-9][01][0-9][0-3][0-9]' THEN it.datfat END) AT TIME ZONE @fuso AT TIME ZONE 'UTC' AS datetime2(0)),
           CASE WHEN it.datfat LIKE '[12][0-9][0-9][0-9][01][0-9][0-3][0-9]' THEN it.datfat ELSE '' END
    FROM #itens it JOIN #saldo s ON s.filial = it.filial AND s.pedido = it.pedido AND s.item = it.item
    WHERE s.fat_sem_sc9 > 0.00001;

    -- "Desde" das etapas sem data no Protheus (aguardando faturamento; logística/faltas sem data): primeira vez visto.
    UPDATE p SET desde = v.primeira_vez
    FROM #partes p
    JOIN dbo.pedidos_venda_etapas_vistas v ON v.c5_filial = p.filial AND v.c5_num = p.pedido AND v.c6_item = p.item AND v.etapa = p.etapa
    WHERE p.desde IS NULL;
    UPDATE #partes SET desde = @agora WHERE desde IS NULL;

    -- 6) Movimento do dia (liberado, separado, conferido, faturado).
    CREATE TABLE #mov (dia char(8), indicador varchar(20), quantidade float, valor float, pedidos int, itens int);
    INSERT INTO #mov
    SELECT l.datalib, 'liberado', SUM(l.qtd), ROUND(SUM(l.qtd * l.preco), 2), COUNT(DISTINCT l.filial + '|' + l.pedido),
           COUNT(DISTINCT l.filial + '|' + l.pedido + '|' + l.item)
    FROM #libe l WHERE l.datalib LIKE '[12][0-9][0-9][0-9][01][0-9][0-3][0-9]' GROUP BY l.datalib;

    -- Movimentos da D12 (uma ou mais atividades): concluído quando todas estão executadas (status 1).
    SELECT RTRIM(w.d12_filial) AS filial, RTRIM(w.d12_doc) AS pedido, LTRIM(RTRIM(w.d12_serie)) AS item, RTRIM(w.d12_iddcf) AS iddcf,
           RTRIM(w.d12_idmov) AS idmov, MAX(w.d12_qtdmov) AS qtd, MAX(w.d12_datfim) AS dia,
           SUM(CASE WHEN w.d12_status = '1' THEN 0 ELSE 1 END) AS pendentes, MAX(w.d12_ordati) AS ultima_ativ
    INTO #movd12
    FROM dbo.pedidos_venda_wms w
    WHERE w.d12_status <> '0'
    GROUP BY RTRIM(w.d12_filial), RTRIM(w.d12_doc), LTRIM(RTRIM(w.d12_serie)), RTRIM(w.d12_iddcf), RTRIM(w.d12_idmov);

    INSERT INTO #mov
    SELECT m.dia, 'separado', SUM(m.qtd), ROUND(SUM(m.qtd * ISNULL(it.preco, 0)), 2), COUNT(DISTINCT m.filial + '|' + m.pedido),
           COUNT(DISTINCT m.filial + '|' + m.pedido + '|' + m.item)
    FROM #movd12 m
    LEFT JOIN #itens it ON it.filial = m.filial AND it.pedido = m.pedido AND it.item = m.item
    WHERE m.pendentes = 0 AND m.dia LIKE '[12][0-9][0-9][0-9][01][0-9][0-3][0-9]'
    GROUP BY m.dia;

    -- Conferência por grupo (pedido ou carga): pedidos do grupo e valor separado (liberações com D12).
    SELECT c.filial, c.chave, c.dia_inicio, c.volumes, x.pedido, x.item, x.qtd, x.preco
    INTO #confped
    FROM #conf c
    JOIN #libe x ON x.filial = c.filial AND x.sep_inicio IS NOT NULL
         AND ((LEFT(c.chave, 1) = 'P' AND x.pedido = SUBSTRING(c.chave, 2, 20)) OR (LEFT(c.chave, 1) = 'C' AND x.carga = SUBSTRING(c.chave, 2, 20)))
    WHERE c.dia_inicio IS NOT NULL;

    INSERT INTO #mov
    SELECT c.dia_inicio, 'conferido', SUM(c.qtd), ROUND(SUM(c.qtd * c.preco), 2), COUNT(DISTINCT c.filial + '|' + c.pedido),
           COUNT(DISTINCT c.filial + '|' + c.pedido + '|' + c.item)
    FROM #confped c GROUP BY c.dia_inicio;

    INSERT INTO #mov
    SELECT n.d2_emissao, 'faturado', SUM(n.d2_quant), ROUND(SUM(n.d2_total), 2), COUNT(DISTINCT RTRIM(n.d2_filial) + '|' + RTRIM(n.d2_pedido)),
           COUNT(DISTINCT RTRIM(n.d2_filial) + '|' + RTRIM(n.d2_pedido) + '|' + LTRIM(RTRIM(n.d2_itempv)))
    FROM dbo.pedidos_venda_notas n WHERE n.d2_emissao LIKE '[12][0-9][0-9][0-9][01][0-9][0-3][0-9]' GROUP BY n.d2_emissao;

    -- 7) Produtividade: separação (crédito do movimento ao operador da última atividade; minutos de cada atividade).
    CREATE TABLE #prod (dia char(8), atividade varchar(20), funcionario nvarchar(6) COLLATE DATABASE_DEFAULT,
        funcionario_nome nvarchar(30) COLLATE DATABASE_DEFAULT, quantidade float, valor float, movimentos int, pedidos int,
        itens int, minutos int);
    INSERT INTO #prod
    SELECT w.d12_datfim, 'separacao', RTRIM(w.d12_rechum), MAX(RTRIM(w.recurso_nome)),
           SUM(CASE WHEN m.pendentes = 0 AND w.d12_ordati = m.ultima_ativ THEN m.qtd ELSE 0 END),
           ROUND(SUM(CASE WHEN m.pendentes = 0 AND w.d12_ordati = m.ultima_ativ THEN m.qtd * ISNULL(it.preco, 0) ELSE 0 END), 2),
           SUM(CASE WHEN m.pendentes = 0 AND w.d12_ordati = m.ultima_ativ THEN 1 ELSE 0 END),
           COUNT(DISTINCT RTRIM(w.d12_filial) + '|' + RTRIM(w.d12_doc)),
           COUNT(DISTINCT RTRIM(w.d12_filial) + '|' + RTRIM(w.d12_doc) + '|' + LTRIM(RTRIM(w.d12_serie))),
           SUM(ISNULL(DATEDIFF(minute, CAST(TRY_CONVERT(datetime2(0), CASE WHEN w.d12_datini LIKE '[12][0-9][0-9][0-9][01][0-9][0-3][0-9]' THEN w.d12_datini END + ' ' + CASE WHEN w.d12_horini LIKE '[0-2][0-9]:[0-5][0-9]:[0-5][0-9]' THEN w.d12_horini WHEN w.d12_horini LIKE '[0-2][0-9]:[0-5][0-9]%' THEN LEFT(w.d12_horini, 5) + ':00' ELSE '00:00:00' END) AT TIME ZONE @fuso AT TIME ZONE 'UTC' AS datetime2(0)), CAST(TRY_CONVERT(datetime2(0), CASE WHEN w.d12_datfim LIKE '[12][0-9][0-9][0-9][01][0-9][0-3][0-9]' THEN w.d12_datfim END + ' ' + CASE WHEN w.d12_horfim LIKE '[0-2][0-9]:[0-5][0-9]:[0-5][0-9]' THEN w.d12_horfim WHEN w.d12_horfim LIKE '[0-2][0-9]:[0-5][0-9]%' THEN LEFT(w.d12_horfim, 5) + ':00' ELSE '00:00:00' END) AT TIME ZONE @fuso AT TIME ZONE 'UTC' AS datetime2(0))), 0))
    FROM dbo.pedidos_venda_wms w
    JOIN #movd12 m ON m.filial = RTRIM(w.d12_filial) AND m.pedido = RTRIM(w.d12_doc) AND m.item = LTRIM(RTRIM(w.d12_serie))
         AND m.iddcf = RTRIM(w.d12_iddcf) AND m.idmov = RTRIM(w.d12_idmov)
    LEFT JOIN #itens it ON it.filial = m.filial AND it.pedido = m.pedido AND it.item = m.item
    WHERE w.d12_status = '1' AND RTRIM(w.d12_rechum) <> '' AND w.d12_datfim LIKE '[12][0-9][0-9][0-9][01][0-9][0-3][0-9]'
    GROUP BY w.d12_datfim, RTRIM(w.d12_rechum);

    -- Embalagem (DCU): volumes por embalador no dia em que começou; R$ do grupo rateado pelos volumes.
    SELECT c.filial, c.chave, SUM(c.qtd * c.preco) AS valor INTO #confvalor FROM #confped c GROUP BY c.filial, c.chave;
    INSERT INTO #prod
    SELECT v.dcu_datini, 'embalagem', RTRIM(v.dcu_operad), MAX(RTRIM(v.dcu_nomope)), 0,
           ROUND(SUM(ISNULL(cv.valor, 0) / NULLIF(cf.volumes, 0)), 2), COUNT(*),
           COUNT(DISTINCT RTRIM(v.dcu_filial) + '|' + CASE WHEN RTRIM(v.dcu_pedido) <> '' THEN 'P' + RTRIM(v.dcu_pedido) ELSE 'C' + RTRIM(v.dcu_carga) END),
           0, SUM(ISNULL(DATEDIFF(minute, CAST(TRY_CONVERT(datetime2(0), CASE WHEN v.dcu_datini LIKE '[12][0-9][0-9][0-9][01][0-9][0-3][0-9]' THEN v.dcu_datini END + ' ' + CASE WHEN v.dcu_horini LIKE '[0-2][0-9]:[0-5][0-9]:[0-5][0-9]' THEN v.dcu_horini WHEN v.dcu_horini LIKE '[0-2][0-9]:[0-5][0-9]%' THEN LEFT(v.dcu_horini, 5) + ':00' ELSE '00:00:00' END) AT TIME ZONE @fuso AT TIME ZONE 'UTC' AS datetime2(0)), CAST(TRY_CONVERT(datetime2(0), CASE WHEN v.dcu_datfim LIKE '[12][0-9][0-9][0-9][01][0-9][0-3][0-9]' THEN v.dcu_datfim END + ' ' + CASE WHEN v.dcu_horfim LIKE '[0-2][0-9]:[0-5][0-9]:[0-5][0-9]' THEN v.dcu_horfim WHEN v.dcu_horfim LIKE '[0-2][0-9]:[0-5][0-9]%' THEN LEFT(v.dcu_horfim, 5) + ':00' ELSE '00:00:00' END) AT TIME ZONE @fuso AT TIME ZONE 'UTC' AS datetime2(0))), 0))
    FROM dbo.pedidos_venda_volumes v
    LEFT JOIN #conf cf ON cf.filial = RTRIM(v.dcu_filial) AND cf.chave = CASE WHEN RTRIM(v.dcu_pedido) <> '' THEN 'P' + RTRIM(v.dcu_pedido) ELSE 'C' + RTRIM(v.dcu_carga) END
    LEFT JOIN #confvalor cv ON cv.filial = cf.filial AND cv.chave = cf.chave
    WHERE RTRIM(v.dcu_operad) <> '' AND v.dcu_datini LIKE '[12][0-9][0-9][0-9][01][0-9][0-3][0-9]'
    GROUP BY v.dcu_datini, RTRIM(v.dcu_operad);

    -- 8) Resumo de cada pedido: etapa do item mais atrasado (ordem do processo), valores e datas.
    SELECT p.filial, p.pedido,
           MIN(CASE p.etapa WHEN 'carteira' THEN 0 WHEN 'aguardando_faltas' THEN 1 WHEN 'expedicao' THEN 2 WHEN 'separacao' THEN 3
                            WHEN 'conferencia' THEN 4 WHEN 'logistica' THEN 5 WHEN 'aguardando_faturamento' THEN 6 END) AS ordem,
           SUM(CASE WHEN p.etapa = 'faturado' THEN p.valor ELSE 0 END) AS valor_faturado,
           SUM(CASE WHEN p.etapa <> 'faturado' THEN p.valor ELSE 0 END) AS valor_saldo,
           MAX(CASE WHEN p.etapa = 'faturado' THEN p.dia_referencia END) AS faturado_em,
           SUM(CASE WHEN p.etapa = 'faturado' THEN 1 ELSE 0 END) AS partes_faturadas
    INTO #resumo
    FROM #partes p GROUP BY p.filial, p.pedido;

    SELECT it.filial, it.pedido, MAX(it.c5_cliente) AS c5_cliente, MAX(it.c5_lojacli) AS c5_lojacli, MAX(it.cliente_nome) AS cliente_nome,
           MAX(it.emissao) AS c5_emissao, ROUND(SUM(it.qtdven * it.preco), 2) AS valor_total,
           ISNULL(MIN(CASE WHEN it.residuo = 0 AND it.qtdven - it.qtdent > 0.00001 AND it.entreg LIKE '[12][0-9][0-9][0-9][01][0-9][0-3][0-9]' THEN it.entreg END),
                  ISNULL(MAX(CASE WHEN it.entreg LIKE '[12][0-9][0-9][0-9][01][0-9][0-3][0-9]' THEN it.entreg END), '')) AS entrega_prevista
    INTO #cab
    FROM #itens it GROUP BY it.filial, it.pedido;

    SELECT c.filial AS c5_filial, c.pedido AS c5_num, c.c5_cliente, c.c5_lojacli, c.cliente_nome, c.c5_emissao,
           CASE WHEN r.ordem IS NOT NULL THEN CHOOSE(r.ordem + 1, 'carteira', 'aguardando_faltas', 'expedicao', 'separacao', 'conferencia',
                'logistica', 'aguardando_faturamento') WHEN r.partes_faturadas > 0 THEN 'faturado' END AS etapa,
           CAST(CASE WHEN r.ordem IS NOT NULL AND r.partes_faturadas > 0 THEN 1 ELSE 0 END AS bit) AS parcial,
           c.valor_total, ROUND(ISNULL(r.valor_saldo, 0), 2) AS valor_saldo, ROUND(ISNULL(r.valor_faturado, 0), 2) AS valor_faturado,
           c.entrega_prevista, ISNULL(r.faturado_em, '') AS faturado_em
    INTO #res2
    FROM #cab c LEFT JOIN #resumo r ON r.filial = c.filial AND r.pedido = c.pedido;

    SELECT x.*, (SELECT MIN(p.desde) FROM #partes p WHERE p.filial = x.c5_filial AND p.pedido = x.c5_num AND p.etapa = x.etapa) AS desde
    INTO #final
    FROM #res2 x;

    -- 9) Tempos de cada etapa por item (datas reais do Protheus; aguardando faturamento, logística sem data e faltas: vistas).
    CREATE TABLE #tempos (filial nvarchar(8) COLLATE DATABASE_DEFAULT, pedido nvarchar(10) COLLATE DATABASE_DEFAULT,
        item nvarchar(4) COLLATE DATABASE_DEFAULT, etapa varchar(30), inicio datetime2(0) NULL, fim datetime2(0) NULL, origem varchar(20));
    -- Carteira: emissão até a primeira liberação (ou ainda aberta).
    INSERT INTO #tempos
    SELECT it.filial, it.pedido, it.item, 'carteira', CAST(TRY_CONVERT(datetime2(0), CASE WHEN it.emissao LIKE '[12][0-9][0-9][0-9][01][0-9][0-3][0-9]' THEN it.emissao END) AT TIME ZONE @fuso AT TIME ZONE 'UTC' AS datetime2(0)),
           CASE WHEN EXISTS (SELECT 1 FROM #partes p WHERE p.filial = it.filial AND p.pedido = it.pedido AND p.item = it.item AND p.etapa IN ('carteira', 'aguardando_faltas'))
                THEN NULL ELSE (SELECT MIN(x.lib_ts) FROM #libe x WHERE x.filial = it.filial AND x.pedido = it.pedido AND x.item = it.item) END, 'protheus'
    FROM #itens it;
    -- Expedição: primeira liberação até o primeiro serviço do WMS.
    INSERT INTO #tempos
    SELECT x.filial, x.pedido, x.item, 'expedicao', MIN(x.lib_ts),
           CASE WHEN SUM(CASE WHEN x.etapa = 'expedicao' THEN 1 ELSE 0 END) > 0 THEN NULL ELSE MIN(x.sep_inicio) END, 'protheus'
    FROM #libe x GROUP BY x.filial, x.pedido, x.item;
    -- Separação: geração do primeiro serviço até o último executado.
    INSERT INTO #tempos
    SELECT x.filial, x.pedido, x.item, 'separacao', MIN(x.sep_inicio),
           CASE WHEN SUM(CASE WHEN x.etapa = 'separacao' OR (x.sep_inicio IS NOT NULL AND x.sep_fim IS NULL) THEN 1 ELSE 0 END) > 0 THEN NULL ELSE MAX(x.sep_fim) END, 'protheus'
    FROM #libe x WHERE x.sep_inicio IS NOT NULL GROUP BY x.filial, x.pedido, x.item;
    -- Conferência: início da conferência do pedido até a conclusão.
    INSERT INTO #tempos
    SELECT x.filial, x.pedido, x.item, 'conferencia', MIN(x.conf_inicio),
           CASE WHEN SUM(CASE WHEN x.em_conf = 1 THEN 1 ELSE 0 END) > 0 THEN NULL ELSE MAX(x.conf_fim) END, 'protheus'
    FROM #libe x WHERE x.conf_inicio IS NOT NULL AND x.sep_inicio IS NOT NULL GROUP BY x.filial, x.pedido, x.item;
    -- Faturado: dia(s) da nota.
    INSERT INTO #tempos
    SELECT p.filial, p.pedido, p.item, 'faturado', MIN(p.desde), MAX(p.desde), 'protheus'
    FROM #partes p WHERE p.etapa = 'faturado' GROUP BY p.filial, p.pedido, p.item;

    BEGIN TRANSACTION;

    -- Vistas: cada etapa em que o item está agora (primeira vez fica; última vez = agora).
    MERGE dbo.pedidos_venda_etapas_vistas WITH (HOLDLOCK) AS t
    USING (SELECT DISTINCT filial, pedido, item, etapa FROM #partes) AS s
       ON t.c5_filial = s.filial AND t.c5_num = s.pedido AND t.c6_item = s.item AND t.etapa = s.etapa
    WHEN MATCHED THEN UPDATE SET ultima_vez = @agora
    WHEN NOT MATCHED BY TARGET THEN INSERT (c5_filial, c5_num, c6_item, etapa, primeira_vez, ultima_vez)
         VALUES (s.filial, s.pedido, s.item, s.etapa, @agora, @agora);

    -- Logística, aguardando faturamento e aguardando faltas: tempos pelas vistas (fim = última vez, se não está mais).
    INSERT INTO #tempos
    SELECT v.c5_filial, v.c5_num, v.c6_item, v.etapa,
           COALESCE((SELECT MIN(p.desde) FROM #partes p WHERE p.filial = v.c5_filial AND p.pedido = v.c5_num AND p.item = v.c6_item AND p.etapa = v.etapa), CAST(v.primeira_vez AS datetime2(0))),
           CASE WHEN v.ultima_vez >= @agora THEN NULL ELSE CAST(v.ultima_vez AS datetime2(0)) END, 'portal'
    FROM dbo.pedidos_venda_etapas_vistas v
    WHERE v.etapa IN ('logistica', 'aguardando_faturamento', 'aguardando_faltas');

    -- Tabelas compiladas: refeitas.
    DELETE FROM dbo.pedidos_venda_partes;
    INSERT INTO dbo.pedidos_venda_partes (c5_filial, c5_num, c6_item, etapa, quantidade, valor, desde, dia_referencia)
    SELECT filial, pedido, item, etapa, quantidade, valor, desde, dia_referencia FROM #partes WHERE quantidade > 0.00001;

    DELETE FROM dbo.pedidos_venda_movimento_dia;
    INSERT INTO dbo.pedidos_venda_movimento_dia (dia, indicador, quantidade, valor, pedidos, itens)
    SELECT dia, indicador, SUM(quantidade), SUM(valor), SUM(pedidos), SUM(itens) FROM #mov GROUP BY dia, indicador;

    DELETE FROM dbo.pedidos_venda_produtividade;
    INSERT INTO dbo.pedidos_venda_produtividade (dia, atividade, funcionario, funcionario_nome, quantidade, valor, movimentos, pedidos, itens, minutos)
    SELECT dia, atividade, funcionario, ISNULL(funcionario_nome, ''), quantidade, valor, movimentos, pedidos, itens, minutos FROM #prod;

    DELETE FROM dbo.pedidos_venda_tempos;
    INSERT INTO dbo.pedidos_venda_tempos (c5_filial, c5_num, c6_item, etapa, inicio, fim, minutos, origem)
    SELECT filial, pedido, item, etapa, inicio, fim, DATEDIFF(minute, inicio, COALESCE(fim, @agora)), origem
    FROM #tempos WHERE inicio IS NOT NULL;
    -- O pedido todo (c6_item = ''): do primeiro início ao último fim (aberto se algum item ainda está na etapa).
    INSERT INTO dbo.pedidos_venda_tempos (c5_filial, c5_num, c6_item, etapa, inicio, fim, minutos, origem)
    SELECT filial, pedido, '', etapa, MIN(inicio), CASE WHEN SUM(CASE WHEN fim IS NULL THEN 1 ELSE 0 END) > 0 THEN NULL ELSE MAX(fim) END,
           DATEDIFF(minute, MIN(inicio), CASE WHEN SUM(CASE WHEN fim IS NULL THEN 1 ELSE 0 END) > 0 THEN @agora ELSE MAX(fim) END), MIN(origem)
    FROM #tempos WHERE inicio IS NOT NULL GROUP BY filial, pedido, etapa;

    -- Resumo do pedido: só o que mudou.
    MERGE dbo.pedidos_venda_etapas WITH (HOLDLOCK) AS t
    USING #final AS s ON t.c5_filial = s.c5_filial AND t.c5_num = s.c5_num
    WHEN MATCHED AND EXISTS (
        SELECT s.c5_cliente, s.c5_lojacli, s.cliente_nome, s.c5_emissao, s.etapa, s.desde, s.parcial, s.valor_total,
               s.valor_saldo, s.valor_faturado, s.entrega_prevista, s.faturado_em
        EXCEPT
        SELECT t.c5_cliente, t.c5_lojacli, t.cliente_nome, t.c5_emissao, t.etapa, CAST(t.etapa_desde AS datetime2(0)), t.parcial,
               t.valor_total, t.valor_saldo, t.valor_faturado, t.entrega_prevista, t.faturado_em
    ) THEN UPDATE SET
        c5_cliente = s.c5_cliente, c5_lojacli = s.c5_lojacli, cliente_nome = s.cliente_nome, c5_emissao = s.c5_emissao,
        etapa = s.etapa, etapa_desde = s.desde, parcial = s.parcial, valor_total = s.valor_total, valor_saldo = s.valor_saldo,
        valor_faturado = s.valor_faturado, entrega_prevista = s.entrega_prevista, faturado_em = s.faturado_em, calculado_em = @agora
    WHEN NOT MATCHED BY TARGET THEN INSERT (
        c5_filial, c5_num, c5_cliente, c5_lojacli, cliente_nome, c5_emissao, etapa, etapa_desde, parcial, valor_total,
        valor_saldo, valor_faturado, entrega_prevista, faturado_em, calculado_em
    ) VALUES (
        s.c5_filial, s.c5_num, s.c5_cliente, s.c5_lojacli, s.cliente_nome, s.c5_emissao, s.etapa, s.desde, s.parcial,
        s.valor_total, s.valor_saldo, s.valor_faturado, s.entrega_prevista, s.faturado_em, @agora
    )
    WHEN NOT MATCHED BY SOURCE AND t.etapa IS NOT NULL THEN UPDATE SET
        etapa = NULL, etapa_desde = NULL, parcial = 0, valor_saldo = 0, calculado_em = @agora
    OUTPUT $action INTO @acoes (acao);

    COMMIT TRANSACTION;

    SET @alterados = (SELECT COUNT(*) FROM @acoes);
    IF @devolver = 1
        SELECT @alterados AS alterados;
END
