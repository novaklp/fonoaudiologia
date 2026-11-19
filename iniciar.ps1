$ErrorActionPreference = 'Stop'
$projectRoot = $PSScriptRoot
$runtimeRoot = Join-Path $projectRoot '.runtime'
$phpExe = Join-Path $runtimeRoot 'php\php.exe'
$mysqlExe = Join-Path $runtimeRoot 'mysql-8.4.13-winx64\bin\mysqld.exe'
$mysqlIni = Join-Path $runtimeRoot 'mysql.ini'
$mysqlData = Join-Path $runtimeRoot 'mysql-data'
Set-Location -LiteralPath $projectRoot
$dbListener = Get-NetTCPConnection -LocalPort 3308 -State Listen -ErrorAction SilentlyContinue
if ($dbListener) {
 $dbProcess = Get-Process -Id ($dbListener | Select-Object -First 1).OwningProcess
 if ($dbProcess.Path -ne $mysqlExe) { throw 'El puerto 3308 está ocupado por otro servicio.' }
} else {
 if (-not (Test-Path -LiteralPath (Join-Path $mysqlData 'mysql'))) {
  & $mysqlExe "--defaults-file=$mysqlIni" --initialize-insecure
  if ($LASTEXITCODE -ne 0) {throw 'No se pudo inicializar MySQL.'}
 }
 $dbProcess = Start-Process -FilePath $mysqlExe -ArgumentList "--defaults-file=$mysqlIni" -WorkingDirectory $projectRoot -WindowStyle Hidden -PassThru
 $dbProcess.Id | Set-Content -LiteralPath (Join-Path $runtimeRoot 'mysql.pid')
 $ready = $false
 for ($attempt=0; $attempt -lt 40; $attempt++) {
  Start-Sleep -Milliseconds 500
  if ($dbProcess.HasExited) {throw 'MySQL se detuvo. Revisar .runtime/mysql-error.log.'}
  if (Get-NetTCPConnection -LocalPort 3308 -State Listen -ErrorAction SilentlyContinue) {$ready=$true;break}
 }
 if (-not $ready) {throw 'MySQL no respondió a tiempo.'}
}
& $phpExe (Join-Path $runtimeRoot 'provision.php')
if ($LASTEXITCODE -ne 0) {throw 'Error al preparar las credenciales locales.'}
& $phpExe artisan migrate --seed --force --no-interaction
if ($LASTEXITCODE -ne 0) {throw 'Error de migración.'}
$webListener = Get-NetTCPConnection -LocalPort 8088 -State Listen -ErrorAction SilentlyContinue
if ($webListener) {
 $webProcess = Get-CimInstance Win32_Process -Filter ("ProcessId=" + ($webListener | Select-Object -First 1).OwningProcess)
 if ($webProcess.ExecutablePath -ne $phpExe -or $webProcess.CommandLine -notlike '*127.0.0.1:8088*') {throw 'El puerto 8088 está ocupado por otro servicio.'}
} else {
 $webProcess = Start-Process -FilePath $phpExe -ArgumentList '-S 127.0.0.1:8088 -t public .runtime/router.php' -WorkingDirectory $projectRoot -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $runtimeRoot 'web.log') -RedirectStandardError (Join-Path $runtimeRoot 'web-error.log')
 $webProcess.Id | Set-Content -LiteralPath (Join-Path $runtimeRoot 'web.pid')
}
Write-Output 'Gestión Fono disponible en http://127.0.0.1:8088'

