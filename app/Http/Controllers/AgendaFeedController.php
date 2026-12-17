<?php

namespace App\Http\Controllers;

use App\Models\HorarioPaciente;
use App\Services\AgendaEventService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class AgendaFeedController
{
    public function __invoke(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', HorarioPaciente::class);

        $data = Validator::make($request->query(), [
            'start' => 'required|date',
            'end' => 'required|date|after_or_equal:start',
            'clinic' => 'nullable|integer|exists:clinicas,cli_id',
        ], [
            'start.required' => 'Indicá la fecha de inicio.',
            'end.required' => 'Indicá la fecha de fin.',
            'end.after_or_equal' => 'La fecha final debe ser posterior al inicio.',
            'clinic.exists' => 'La sede seleccionada no existe.',
        ])->validate();

        $tz = config('consultorio.timezone');
        $from = CarbonImmutable::parse($data['start'], $tz)->startOfDay();
        $to = CarbonImmutable::parse($data['end'], $tz)->startOfDay();

        if ($from->diffInDays($to) > 95) {
            $to = $from->addDays(95);
        }

        $clinicId = isset($data['clinic']) ? (int) $data['clinic'] : null;
        $events = app(AgendaEventService::class)->calendarEvents($from, $to, $clinicId);

        return response()->json($events, 200, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
