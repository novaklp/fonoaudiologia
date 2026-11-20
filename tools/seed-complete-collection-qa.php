<?php

use App\Models\CobroBancario;
use App\Models\Paciente;
use App\Models\Usuario;
use App\Services\CollectionService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (DB::connection()->getDatabaseName() !== 'gestion_fono_validation') {
    throw new RuntimeException('Solo QA aislado.');
}
Auth::onceUsingId(Usuario::where('usu_email', 'qa@example.test')->firstOrFail()->usu_id);
$patient = Paciente::where('pac_dni', '90000021')->firstOrFail();
foreach (['100000' => ['90000', '10000'], '50000' => ['45000', '5000']] as $gross => [$net, $withheld]) {
    $op = 'COMPLETA-QA-'.$gross;
    $row = CobroBancario::where('cob_op_numero', $op)->first();
    if (! $row) {
        $row = app(CollectionService::class)->register(['coverage_id' => (string) $patient->pac_os_id, 'bank' => 'Banco ficticio facturas completas', 'accredited_at' => CarbonImmutable::now(config('consultorio.timezone'))->subHours(2)->format('Y-m-d\TH:i'), 'op' => $op, 'gross' => (string) $gross, 'net' => $net, 'withheld' => $withheld], (string) Str::uuid());
    }
    echo $row->cob_id.' · '.$op.PHP_EOL;
}
