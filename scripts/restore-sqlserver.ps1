<#
.SYNOPSIS
    Khôi phục hoặc diễn tập kiểm tra bản sao lưu SQL Server (.bak) cho MENT WMS.

.DESCRIPTION
    Mặc định khôi phục vào một database diễn tập (ví dụ ment_wms_restore_test) để không ảnh hưởng
    dữ liệu vận hành. Chỉ ghi đè database chính khi truyền rõ -TargetDatabase và -ForceReplace.

.EXAMPLE
    # Diễn tập restore hàng tháng vào DB tạm (an toàn, không đụng DB chính):
    powershell -ExecutionPolicy Bypass -File .\scripts\restore-sqlserver.ps1 -BackupFile "D:\Backups\ment-wms\ment_wms_20261231_020000.bak" -TargetDatabase "ment_wms_restore_drill"

.EXAMPLE
    # Khôi phục trong Docker container:
    powershell -ExecutionPolicy Bypass -File .\scripts\restore-sqlserver.ps1 -DockerContainer "mentwms_sqlserver" -BackupFile "D:\Backups\ment-wms\ment_wms_20261231_020000.bak" -TargetDatabase "ment_wms_restore_drill"
#>
[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [string]$BackupFile,
    [Parameter(Mandatory = $true)]
    [string]$TargetDatabase,
    [string]$EnvFile = "",
    [string]$Server = "",
    [string]$Username = "",
    [string]$Password = "",
    [string]$DockerContainer = "",
    [switch]$ForceReplace
)

$ErrorActionPreference = "Stop"

if ([string]::IsNullOrWhiteSpace($EnvFile)) {
    $EnvFile = Join-Path (Split-Path $PSScriptRoot -Parent) ".env"
}

if (-not (Test-Path $BackupFile)) {
    throw "Không tìm thấy file sao lưu: $BackupFile"
}
$resolvedBak = (Resolve-Path $BackupFile).Path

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
$prodDb = if ($envMap.ContainsKey("DB_DATABASE")) { $envMap["DB_DATABASE"] } else { "" }

if ($TargetDatabase -eq $prodDb -and -not $ForceReplace) {
    throw "TargetDatabase trùng với DB vận hành ($prodDb). Thêm -ForceReplace nếu bạn chắc chắn muốn ghi đè dữ liệu hiện tại."
}

if ([string]::IsNullOrWhiteSpace($Server)) {
    $dbHost = if ($envMap.ContainsKey("DB_HOST") -and $envMap["DB_HOST"] -ne "") { $envMap["DB_HOST"] } else { "127.0.0.1" }
    $dbPort = if ($envMap.ContainsKey("DB_PORT") -and $envMap["DB_PORT"] -ne "") { $envMap["DB_PORT"] } else { "" }
    $Server = if ($dbPort -ne "") { "$dbHost,$dbPort" } else { $dbHost }
}
if ([string]::IsNullOrWhiteSpace($Username)) {
    $Username = if ($envMap.ContainsKey("DB_USERNAME")) { $envMap["DB_USERNAME"] } else { "sa" }
}
if ([string]::IsNullOrWhiteSpace($Password)) {
    $Password = if ($envMap.ContainsKey("DB_PASSWORD")) { $envMap["DB_PASSWORD"] } else { "" }
}

$useDocker = -not [string]::IsNullOrWhiteSpace($DockerContainer)
$diskPath = $resolvedBak
$dataDir = ""

if ($useDocker) {
    $fileName = Split-Path $resolvedBak -Leaf
    $diskPath = "/var/opt/mssql/backup/$fileName"
    $dataDir = "/var/opt/mssql/data"
    docker exec $DockerContainer mkdir -p /var/opt/mssql/backup | Out-Null
    docker cp $resolvedBak "${DockerContainer}:${diskPath}"
    if ($LASTEXITCODE -ne 0) { throw "Không sao chép được file .bak vào container." }
}

