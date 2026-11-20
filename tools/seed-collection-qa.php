<?php

use App\Models\Factura;
use App\Models\Paciente;
use App\Models\Usuario;
use App\Services\InvoiceService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (DB::connection()->getDatabaseName() !== 'gestion_fono_validation') {
    throw new RuntimeException('Solo QA aislado');
}
$user = Usuario::where('usu_email', 'qa@example.test')->firstOrFail();
Auth::onceUsingId($user->usu_id);
$p = Paciente::where('pac_dni', '90000021')->firstOrFail();
$rows = [];
foreach (['970001' => '100000', '970002' => '50000'] as $number => $amount) {
    $row = Factura::where('fac_tipo', 'FC')->where('fac_punto_venta', '00001')->where('fac_numero', str_pad((string) $number, 8, '0', STR_PAD_LEFT))->first();
    if (! $row) {
        $row = app(InvoiceService::class)->register(['institutional' => false, 'patient_id' => $p->pac_id, 'clinic_id' => $p->pac_cli_id, 'coverage_id' => $p->pac_os_id, 'point' => '1', 'number' => (string) $number, 'issued_on' => '2026-11-18', 'period' => '2026-11', 'sessions' => '1', 'unit_value' => $amount, 'amount' => $amount, 'percentage' => '100', 'description' => 'Prestaciones ficticias de cobros QA'], (string) Str::uuid());
    }
    $rows[] = ['id' => $row->fac_id, 'numero' => $row->identificacion, 'importe' => $row->fac_importe_bruto];
}
echo json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
