<?php

namespace App\Http\Controllers;

use App\Services\CommissionReportService;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;

class CommissionReportPdfController
{
    public function __invoke(Request $request)
    {
        $snapshot = app(CommissionReportService::class)->snapshot($request->query());
        $generated = now(config('consultorio.timezone'));
        $pdf = new Dompdf(new Options([
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
            'defaultFont' => 'DejaVu Sans',
        ]));
        $pdf->loadHtml(view('reports.commissions', compact('snapshot', 'generated'))->render(), 'UTF-8');
        $pdf->setPaper('A4', 'landscape');
        $pdf->render();
        $canvas = $pdf->getCanvas();
        $font = $pdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $canvas->page_text($canvas->get_width() - 140, $canvas->get_height() - 25, 'Página {PAGE_NUM} de {PAGE_COUNT}', $font, 8, [0.35, 0.4, 0.45]);

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="auditoria-comisiones-'.$generated->format('Y-m-d').'.pdf"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
