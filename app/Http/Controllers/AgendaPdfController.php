<?php

namespace App\Http\Controllers;

use App\Models\Clinica;
use App\Models\HorarioPaciente;
use App\Services\AgendaEventService;
use App\Services\WeeklyScheduleRules;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class AgendaPdfController
{
    public function __invoke(Request $request)
    {
        Gate::authorize('viewAny', HorarioPaciente::class);

        $data = Validator::make($request->query(), [
            'view' => 'nullable|in:day,week',
            'date' => 'nullable|date_format:Y-m-d',
            'clinic' => 'nullable|integer|exists:clinicas,cli_id',
        ], [
            'view.in' => 'El modo de agenda solicitado no es válido.',
            'date.date_format' => 'La fecha debe tener formato AAAA-MM-DD.',
            'clinic.exists' => 'La sede seleccionada no existe.',
        ])->validate();

        $tz = config('consultorio.timezone');
        $viewMode = $data['view'] ?? 'day';
        $anchor = isset($data['date'])
            ? CarbonImmutable::parse($data['date'], $tz)
            : CarbonImmutable::now($tz);
        $clinicId = isset($data['clinic']) ? (int) $data['clinic'] : null;
        $clinicName = $clinicId ? Clinica::find($clinicId)?->cli_nombre : 'Todas las sedes';

        $service = app(AgendaEventService::class);
        $weekStart = $anchor->startOfWeek(1);
        $days = $viewMode === 'week'
            ? $service->weekDays($weekStart, $clinicId)
            : [[
                'name' => WeeklyScheduleRules::DAYS[$anchor->dayOfWeekIso] ?? '',
                'date' => $anchor,
                'entries' => $service->dayEntries($anchor, $clinicId),
            ]];

        $generated = now($tz);
        $pdf = new Dompdf(new Options([
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
            'defaultFont' => 'DejaVu Sans',
        ]));
        $pdf->loadHtml(view('pdf.agenda', [
            'viewMode' => $viewMode,
            'anchor' => $anchor,
            'weekStart' => $weekStart,
            'clinicName' => $clinicName,
            'days' => $days,
            'generated' => $generated,
        ])->render(), 'UTF-8');
        $pdf->setPaper('A4', $viewMode === 'week' ? 'landscape' : 'portrait');
        $pdf->render();
        $canvas = $pdf->getCanvas();
        $font = $pdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $canvas->page_text($canvas->get_width() - 140, $canvas->get_height() - 25, 'Página {PAGE_NUM} de {PAGE_COUNT}', $font, 8, [0.35, 0.4, 0.45]);

        $filename = $viewMode === 'week'
            ? 'agenda-semanal-'.$weekStart->format('Y-m-d').'.pdf'
            : 'agenda-diaria-'.$anchor->format('Y-m-d').'.pdf';

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
