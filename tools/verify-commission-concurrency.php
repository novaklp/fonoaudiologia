<?php

use App\Models\AuditoriaLog;
use App\Models\Clinica;
use App\Models\ComisionDetalle;
use App\Models\Factura;
use App\Models\LiquidacionClinica;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\Usuario;
use App\Services\CollectionService;
use App\Services\CommissionService;
use App\Services\InvoiceService;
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
    $request = json_decode(file_get_contents($argv[3]), true, 512, JSON_THROW_ON_ERROR);
    $barrier = $argv[4];
    file_put_contents($barrier.'.'.$argv[5].'.ready', '1');
    $limit = microtime(true) + 15;
    while (! file_exists($barrier)) {
        if (microtime(true) > $limit) {
            throw new RuntimeException('Timeout de barrera QA');
        }
        usleep(10000);
    }
    try {
        $settlement = app(CommissionService::class)->register($request['input'], $request['version'], $request['token'], true);
        echo json_encode(['status' => 'accepted', 'id' => $settlement->liq_id]);
    } catch (ValidationException) {
        echo json_encode(['status' => 'rejected']);
    }
    exit;
}
$user = Usuario::where('usu_email', 'qa@example.test')->firstOrFail();
Auth::onceUsingId($user->usu_id);
$clinic = Clinica::firstOrCreate(['cli_nombre' => 'Comisión concurrente ficticia QA'], ['cli_porcentaje_comision' => '25', 'cli_es_propio' => false]);
$coverage = ObraSocial::firstOrCreate(['os_nombre' => 'Comisión concurrente ficticia QA'], ['os_requiere_recibo' => false, 'os_porcentaje_facturacion' => '100']);
$results = [];
foreach (['same_request', 'same_invoice', 'same_patient_period', 'same_bank_net'] as $scenario) {
    $invoices = [];
    $patient = null;
    $two = in_array($scenario, ['same_patient_period', 'same_bank_net'], true);
    for ($index = 0; $index < ($two ? 2 : 1); $index++) {
        if (! $patient || $scenario !== 'same_patient_period') {
            $seq = (int) Paciente::max('pac_id') + 1;
            $patient = Paciente::create(['pac_codigo' => 'COM-CON-'.$seq, 'pac_dni' => (string) (99800000 + $seq), 'pac_nombre_completo' => 'Paciente comisión concurrente QA '.$seq, 'pac_cli_id' => $clinic->cli_id, 'pac_os_id' => $coverage->os_id, 'pac_estado' => 'activo']);
        }
        $invoices[] = app(InvoiceService::class)->register(['institutional' => false, 'patient_id' => $patient->pac_id, 'clinic_id' => $clinic->cli_id, 'coverage_id' => $coverage->os_id, 'point' => '99997', 'number' => (string) (1000000 + Factura::max('fac_id')), 'issued_on' => '2026-01-20', 'period' => '2026-01', 'sessions' => '1', 'unit_value' => '100.30', 'amount' => '100.30', 'percentage' => '100', 'description' => 'Factura ficticia concurrencia comisión'], (string) Str::uuid());
    }
    $bank = app(CollectionService::class)->register(['coverage_id' => $coverage->os_id, 'bank' => 'Banco QA', 'accredited_at' => '2026-01-23T14:30', 'op' => 'COM-CON-'.Str::uuid(), 'gross' => $two ? '200.60' : '100.30', 'withheld' => $two ? '20.60' : '10.30', 'net' => $two ? '180.00' : '90.00'], (string) Str::uuid());
    app(CollectionService::class)->allocate($bank->cob_id, array_map(fn ($invoice) => ['invoice_id' => $invoice->fac_id], $invoices), (string) Str::uuid());
    $token = (string) Str::uuid();
    $barrier = base_path('.runtime/commission-race-'.Str::uuid());
    foreach ([0, 1] as $index) {
        $input = ['clinic_id' => $clinic->cli_id, 'date' => '2026-01-25', 'reference' => 'Concurrencia ficticia', 'notes' => '', 'items' => [['invoice_id' => $invoices[$two ? $index : 0]->fac_id, 'net_base' => $scenario === 'same_bank_net' ? '100.00' : '90.00', 'amount' => '22.50']]];
        $preview = app(CommissionService::class)->preview($input);
        file_put_contents($barrier.'.'.$index.'.json', json_encode(['input' => $input, 'version' => $preview['version'], 'token' => $scenario === 'same_request' ? $token : (string) Str::uuid()], JSON_THROW_ON_ERROR));
    }
    $before = [LiquidacionClinica::count(), ComisionDetalle::count(), AuditoriaLog::count()];
    $processes = [];
    DB::beginTransaction();
    DB::table('configuraciones')->where('cfg_clave', 'cobros_mutex')->lockForUpdate()->first();
    try {
        foreach ([0, 1] as $index) {
            $process = proc_open([PHP_BINARY, __FILE__, 'worker', (string) $user->usu_id, $barrier.'.'.$index.'.json', $barrier, (string) $index], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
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
        if ($statuses !== $expected || [LiquidacionClinica::count(), ComisionDetalle::count(), AuditoriaLog::count()] !== [$before[0] + 1, $before[1] + 1, $before[2] + 2]
            || ($scenario === 'same_request' && $out[0]['id'] !== $out[1]['id'])) {
            throw new RuntimeException('Rendición, detalle o auditoría duplicados.');
        }
        $results[] = ['scenario' => $scenario, 'statuses' => $statuses, 'settlements' => 1, 'commissions' => 1, 'audits' => 2];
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
