<#
.SYNOPSIS
  Atualiza o OEE e o site público (www.alumbra.com.br) NO PRÓPRIO SERVIDOR, sem pedir senha: confere o GitHub e, se
  houver commit novo na main, faz o git pull, roda as migrações e refaz os caches do Laravel.

  Feito para rodar SOZINHO pela tarefa do Windows "OEE Alumbra - Atualizacao automatica"
  (scripts\windows\instalar-atualizacao-automatica.ps1). Também pode ser rodado à mão no servidor, e é o que o
  atualizar-oee-remoto.ps1 chama da sua máquina.

  - Sem nada novo no GitHub: só grava a hora da conferência em <Backups>\logs\ultima-verificacao.txt e sai.
  - Com algo novo: o registro completo vai para <Backups>\logs\atualizacao-AAAA-MM.log e o resultado para
    <Backups>\logs\ultima-atualizacao.txt (OK ou FALHOU, com a hora).
  - Uma execução por vez (trava do Windows); se outra estiver rodando, sai sem fazer nada.
  - Arquivo do site alterado direto no servidor é copiado para <Backups>\site\<data> e volta ao do git antes do pull
    (o que vale é o que está no repositório).

.EXAMPLE
  # No servidor, PowerShell na pasta do portal:
  powershell -ExecutionPolicy Bypass -File .\scripts\windows\atualizar-oee-servidor.ps1

.EXAMPLE
  # Refazer migrações e caches mesmo sem commit novo (é o que o atualizar-oee-remoto.ps1 usa):
  powershell -ExecutionPolicy Bypass -File .\scripts\windows\atualizar-oee-servidor.ps1 -Sempre
#>
param(
    [string] $Pasta = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path,   # pasta do portal (onde está o "artisan")
    [string] $Backups = 'C:\OEE-backups',
    [string] $SiteUrl = 'https://www.alumbra.com.br',
    [string] $Php = '',                                                       # vazio = <pasta>\php8.3\php.exe (ou "php" do PATH)
    [switch] $Sempre                                                          # atualiza mesmo sem commit novo
)

$ErrorActionPreference = 'Stop'

$pastaLogs = Join-Path $Backups 'logs'
New-Item -ItemType Directory -Force $pastaLogs | Out-Null

function Get-Agora { (Get-Date).ToString('dd/MM/yyyy HH:mm:ss') }

# git escreve o progresso no stderr: sem isto o PowerShell trata como erro.
# O "--" vai SEMPRE entre aspas: sem elas o PowerShell o engole e o git recebe os caminhos sem ele.
function Invoke-Git {
    $ErrorActionPreference = 'Continue'
    $saida = & git @args 2>&1 | ForEach-Object { "$_" }
    return [pscustomobject]@{ Codigo = $LASTEXITCODE; Saida = $saida }
}

function Invoke-Artisan {
    param([string[]] $Argumentos, [switch] $ParaSeFalhar)
    & $Php artisan @Argumentos
    if ($ParaSeFalhar -and $LASTEXITCODE -ne 0) {
        throw "Falha em: php artisan $($Argumentos -join ' ') (código $LASTEXITCODE)"
    }
}

if (-not $Php) {
    $Php = Join-Path $Pasta 'php8.3\php.exe'
    if (-not (Test-Path $Php)) { $Php = 'php' }
}

# -------------------------------------------------
# Uma execução por vez
# -------------------------------------------------
$trava = New-Object System.Threading.Mutex($false, 'Global\OEEAlumbraAtualizacao')
$temTrava = $false
try { $temTrava = $trava.WaitOne(0) } catch [System.Threading.AbandonedMutexException] { $temTrava = $true }
if (-not $temTrava) {
    Write-Host 'Outra atualização já está rodando. Nada a fazer agora.'
    exit 0
}

$transcricao = $false
$codigoSaida = 0

