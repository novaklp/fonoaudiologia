<?php

use App\Models\Clinica;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\Usuario;
use App\Services\AuthorizationService;
use App\Services\PatientService;
use Dompdf\Dompdf;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.default') !== 'mysql' || config('database.connections.mysql.database') !== 'gestion_fono_validation') {
    throw new RuntimeException('Solo base de validación.');
}
Auth::login(Usuario::where('usu_email', 'qa@example.test')->firstOrFail());
$clinic = Clinica::where('cli_nombre', 'Senderos')->firstOrFail();
$coverage = ObraSocial::where('os_nombre', 'Cobertura ficticia QA')->firstOrFail();
foreach ([1, 2] as $i) {
    $patient = Paciente::where('pac_dni', (string) (90000020 + $i))->first();
    if (! $patient) {
        $patient = app(PatientService::class)->save(null, ['name' => 'Paciente archivos QA '.$i, 'dni' => (string) (90000020 + $i), 'clinic_id' => $clinic->cli_id, 'coverage_id' => $coverage->os_id, 'status' => 'activo']);
    }
    $auth = $patient->autorizaciones()->where('aut_numero', 'ARCHIVO-QA-'.$i)->first();
    if (! $auth) {
        $auth = app(AuthorizationService::class)->save($patient->pac_id, null, ['number' => 'ARCHIVO-QA-'.$i, 'coverage_id' => $coverage->os_id, 'from' => '2026-01-01', 'to' => '2026-12-31', 'service' => 'Fonoaudiología QA', 'sessions' => 2, 'unit' => 'semana', 'confirm' => true]);
    }
    echo 'Paciente QA '.$i.': '.$patient->pac_id.'; autorización '.$auth->aut_id.PHP_EOL;
}
Usuario::firstOrCreate(['usu_email' => 'prof-documentos@example.test'], ['usu_nombre' => 'Profesional documentos QA', 'usu_password' => 'VerificacionLocal123!', 'usu_rol' => 'profesional', 'usu_activo' => true]);
$folder = base_path('.runtime/qa-fixtures');
if (! is_dir($folder)) {
    mkdir($folder, 0777, true);
}
$pdf = new Dompdf;
$pdf->loadHtml('<html><meta charset="UTF-8"><body style="font-family:DejaVu Sans"><h1>Autorización de prueba QA</h1><p>Archivo ficticio para verificar el visor privado.</p><p>Paciente archivos QA 1 · Año 2026</p><p>Dos sesiones semanales. Este documento no tiene validez clínica.</p></body></html>');
$pdf->render();
file_put_contents($folder.'/autorizacion-qa.pdf', $pdf->output());
$image = imagecreatetruecolor(900, 600);
$white = imagecolorallocate($image, 255, 255, 255);
$green = imagecolorallocate($image, 37, 79, 71);
imagefill($image, 0, 0, $white);
imagestring($image, 5, 40, 40, 'PLANILLA FICTICIA - QA', $green);
imagestring($image, 4, 40, 95, 'Paciente archivos QA 1 - Periodo 2026-11', $green);
imagerectangle($image, 40, 140, 850, 540, $green);
for ($y = 200; $y < 540; $y += 60) {
    imageline($image, 40, $y, 850, $y, $green);
}imagepng($image,$folder.'/planilla-qa.png');
imagedestroy($image);
file_put_contents($folder.'/falso-qa.pdf','<html>Esto no es un PDF.</html>');
echo 'Fixtures de archivos ficticios preparados en .runtime/qa-fixtures.'.PHP_EOL;
