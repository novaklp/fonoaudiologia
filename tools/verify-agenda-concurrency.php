<?php

use App\Models\Clinica;
use App\Models\HorarioPaciente;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\Usuario;
use App\Services\AgendaLock;
use App\Services\ScheduleService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.connections.mysql.database') !== 'gestion_fono_validation') {
    throw new RuntimeException('Exclusivo para gestion_fono_validation.');
}
if (($argv[1] ?? '') === 'worker') {
    Auth::loginUsingId((int) $argv[3]);
    echo 'READY'.PHP_EOL;
    fflush(STDOUT);
    try {
        app(ScheduleService::class)->save((int) $argv[2], null, ['day' => 1, 'start' => '10:00', 'duration' => 45, 'from' => '2040-01-01', 'to' => '2040-12-31', 'clinic_id' => (int) $argv[4], 'status' => 'activo', 'notes' => 'Concurrencia QA']);
        echo 'SAVED'.PHP_EOL;
    } catch (ValidationException $error) {
        echo array_key_exists('start', $error->errors()) ? 'CONFLICT'.PHP_EOL : 'INVALID'.PHP_EOL;
    }
    exit;
}
if (HorarioPaciente::where('hor_estado', 'activo')->whereYear('hor_desde', 2040)->exists()) {
    throw new RuntimeException('Requiere la base de validación recién preparada, sin agenda QA 2040 previa.');
}
$user = Usuario::create(['usu_nombre' => 'Concurrencia QA', 'usu_email' => 'race-'.bin2hex(random_bytes(5)).'@example.test', 'usu_password' => 'PruebaConcurrente123!', 'usu_rol' => 'admin', 'usu_activo' => true]);
$clinic = Clinica::firstOrCreate(['cli_nombre' => 'Sede concurrencia QA'], ['cli_porcentaje_comision' => '0', 'cli_es_propio' => true]);
$coverage = ObraSocial::firstOrCreate(['os_nombre' => 'Cobertura concurrencia QA'], ['os_requiere_recibo' => false, 'os_porcentaje_facturacion' => '100']);
$patients = [];
foreach ([1, 2] as $i) {
    $patients[] = Paciente::create(['pac_codigo' => 'RACE-'.bin2hex(random_bytes(4)), 'pac_nombre_completo' => 'Paciente concurrencia QA '.$i, 'pac_dni' => (string) random_int(91000000, 91999999), 'pac_cli_id' => $clinic->cli_id, 'pac_os_id' => $coverage->os_id, 'pac_estado' => 'activo']);
}
$processes = [];
DB::beginTransaction();
try {
    AgendaLock::acquire();
    foreach ($patients as $patient) {
        $pipes = [];
        $process = proc_open([PHP_BINARY, __FILE__, 'worker', (string) $patient->pac_id, (string) $user->usu_id, (string) $clinic->cli_id], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), null, ['bypass_shell' => true]);
        if (! is_resource($process)) {
            throw new RuntimeException('No se pudo iniciar el proceso QA.');
        }
        fclose($pipes[0]);
        stream_set_timeout($pipes[1], 15);
        $processes[] = [$process, $pipes];
        if (trim((string) fgets($pipes[1])) !== 'READY') {
            throw new RuntimeException('El proceso QA no llegó al punto de reserva.');
        }
    }
    DB::commit();
} catch (Throwable $error) {
    DB::rollBack();
    throw $error;
}
$results = [];
foreach ($processes as [$process,$pipes]) {
    $results[] = trim((string) fgets($pipes[1]));
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
}
sort($results);
$ids = array_map(fn ($patient) => $patient->pac_id, $patients);
$saved = HorarioPaciente::whereIn('hor_pac_id', $ids)->count();
$audits = DB::table('auditoria_logs')->where('aud_entidad', 'horarios_paciente')->whereIn('aud_entidad_id', HorarioPaciente::whereIn('hor_pac_id', $ids)->pluck('hor_id'))->count();
if ($results !== ['CONFLICT', 'SAVED'] || $saved !== 1 || $audits !== 1) {
    throw new RuntimeException('Falló el control concurrente QA: '.json_encode($results));
}
echo 'Concurrencia MySQL verificada: dos procesos, una reserva y una auditoría; segundo proceso rechazado por superposición.'.PHP_EOL;
