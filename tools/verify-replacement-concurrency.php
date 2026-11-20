<?php

use App\Models\Clinica;
use App\Models\Factura;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\Usuario;
use App\Services\InvoiceReplacementService;
use App\Services\InvoiceService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.default') !== 'mysql' || config('database.connections.mysql.database') !== 'gestion_fono_validation') {
    throw new RuntimeException('Exclusivo para gestion_fono_validation.');
}
if (($argv[1] ?? '') === 'worker') {
    Auth::loginUsingId((int) $argv[4]);
    $service = app(InvoiceReplacementService::class);
    $preview = $service->preview((int) $argv[2], (int) $argv[3]);
    echo 'READY'.PHP_EOL;
    fflush(STDOUT);
    try {
        $service->link((int) $argv[2], (int) $argv[3], 'Concurrencia ficticia QA', true, $preview['version']);
        echo 'LINKED'.PHP_EOL;
    } catch (ValidationException $error) {
        echo array_key_exists('target_id', $error->errors()) ? 'CYCLE'.PHP_EOL : 'INVALID'.PHP_EOL;
    }
    exit;
}
$user = Usuario::create(['usu_nombre' => 'Concurrencia reemplazos QA', 'usu_email' => 'reemplazo-race-'.bin2hex(random_bytes(5)).'@example.test', 'usu_password' => 'ConcurrenciaSoloQA123!', 'usu_rol' => 'admin', 'usu_activo' => true]);
Auth::login($user);
$clinic = Clinica::firstOrCreate(['cli_nombre' => 'Sede concurrencia reemplazos QA'], ['cli_porcentaje_comision' => '0', 'cli_es_propio' => true]);
$os = ObraSocial::firstOrCreate(['os_nombre' => 'Cobertura concurrencia reemplazos QA'], ['os_requiere_recibo' => false, 'os_porcentaje_facturacion' => '100']);
$patient = Paciente::create(['pac_codigo' => 'REP-RACE-'.bin2hex(random_bytes(5)), 'pac_nombre_completo' => 'Paciente concurrencia reemplazos QA', 'pac_dni' => (string) random_int(91000000, 91999999), 'pac_cli_id' => $clinic->cli_id, 'pac_os_id' => $os->os_id, 'pac_estado' => 'activo']);
$point = (string) random_int(10000, 99999);
$rows = [];
foreach ([1, 2, 3, 4] as $number) {
    $row = app(InvoiceService::class)->register(['institutional' => false, 'patient_id' => (string) $patient->pac_id, 'clinic_id' => (string) $clinic->cli_id, 'coverage_id' => (string) $os->os_id, 'point' => $point, 'number' => (string) $number, 'issued_on' => '2026-01-20', 'period' => '2026-01', 'sessions' => '1', 'unit_value' => '1', 'amount' => '1', 'percentage' => '100', 'description' => 'Carrera de vínculos ficticios QA'], (string) Str::uuid());
    app(InvoiceService::class)->credit($row->fac_id, ['point' => $point, 'number' => (string) $number, 'issued_on' => '2026-01-21', 'description' => 'NC ficticia QA'], (string) Str::uuid());
    $rows[] = $row->fresh();
}
$link = function ($source, $target) {
    $service = app(InvoiceReplacementService::class);
    $preview = $service->preview($source->fac_id, $target->fac_id);

    return $service->link($source->fac_id, $target->fac_id, 'Preparación de cadena QA', true, $preview['version']);
};
$link($rows[0], $rows[1]);
$link($rows[2], $rows[3]);
// A->B and C->D exist. Concurrent B->C and D->A would close a four-node cycle.
$processes = [];
DB::beginTransaction();
try {
    DB::table('configuraciones')->where('cfg_clave', 'facturas_reemplazo_mutex')->lockForUpdate()->firstOrFail();
    foreach ([[$rows[1], $rows[2]], [$rows[3], $rows[0]]] as [$source,$target]) {
        $pipes = [];
        $process = proc_open([PHP_BINARY, __FILE__, 'worker', (string) $source->fac_id, (string) $target->fac_id, (string) $user->usu_id], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), null, ['bypass_shell' => true]);
        if (! is_resource($process)) {
            throw new RuntimeException('No se pudo crear proceso QA.');
        }
        fclose($pipes[0]);
        stream_set_timeout($pipes[1], 15);
        $processes[] = [$process, $pipes];
        if (trim((string) fgets($pipes[1])) !== 'READY') {
            throw new RuntimeException('Worker QA no llegó al mutex.');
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
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    if ($exit !== 0) {
        throw new RuntimeException('Worker QA falló: '.$errors);
    }
}
sort($results);
$ids = array_map(fn ($row) => $row->fac_id, $rows);
$edges = Factura::whereIn('fac_id', $ids)->whereNotNull('fac_reemplazada_por_id')->count();
$auditCount = DB::table('auditoria_logs')->where('aud_entidad', 'facturas')->whereIn('aud_entidad_id', $ids)->whereIn('aud_accion', ['reemplazo_comprobante', 'antecedente_reemplazado'])->count();
if ($results !== ['CYCLE', 'LINKED'] || $edges !== 3 || $auditCount !== 6) {
    throw new RuntimeException('Concurrencia inválida: '.json_encode([$results, $edges, $auditCount]));
}
echo 'Concurrencia MySQL: dos pares disjuntos simultáneos, un vínculo aceptado y otro rechazado por ciclo; 3 vínculos y 6 eventos consistentes.'.PHP_EOL;
