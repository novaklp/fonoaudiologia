<?php

use App\Models\Clinica;
use App\Models\ObraSocial;
use Dompdf\Dompdf;

// Reuses the guarded fixture generator; it refuses any database except QA.
require __DIR__.'/seed-document-qa.php';
$pdf = new Dompdf;
$pdf->loadHtml('<html><meta charset="UTF-8"><body style="font-family:DejaVu Sans"><h1>COMPROBANTE FICTICIO QA</h1><p>No tiene validez fiscal.</p><p>Factura C 00001-00000901. Prestaciones noviembre 2026.</p><p>8 sesiones. Importe registrado: 7777,77.</p></body></html>');
$pdf->render();
file_put_contents(base_path('.runtime/qa-fixtures/comprobante-qa.pdf'), $pdf->output());
echo 'Sede: '.Clinica::where('cli_nombre', 'Senderos')->value('cli_id').'; cobertura: '.ObraSocial::where('os_nombre', 'Cobertura ficticia QA')->value('os_id').PHP_EOL;
