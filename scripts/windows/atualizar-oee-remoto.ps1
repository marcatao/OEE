# =====================================================
# ATUALIZA O OEE E O SITE PUBLICO (www.alumbra.com.br)
#
# O site publico faz parte do repositorio OEE: paginas em resources\site e
# css/js/img/fonts/dados/sitemap.xml em public\. Mudanca no site = copiar do
# Site-Novo para o OEE (scripts\windows\copiar-site-novo.ps1), commit e push;
# este script leva tudo junto pelo git pull.
# =====================================================

try {
    Set-ExecutionPolicy -ExecutionPolicy Bypass -Scope Process -Force -ErrorAction SilentlyContinue
}
catch {
}

# =====================================================
# ELEVACAO AUTOMATICA PARA ADMINISTRADOR
# =====================================================

$currentUser = New-Object Security.Principal.WindowsPrincipal(
    [Security.Principal.WindowsIdentity]::GetCurrent()
)

if (-not $currentUser.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator))
{
    Start-Process `
        -FilePath "powershell.exe" `
        -Verb RunAs `
        -ArgumentList "-NoExit -ExecutionPolicy Bypass -File `"$PSCommandPath`""

    exit
}

# =====================================================
# CONFIGURACOES
# =====================================================

$Servidor = "192.168.100.7"
$Projeto  = "C:\OEE"
$Backups  = "C:\OEE-backups\site"          # copia dos arquivos do site alterados direto no servidor
$SiteUrl  = "https://www.alumbra.com.br"

$Cred = Get-Credential -Message "Informe as credenciais do servidor"

Invoke-Command -ComputerName $Servidor -Credential $Cred -ScriptBlock {

    param($Projeto, $Backups, $SiteUrl)

    $ErrorActionPreference = "Stop"

    # git escreve o progresso no stderr: sem isto o PowerShell trata como erro.
    # O "--" vai SEMPRE entre aspas: sem elas o PowerShell o engole e o git recebe os caminhos sem ele.
    function Invoke-Git {
        $ErrorActionPreference = "Continue"
        $saida = & git @args 2>&1 | ForEach-Object { "$_" }
        return [pscustomobject]@{ Codigo = $LASTEXITCODE; Saida = $saida }
    }

    Write-Host "========================================" -ForegroundColor Cyan
    Write-Host "ATUALIZACAO OEE + SITE" -ForegroundColor Cyan
    Write-Host "========================================" -ForegroundColor Cyan
    Write-Host ""

    Set-Location $Projeto

    Write-Host "Diretorio: $(Get-Location)"
    Write-Host ""

    $antes = (Invoke-Git rev-parse --short HEAD).Saida

    # -------------------------------------------------
    # SITE: arquivos do site alterados direto no servidor
    # travam o git pull. Guarda uma copia e volta ao do
    # repositorio (o que vale e o que esta no git).
    # -------------------------------------------------

    $pastasSite = @("resources/site", "public/css", "public/js", "public/img", "public/fonts", "public/dados", "public/sitemap.xml")

    $alterados = @((Invoke-Git diff --name-only HEAD '--' @pastasSite).Saida | Where-Object { $_ -and $_ -notmatch '^(warning|fatal):' })

    if ($alterados.Count -gt 0) {
        $destino = Join-Path $Backups (Get-Date -Format "yyyyMMdd-HHmmss")
        Write-Host "Site: $($alterados.Count) arquivo(s) alterado(s) direto no servidor. Copia em $destino" -ForegroundColor Yellow

        foreach ($arquivo in $alterados) {
            $origem = Join-Path $Projeto ($arquivo -replace '/', '\')
            if (Test-Path $origem) {
                $copia = Join-Path $destino ($arquivo -replace '/', '\')
                New-Item -ItemType Directory -Force (Split-Path $copia) | Out-Null
                Copy-Item $origem $copia -Force
            }
            Write-Host "  $arquivo"
        }

        $r = Invoke-Git checkout HEAD '--' @alterados
        if ($r.Codigo -ne 0) {
            $r.Saida | ForEach-Object { Write-Host $_ }
            throw "Falha ao restaurar os arquivos do site. Codigo: $($r.Codigo)"
        }
        Write-Host ""
    }

    Write-Host "Atualizando fontes..."

    $r = Invoke-Git pull --ff-only
    $r.Saida | ForEach-Object { Write-Host $_ }

    if ($r.Codigo -ne 0) {
        throw "Falha durante git pull. Codigo: $($r.Codigo)"
    }

    $depois = (Invoke-Git rev-parse --short HEAD).Saida

    if ($antes -ne $depois) {
        $mudouSite = @((Invoke-Git diff --name-only $antes $depois '--' @pastasSite routes/site.php config/site.php app/Http/Controllers/Site).Saida | Where-Object { $_ })
        Write-Host ""
        if ($mudouSite.Count -gt 0) {
            Write-Host "Site: $($mudouSite.Count) arquivo(s) atualizado(s) ($antes -> $depois)" -ForegroundColor Green
        }
        else {
            Write-Host "Site: sem mudancas nesta atualizacao ($antes -> $depois)"
        }
    }
    else {
        Write-Host ""
        Write-Host "Nada novo no repositorio ($depois). Mudou o site? Rode o copiar-site-novo.ps1 e faca commit e push antes." -ForegroundColor Yellow
    }

    Write-Host ""
    Write-Host "Executando migracoes..."

    php artisan migrate --force

    if ($LASTEXITCODE -ne 0) {
        throw "Falha durante migrate."
    }

    Write-Host ""
    Write-Host "Limpando cache..."

    php artisan optimize:clear

    Write-Host ""
    Write-Host "Recriando cache de producao..."

    php artisan config:cache
    php artisan route:cache
    php artisan view:cache

    Write-Host ""
    Write-Host "Otimizando Laravel..."

    php artisan optimize

    Write-Host ""
    Write-Host "Status das migracoes..."

    php artisan migrate:status

    # -------------------------------------------------
    # SITE: confere se responde (so aviso, nao para)
    # -------------------------------------------------

    Write-Host ""
    Write-Host "Conferindo o site..."

    foreach ($caminho in "/", "/robots.txt", "/sitemap.xml", "/oee/") {
        try {
            $resposta = Invoke-WebRequest -Uri ($SiteUrl + $caminho) -UseBasicParsing -MaximumRedirection 0 -TimeoutSec 30 -ErrorAction Stop
            Write-Host ("  {0,-14} {1}" -f $caminho, $resposta.StatusCode)
        }
        catch {
            $codigo = $null
            if ($_.Exception.Response) { $codigo = [int]$_.Exception.Response.StatusCode }
            if ($codigo -ge 300 -and $codigo -lt 400) {
                Write-Host ("  {0,-14} {1} (redireciona)" -f $caminho, $codigo)
            }
            else {
                Write-Host ("  {0,-14} FALHOU: {1}" -f $caminho, $_.Exception.Message) -ForegroundColor Yellow
            }
        }
    }

    Write-Host ""
    Write-Host "========================================" -ForegroundColor Green
    Write-Host "ATUALIZACAO CONCLUIDA COM SUCESSO" -ForegroundColor Green
    Write-Host "========================================" -ForegroundColor Green

} -ArgumentList $Projeto, $Backups, $SiteUrl
