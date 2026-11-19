$ErrorActionPreference='Stop'
$runtimeRoot=Join-Path $PSScriptRoot '.runtime'
foreach($service in @(@{Name='web';Exe=(Join-Path $runtimeRoot 'php\php.exe')},@{Name='mysql';Exe=(Join-Path $runtimeRoot 'mysql-8.4.13-winx64\bin\mysqld.exe')})){
 $pidFile=Join-Path $runtimeRoot ($service.Name+'.pid')
 if(Test-Path -LiteralPath $pidFile){
  $serviceId=[int](Get-Content -LiteralPath $pidFile)
  $serviceProcess=Get-Process -Id $serviceId -ErrorAction SilentlyContinue
  if($serviceProcess -and $serviceProcess.Path -eq $service.Exe){
   if($service.Name -eq 'mysql'){& (Join-Path $runtimeRoot 'php\php.exe') (Join-Path $runtimeRoot 'shutdown.php')}else{Stop-Process -Id $serviceId}
  }
 }
}
Write-Output 'Servicios del proyecto detenidos.'

