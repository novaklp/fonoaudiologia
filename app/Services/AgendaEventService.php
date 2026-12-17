<?php

namespace App\Services;

use App\Models\AgendaEvento;
use App\Models\Autorizacion;
use App\Models\Clinica;
use App\Models\HorarioPaciente;
use App\Models\Paciente;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AgendaEventService
{
    public const TYPES = [
        'asistencia_confirmada' => 'Asistencia confirmada',
        'no_asiste' => 'No asiste',
        'turno_puntual' => 'Turno puntual',
        'descanso' => 'Descanso',
        'nota' => 'Nota operativa',
    ];

    public const TONES = [
        'authorized' => 'OS autorizada',
        'pending_auth' => 'Esperando autorización',
        'confirmed' => 'Asistencia confirmada',
        'absent' => 'No asiste',
        'punctual' => 'Turno puntual',
        'break' => 'Descanso',
    ];

    public function save(?int $id, array $input): AgendaEvento
    {
        return DB::transaction(function () use ($id, $input) {
            AgendaLock::acquire();
            Gate::authorize('create', HorarioPaciente::class);

            $values = array_intersect_key($input, array_flip(['date', 'type', 'schedule_id', 'patient_id', 'clinic_id', 'start', 'duration', 'note']));
            foreach ($values as $key => $value) {
                if (is_string($value)) {
                    $values[$key] = trim($value);
                }
            }
            foreach (['schedule_id', 'patient_id', 'clinic_id', 'start', 'duration', 'note'] as $key) {
                if (($values[$key] ?? null) === '') {
                    $values[$key] = null;
                }
            }

            $base = Validator::make($values, [
                'date' => 'required|date_format:Y-m-d',
                'type' => 'required|in:asistencia_confirmada,no_asiste,turno_puntual,descanso,nota',
                'note' => 'nullable|string|max:1000',
            ], [], [
                'date' => 'fecha',
                'type' => 'tipo de novedad',
                'note' => 'nota',
            ])->validate();

            $date = $base['date'];
            $type = $base['type'];
            $note = $base['note'] ?? null;

            $row = $id ? AgendaEvento::lockForUpdate()->findOrFail($id) : null;
            $before = $row ? $row->getAttributes() : null;
            $contextBefore = $row ? $this->context($row) : null;

            if (in_array($type, ['asistencia_confirmada', 'no_asiste', 'nota'], true)) {
                $slotData = Validator::make($values, [
                    'schedule_id' => 'required|integer|exists:horarios_paciente,hor_id',
                ], [], ['schedule_id' => 'franja horaria'])->validate();

                $schedule = HorarioPaciente::with(['pac', 'cli'])->lockForUpdate()->findOrFail((int) $slotData['schedule_id']);
                $dayIso = CarbonImmutable::parse($date)->dayOfWeekIso;
                if (
                    $schedule->hor_estado !== 'activo'
                    || $schedule->hor_desde->toDateString() > $date
                    || $schedule->hor_hasta->toDateString() < $date
                    || (int) $schedule->hor_dia !== $dayIso
                ) {
                    throw ValidationException::withMessages(['schedule_id' => 'La franja seleccionada no está activa en esa fecha.']);
                }

                if (! $row) {
                    $existing = AgendaEvento::whereDate('age_fecha', $date)
                        ->where('age_hor_id', $schedule->hor_id)
                        ->lockForUpdate()
                        ->first();
                    if ($existing) {
                        $row = $existing;
                        $before = $existing->getAttributes();
                        $contextBefore = $this->context($existing);
                    }
                }

                $row = $row ?? new AgendaEvento;
                $row->fill([
                    'age_fecha' => $date,
                    'age_hor_id' => $schedule->hor_id,
                    'age_pac_id' => $schedule->hor_pac_id,
                    'age_cli_id' => $schedule->hor_cli_id,
                    'age_tipo' => $type,
                    'age_inicio' => null,
                    'age_fin' => null,
                    'age_duracion' => null,
                    'age_nota' => $note,
                ]);
            } elseif ($type === 'turno_puntual') {
                $extraData = Validator::make($values, [
                    'patient_id' => 'required|integer|exists:pacientes,pac_id',
                    'clinic_id' => 'required|integer|exists:clinicas,cli_id',
                    'start' => 'required|date_format:H:i',
                    'duration' => 'required|integer|in:15,30,45,60',
                ], [], [
                    'patient_id' => 'paciente',
                    'clinic_id' => 'sede',
                    'start' => 'hora de inicio',
                    'duration' => 'duración',
                ])->validate();

                $patient = Paciente::lockForUpdate()->findOrFail((int) $extraData['patient_id']);
                if ($patient->pac_estado !== 'activo') {
                    throw ValidationException::withMessages(['patient_id' => 'No se puede asignar un turno puntual a un paciente dado de baja.']);
                }

                $endTime = $this->computeEndTime($extraData['start'], (int) $extraData['duration']);
                $this->assertNoPunctualOverlap($date, $extraData['start'], $endTime, $row?->age_id);

                $row = $row ?? new AgendaEvento;
                $row->fill([
                    'age_fecha' => $date,
                    'age_hor_id' => null,
                    'age_pac_id' => $patient->pac_id,
                    'age_cli_id' => (int) $extraData['clinic_id'],
                    'age_tipo' => 'turno_puntual',
                    'age_inicio' => $extraData['start'].':00',
                    'age_fin' => $endTime.':00',
                    'age_duracion' => (int) $extraData['duration'],
                    'age_nota' => $note,
                ]);
            } else {
                $breakData = Validator::make($values, [
                    'clinic_id' => 'nullable|integer|exists:clinicas,cli_id',
                    'start' => 'required|date_format:H:i',
                    'duration' => 'required|integer|in:15,30,45,60',
                ], [], [
                    'clinic_id' => 'sede',
                    'start' => 'hora de inicio',
                    'duration' => 'duración',
                ])->validate();

                $endTime = $this->computeEndTime($breakData['start'], (int) $breakData['duration']);

                $row = $row ?? new AgendaEvento;
                $row->fill([
                    'age_fecha' => $date,
                    'age_hor_id' => null,
                    'age_pac_id' => null,
                    'age_cli_id' => isset($breakData['clinic_id']) ? (int) $breakData['clinic_id'] : null,
                    'age_tipo' => 'descanso',
                    'age_inicio' => $breakData['start'].':00',
                    'age_fin' => $endTime.':00',
                    'age_duracion' => (int) $breakData['duration'],
                    'age_nota' => $note ?: 'Descanso',
                ]);
            }

            $row->save();
            app(AuditService::class)->record(
                $row,
                $before ? 'edicion' : 'alta',
                $before,
                ['antes' => $contextBefore, 'despues' => $this->context($row)]
            );

            return $row->fresh();
        }, 3);
    }

    public function remove(int $id): void
    {
        DB::transaction(function () use ($id) {
            AgendaLock::acquire();
            Gate::authorize('create', HorarioPaciente::class);
            $row = AgendaEvento::lockForUpdate()->findOrFail($id);
            $before = $row->getAttributes();
            $context = $this->context($row);
            $row->delete();
            app(AuditService::class)->record($row, 'eliminacion', $before, ['antes' => $context]);
        }, 3);
    }

    public function dayEntries(CarbonImmutable $date, ?int $clinicId = null): array
    {
        $map = $this->entriesForRange($date, $date, $clinicId);

        return $map[$date->toDateString()] ?? [];
    }

    /** @return array<int, array<string, mixed>> */
    public function calendarEvents(CarbonImmutable $from, CarbonImmutable $to, ?int $clinicId = null): array
    {
        $byDate = $this->entriesForRange($from, $to, $clinicId);
        $events = [];

        foreach ($byDate as $dateStr => $items) {
            $dateObj = CarbonImmutable::parse($dateStr, config('consultorio.timezone'));
            foreach ($items as $entry) {
                $endIso = $entry['end'] === '24:00'
                    ? $dateObj->addDay()->toDateString().'T00:00:00'
                    : $dateStr.'T'.$entry['end'].':00';

                $events[] = [
                    'id' => $entry['kind'] === 'slot'
                        ? 'slot-'.$entry['schedule_id'].'-'.$dateStr
                        : 'event-'.$entry['event_id'],
                    'title' => $entry['title'],
                    'start' => $dateStr.'T'.$entry['start'].':00',
                    'end' => $endIso,
                    'classNames' => ['fc-agenda-event', 'fc-tone-'.$entry['tone']],
                    'extendedProps' => [
                        'kind' => $entry['kind'],
                        'schedule_id' => $entry['schedule_id'],
                        'event_id' => $entry['event_id'],
                        'event_type' => $entry['event_type'],
                        'patient_id' => $entry['patient_id'],
                        'clinic_id' => $entry['clinic_id'],
                        'clinic_name' => $entry['clinic_name'],
                        'duration' => $entry['duration'],
                        'tone' => $entry['tone'],
                        'status_label' => $entry['status_label'],
                        'note' => $entry['note'],
                        'date' => $dateStr,
                        'start_hm' => $entry['start'],
                        'end_hm' => $entry['end'],
                        'patient_url' => $entry['patient_id'] ? route('patient-schedules', $entry['patient_id']) : null,
                    ],
                ];
            }
        }

        return $events;
    }

    public function weekDays(CarbonImmutable $weekStart, ?int $clinicId = null): array
    {
        $weekEnd = $weekStart->addDays(6);
        $byDate = $this->entriesForRange($weekStart, $weekEnd, $clinicId);
        $days = [];
        foreach (WeeklyScheduleRules::DAYS as $number => $name) {
            $date = $weekStart->addDays($number - 1);
            $days[] = [
                'name' => $name,
                'date' => $date,
                'entries' => $byDate[$date->toDateString()] ?? [],
            ];
        }

        return $days;
    }

    public function monthCalendar(CarbonImmutable $monthDate, ?int $clinicId = null): array
    {
        $monthStart = $monthDate->startOfMonth();
        $monthEnd = $monthDate->endOfMonth();
        $gridStart = $monthStart->startOfWeek(1);
        $gridEnd = $monthEnd->endOfWeek(7);
        $byDate = $this->entriesForRange($gridStart, $gridEnd, $clinicId);
        $today = CarbonImmutable::now(config('consultorio.timezone'))->toDateString();

        $weeks = [];
        $cursor = $gridStart;
        while ($cursor->lte($gridEnd)) {
            $week = [];
            for ($i = 0; $i < 7; $i++) {
                $dStr = $cursor->toDateString();
                $entries = $byDate[$dStr] ?? [];
                $week[] = [
                    'date' => $cursor,
                    'in_month' => $cursor->month === $monthDate->month,
                    'is_today' => $dStr === $today,
                    'count' => count($entries),
                    'entries' => $entries,
                ];
                $cursor = $cursor->addDay();
            }
            $weeks[] = $week;
        }

        return $weeks;
    }

    public function whatsappText(CarbonImmutable $date, ?int $clinicId = null): string
    {
        $entries = $this->dayEntries($date, $clinicId);
        $dayName = WeeklyScheduleRules::DAYS[$date->dayOfWeekIso] ?? '';
        $clinicName = $clinicId ? Clinica::find($clinicId)?->cli_nombre : null;

        $lines = [];
        $lines[] = '*Agenda '.$dayName.' '.$date->format('d/m/Y').'*'.($clinicName ? ' — '.$clinicName : ' — Todas las sedes');
        $lines[] = '';

        if ($entries === []) {
            $lines[] = 'Sin turnos ni novedades programadas.';

            return implode("\n", $lines);
        }

        foreach ($entries as $entry) {
            $range = $entry['start'].'–'.$entry['end'];
            $line = '• '.$range.' · '.$entry['title'];
            if (! $clinicId && $entry['clinic_name']) {
                $line .= ' ('.$entry['clinic_name'].')';
            }
            $line .= ' — '.$entry['status_label'];
            if (! empty($entry['note'])) {
                $line .= ' · '.$entry['note'];
            }
            $lines[] = $line;
        }

        return implode("\n", $lines);
    }

    /** @return array<string, array<int, array<string, mixed>>> */
    private function entriesForRange(CarbonImmutable $from, CarbonImmutable $to, ?int $clinicId = null): array
    {
        $fromStr = $from->toDateString();
        $toStr = $to->toDateString();

        $schedules = HorarioPaciente::with(['pac', 'cli', 'aut'])
            ->where('hor_estado', 'activo')
            ->where('hor_desde', '<=', $toStr)
            ->where('hor_hasta', '>=', $fromStr)
            ->when($clinicId, fn ($q) => $q->where('hor_cli_id', $clinicId))
            ->get();

        $events = AgendaEvento::with(['pac', 'cli', 'hor'])
            ->whereDate('age_fecha', '>=', $fromStr)
            ->whereDate('age_fecha', '<=', $toStr)
            ->get();

        $eventsByDateAndSlot = [];
        $standaloneByDate = [];
        foreach ($events as $ev) {
            $dStr = $ev->age_fecha->toDateString();
            if ($ev->age_hor_id) {
                $eventsByDateAndSlot[$dStr.'#'.$ev->age_hor_id] = $ev;
            } else {
                if ($clinicId && $ev->age_cli_id !== null && (int) $ev->age_cli_id !== $clinicId) {
                    continue;
                }
                $standaloneByDate[$dStr][] = $ev;
            }
        }

        $patientIds = $schedules->pluck('hor_pac_id')->unique()->filter()->values();
        $validatedAuths = $patientIds->isNotEmpty()
            ? Autorizacion::whereIn('aut_pac_id', $patientIds)
                ->where('aut_estado', 'validada')
                ->whereNotNull('aut_vigente_desde')
                ->whereNotNull('aut_vigente_hasta')
                ->where('aut_vigente_desde', '<=', $toStr)
                ->where('aut_vigente_hasta', '>=', $fromStr)
                ->get()
                ->groupBy('aut_pac_id')
            : collect();

        $byDate = [];
        $cursor = $from;
        while ($cursor->lte($to)) {
            $dStr = $cursor->toDateString();
            $dayIso = $cursor->dayOfWeekIso;
            $items = [];

            foreach ($schedules as $slot) {
                if (
                    (int) $slot->hor_dia !== $dayIso
                    || $slot->hor_desde->toDateString() > $dStr
                    || $slot->hor_hasta->toDateString() < $dStr
                ) {
                    continue;
                }

                /** @var AgendaEvento|null $ev */
                $ev = $eventsByDateAndSlot[$dStr.'#'.$slot->hor_id] ?? null;
                $hasAuth = $this->hasValidatedAuthForDate($slot, $validatedAuths->get($slot->hor_pac_id, collect()), $dStr);

                if ($ev && $ev->age_tipo === 'no_asiste') {
                    $tone = 'absent';
                    $statusLabel = 'No asiste';
                } elseif ($ev && $ev->age_tipo === 'asistencia_confirmada') {
                    $tone = 'confirmed';
                    $statusLabel = 'Asistencia confirmada';
                } elseif ($hasAuth) {
                    $tone = 'authorized';
                    $statusLabel = 'OS autorizada';
                } else {
                    $tone = 'pending_auth';
                    $statusLabel = 'Esperando autorización';
                }

                $items[] = [
                    'kind' => 'slot',
                    'schedule_id' => $slot->hor_id,
                    'event_id' => $ev?->age_id,
                    'event_type' => $ev?->age_tipo,
                    'patient_id' => $slot->hor_pac_id,
                    'clinic_id' => $slot->hor_cli_id,
                    'clinic_name' => $slot->cli?->cli_nombre ?? '',
                    'title' => $slot->pac?->pac_nombre_completo ?? 'Paciente',
                    'start' => substr($slot->hor_inicio, 0, 5),
                    'end' => substr($slot->hor_fin, 0, 5),
                    'duration' => (int) $slot->hor_duracion,
                    'tone' => $tone,
                    'status_label' => $statusLabel,
                    'note' => $ev?->age_nota ?: $slot->hor_notas,
                    'schedule' => $slot,
                ];
            }

            foreach ($standaloneByDate[$dStr] ?? [] as $ev) {
                if ($ev->age_tipo === 'descanso') {
                    $items[] = [
                        'kind' => 'event',
                        'schedule_id' => null,
                        'event_id' => $ev->age_id,
                        'event_type' => 'descanso',
                        'patient_id' => null,
                        'clinic_id' => $ev->age_cli_id,
                        'clinic_name' => $ev->cli?->cli_nombre ?? 'Todas las sedes',
                        'title' => 'DESCANSO',
                        'start' => substr((string) $ev->age_inicio, 0, 5),
                        'end' => substr((string) $ev->age_fin, 0, 5),
                        'duration' => (int) $ev->age_duracion,
                        'tone' => 'break',
                        'status_label' => 'Descanso',
                        'note' => $ev->age_nota,
                        'schedule' => null,
                    ];
                } else {
                    $items[] = [
                        'kind' => 'event',
                        'schedule_id' => null,
                        'event_id' => $ev->age_id,
                        'event_type' => $ev->age_tipo,
                        'patient_id' => $ev->age_pac_id,
                        'clinic_id' => $ev->age_cli_id,
                        'clinic_name' => $ev->cli?->cli_nombre ?? '',
                        'title' => $ev->pac?->pac_nombre_completo ?? 'Turno puntual',
                        'start' => substr((string) $ev->age_inicio, 0, 5),
                        'end' => substr((string) $ev->age_fin, 0, 5),
                        'duration' => (int) $ev->age_duracion,
                        'tone' => 'punctual',
                        'status_label' => 'Turno puntual',
                        'note' => $ev->age_nota,
                        'schedule' => null,
                    ];
                }
            }

            usort($items, fn (array $a, array $b) => [$a['start'], $a['end'], $a['title']] <=> [$b['start'], $b['end'], $b['title']]);
            $byDate[$dStr] = $items;
            $cursor = $cursor->addDay();
        }

        return $byDate;
    }

    private function hasValidatedAuthForDate(HorarioPaciente $slot, Collection $patientAuths, string $date): bool
    {
        if (
            $slot->aut
            && $slot->aut->aut_estado === 'validada'
            && $slot->aut->aut_vigente_desde
            && $slot->aut->aut_vigente_hasta
            && $slot->aut->aut_vigente_desde->toDateString() <= $date
            && $slot->aut->aut_vigente_hasta->toDateString() >= $date
        ) {
            return true;
        }

        return $patientAuths->contains(
            fn (Autorizacion $auth) => $auth->aut_vigente_desde->toDateString() <= $date
                && $auth->aut_vigente_hasta->toDateString() >= $date
        );
    }

    private function computeEndTime(string $start, int $duration): string
    {
        [$hours, $minutes] = array_map('intval', explode(':', $start));
        $end = $hours * 60 + $minutes + $duration;
        if ($end > 1440) {
            throw ValidationException::withMessages(['start' => 'El horario debe finalizar dentro del mismo día.']);
        }

        return sprintf('%02d:%02d', intdiv($end, 60), $end % 60);
    }

    private function assertNoPunctualOverlap(string $date, string $start, string $endTime, ?int $ignoreEventId = null): void
    {
        $dayIso = CarbonImmutable::parse($date)->dayOfWeekIso;
        $absentSlotIds = AgendaEvento::whereDate('age_fecha', $date)
            ->where('age_tipo', 'no_asiste')
            ->whereNotNull('age_hor_id')
            ->pluck('age_hor_id')
            ->all();

        $slotConflict = HorarioPaciente::with('pac')
            ->where('hor_estado', 'activo')
            ->where('hor_dia', $dayIso)
            ->where('hor_desde', '<=', $date)
            ->where('hor_hasta', '>=', $date)
            ->where('hor_inicio', '<', $endTime.':00')
            ->where('hor_fin', '>', $start.':00')
            ->when($absentSlotIds !== [], fn ($q) => $q->whereNotIn('hor_id', $absentSlotIds))
            ->lockForUpdate()
            ->first();

        if ($slotConflict) {
            throw ValidationException::withMessages([
                'start' => 'El horario se superpone con '.$slotConflict->pac->pac_nombre_completo.' ('.substr($slotConflict->hor_inicio, 0, 5).' a '.substr($slotConflict->hor_fin, 0, 5).').',
            ]);
        }

        $eventConflict = AgendaEvento::with('pac')
            ->whereDate('age_fecha', $date)
            ->where('age_tipo', 'turno_puntual')
            ->where('age_inicio', '<', $endTime.':00')
            ->where('age_fin', '>', $start.':00')
            ->when($ignoreEventId, fn ($q) => $q->whereKeyNot($ignoreEventId))
            ->lockForUpdate()
            ->first();

        if ($eventConflict) {
            throw ValidationException::withMessages([
                'start' => 'El horario se superpone con un turno puntual de '.($eventConflict->pac?->pac_nombre_completo ?? 'otro paciente').' ('.substr((string) $eventConflict->age_inicio, 0, 5).' a '.substr((string) $eventConflict->age_fin, 0, 5).').',
            ]);
        }
    }

    private function context(AgendaEvento $row): array
    {
        return [
            'fecha' => $row->age_fecha?->toDateString(),
            'tipo' => self::TYPES[$row->age_tipo] ?? $row->age_tipo,
            'paciente' => $row->age_pac_id ? Paciente::find($row->age_pac_id)?->pac_nombre_completo : null,
            'sede' => $row->age_cli_id ? Clinica::find($row->age_cli_id)?->cli_nombre : null,
        ];
    }
}
