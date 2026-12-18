/*
 * Filtro de "alterados desde a última integração" para as procedures que leem o Protheus pelo servidor vinculado
 * [ALUMBRAPRD].[CMT8F4_145045_PR_PD] (pedido do usuário em 18/12/2026: só processar o que mudou, pelos campos de controle
 * do DBAccess S_T_A_M_P_ = última alteração e I_N_S_D_T_ = inclusão).
 *
 * Entrada: @tabela (ex.: SC7010) e @marca = a maior data de controle que o portal já tem (NULL = carga completa).
 * Saída: @filtro = '' (ler tudo) ou ' AND (S_T_A_M_P_ > ''...'' OR I_N_S_D_T_ > ''...'')' para acrescentar ao WHERE da
 * consulta remota, @modo = 'completa' | 'incremental' e @colunas = as duas colunas para o SELECT remoto (a que não
 * existe vem como CAST(NULL AS datetime), para a consulta não quebrar). Só usa as colunas que EXISTEM na tabela do Protheus (o DBAccess
 * só cria S_T_A_M_P_/I_N_S_D_T_ quando a opção está ligada); sem nenhuma delas, ler tudo.
 * A marca recua MARGEM minutos (relógio e transações em andamento no Protheus): o MERGE do portal só grava o que mudou,
 * então reler algumas linhas não custa nada.
 * Linha que NUNCA foi alterada depois que o controle foi ligado tem as duas colunas vazias: só entra na carga completa.
 */
ALTER PROCEDURE dbo.sp_protheus_filtro_alterados
    @tabela sysname,
    @marca datetime,
    @filtro nvarchar(400) OUTPUT,
    @modo nvarchar(12) OUTPUT,
    @colunas nvarchar(200) OUTPUT
AS
BEGIN
    SET NOCOUNT ON;

    DECLARE @sql nvarchar(max), @remota nvarchar(max);
    DECLARE @temStamp int = 0, @temInsdt int = 0, @desde nvarchar(23), @partes nvarchar(400) = N'';

    SET @filtro = N'';
    SET @modo = N'completa';
    SET @colunas = N'CAST(NULL AS datetime) AS S_T_A_M_P_, CAST(NULL AS datetime) AS I_N_S_D_T_';

    IF @tabela NOT LIKE '[A-Z][A-Z0-9][A-Z0-9][0-9][0-9][0-9]'
        RETURN 0;

    SET @remota = N'SELECT COLUMN_NAME FROM CMT8F4_145045_PR_PD.INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = '''
        + @tabela + N''' AND COLUMN_NAME IN (''S_T_A_M_P_'', ''I_N_S_D_T_'')';
    SET @sql = N'SELECT @s = SUM(CASE WHEN COLUMN_NAME = ''S_T_A_M_P_'' THEN 1 ELSE 0 END), '
        + N'@i = SUM(CASE WHEN COLUMN_NAME = ''I_N_S_D_T_'' THEN 1 ELSE 0 END) '
        + N'FROM OPENQUERY(ALUMBRAPRD, ''' + REPLACE(@remota, N'''', N'''''') + N''')';
    EXEC sp_executesql @sql, N'@s int OUTPUT, @i int OUTPUT', @s = @temStamp OUTPUT, @i = @temInsdt OUTPUT;

    SET @colunas = CASE WHEN ISNULL(@temStamp, 0) > 0 THEN N'S_T_A_M_P_' ELSE N'CAST(NULL AS datetime) AS S_T_A_M_P_' END
        + N', ' + CASE WHEN ISNULL(@temInsdt, 0) > 0 THEN N'I_N_S_D_T_' ELSE N'CAST(NULL AS datetime) AS I_N_S_D_T_' END;
    IF @marca IS NULL
        RETURN 0;

    SET @desde = CONVERT(nvarchar(23), DATEADD(MINUTE, -10, @marca), 126); -- margem de 10 minutos
    IF ISNULL(@temStamp, 0) > 0 SET @partes = N'S_T_A_M_P_ > ''' + @desde + N'''';
    IF ISNULL(@temInsdt, 0) > 0 SET @partes = @partes + CASE WHEN @partes = N'' THEN N'' ELSE N' OR ' END + N'I_N_S_D_T_ > ''' + @desde + N'''';
    IF @partes = N''
        RETURN 0;

    SET @filtro = N' AND (' + @partes + N')';
    SET @modo = N'incremental';
    RETURN 0;
END
