<#
.SYNOPSIS
    Sao lưu tự động cơ sở dữ liệu SQL Server cho MENT WMS, kiểm tra toàn vẹn (RESTORE VERIFYONLY)
    và tự động dọn các bản sao lưu cũ hơn RetentionDays.

.DESCRIPTION
    Có thể chạy thủ công hoặc lên lịch hằng ngày qua Windows Task Scheduler.
    Mặc định tự đọc DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD từ file .env cùng repo.

.EXAMPLE
    powershell -ExecutionPolicy Bypass -File .\scripts\backup-sqlserver.ps1 -BackupDir "D:\Backups\ment-wms" -RetentionDays 14

.EXAMPLE
    # Khi SQL Server chạy trong Docker container (ví dụ mentwms_sqlserver):
    powershell -ExecutionPolicy Bypass -File .\scripts\backup-sqlserver.ps1 -DockerContainer "mentwms_sqlserver" -BackupDir "D:\Backups\ment-wms"
#>
[CmdletBinding()]
param(
    [string]$EnvFile = "",
    [string]$Server = "",
    [string]$Database = "",
    [string]$Username = "",
    [string]$Password = "",
    [string]$BackupDir = "",
    [int]$RetentionDays = 14,
    [string]$DockerContainer = ""
)

$ErrorActionPreference = "Stop"

$repoRoot = Split-Path $PSScriptRoot -Parent
if ([string]::IsNullOrWhiteSpace($EnvFile)) {
    $EnvFile = Join-Path $repoRoot ".env"
}
if ([string]::IsNullOrWhiteSpace($BackupDir)) {
    $BackupDir = Join-Path $repoRoot "storage\backups"
}

function Read-DotEnv {
    param([string]$Path)
    $map = @{}
    if (-not (Test-Path $Path)) { return $map }
    Get-Content $Path | ForEach-Object {
        $line = $_.Trim()
        if ($line -eq "" -or $line.StartsWith("#")) { return }
        $idx = $line.IndexOf("=")
        if ($idx -lt 1) { return }
        $k = $line.Substring(0, $idx).Trim()
        $v = $line.Substring($idx + 1).Trim().Trim('"').Trim("'")
        $map[$k] = $v
    }
    return $map
}

$envMap = Read-DotEnv -Path $EnvFile

if ([string]::IsNullOrWhiteSpace($Server)) {
    $dbHost = if ($envMap.ContainsKey("DB_HOST") -and $envMap["DB_HOST"] -ne "") { $envMap["DB_HOST"] } else { "127.0.0.1" }
    $dbPort = if ($envMap.ContainsKey("DB_PORT") -and $envMap["DB_PORT"] -ne "") { $envMap["DB_PORT"] } else { "" }
    $Server = if ($dbPort -ne "") { "$dbHost,$dbPort" } else { $dbHost }
}
if ([string]::IsNullOrWhiteSpace($Database)) {
    $Database = if ($envMap.ContainsKey("DB_DATABASE")) { $envMap["DB_DATABASE"] } else { "ment_wms" }
}
if ([string]::IsNullOrWhiteSpace($Username)) {
    $Username = if ($envMap.ContainsKey("DB_USERNAME")) { $envMap["DB_USERNAME"] } else { "sa" }
}
if ([string]::IsNullOrWhiteSpace($Password)) {
    $Password = if ($envMap.ContainsKey("DB_PASSWORD")) { $envMap["DB_PASSWORD"] } else { "" }
}

if ([string]::IsNullOrWhiteSpace($Database) -or [string]::IsNullOrWhiteSpace($Password)) {
    throw "Thiếu thông tin Database hoặc Password. Kiểm tra file .env hoặc truyền tham số -Database / -Password."
}

New-Item -ItemType Directory -Path $BackupDir -Force | Out-Null

$timestamp = Get-Date -Format "yyyyMMdd_HHmmss"
$fileName = "${Database}_${timestamp}.bak"
$hostBakPath = Join-Path (Resolve-Path $BackupDir).Path $fileName

if (-not [string]::IsNullOrWhiteSpace($DockerContainer)) {
    $containerBakPath = "/var/opt/mssql/backup/$fileName"
    $sql = @"
BACKUP DATABASE [$Database]
TO DISK = N'$containerBakPath'
WITH COMPRESSION, CHECKSUM, INIT, FORMAT, NAME = N'$Database Full Backup $timestamp';
RESTORE VERIFYONLY FROM DISK = N'$containerBakPath' WITH CHECKSUM;
"@
    Write-Host "[1/3] Sao lưu và kiểm tra toàn vẹn trong container $DockerContainer..."
    docker exec $DockerContainer mkdir -p /var/opt/mssql/backup | Out-Null
    docker exec $DockerContainer /opt/mssql-tools18/bin/sqlcmd -S localhost -U $Username -P $Password -C -b -Q $sql
    if ($LASTEXITCODE -ne 0) { throw "Sao lưu thất bại trong Docker container (exit $LASTEXITCODE)." }

    Write-Host "[2/3] Sao chép file sao lưu ra máy chủ: $hostBakPath"
    docker cp "${DockerContainer}:${containerBakPath}" $hostBakPath
    if ($LASTEXITCODE -ne 0) { throw "Không sao chép được file .bak từ container." }

    docker exec $DockerContainer rm -f $containerBakPath | Out-Null
} else {
    $sqlcmd = Get-Command sqlcmd -ErrorAction SilentlyContinue
    if (-not $sqlcmd) {
        throw "Không tìm thấy lệnh 'sqlcmd'. Hãy cài SQL Server Command Line Utilities hoặc dùng -DockerContainer."
    }

    $sql = @"
BACKUP DATABASE [$Database]
TO DISK = N'$hostBakPath'
WITH COMPRESSION, CHECKSUM, INIT, FORMAT, NAME = N'$Database Full Backup $timestamp';
RESTORE VERIFYONLY FROM DISK = N'$hostBakPath' WITH CHECKSUM;
"@
    Write-Host "[1/2] Đang sao lưu và kiểm tra toàn vẹn (RESTORE VERIFYONLY): $hostBakPath"
    & sqlcmd -S $Server -U $Username -P $Password -C -b -Q $sql
    if ($LASTEXITCODE -ne 0) { throw "Sao lưu SQL Server thất bại (exit $LASTEXITCODE)." }
}

$cutoff = (Get-Date).AddDays(-$RetentionDays)
$removed = 0
Get-ChildItem -Path $BackupDir -Filter "${Database}_*.bak" -File | Where-Object { $_.LastWriteTime -lt $cutoff } | ForEach-Object {
    Remove-Item $_.FullName -Force
    $removed++
}

$sizeMb = [Math]::Round((Get-Item $hostBakPath).Length / 1MB, 2)
Write-Host "Hoàn tất sao lưu: $hostBakPath ($sizeMb MB). Đã dọn $removed bản cũ hơn $RetentionDays ngày."
