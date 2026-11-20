<?php

use App\Models\AuditoriaLog;
use App\Models\ReciboCobro;
use App\Models\Usuario;
use App\Services\ReceiptAttachmentService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (DB::getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'gestion_fono_validation') {
    throw new RuntimeException('Solo MySQL QA aislado.');
}
config(['filesystems.disks.documents.root' => base_path('.runtime/qa-documents')]);
if (($argv[1] ?? '') === 'worker') {
    Auth::onceUsingId((int) $argv[2]);
    $barrier = $argv[6];
    file_put_contents($barrier.'.'.$argv[7].'.ready', '1');
    $deadline = microtime(true) + 15;
    while (! file_exists($barrier)) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('Timeout de barrera QA');
        }
        usleep(10000);
    }
    try {
        $media = app(ReceiptAttachmentService::class)->attach((int) $argv[3], new UploadedFile($argv[4], basename($argv[4]), null, null, true), $argv[5]);
        echo json_encode(['status' => 'accepted', 'media' => $media->id]);
    } catch (ValidationException $error) {
        echo json_encode(['status' => 'rejected']);
    }
    exit;
}
$user = Usuario::where('usu_email', 'qa@example.test')->firstOrFail();
$task = ReciboCobro::whereHas('cob', fn ($q) => $q->where('cob_op_numero', 'TAREA-RECIBO-UI'))->firstOrFail();
$files = [base_path('.runtime/qa-fixtures/recibo-qa.docx'), base_path('.runtime/qa-fixtures/planilla-qa.png')];
foreach ($files as $path) {
    if (! is_file($path)) {
        throw new RuntimeException('Falta fixture QA');
    }
}
$results = [];
foreach (['same_file', 'different_file'] as $scenario) {
    $token = (string) Str::uuid();
    $barrier = base_path('.runtime/receipt-attachment-race-'.Str::uuid());
    $before = [$task->media()->count(), AuditoriaLog::count()];
    $processes = [];
    DB::beginTransaction();
    ReciboCobro::whereKey($task->rec_id)->lockForUpdate()->firstOrFail();
    try {
        foreach ([0, 1] as $index) {
            $file = $scenario === 'same_file' ? $files[0] : $files[$index];
            $process = proc_open([PHP_BINARY, __FILE__, 'worker', (string) $user->usu_id, (string) $task->rec_id, $file, $token, $barrier, (string) $index], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
            if (! is_resource($process)) {
                throw new RuntimeException('No se pudo iniciar worker');
            }
            fclose($pipes[0]);
            $processes[] = [$process, $pipes];
        }
        $deadline = microtime(true) + 15;
        while (count(glob($barrier.'.*.ready')) !== 2) {
            if (microtime(true) > $deadline) {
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
        $expected = $scenario === 'same_file' ? ['accepted', 'accepted'] : ['accepted', 'rejected'];
        if ($statuses !== $expected || $task->media()->count() !== $before[0] + 1 || AuditoriaLog::count() !== $before[1] + 1 || ($scenario === 'same_file' && $out[0]['media'] !== $out[1]['media'])) {
            throw new RuntimeException('Archivo o auditoría duplicados en concurrencia.');
        }
        $results[] = ['scenario' => $scenario, 'statuses' => $statuses, 'new_originals' => 1, 'audits' => 1];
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
