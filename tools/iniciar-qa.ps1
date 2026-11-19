$ErrorActionPreference='Stop'
$projectRoot=Split-Path -Parent $PSScriptRoot
$runtimeRoot=Join-Path $projectRoot '.runtime'
$phpExe=Join-Path $runtimeRoot 'php\php.exe'
if(Get-NetTCPConnection -LocalPort 8090 -State Listen -ErrorAction SilentlyContinue){throw 'El puerto QA 8090 ya está ocupado.'}
Set-Location -LiteralPath $projectRoot
$qaSessions=Join-Path $runtimeRoot 'qa-sessions'
New-Item -ItemType Directory -Force -Path $qaSessions | Out-Null
$env:DB_DATABASE='gestion_fono_validation'
$env:SESSION_COOKIE='gestion_fono_qa_session'
$env:SESSION_FILES=$qaSessions
$env:CACHE_PREFIX='gestion_fono_qa_'
$env:APP_URL='http://127.0.0.1:8090'
$env:DOCUMENTS_ROOT=Join-Path $runtimeRoot 'qa-documents'
$env:DOCUMENT_UPLOADS_ROOT=Join-Path $runtimeRoot 'qa-document-uploads'
try {
 & $phpExe artisan migrate --seed --force
 if($LASTEXITCODE -ne 0){throw 'Error de migración QA'}
 & $phpExe tools/seed-qa.php
 if($LASTEXITCODE -ne 0){throw 'Error de fixtures QA'}
 $qaProcess=Start-Process -FilePath $phpExe -ArgumentList '-S 127.0.0.1:8090 -t public .runtime/router.php' -WorkingDirectory $projectRoot -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $runtimeRoot 'qa-web.log') -RedirectStandardError (Join-Path $runtimeRoot 'qa-web-error.log')
 $qaProcess.Id | Set-Content -LiteralPath (Join-Path $runtimeRoot 'qa-web.pid')
} finally {
 Remove-Item Env:DB_DATABASE,Env:SESSION_COOKIE,Env:SESSION_FILES,Env:CACHE_PREFIX,Env:APP_URL,Env:DOCUMENTS_ROOT,Env:DOCUMENT_UPLOADS_ROOT -ErrorAction SilentlyContinue
}
Write-Output 'QA aislado: http://127.0.0.1:8090'