try {
    Set-Location $Pasta

    # -------------------------------------------------
    # 1. Tem algo novo no GitHub?
    # -------------------------------------------------
    $r = Invoke-Git fetch --quiet origin
    if ($r.Codigo -ne 0) {
        $r.Saida | ForEach-Object { Write-Host $_ }
        throw "Falha no git fetch (código $($r.Codigo)). A conta que roda a tarefa precisa ter acesso ao GitHub."
    }

    $local = ((Invoke-Git rev-parse HEAD).Saida | Select-Object -First 1)
    $remoto = ((Invoke-Git rev-parse '@{u}').Saida | Select-Object -First 1)

    if (($local -eq $remoto) -and -not $Sempre) {
        Set-Content -Path (Join-Path $pastaLogs 'ultima-verificacao.txt') -Encoding UTF8 `
            -Value "$(Get-Agora) - nada novo no GitHub ($($local.Substring(0, 7)))"
        exit 0
    }

    # Daqui em diante tudo vai para o registro do mês.
    try {
        Start-Transcript -Path (Join-Path $pastaLogs ("atualizacao-{0}.log" -f (Get-Date -Format 'yyyy-MM'))) -Append | Out-Null
        $transcricao = $true
    } catch {
        Write-Host "Aviso: não foi possível gravar o registro do mês ($($_.Exception.Message))."
    }

    Write-Host '========================================'
    Write-Host "ATUALIZAÇÃO OEE + SITE - $(Get-Agora)"
    Write-Host '========================================'
    Write-Host "Pasta: $Pasta"
    Write-Host "Conta: $([Security.Principal.WindowsIdentity]::GetCurrent().Name)"
    Write-Host ''

    $antes = ((Invoke-Git rev-parse --short HEAD).Saida | Select-Object -First 1)

    # -------------------------------------------------
    # 2. Site: arquivos alterados direto no servidor travam o git pull.
    #    Guarda uma cópia e volta ao do repositório.
    # -------------------------------------------------
    $pastasSite = @('resources/site', 'public/css', 'public/js', 'public/img', 'public/fonts', 'public/dados', 'public/sitemap.xml')
    $alterados = @((Invoke-Git diff --name-only HEAD '--' @pastasSite).Saida | Where-Object { $_ -and $_ -notmatch '^(warning|fatal):' })

    if ($alterados.Count -gt 0) {
        $destino = Join-Path (Join-Path $Backups 'site') (Get-Date -Format 'yyyyMMdd-HHmmss')
        Write-Host "Site: $($alterados.Count) arquivo(s) alterado(s) direto no servidor. Cópia em $destino"
        foreach ($arquivo in $alterados) {
            $origem = Join-Path $Pasta ($arquivo -replace '/', '\')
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
            throw "Falha ao restaurar os arquivos do site (código $($r.Codigo))."
        }
        Write-Host ''
    }

    # -------------------------------------------------
    # 3. git pull (só avanço simples: nunca mistura com mudanças locais)
    # -------------------------------------------------
    Write-Host 'Atualizando fontes...'
    $r = Invoke-Git pull --ff-only
    $r.Saida | ForEach-Object { Write-Host $_ }
    if ($r.Codigo -ne 0) { throw "Falha no git pull (código $($r.Codigo))." }

    $depois = ((Invoke-Git rev-parse --short HEAD).Saida | Select-Object -First 1)
    Write-Host ''
    if ($antes -ne $depois) {
        Write-Host "Versão: $antes -> $depois"
        (Invoke-Git log --oneline "$antes..$depois").Saida | Select-Object -First 30 | ForEach-Object { Write-Host "  $_" }
    } else {
        Write-Host "Versão: $depois (sem commit novo)"
    }

    # -------------------------------------------------
    # 4. Migrações e caches do Laravel
    # -------------------------------------------------
    Write-Host ''
    Write-Host 'Executando migrações...'
    Invoke-Artisan -Argumentos @('migrate', '--force') -ParaSeFalhar

    Write-Host ''
    Write-Host 'Limpando e recriando os caches de produção...'
    Invoke-Artisan -Argumentos @('optimize:clear')
    Invoke-Artisan -Argumentos @('config:cache') -ParaSeFalhar
    Invoke-Artisan -Argumentos @('route:cache') -ParaSeFalhar
    Invoke-Artisan -Argumentos @('view:cache') -ParaSeFalhar
    Invoke-Artisan -Argumentos @('optimize')

    # -------------------------------------------------
    # 5. Confere se o site e o portal respondem (só aviso)
    # -------------------------------------------------
    Write-Host ''
    Write-Host 'Conferindo o site...'
    foreach ($caminho in '/', '/robots.txt', '/sitemap.xml', '/oee/') {
        try {
            $resposta = Invoke-WebRequest -Uri ($SiteUrl + $caminho) -UseBasicParsing -MaximumRedirection 0 -TimeoutSec 30 -ErrorAction Stop
            Write-Host ('  {0,-14} {1}' -f $caminho, $resposta.StatusCode)
        } catch {
            $codigo = $null
            if ($_.Exception.Response) { $codigo = [int]$_.Exception.Response.StatusCode }
            if ($codigo -ge 300 -and $codigo -lt 400) {
                Write-Host ('  {0,-14} {1} (redireciona)' -f $caminho, $codigo)
            } else {
                Write-Host ('  {0,-14} FALHOU: {1}' -f $caminho, $_.Exception.Message)
            }
        }
    }

    Write-Host ''
    Write-Host 'ATUALIZAÇÃO CONCLUÍDA COM SUCESSO'
    Set-Content -Path (Join-Path $pastaLogs 'ultima-atualizacao.txt') -Encoding UTF8 -Value "$(Get-Agora) - OK ($antes -> $depois)"
}
catch {
    $codigoSaida = 1
    $mensagem = $_.Exception.Message
    Write-Host ''
    Write-Host "ATUALIZAÇÃO FALHOU: $mensagem"
    Set-Content -Path (Join-Path $pastaLogs 'ultima-atualizacao.txt') -Encoding UTF8 -Value "$(Get-Agora) - FALHOU: $mensagem"
    # Também no Log de Eventos do Windows (Aplicativo), para quem acompanha o servidor.
    try {
        if (-not [System.Diagnostics.EventLog]::SourceExists('OEE Alumbra')) {
            New-EventLog -LogName Application -Source 'OEE Alumbra'
        }
        Write-EventLog -LogName Application -Source 'OEE Alumbra' -EventId 1001 -EntryType Error -Message "Atualização automática falhou: $mensagem"
    } catch { }
}
finally {
    if ($transcricao) { try { Stop-Transcript | Out-Null } catch { } }
    # Registros com mais de 12 meses saem (só os desta pasta de logs).
    Get-ChildItem $pastaLogs -Filter 'atualizacao-*.log' -ErrorAction SilentlyContinue |
        Where-Object { $_.LastWriteTime -lt (Get-Date).AddMonths(-12) } | Remove-Item -Force -ErrorAction SilentlyContinue
    $trava.ReleaseMutex()
    $trava.Dispose()
}

exit $codigoSaida
