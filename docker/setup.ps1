# Creates .env and the MySQL administrator password with random values.
# Existing passwords are never changed, so it is safe to run again.
#
#   powershell -ExecutionPolicy Bypass -File docker\setup.ps1
#   powershell -ExecutionPolicy Bypass -File docker\setup.ps1 -AppPort 8082     (when 8080 is in use)

param([int]$AppPort = 8080, [int]$PmaPort = 8081)

$ErrorActionPreference = 'Stop'
$root   = Split-Path -Parent $PSScriptRoot
$envFile = Join-Path $root '.env'
$secret  = Join-Path $root 'docker\secrets\db_root_password.txt'
$utf8    = New-Object System.Text.UTF8Encoding($false)

function New-RandomPassword {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789'
    $rng   = [System.Security.Cryptography.RandomNumberGenerator]::Create()
    $bytes = New-Object byte[] 1
    $text  = ''
    while ($text.Length -lt 28) {
        $rng.GetBytes($bytes)
        # Values above the last full multiple would make some characters more likely
        if ($bytes[0] -lt 256 - (256 % $chars.Length)) { $text += $chars[$bytes[0] % $chars.Length] }
    }
    $text
}

$hasSettings = (Test-Path $envFile) -and (Select-String -Path $envFile -Pattern '^\s*DB_PASSWORD\s*=\s*\S' -Quiet)
if ($hasSettings) {
    Write-Host '.env already has a database password. It was not changed.'
} else {
    foreach ($port in $AppPort, $PmaPort) {
        if (Get-NetTCPConnection -State Listen -LocalPort $port -ErrorAction SilentlyContinue) {
            Write-Host "Port $port is already used by another program." -ForegroundColor Red
            Write-Host 'Stop that program, or choose other ports, for example:'
            Write-Host '  powershell -ExecutionPolicy Bypass -File docker\setup.ps1 -AppPort 8082 -PmaPort 8083'
            exit 1
        }
    }
    if (Test-Path $envFile) {
        $old = "$envFile.old-" + (Get-Date -Format 'yyyyMMdd-HHmmss')
        Copy-Item $envFile $old
        Write-Host "The former .env was saved as $(Split-Path -Leaf $old)"
    }
    $text = [System.IO.File]::ReadAllText((Join-Path $root '.env.example'))
    $text = $text -replace '(?m)^APP_PORT = .*?(\r?)$', "APP_PORT = $AppPort`$1"
    $text = $text -replace '(?m)^PMA_PORT = .*?(\r?)$', "PMA_PORT = $PmaPort`$1"
    $text = $text -replace '(?m)^DB_PASSWORD =.*?(\r?)$', "DB_PASSWORD = $(New-RandomPassword)`$1"
    [System.IO.File]::WriteAllText($envFile, $text, $utf8)
    Write-Host '.env was created.' -ForegroundColor Green
}

if (Test-Path $secret) {
    Write-Host 'The MySQL administrator password already exists. It was not changed.'
} else {
    [System.IO.File]::WriteAllText($secret, (New-RandomPassword), $utf8)
    Write-Host 'The MySQL administrator password was created in docker\secrets.' -ForegroundColor Green
}
Write-Host 'Next: docker compose up -d --build'
