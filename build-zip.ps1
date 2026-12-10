# Builds the chat bundle and creates dist/wp-ai-assistant.zip
# containing only the files WordPress needs (no node_modules, src, etc.).
#
# Usage:  npm run zip     (or: powershell -ExecutionPolicy Bypass -File build-zip.ps1)

$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot

$slug = 'wp-ai-assistant'

# Files and folders that go into the plugin zip.
$include = @(
    'wp-ai-assistant.php',
    'inc',
    'assets',
    'lib'
)

Write-Host 'Building chat bundle...'
npm run build
if ($LASTEXITCODE -ne 0) { throw 'npm run build failed' }

$staging = Join-Path $PSScriptRoot "dist\staging"
$target = Join-Path $staging $slug
$zip = Join-Path $PSScriptRoot "dist\$slug.zip"

if (Test-Path $staging) { Remove-Item -Recurse -Force $staging }
if (Test-Path $zip) { Remove-Item -Force $zip }
New-Item -ItemType Directory -Force $target | Out-Null

foreach ($item in $include) {
    Copy-Item -Recurse -Path (Join-Path $PSScriptRoot $item) -Destination $target
}

# Use Windows' built-in tar (bsdtar): unlike Compress-Archive in
# PowerShell 5.1 it writes forward slashes, so the zip also works on
# Linux servers. The zip must contain a top-level wp-ai-assistant/ folder.
& "$env:SystemRoot\System32\tar.exe" -a -c -f $zip -C $staging $slug
if ($LASTEXITCODE -ne 0) { throw 'Creating the zip failed' }

Remove-Item -Recurse -Force $staging

Write-Host "Created $zip"
