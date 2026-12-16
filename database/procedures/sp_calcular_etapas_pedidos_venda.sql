/*
 * Resumo dos pedidos de venda (Faturamento › Pedidos de venda): uma linha por pedido em dbo.pedidos_venda_etapas, a partir
 * de dbo.pedidos_venda (SC5 + SC6, um item por linha), só com tabelas do portal. Chamada no fim de
 * dbo.sp_sincronizar_pedidos_venda; pode ser rodada no SSMS: EXEC dbo.sp_calcular_etapas_pedidos_venda
 * STATUS (pedido do usuário em 16/12/2026): o do próprio Protheus, campo C5_XSTEX, com a data de cada status:
 *   AX em carteira (C5_XDTAX), AL em expedição (C5_XDTAL), EX em separação (C5_XDTEX), EC em conferência (C5_XDTEC),
 *   AT na logística (C5_XDTAT), AF aguardando faturamento (C5_XDTAF), FT faturado (C5_XDTFT), 996 cancelado (C5_XDT996).
 *   Status em branco (pedidos de antes do C5_XSTEX): pelos itens — sem saldo e entregue = faturado (dia = C6_DATFAT),
 *   sem saldo e nada entregue = cancelado (resíduo), com saldo = em carteira. etapa_desde = a data do status atual (00:00 de Brasília, em UTC);
 *   sem data, a emissão.
 * Valores: total = soma do C6_VALOR; a faturar = saldo (vendido − entregue) × preço dos itens sem resíduo (C6_BLQ R);
 * faturado = entregue × preço. Só grava o que mudou (MERGE). Set-based: roda em segundos.
 * Parâmetros opcionais: @devolver = 0 não devolve linha; @alterados OUTPUT = pedidos que mudaram.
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

    -- 1) Um por pedido (o cabeçalho é o mesmo em todos os itens; MAX pega o valor).
    SELECT RTRIM(i.c5_filial) AS c5_filial, RTRIM(i.c5_num) AS c5_num, MAX(i.c5_cliente) AS c5_cliente, MAX(i.c5_lojacli) AS c5_lojacli,
           MAX(i.cliente_nome) AS cliente_nome, MAX(i.c5_emissao) AS c5_emissao, MAX(UPPER(LTRIM(RTRIM(i.c5_xstex)))) AS status_protheus,
           MAX(i.c5_xdtax) AS dt_ax, MAX(i.c5_xdtal) AS dt_al, MAX(i.c5_xdtex) AS dt_ex, MAX(i.c5_xdtec) AS dt_ec,
           MAX(i.c5_xdtat) AS dt_at, MAX(i.c5_xdtaf) AS dt_af, MAX(i.c5_xdtft) AS dt_ft, MAX(i.c5_xdt996) AS dt_996,
           ROUND(SUM(i.c6_valor), 2) AS valor_total,
           ROUND(SUM(CASE WHEN UPPER(LTRIM(RTRIM(i.c6_blq))) <> 'R' AND i.c6_qtdven > i.c6_qtdent THEN (i.c6_qtdven - i.c6_qtdent) * i.c6_prcven ELSE 0 END), 2) AS valor_saldo,
           ROUND(SUM(i.c6_qtdent * i.c6_prcven), 2) AS valor_faturado,
           MAX(CASE WHEN i.c6_qtdent > 0.00001 THEN 1 ELSE 0 END) AS entregou,
           MAX(CASE WHEN UPPER(LTRIM(RTRIM(i.c6_blq))) <> 'R' AND i.c6_qtdven - i.c6_qtdent > 0.00001 THEN 1 ELSE 0 END) AS aberto,
           ISNULL(MIN(CASE WHEN UPPER(LTRIM(RTRIM(i.c6_blq))) <> 'R' AND i.c6_qtdven - i.c6_qtdent > 0.00001
                                AND i.c6_entreg LIKE '[12][0-9][0-9][0-9][01][0-9][0-3][0-9]' THEN i.c6_entreg END),
                  ISNULL(MAX(CASE WHEN i.c6_entreg LIKE '[12][0-9][0-9][0-9][01][0-9][0-3][0-9]' THEN i.c6_entreg END), '')) AS entrega_prevista,
           ISNULL(MAX(CASE WHEN i.c6_datfat LIKE '[12][0-9][0-9][0-9][01][0-9][0-3][0-9]' THEN i.c6_datfat END), '') AS faturado_em
    INTO #ped
    FROM dbo.pedidos_venda i
    GROUP BY RTRIM(i.c5_filial), RTRIM(i.c5_num);

    -- 2) Etapa e data do status atual.
    SELECT p.*,
           CASE p.status_protheus WHEN 'AL' THEN 'expedicao' WHEN 'EX' THEN 'separacao' WHEN 'EC' THEN 'conferencia'
                WHEN 'AT' THEN 'logistica' WHEN 'AF' THEN 'aguardando_faturamento' WHEN 'FT' THEN 'faturado' WHEN '996' THEN 'cancelado'
                WHEN 'AX' THEN 'carteira'
                -- Sem status (pedidos antigos, de antes do C5_XSTEX): pelos itens.
                ELSE CASE WHEN p.aberto = 0 AND p.entregou = 1 THEN 'faturado' WHEN p.aberto = 0 THEN 'cancelado' ELSE 'carteira' END
           END AS etapa,
           CASE p.status_protheus WHEN 'AL' THEN p.dt_al WHEN 'EX' THEN p.dt_ex WHEN 'EC' THEN p.dt_ec WHEN 'AT' THEN p.dt_at
                WHEN 'AF' THEN p.dt_af WHEN 'FT' THEN p.dt_ft WHEN '996' THEN p.dt_996 WHEN 'AX' THEN p.dt_ax
                ELSE CASE WHEN p.aberto = 0 AND p.entregou = 1 THEN p.faturado_em ELSE '' END END AS dia_status
    INTO #calc
    FROM #ped p;

    SELECT c.*,
           CAST(CASE WHEN c.etapa NOT IN ('faturado', 'cancelado') AND c.entregou = 1 THEN 1 ELSE 0 END AS bit) AS parcial,
           CAST(TRY_CONVERT(datetime2(0), CASE WHEN c.dia_status LIKE '[12][0-9][0-9][0-9][01][0-9][0-3][0-9]' THEN c.dia_status
                ELSE CASE WHEN c.c5_emissao LIKE '[12][0-9][0-9][0-9][01][0-9][0-3][0-9]' THEN c.c5_emissao END END)
                AT TIME ZONE @fuso AT TIME ZONE 'UTC' AS datetime2(0)) AS desde
    INTO #final
    FROM #calc c;

    -- 3) Grava só o que mudou. Pedido que sumiu de pedidos_venda fica sem etapa (some da tela).
    MERGE dbo.pedidos_venda_etapas WITH (HOLDLOCK) AS t
    USING #final AS s ON t.c5_filial = s.c5_filial AND t.c5_num = s.c5_num
    WHEN MATCHED AND EXISTS (
        SELECT s.c5_cliente, s.c5_lojacli, s.cliente_nome, s.c5_emissao, s.etapa, s.desde, s.parcial, s.valor_total, s.valor_saldo,
               s.valor_faturado, s.entrega_prevista, s.faturado_em, s.status_protheus, s.dt_ax, s.dt_al, s.dt_ex, s.dt_ec, s.dt_at,
               s.dt_af, s.dt_ft, s.dt_996
        EXCEPT
        SELECT t.c5_cliente, t.c5_lojacli, t.cliente_nome, t.c5_emissao, t.etapa, CAST(t.etapa_desde AS datetime2(0)), t.parcial,
               t.valor_total, t.valor_saldo, t.valor_faturado, t.entrega_prevista, t.faturado_em, t.status_protheus, t.dt_ax, t.dt_al,
               t.dt_ex, t.dt_ec, t.dt_at, t.dt_af, t.dt_ft, t.dt_996
    ) THEN UPDATE SET
        c5_cliente = s.c5_cliente, c5_lojacli = s.c5_lojacli, cliente_nome = s.cliente_nome, c5_emissao = s.c5_emissao,
        etapa = s.etapa, etapa_desde = s.desde, parcial = s.parcial, valor_total = s.valor_total, valor_saldo = s.valor_saldo,
        valor_faturado = s.valor_faturado, entrega_prevista = s.entrega_prevista, faturado_em = s.faturado_em,
        status_protheus = s.status_protheus, dt_ax = s.dt_ax, dt_al = s.dt_al, dt_ex = s.dt_ex, dt_ec = s.dt_ec, dt_at = s.dt_at,
        dt_af = s.dt_af, dt_ft = s.dt_ft, dt_996 = s.dt_996, calculado_em = @agora
    WHEN NOT MATCHED BY TARGET THEN INSERT (
        c5_filial, c5_num, c5_cliente, c5_lojacli, cliente_nome, c5_emissao, etapa, etapa_desde, parcial, valor_total,
        valor_saldo, valor_faturado, entrega_prevista, faturado_em, status_protheus, dt_ax, dt_al, dt_ex, dt_ec, dt_at, dt_af,
        dt_ft, dt_996, calculado_em
    ) VALUES (
        s.c5_filial, s.c5_num, s.c5_cliente, s.c5_lojacli, s.cliente_nome, s.c5_emissao, s.etapa, s.desde, s.parcial,
        s.valor_total, s.valor_saldo, s.valor_faturado, s.entrega_prevista, s.faturado_em, s.status_protheus, s.dt_ax, s.dt_al,
        s.dt_ex, s.dt_ec, s.dt_at, s.dt_af, s.dt_ft, s.dt_996, @agora
    )
    WHEN NOT MATCHED BY SOURCE AND t.etapa IS NOT NULL THEN UPDATE SET
        etapa = NULL, etapa_desde = NULL, parcial = 0, valor_saldo = 0, calculado_em = @agora
    OUTPUT $action INTO @acoes (acao);

    SET @alterados = (SELECT COUNT(*) FROM @acoes);
    IF @devolver = 1
        SELECT @alterados AS alterados;
END
