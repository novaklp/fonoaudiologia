<?php

namespace App\Services;

use App\Models\Autorizacion;
use App\Models\ObraSocial;
use App\Models\Paciente;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AuthorizationService
{
    public static function version(Autorizacion $row): string
    {
        $values = $row->getRawOriginal();
        ksort($values);
        foreach ($values as &$value) {
            if ($value !== null) {
                $value = (string) $value;
            }
        }
        unset($value);

        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }

    public function save(int $patientId, ?int $id, array $input, ?string $version = null, ?int $renewalId = null): Autorizacion
    {
        return DB::transaction(function () use ($patientId, $id, $input, $version, $renewalId) {
            AgendaLock::acquire();
            $patient = Paciente::lockForUpdate()->findOrFail($patientId);
            Gate::authorize('view', $patient);
            $row = $id ? Autorizacion::where('aut_pac_id', $patientId)->lockForUpdate()->findOrFail($id) : new Autorizacion;
            Gate::authorize($id ? 'update' : 'create', $id ? $row : Autorizacion::class);
            if ($id && (! $version || ! hash_equals(self::version($row), $version))) {
                throw ValidationException::withMessages(['record' => 'Esta autorización cambió en otra sesión. Cerrá el formulario y abrilo nuevamente antes de guardar.']);
            }
            $values = array_intersect_key($input, array_flip(['number', 'coverage_id', 'from', 'to', 'service', 'sessions', 'unit', 'conditions', 'schedule_note', 'affiliate', 'confirm', 'reason']));
            foreach ($values as $key => $value) {
                if (is_string($value)) {
                    $values[$key] = trim($value);
                }
            }
            foreach (['number', 'from', 'to', 'sessions', 'unit', 'conditions', 'schedule_note', 'affiliate', 'reason'] as $key) {
                if (($values[$key] ?? null) === '') {
                    $values[$key] = null;
                }
            }
            $confirm = filter_var($values['confirm'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $rules = ['number' => 'nullable|string|max:255', 'coverage_id' => 'required|integer|exists:obras_sociales,os_id', 'from' => ($confirm ? 'required' : 'nullable').'|date', 'to' => ($confirm ? 'required' : 'nullable').'|date', 'service' => ($confirm ? 'required' : 'nullable').'|string|max:255', 'sessions' => 'nullable|integer|min:1|max:65535', 'unit' => 'nullable|required_with:sessions|in:total,mes,semana', 'conditions' => 'nullable|string|max:5000', 'schedule_note' => 'nullable|string|max:500', 'affiliate' => 'nullable|string|max:100', 'confirm' => 'required|boolean', 'reason' => ($id && $row->aut_estado === 'validada' ? 'required' : 'nullable').'|string|max:1000'];
            if (! empty($values['from']) && ! empty($values['to'])) {
                $rules['to'] .= '|after_or_equal:from';
            }
            $data = Validator::make($values, $rules, ['to.after_or_equal' => 'La fecha final no puede ser anterior al inicio de la vigencia.', 'reason.required' => 'Indicá el motivo para corregir una autorización validada.', 'service.required' => 'Para validar, confirmá la prestación autorizada.'], ['coverage_id' => 'obra social', 'from' => 'vigencia desde', 'to' => 'vigencia hasta', 'service' => 'prestación', 'sessions' => 'sesiones', 'unit' => 'unidad de las sesiones', 'confirm' => 'revisión de los datos', 'reason' => 'motivo de corrección'])->validate();
            $source = null;
            if (! $id && $renewalId) {
                $source = Autorizacion::where('aut_pac_id', $patientId)->findOrFail($renewalId);
                Gate::authorize('view', $source);
            }
            $before = $id ? $row->getAttributes() : null;
            $previousCoverage = $id ? ObraSocial::find($row->aut_os_id) : null;
            $contextBefore = $id ? ['obra_social' => $previousCoverage?->os_nombre, 'cuit_obra_social' => $previousCoverage?->os_cuit] : null;
            $manual = ['prestacion' => $data['service'] ?? null, 'sesiones' => isset($data['sessions']) ? (int) $data['sessions'] : null, 'unidad' => $data['unit'] ?? null, 'condiciones' => $data['conditions'] ?? null, 'horario_declarado' => $data['schedule_note'] ?? null, 'numero_afiliado' => $data['affiliate'] ?? null];
            if ($id) {
                ScheduleService::assertAuthorizationCompatible($row, $confirm, $data['from'] ?? null, $data['to'] ?? null, $manual);
            }
            $coverage = ObraSocial::findOrFail($data['coverage_id']);
            $snapshot = $confirm ? array_merge($manual, ['paciente' => ['id' => $patient->pac_id, 'nombre' => $patient->pac_nombre_completo, 'dni' => $patient->pac_dni], 'obra_social' => ['id' => $coverage->os_id, 'nombre' => $coverage->os_nombre, 'cuit' => $coverage->os_cuit], 'numero' => $data['number'] ?? null, 'vigente_desde' => $data['from'] ?? null, 'vigente_hasta' => $data['to'] ?? null]) : null;
            $row->fill(['aut_pac_id' => $patientId, 'aut_os_id' => $coverage->os_id, 'aut_numero' => $data['number'] ?? null, 'aut_vigente_desde' => $data['from'] ?? null, 'aut_vigente_hasta' => $data['to'] ?? null, 'aut_datos_cargados' => $manual, 'aut_datos_confirmados' => $snapshot, 'aut_estado' => $confirm ? 'validada' : 'pendiente_validacion', 'aut_validada_por_id' => $confirm ? Auth::id() : null, 'aut_validada_at' => $confirm ? now() : null, 'aut_motivo_revision' => $data['reason'] ?? null]);
            if (! $id) {
                $row->aut_renueva_id = $source?->aut_id;
            }
            $row->save();
            $action = ! $id ? ($source ? 'renovacion' : 'alta') : ($before['aut_estado'] === 'validada' ? 'correccion' : 'edicion');
            if ($confirm) {
                $action .= '_validada';
            }
            app(AuditService::class)->record($row, $action, $before, ['antes' => $contextBefore, 'despues' => ['obra_social' => $coverage->os_nombre, 'cuit_obra_social' => $coverage->os_cuit]]);

            return $row->fresh();
        }, 3);
    }

    /** Descriptive, non-blocking warnings when declared authorization times overlap other active patients' authorizations. */
    public static function scheduleOverlapWarnings(int $patientId, ?string $scheduleNote, ?string $from = null, ?string $to = null): array
    {
        $slots = self::parseDeclaredSlots($scheduleNote);
        if ($slots === []) {
            return [];
        }

        $others = Autorizacion::with('pac')
            ->where('aut_pac_id', '!=', $patientId)
            ->whereHas('pac', fn ($q) => $q->where('pac_estado', 'activo'))
            ->get();

        $warnings = [];
        foreach ($others as $other) {
            if ($from && $to && $other->aut_vigente_desde && $other->aut_vigente_hasta) {
                if ($other->aut_vigente_desde->toDateString() > $to || $other->aut_vigente_hasta->toDateString() < $from) {
                    continue;
                }
            }

            $otherNote = $other->aut_datos_confirmados['horario_declarado']
                ?? $other->aut_datos_cargados['horario_declarado']
                ?? null;
            $otherSlots = self::parseDeclaredSlots($otherNote);
            if ($otherSlots === []) {
                continue;
            }

            foreach ($slots as $mine) {
                foreach ($otherSlots as $theirs) {
                    if ($mine['day'] === $theirs['day'] && $mine['start'] < $theirs['end'] && $mine['end'] > $theirs['start']) {
                        $dayName = WeeklyScheduleRules::DAYS[$mine['day']] ?? 'Día '.$mine['day'];
                        $warnings[] = sprintf(
                            'Posible superposición descriptiva en autorización (%s %s–%s) con %s (%s). No bloquea el guardado.',
                            $dayName,
                            self::formatMinutes($mine['start']),
                            self::formatMinutes($mine['end']),
                            $other->pac?->pac_nombre_completo ?? 'otro paciente',
                            trim((string) $otherNote)
                        );
                        break 2;
                    }
                }
            }
        }

        return array_values(array_unique($warnings));
    }

    /** @return array<int, array{day: int, start: int, end: int}> */
    private static function parseDeclaredSlots(?string $text): array
    {
        if (! is_string($text) || trim($text) === '') {
            return [];
        }

        $dayMap = [
            'lunes' => 1, 'lun' => 1,
            'martes' => 2, 'mar' => 2,
            'miercoles' => 3, 'miércoles' => 3, 'mie' => 3, 'mié' => 3,
            'jueves' => 4, 'jue' => 4,
            'viernes' => 5, 'vie' => 5,
            'sabado' => 6, 'sábado' => 6, 'sab' => 6, 'sáb' => 6,
            'domingo' => 7, 'dom' => 7,
        ];

        $pattern = '/\b(lunes|lun|martes|mar|mi[eé]rcoles|mi[eé]|jueves|jue|viernes|vie|s[aá]bado|s[aá]b|domingo|dom)\b[^0-9\n;,.]*?(\d{1,2}:\d{2})(?:\s*(?:-|a|hasta|–)\s*(\d{1,2}:\d{2}))?/iu';
        if (! preg_match_all($pattern, $text, $matches, PREG_SET_ORDER)) {
            return [];
        }

        $slots = [];
        foreach ($matches as $m) {
            $dayKey = mb_strtolower($m[1]);
            $day = $dayMap[$dayKey] ?? null;
            if (! $day) {
                continue;
            }
            $start = self::toMinutes($m[2]);
            $end = ! empty($m[3]) ? self::toMinutes($m[3]) : ($start !== null ? min(1440, $start + 45) : null);
            if ($start !== null && $end !== null && $end > $start) {
                $slots[] = ['day' => $day, 'start' => $start, 'end' => $end];
            }
        }

        return $slots;
    }

    private static function toMinutes(string $hhmm): ?int
    {
        if (! preg_match('/^(\d{1,2}):(\d{2})$/', trim($hhmm), $m)) {
            return null;
        }
        $h = (int) $m[1];
        $min = (int) $m[2];
        if ($h < 0 || $h > 23 || $min < 0 || $min > 59) {
            return null;
        }

        return $h * 60 + $min;
    }

    private static function formatMinutes(int $total): string
    {
        return sprintf('%02d:%02d', intdiv($total, 60), $total % 60);
    }
}
