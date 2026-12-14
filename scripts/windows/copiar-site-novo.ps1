<#
.SYNOPSIS
  *** TRAVADO desde 14/12/2026 (decisão do usuário): o site público é mantido SÓ no repositório do portal (OEE).
  O Site-Novo fica intacto e não é mais a origem. Rodar esta cópia SOBRESCREVE as mudanças feitas aqui
  (banner, menu por linhas, lançamentos, contato com perfil e base de leads...). Só roda com -ForcarSobrescrever. ***

  Copia o site público da Alumbra do repositório Site-Novo (pasta alumbra-site) para este projeto, que é quem o
  publica na raiz de www.alumbra.com.br. Depois é só fazer commit e push: o "git pull" do servidor leva o site junto.

  O Site-Novo é gerado para a cópia de teste em /sitealumbra/sitenovo/; aqui o site fica na RAIZ, então todo
  "/sitealumbra/sitenovo/" das páginas, do sitemap.xml e do rewritemaps.config vira "/". O "noindex" da cópia de teste
  sai na hora de servir (SiteController, SITE_INDEXAVEL) e o robots.txt é do Laravel (não é copiado).

  O que vai para onde:
    páginas (index.html de cada endereço, 404.html, _paginas.json, rewritemaps.config)  -> resources\site
    css, js, img, fonts, dados                                                           -> public\
    sitemap.xml                                                                          -> public\sitemap.xml
  Nada é apagado: páginas que existem só aqui são listadas no fim (para tirar, apague à mão e faça commit).

.EXAMPLE
  # Na pasta do OEE, com o Site-Novo clonado ao lado (..\Site-Novo):
  powershell -ExecutionPolicy Bypass -File .\scripts\windows\copiar-site-novo.ps1
  git add -A resources/site public ; git commit -m "Site: atualizado do Site-Novo" ; git push origin main

.EXAMPLE
  # Site-Novo em outra pasta, sem atualizar o clone antes:
  powershell -ExecutionPolicy Bypass -File .\scripts\windows\copiar-site-novo.ps1 -SiteNovo D:\repos\Site-Novo -SemPull
#>
param(
    [string] $SiteNovo = (Join-Path $PSScriptRoot '..\..\..\Site-Novo'),             # clone do Lucasxnd/Site-Novo
    [string] $Oee = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path,          # pasta deste projeto
    [string] $BaseTeste = '/sitealumbra/sitenovo/',
    [switch] $SemPull,
    [switch] $ForcarSobrescrever   # obrigatório: a cópia apaga por cima as mudanças feitas no repositório do OEE
)

$ErrorActionPreference = 'Stop'

if (-not $ForcarSobrescrever) {
    throw ("Cópia TRAVADA: o site público é mantido só no repositório do OEE desde 14/12/2026 e o Site-Novo não é " +
        "mais a origem. Copiar de lá sobrescreve as mudanças feitas aqui. Se tiver certeza, rode com -ForcarSobrescrever.")
}
$utf8 = New-Object System.Text.UTF8Encoding($false)

if (-not (Test-Path (Join-Path $SiteNovo 'alumbra-site\index.html'))) {
    throw "Não encontrei o Site-Novo em '$SiteNovo' (clone https://github.com/Lucasxnd/Site-Novo.git ou use -SiteNovo)."
}
$SiteNovo = (Resolve-Path $SiteNovo).Path
$origem = Join-Path $SiteNovo 'alumbra-site'

if (-not $SemPull) {
    Write-Host 'Atualizando o Site-Novo (git pull)...'
    & git -C $SiteNovo pull --ff-only
    if ($LASTEXITCODE -ne 0) { throw 'Falha no git pull do Site-Novo.' }
}
$versao = (& git -C $SiteNovo log -1 --format='%h %s')
Write-Host "Site-Novo: $versao"

# Grava só se mudou (o git não vê diferença onde não há) e troca a base da cópia de teste pela raiz.
function Copiar-Texto([string] $de, [string] $para) {
    $texto = [IO.File]::ReadAllText($de, $utf8).Replace($BaseTeste, '/').Replace("`r`n", "`n")
    if ((Test-Path $para) -and ([IO.File]::ReadAllText($para, $utf8).Replace("`r`n", "`n") -ceq $texto)) { return 0 }
    New-Item -ItemType Directory -Force (Split-Path $para) | Out-Null
    [IO.File]::WriteAllText($para, $texto, $utf8)
    return 1
}

$paginas = Join-Path $Oee 'resources\site'
$publico = Join-Path $Oee 'public'
$mudou = 0

# 1) Páginas: cada pasta com index.html (menos modelo.html, que é só do gerenciador) + arquivos da raiz do site.
$arquivosPagina = @(Get-ChildItem $origem -Recurse -File -Filter 'index.html') +
    @('404.html', '_paginas.json', 'rewritemaps.config' | ForEach-Object { Get-Item (Join-Path $origem $_) -ErrorAction SilentlyContinue })
foreach ($f in $arquivosPagina) {
    $relativo = $f.FullName.Substring($origem.Length + 1)
    $mudou += Copiar-Texto $f.FullName (Join-Path $paginas $relativo)
}
Write-Host ("Páginas: {0} arquivos conferidos" -f $arquivosPagina.Count)

# 2) Arquivos estáticos: cópia exata (robocopy só copia o que mudou; nada é apagado).
foreach ($pasta in 'css', 'js', 'img', 'fonts', 'dados') {
    if (-not (Test-Path (Join-Path $origem $pasta))) { continue }
    & robocopy (Join-Path $origem $pasta) (Join-Path $publico $pasta) /E /R:1 /W:1 /NJH /NJS /NDL /NFL /NP /XF Thumbs.db *.bak | Out-Host
    if ($LASTEXITCODE -ge 8) { throw "Falha ao copiar a pasta $pasta." }
}

# 3) sitemap.xml com os endereços da raiz.
$mudou += Copiar-Texto (Join-Path $origem 'sitemap.xml') (Join-Path $publico 'sitemap.xml')

# Páginas que existem só aqui (o gerenciador tirou o endereço): só avisa.
$sobrando = Get-ChildItem $paginas -Recurse -File -Filter 'index.html' | Where-Object {
    -not (Test-Path (Join-Path $origem $_.FullName.Substring($paginas.Length + 1)))
}
foreach ($s in $sobrando) { Write-Warning "Página só no OEE (não existe mais no Site-Novo): $($s.FullName.Substring($Oee.Length + 1))" }

Write-Host ''
Write-Host 'Diferenças para o commit:' -ForegroundColor Cyan
& git -C $Oee status --short -- resources/site public/css public/js public/img public/fonts public/dados public/sitemap.xml
Write-Host ''
Write-Host "Confira, faça commit e push (git push origin main); no servidor, o Atualizar-OEE-Remoto.ps1 publica." -ForegroundColor Green
