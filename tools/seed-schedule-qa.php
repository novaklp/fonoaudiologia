<?php

use App\Models\Clinica;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\Usuario;
use App\Services\AuthorizationService;
use App\Services\PatientService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.connections.mysql.database') !== 'gestion_fono_validation') {
    throw new RuntimeException('Solo base de validación.');
}
Auth::login(Usuario::where('usu_email', 'qa@example.test')->firstOrFail());
$clinic = Clinica::where('cli_nombre', 'Senderos')->firstOrFail();
$coverage = ObraSocial::where('os_nombre', 'Cobertura ficticia QA')->firstOrFail();
foreach ([1, 2] as $i) {
    $patient = Paciente::where('pac_dni', (string) (90000010 + $i))->first();
    if (! $patient) {
        $patient = app(PatientService::class)->save(null, ['name' => 'Paciente agenda QA '.$i, 'dni' => (string) (90000010 + $i), 'clinic_id' => $clinic->cli_id, 'coverage_id' => $coverage->os_id, 'status' => 'activo']);
    }
    $auth = $patient->autorizaciones()->where('aut_numero', 'AGENDA-QA-'.$i)->first();
    if (! $auth) {
        $auth = app(AuthorizationService::class)->save($patient->pac_id, null, ['number' => 'AGENDA-QA-'.$i, 'coverage_id' => $coverage->os_id, 'from' => '2026-01-01', 'to' => '2026-12-31', 'service' => 'Fonoaudiología QA', 'sessions' => 2, 'unit' => 'semana', 'confirm' => true]);
    }
    echo 'Paciente QA '.$i.': '.$patient->pac_id.'; autorización '.$auth->aut_id.PHP_EOL;
}
