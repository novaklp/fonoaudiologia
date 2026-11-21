<?php

use App\Models\AuditoriaLog;
use App\Models\Clinica;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\ReciboCobro;
use App\Models\Usuario;
use App\Services\CollectionService;
use App\Services\InvoiceService;
use App\Services\ReceiptTrackingService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (DB::getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'gestion_fono_validation') {
    throw new RuntimeException('Solo MySQL gestion_fono_validation.');
}

if (($argv[1] ?? '') === 'worker') {
    Auth::onceUsingId((int) $argv[2]);
    $barrier = $argv[6];
    file_put_contents($barrier.'.'.$argv[7].'.ready', '1');
    $limit = microtime(true) + 15;
    while (! file_exists($barrier)) {
        if (microtime(true) > $limit) {
            throw new RuntimeException('Timeout de barrera QA');
        }
        usleep(10000);
    }
    try {
        $event = app(ReceiptTrackingService::class)->record((int) $argv[3], ['state' => 'enviado', 'date' => '2026-01-24T10:30', 'channel' => 'email', 'destination' => 'recibos@example.test', 'notes' => $argv[8]], $argv[4], $argv[5]);
        echo json_encode(['status' => 'accepted', 'event' => $event->rce_id]);
    } catch (ValidationException) {
        echo json_encode(['status' => 'rejected']);
    }
    exit;
}

$user = Usuario::where('usu_email', 'qa@example.test')->firstOrFail();
Auth::onceUsingId($user->usu_id);
$coverage = ObraSocial::firstOrCreate(['os_nombre' => 'Seguimiento concurrente QA'], ['os_requiere_recibo' => true, 'os_plazo_recibo_horas' => 48, 'os_porcentaje_facturacion' => '100', 'os_recibo_canal' => 'email', 'os_recibo_destino' => 'recibos@example.test']);
$clinic = Clinica::firstOrCreate(['cli_nombre' => 'Seguimiento concurrente QA'], ['cli_porcentaje_comision' => '0', 'cli_es_propio' => true]);
$patient = Paciente::firstOrCreate(['pac_dni' => '99550026'], ['pac_codigo' => 'CON-REC-QA', 'pac_nombre_completo' => 'Paciente concurrente ficticio', 'pac_cli_id' => $clinic->cli_id, 'pac_os_id' => $coverage->os_id, 'pac_estado' => 'activo']);
$results = [];
foreach (['same_request', 'different_token', 'different_input'] as $scenario) {
    $invoice = app(InvoiceService::class)->register(['institutional' => false, 'patient_id' => $patient->pac_id, 'clinic_id' => $clinic->cli_id, 'coverage_id' => $coverage->os_id, 'point' => '99999', 'number' => (string) (10000000 + DB::table('facturas')->max('fac_id')), 'issued_on' => '2026-01-20', 'period' => '2026-01', 'sessions' => '1', 'unit_value' => '100.30', 'amount' => '100.30', 'percentage' => '100', 'description' => 'Concurrencia ficticia recibos'], (string) Str::uuid());
    $bank = app(CollectionService::class)->register(['coverage_id' => $coverage->os_id, 'bank' => 'Banco QA', 'accredited_at' => '2026-01-23T14:30', 'op' => 'RCE-RACE-'.Str::uuid(), 'gross' => '100.30', 'withheld' => '10.30', 'net' => '90'], (string) Str::uuid());
    app(CollectionService::class)->allocate($bank->cob_id, [['invoice_id' => $invoice->fac_id]], (string) Str::uuid());
    $task = ReciboCobro::where('rec_fac_id', $invoice->fac_id)->firstOrFail();
    $version = ReceiptTrackingService::version($task);
    $token = (string) Str::uuid();
    $barrier = base_path('.runtime/receipt-tracking-race-'.Str::uuid());
    $audits = AuditoriaLog::where('aud_accion', 'seguimiento_recibo')->count();
    $processes = [];
    DB::beginTransaction();
    ReciboCobro::whereKey($task->rec_id)->lockForUpdate()->firstOrFail();
    try {
        foreach ([0, 1] as $index) {
            $requestToken = $scenario === 'different_token' && $index === 1 ? (string) Str::uuid() : $token;
            $notes = $scenario === 'different_input' && $index === 1 ? 'Otro envío QA' : 'Envío QA';
            $process = proc_open([PHP_BINARY, __FILE__, 'worker', (string) $user->usu_id, (string) $task->rec_id, $version, $requestToken, $barrier, (string) $index, $notes], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
            if (! is_resource($process)) {
                throw new RuntimeException('No se pudo iniciar worker');
            }
            fclose($pipes[0]);
            $processes[] = [$process, $pipes];
        }
        $limit = microtime(true) + 15;
        while (count(glob($barrier.'.*.ready')) !== 2) {
            if (microtime(true) > $limit) {
                throw new RuntimeException('Workers no preparados');
            }
            usleep(10000);
        }
        file_put_contents($barrier, '1');
        usleep(200000);
        DB::commit();
        $out = [];
        foreach ($processes as [$process, $pipes]) {
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            if (proc_close($process) !== 0) {
                throw new RuntimeException($stderr);
            }
            $out[] = json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
        }
        $statuses = array_column($out, 'status');
        sort($statuses);
        $expected = $scenario === 'same_request' ? ['accepted', 'accepted'] : ['accepted', 'rejected'];
        if ($statuses !== $expected || $task->eventos()->count() !== 1 || AuditoriaLog::where('aud_accion', 'seguimiento_recibo')->count() !== $audits + 1
            || ($scenario === 'same_request' && $out[0]['event'] !== $out[1]['event'])) {
            throw new RuntimeException('Historial o auditoría duplicados en concurrencia.');
        }
        $results[] = ['scenario' => $scenario, 'statuses' => $statuses, 'events' => 1, 'audits' => 1];
    } finally {
        if (DB::transactionLevel()) {
            DB::rollBack();
        }
        foreach (glob($barrier.'*') as $path) {
            unlink($path);
        }
    }
}
echo json_encode($results, JSON_PRETTY_PRINT).PHP_EOL;
