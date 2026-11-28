<?php

namespace App\Http\Controllers;

use App\Services\MasterWorkbookService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class MasterWorkbookController
{
    public function __invoke(Request $request)
    {
        $snapshot = app(MasterWorkbookService::class)->snapshot($request->query());
        $generated = CarbonImmutable::now(config('consultorio.timezone'));
        $spreadsheet = app(MasterWorkbookService::class)->buildSpreadsheet($snapshot, $generated);

        $stream = fopen('php://temp', 'r+');
        (new Xlsx($spreadsheet))->save($stream);
        rewind($stream);
        $binary = stream_get_contents($stream);
        fclose($stream);
        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="libro-maestro-'.$generated->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
