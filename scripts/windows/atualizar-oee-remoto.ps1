# =====================================================
# ATUALIZA O OEE E O SITE PUBLICO (www.alumbra.com.br) A PARTIR DA SUA MAQUINA
#
# Roda no servidor o scripts\windows\atualizar-oee-servidor.ps1 (git pull,
# migracoes e caches), o MESMO que a tarefa automatica do servidor usa
# (scripts\windows\instalar-atualizacao-automatica.ps1). Com a tarefa
# instalada, este script so e preciso para forcar uma atualizacao na hora.
# O site e mantido so no repositorio OEE (o Site-Novo nao e mais a origem).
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
$Backups  = "C:\OEE-backups"               # registros (logs) e copia dos arquivos do site alterados direto no servidor
$SiteUrl  = "https://www.alumbra.com.br"

$Cred = Get-Credential -Message "Informe as credenciais do servidor"

Invoke-Command -ComputerName $Servidor -Credential $Cred -ScriptBlock {

    param($Projeto, $Backups, $SiteUrl)

    Set-Location $Projeto
    $script = Join-Path $Projeto 'scripts\windows\atualizar-oee-servidor.ps1'

    # Servidor ainda sem o script novo: um git pull simples traz o script.
    if (-not (Test-Path $script)) {
        Write-Host "Primeira vez: trazendo o atualizar-oee-servidor.ps1..."
        $ErrorActionPreference = "Continue"
        & git pull --ff-only 2>&1 | ForEach-Object { Write-Host "$_" }
        if (-not (Test-Path $script)) { throw "Nao foi possivel trazer o atualizar-oee-servidor.ps1 (git pull falhou?)." }
    }

    # -Sempre: refaz migracoes e caches mesmo se nao houver commit novo.
    & powershell.exe -NoProfile -ExecutionPolicy Bypass -File $script -Backups $Backups -SiteUrl $SiteUrl -Sempre
    $codigo = $LASTEXITCODE

    Write-Host ""
    $resultado = Join-Path $Backups 'logs\ultima-atualizacao.txt'
    if (Test-Path $resultado) { Write-Host ("Resultado: " + (Get-Content $resultado -Raw).Trim()) }
    if ($codigo -ne 0) { throw "A atualizacao falhou (codigo $codigo). Registro em $Backups\logs." }

} -ArgumentList $Projeto, $Backups, $SiteUrl
