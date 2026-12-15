<#
.SYNOPSIS
  Instala (ou remove) a ATUALIZAÇÃO AUTOMÁTICA do OEE e do site como tarefa do Windows: a cada N minutos roda o
  scripts\windows\atualizar-oee-servidor.ps1, que confere o GitHub e, só quando há commit novo na main, faz o
  git pull, as migrações e os caches do Laravel. Roda com ou sem usuário logado e volta depois de reiniciar.

  A tarefa roda com a MESMA conta do Windows que hoje faz o "git pull" no servidor (a do atualizar-oee-remoto.ps1):
  é ela que tem o acesso ao GitHub guardado. A conta SYSTEM não tem esse acesso, por isso não é aceita aqui.

.EXAMPLE
  # No servidor, PowerShell como Administrador, na pasta do portal (ex.: C:\OEE). Pede a senha da conta:
  powershell -ExecutionPolicy Bypass -File .\scripts\windows\instalar-atualizacao-automatica.ps1 -Usuario "ALUMBRA\administrador"

.EXAMPLE
  # Conferir a cada 30 minutos em vez de 10:
  powershell -ExecutionPolicy Bypass -File .\scripts\windows\instalar-atualizacao-automatica.ps1 -Usuario "ALUMBRA\administrador" -Minutos 30

.EXAMPLE
  # Remover:
  powershell -ExecutionPolicy Bypass -File .\scripts\windows\instalar-atualizacao-automatica.ps1 -Remover
#>
param(
    [string] $Pasta = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path,  # pasta do portal (onde está o "artisan")
    [string] $Usuario = '',                                                  # conta que faz o git pull hoje
    [int] $Minutos = 10,                                                     # de quanto em quanto tempo confere o GitHub
    [string] $Backups = 'C:\OEE-backups',
    [string] $NomeTarefa = 'OEE Alumbra - Atualizacao automatica',
    [switch] $Remover
)

$ErrorActionPreference = 'Stop'

$admin = ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
if (-not $admin) { throw 'Abra o PowerShell como Administrador.' }

if ($Remover) {
    if (Get-ScheduledTask -TaskName $NomeTarefa -ErrorAction SilentlyContinue) {
        Unregister-ScheduledTask -TaskName $NomeTarefa -Confirm:$false
        Write-Host "Tarefa '$NomeTarefa' removida." -ForegroundColor Green
    } else {
        Write-Host "Tarefa '$NomeTarefa' não existe." -ForegroundColor Yellow
    }
    return
}

if (-not $Usuario) { throw 'Informe -Usuario com a conta do Windows que faz o git pull no servidor (ex.: -Usuario "ALUMBRA\administrador").' }
if ($Usuario -match '^(NT AUTHORITY\\)?SYSTEM$') { throw 'A conta SYSTEM não tem o acesso ao GitHub. Use a conta que faz o git pull hoje.' }
if ($Minutos -lt 5 -or $Minutos -gt 1440) { throw 'Use -Minutos entre 5 e 1440.' }

$script = Join-Path $Pasta 'scripts\windows\atualizar-oee-servidor.ps1'
if (-not (Test-Path (Join-Path $Pasta 'artisan'))) { throw "Não achei o 'artisan' em $Pasta. Informe -Pasta C:\caminho\do\portal." }
if (-not (Test-Path $script)) { throw "Não achei $script. Faça um git pull na pasta do portal antes de instalar." }

# Confere o acesso ao GitHub (com a conta que está rodando este instalador).
Write-Host 'Conferindo o acesso ao GitHub...'
Push-Location $Pasta
try {
    $ErrorActionPreference = 'Continue'
    & git fetch --dry-run origin 2>&1 | ForEach-Object { "$_" } | Out-Null
    $codigo = $LASTEXITCODE
    $ErrorActionPreference = 'Stop'
    if ($codigo -ne 0) { throw 'O git fetch falhou nesta conta: confira o acesso ao GitHub (git pull manual) antes de instalar.' }
} finally { Pop-Location }

$credencial = Get-Credential -UserName $Usuario -Message "Senha da conta $Usuario (a tarefa roda sem ninguém logado)"
$senha = $credencial.GetNetworkCredential().Password

$argumentos = "-NoProfile -NonInteractive -ExecutionPolicy Bypass -File `"$script`" -Backups `"$Backups`""
$acao = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument $argumentos -WorkingDirectory $Pasta

# A cada N minutos, para sempre, e também ao ligar o servidor.
$repeticao = New-ScheduledTaskTrigger -Once -At (Get-Date).Date -RepetitionInterval (New-TimeSpan -Minutes $Minutos)
$aoLigar = New-ScheduledTaskTrigger -AtStartup

# Uma rodada por vez; no máximo 30 minutos por rodada.
$config = New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 30) `
    -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -StartWhenAvailable

if (Get-ScheduledTask -TaskName $NomeTarefa -ErrorAction SilentlyContinue) {
    Unregister-ScheduledTask -TaskName $NomeTarefa -Confirm:$false
}

$descricao = "OEE Alumbra: confere o GitHub a cada $Minutos min e, havendo commit novo, atualiza o portal e o site (git pull, migrações e caches). Registro em $Backups\logs."
Register-ScheduledTask -TaskName $NomeTarefa -Action $acao -Trigger @($repeticao, $aoLigar) -Settings $config `
    -User $Usuario -Password $senha -RunLevel Highest -Description $descricao | Out-Null

Start-ScheduledTask -TaskName $NomeTarefa
Write-Host ''
Write-Host "Tarefa '$NomeTarefa' instalada (conta: $Usuario, a cada $Minutos minutos)." -ForegroundColor Green
Write-Host "  Script: $script"
Write-Host ''
Write-Host 'Confira:'
Write-Host "  1) em 1 minuto, $Backups\logs\ultima-verificacao.txt mostra a hora da conferência;"
Write-Host "  2) depois de um commit novo, $Backups\logs\ultima-atualizacao.txt mostra OK ou FALHOU"
Write-Host "     e o registro completo fica em $Backups\logs\atualizacao-AAAA-MM.log;"
Write-Host "  3) Agendador de Tarefas do Windows > '$NomeTarefa' > Histórico."
