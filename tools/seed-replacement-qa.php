<?php

require __DIR__.'/seed-invoice-qa.php';
use App\Models\Factura;
use App\Models\Paciente;
use App\Services\InvoiceService;
use Illuminate\Support\Str;

$patient = Paciente::where('pac_dni', '90000021')->firstOrFail();
$invoices = [];
foreach ([9301, 9302] as $number) {
    $row = Factura::where('fac_tipo', 'FC')->where('fac_punto_venta', '00001')->where('fac_numero', str_pad((string) $number, 8, '0', STR_PAD_LEFT))->first();
    if (! $row) {
        $row = app(InvoiceService::class)->register(['institutional' => false, 'patient_id' => (string) $patient->pac_id, 'clinic_id' => (string) $patient->pac_cli_id, 'coverage_id' => (string) $patient->pac_os_id, 'point' => '1', 'number' => (string) $number, 'issued_on' => '2026-11-18', 'period' => '2026-11', 'sessions' => '8', 'unit_value' => '1000', 'amount' => $number === 9301 ? '8000' : '7999.99', 'percentage' => '100', 'description' => 'Prestaciones ficticias para reemplazo QA'], (string) Str::uuid());
    }
    $invoices[] = $row;
}
$source = $invoices[0];
if (! $source->notaCredito()->exists()) {
    app(InvoiceService::class)->credit($source->fac_id, ['point' => '1', 'number' => '9301', 'issued_on' => '2026-11-19', 'description' => 'Anulación total ficticia QA'], (string) Str::uuid());
}
echo 'Origen: '.$source->fac_id.' (FC 00001-00009301); nueva: '.$invoices[1]->fac_id.' (FC 00001-00009302).'.PHP_EOL;
