$ErrorActionPreference = 'Stop'

$projectRoot = Split-Path -Parent $PSScriptRoot
$environmentFile = Join-Path $projectRoot '.env'
$mysqlRootEnvironmentFile = Join-Path $projectRoot '.mysql-root.env'
$exampleFile = Join-Path $projectRoot '.env.example'

if ((Test-Path -LiteralPath $environmentFile) -or (Test-Path -LiteralPath $mysqlRootEnvironmentFile)) {
    throw '.env or .mysql-root.env already exists. Existing credentials were left unchanged.'
}

function New-LocalSecret {
    $bytes = New-Object byte[] 32
    $generator = [System.Security.Cryptography.RandomNumberGenerator]::Create()

    try {
        $generator.GetBytes($bytes)
    }
    finally {
        $generator.Dispose()
    }

    return [System.BitConverter]::ToString($bytes).Replace('-', '').ToLowerInvariant()
}

$content = Get-Content -LiteralPath $exampleFile -Raw -Encoding UTF8
$content = $content -replace '(?m)^DB_PASSWORD=.*$', "DB_PASSWORD=$(New-LocalSecret)"
$encoding = [System.Text.UTF8Encoding]::new($false)
[System.IO.File]::WriteAllText($environmentFile, $content, $encoding)
[System.IO.File]::WriteAllText($mysqlRootEnvironmentFile, "MYSQL_ROOT_PASSWORD=$(New-LocalSecret)`n", $encoding)

Write-Host 'Created local environment files with fresh credentials.'
