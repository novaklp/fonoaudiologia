<?php

use App\Models\CobroBancario;
use App\Models\ObraSocial;
use App\Models\Usuario;
use App\Services\CollectionService;
use App\Services\ReceiptDeadline;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (DB::connection()->getDatabaseName() !== 'gestion_fono_validation') {
    throw new RuntimeException('Solo base QA aislada.');
}
Auth::onceUsingId(Usuario::where('usu_email', 'qa@example.test')->firstOrFail()->usu_id);
$coverage = ObraSocial::firstOrCreate(['os_nombre' => 'Cobertura plazos QA'], ['os_porcentaje_facturacion' => '100']);
$coverage->update(['os_requiere_recibo' => true, 'os_plazo_recibo_horas' => 48]);
foreach (['VIGENTE' => 2, 'TRANSCURRIDO' => 72] as $label => $hours) {
    $row = CobroBancario::where('cob_op_numero', 'PLAZO-QA-'.$label)->first();
    if (! $row) {
        $row = app(CollectionService::class)->register(['coverage_id' => (string) $coverage->os_id, 'bank' => 'Banco ficticio plazos QA', 'accredited_at' => CarbonImmutable::now(config('consultorio.timezone'))->subHours($hours)->format('Y-m-d\TH:i'), 'op' => 'PLAZO-QA-'.$label, 'reference' => '', 'gross' => '100', 'withheld' => '10', 'net' => '90', 'notes' => 'Verificación ficticia de plazo histórico.'], (string) Str::uuid());
    }
    $result = app(ReceiptDeadline::class)->inspect($row);
    echo $row->cob_id.' · '.$label.' · '.$result['deadline']->timezone(config('consultorio.timezone'))->format('d/m/Y H:i').PHP_EOL;
}