$restoreSql = @"
DECLARE @bak NVARCHAR(500) = N'$diskPath';
DECLARE @target NVARCHAR(128) = N'$TargetDatabase';
DECLARE @dataPath NVARCHAR(500) = CAST(SERVERPROPERTY('InstanceDefaultDataPath') AS NVARCHAR(500));
DECLARE @logPath  NVARCHAR(500) = CAST(SERVERPROPERTY('InstanceDefaultLogPath')  AS NVARCHAR(500));

RESTORE VERIFYONLY FROM DISK = @bak WITH CHECKSUM;

DECLARE @files TABLE (
    LogicalName NVARCHAR(128), PhysicalName NVARCHAR(260), Type CHAR(1),
    FileGroupName NVARCHAR(128), Size NUMERIC(20,0), MaxSize NUMERIC(20,0),
    FileId BIGINT, CreateLSN NUMERIC(25,0), DropLSN NUMERIC(25,0),
    UniqueId UNIQUEIDENTIFIER, ReadOnlyLSN NUMERIC(25,0), ReadWriteLSN NUMERIC(25,0),
    BackupSizeInBytes BIGINT, SourceBlockSize INT, FileGroupId INT,
    LogGroupGUID UNIQUEIDENTIFIER, DifferentialBaseLSN NUMERIC(25,0),
    DifferentialBaseGUID UNIQUEIDENTIFIER, IsReadOnly BIT, IsPresent BIT,
    TDEThumbprint VARBINARY(32), SnapshotUrl NVARCHAR(360)
);
INSERT INTO @files EXEC(N'RESTORE FILELISTONLY FROM DISK = N''' + @bak + N'''');

DECLARE @dataLogical NVARCHAR(128) = (SELECT TOP 1 LogicalName FROM @files WHERE Type = 'D');
DECLARE @logLogical  NVARCHAR(128) = (SELECT TOP 1 LogicalName FROM @files WHERE Type = 'L');
DECLARE @sep NVARCHAR(1) = CASE WHEN CHARINDEX('/', @dataPath) > 0 THEN '/' ELSE '\' END;
IF RIGHT(@dataPath, 1) NOT IN ('/', '\') SET @dataPath = @dataPath + @sep;
IF RIGHT(@logPath,  1) NOT IN ('/', '\') SET @logPath  = @logPath  + @sep;

IF DB_ID(@target) IS NOT NULL
BEGIN
    EXEC(N'ALTER DATABASE [' + @target + N'] SET SINGLE_USER WITH ROLLBACK IMMEDIATE;');
END

DECLARE @cmd NVARCHAR(MAX) =
    N'RESTORE DATABASE [' + @target + N'] FROM DISK = N''' + @bak + N''' WITH REPLACE, RECOVERY, CHECKSUM, ' +
    N'MOVE N''' + @dataLogical + N''' TO N''' + @dataPath + @target + N'.mdf'', ' +
    N'MOVE N''' + @logLogical  + N''' TO N''' + @logPath  + @target + N'_log.ldf'';';
EXEC(@cmd);
EXEC(N'ALTER DATABASE [' + @target + N'] SET MULTI_USER;');
SELECT COUNT(*) AS [products_count] FROM [$TargetDatabase].[dbo].[products];
"@

try {
    Write-Host "Đang kiểm tra và khôi phục vào database [$TargetDatabase]..."
    if ($useDocker) {
        docker exec $DockerContainer /opt/mssql-tools18/bin/sqlcmd -S localhost -U $Username -P $Password -C -b -Q $restoreSql
    } else {
        & sqlcmd -S $Server -U $Username -P $Password -C -b -Q $restoreSql
    }
    if ($LASTEXITCODE -ne 0) { throw "Khôi phục thất bại (exit $LASTEXITCODE)." }
    Write-Host "Khôi phục thành công database [$TargetDatabase] từ $resolvedBak."
} finally {
    if ($useDocker) {
        docker exec $DockerContainer rm -f $diskPath | Out-Null
    }
}
