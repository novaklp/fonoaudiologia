<?php

// Non-destructive QA fixtures; run only with DB_DATABASE=gestion_fono_validation.
use App\Models\AuditoriaLog;
use App\Models\Clinica;
use App\Models\CobroImputacion;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\ReciboCobro;
use App\Models\Usuario;
use App\Services\CollectionService;
use App\Services\InvoiceService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (DB::connection()->getDatabaseName() !== 'gestion_fono_validation' || DB::getDriverName() !== 'mysql') {
    throw new RuntimeException('Solo MySQL QA aislado.');
}
if (($argv[1] ?? '') === 'worker') {
    Auth::onceUsingId((int) $argv[2]);
    $barrier = $argv[6];
    file_put_contents($barrier.'.'.$argv[7].'.ready', '1');
    $deadline = microtime(true) + 15;
    while (! file_exists($barrier)) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('Timeout de barrera');
        }usleep(10000);
    }
    try {
        app(CollectionService::class)->allocate((int) $argv[3], [['invoice_id' => (int) $argv[4], 'amount' => '60']], $argv[5]);
        echo json_encode(['status' => 'accepted']);
    } catch (ValidationException $e) {
        echo json_encode(['status' => 'rejected', 'fields' => array_keys($e->errors())]);
    }exit;
}
$requiresReceipt = in_array('--receipts', $argv, true);
$expectedAudits = $requiresReceipt ? 4 : 3;
$suffix = substr((string) Str::uuid(), 0, 8);
$user = Usuario::create(['usu_nombre' => 'Concurrencia cobros QA', 'usu_email' => 'race-cobros-'.$suffix.'@example.test', 'usu_password' => 'ConcurrenciaQA123!', 'usu_rol' => 'admin', 'usu_activo' => true]);
Auth::onceUsingId($user->usu_id);
$os = ObraSocial::create(['os_nombre' => 'Cobertura concurrencia cobros QA '.$suffix, 'os_requiere_recibo' => $requiresReceipt, 'os_plazo_recibo_horas' => $requiresReceipt ? 48 : null, 'os_porcentaje_facturacion' => '100']);
$clinic = Clinica::create(['cli_nombre' => 'Sede concurrencia cobros QA '.$suffix, 'cli_porcentaje_comision' => '25', 'cli_es_propio' => false]);
$patient = Paciente::create(['pac_codigo' => 'RACE-COB-'.$suffix, 'pac_nombre_completo' => 'Paciente ficticio concurrencia cobros QA', 'pac_dni' => (string) random_int(94000000, 94999999), 'pac_cli_id' => $clinic->cli_id, 'pac_os_id' => $os->os_id, 'pac_estado' => 'activo']);
$point = (string) random_int(10000, 99999);
$number = 0;
$invoice = function () use ($patient, $point, &$number) {
    return app(InvoiceService::class)->register(['institutional' => false, 'patient_id' => $patient->pac_id, 'clinic_id' => $patient->pac_cli_id, 'coverage_id' => $patient->pac_os_id, 'point' => $point, 'number' => (string) ++$number, 'issued_on' => '2026-01-20', 'period' => '2026-01', 'sessions' => '1', 'unit_value' => '60', 'amount' => '60', 'percentage' => '100', 'description' => 'Concurrencia ficticia de cobros'], (string) Str::uuid());
};
$bank = function () use ($os) {
    return app(CollectionService::class)->register(['coverage_id' => (string) $os->os_id, 'bank' => 'Banco ficticio concurrencia', 'accredited_at' => '2026-01-22T14:30', 'op' => 'RACE-'.Str::uuid(), 'gross' => '100', 'withheld' => '10', 'net' => '90'], (string) Str::uuid());
};
$results = [];
foreach (['same_bank', 'same_invoice'] as $scenario) {
    $firstInvoice = $invoice();
    $secondInvoice = $scenario === 'same_bank' ? $invoice() : $firstInvoice;
    $firstBank = $bank();
    $secondBank = $scenario === 'same_bank' ? $firstBank : $bank();
    $before = AuditoriaLog::count();
    $barrier = base_path('.runtime/collection-race-'.Str::uuid());
    $processes = [];
    DB::beginTransaction();
    DB::table('configuraciones')->where('cfg_clave', 'cobros_mutex')->lockForUpdate()->first();
    try {
        foreach ([[$firstBank, $firstInvoice], [$secondBank, $secondInvoice]] as $index => [$b,$f]) {
            $process = proc_open([PHP_BINARY, __FILE__, 'worker', (string) $user->usu_id, (string) $b->cob_id, (string) $f->fac_id, (string) Str::uuid(), $barrier, (string) $index], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
            if (! is_resource($process)) {
                throw new RuntimeException('No se pudo iniciar worker');
            }fclose($pipes[0]);
            $processes[] = [$process, $pipes];
        }
        $deadline = microtime(true) + 15;
        while (count(glob($barrier.'.*.ready')) !== 2) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException('Workers no preparados');
            }usleep(10000);
        }
        file_put_contents($barrier, '1');
        usleep(200000);
        DB::commit();
        $out = [];
        foreach ($processes as [$process,$pipes]) {
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $exit = proc_close($process);
            if ($exit !== 0) {
                throw new RuntimeException($stderr);
            }$out[] = json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
        }
        $statuses = array_column($out, 'status');
        sort($statuses);
        if ($statuses !== ['accepted', 'rejected']) {
            throw new RuntimeException('Concurrencia incorrecta: '.json_encode($out));
        }
        $rows = CobroImputacion::whereIn('imp_cob_id', [$firstBank->cob_id, $secondBank->cob_id])->get();
        if ($rows->count() !== 1 || $rows->first()->imp_monto_asignado !== '60.00' || AuditoriaLog::count() - $before !== $expectedAudits) {
            throw new RuntimeException('Saldos o auditoría inconsistentes');
        }
        $tasks = ReciboCobro::whereIn('rec_cob_id', [$firstBank->cob_id, $secondBank->cob_id])->count();
        if ($tasks !== ($requiresReceipt ? 1 : 0)) {
            throw new RuntimeException('Cantidad de tareas de recibo inconsistente.');
        }
        $results[] = ['tasks' => $tasks, 'scenario' => $scenario, 'statuses' => $statuses, 'allocations' => 1, 'allocated' => '60.00', 'audits' => $expectedAudits];
    } finally {
        if (DB::transactionLevel()) {
            DB::rollBack();
        }foreach (glob($barrier.'*') as $file) {
            unlink($file);
        }
    }
}
echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
