# Prepares a production start on Windows (Docker Desktop), for example to try it before the real server.
# Creates .env.production with random passwords. Existing files are never changed.
#
#   powershell -ExecutionPolicy Bypass -File docker\setup-production.ps1 -Domain localhost -Tls internal -HttpPort 8880 -HttpsPort 8443 -BackupDir D:\aaib-backup

param([Parameter(Mandatory)][string]$Domain, [ValidateSet('public', 'internal', 'files')][string]$Tls = 'public',
      [int]$HttpPort = 80, [int]$HttpsPort = 443, [Parameter(Mandatory)][string]$BackupDir)

$ErrorActionPreference = 'Stop'
$root    = Split-Path -Parent $PSScriptRoot
$envFile = Join-Path $root '.env.production'
$secret  = Join-Path $root 'docker\secrets\db_root_password_production.txt'
$utf8    = New-Object System.Text.UTF8Encoding($false)

function New-RandomPassword {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789'
    $rng   = [System.Security.Cryptography.RandomNumberGenerator]::Create()
    $bytes = New-Object byte[] 1
    $text  = ''
    while ($text.Length -lt 32) {
        $rng.GetBytes($bytes)
        if ($bytes[0] -lt 256 - (256 % $chars.Length)) { $text += $chars[$bytes[0] % $chars.Length] }
    }
    $text
}

if (Test-Path $envFile) {
    Write-Host '.env.production exists already. It was not changed.'
} else {
    $port   = if ($HttpsPort -eq 443) { '' } else { ":$HttpsPort" }
    $values = @{ SITE_ADDRESS = $Domain; APP_URL = "https://$Domain$port/"; TLS_MODE = $Tls; HTTP_PORT = $HttpPort; HTTPS_PORT = $HttpsPort
                 BACKUP_DIR = $BackupDir.Replace('\', '/'); DB_PASSWORD = (New-RandomPassword) }
    $text = [System.IO.File]::ReadAllText((Join-Path $root '.env.production.example'))
    foreach ($key in $values.Keys) { $text = $text -replace "(?m)^$key=.*?(\r?)$", "$key=$($values[$key])`$1" }
    [System.IO.File]::WriteAllText($envFile, $text, $utf8)
    Write-Host '.env.production was created.' -ForegroundColor Green
}
if (Test-Path $secret) {
    Write-Host 'The MySQL administrator password exists already. It was not changed.'
} else {
    [System.IO.File]::WriteAllText($secret, (New-RandomPassword), $utf8)
    Write-Host 'The MySQL administrator password was created in docker\secrets.' -ForegroundColor Green
}
New-Item -ItemType Directory -Force $BackupDir | Out-Null
Write-Host 'Next: docker compose --env-file .env.production -f docker-compose.production.yml up -d --build'
