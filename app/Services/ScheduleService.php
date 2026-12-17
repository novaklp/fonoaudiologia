<?php

namespace App\Services;

use App\Models\Autorizacion;
use App\Models\Clinica;
use App\Models\HorarioPaciente;
use App\Models\Paciente;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ScheduleService
{
    public static function version(HorarioPaciente $row): string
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

    public static function slots(iterable $rows): array
    {
        $slots = [];
        foreach ($rows as $row) {
            $slots[] = ['day' => $row->hor_dia, 'from' => $row->hor_desde->toDateString(), 'to' => $row->hor_hasta->toDateString()];
        }

        return $slots;
    }

    public static function assertAuthorizationCompatible(Autorizacion $authorization, bool $confirmed, ?string $from, ?string $to, array $manual): void
    {
        $rows = HorarioPaciente::where('hor_aut_id', $authorization->aut_id)->where('hor_estado', 'activo')->lockForUpdate()->get();
        if ($rows->isEmpty()) {
            return;
        }
        if (! $confirmed || ! $from || ! $to || $rows->contains(fn ($r) => $r->hor_desde->toDateString() < $from || $r->hor_hasta->toDateString() > $to)) {
            throw ValidationException::withMessages(['record' => 'Hay horarios vinculados que quedarían sin validación o fuera de vigencia. Ajustá o cancelá esos horarios antes de cambiar la autorización.']);
        }
        if (($manual['unidad'] ?? null) === 'semana' && ! empty($manual['sesiones']) && WeeklyScheduleRules::exceedsWeeklyLimit(self::slots($rows), (int) $manual['sesiones'])) {
            throw ValidationException::withMessages(['record' => 'Los horarios vinculados superan la nueva cantidad de sesiones semanales. Ajustalos antes de modificar la autorización.']);
        }
    }

    public function save(int $patientId, ?int $id, array $input, ?string $version = null): HorarioPaciente
    {
        return DB::transaction(function () use ($patientId, $id, $input, $version) {
            AgendaLock::acquire();
            $patient = Paciente::lockForUpdate()->findOrFail($patientId);
            Gate::authorize('view', $patient);
            $row = $id ? HorarioPaciente::where('hor_pac_id', $patientId)->lockForUpdate()->findOrFail($id) : new HorarioPaciente;
            Gate::authorize($id ? 'update' : 'create', $id ? $row : HorarioPaciente::class);
            if ($id && (! $version || ! hash_equals(self::version($row), $version))) {
                throw ValidationException::withMessages(['record' => 'El horario cambió en otra sesión. Cerrá el formulario y abrilo de nuevo antes de guardar.']);
            }
            $values = array_intersect_key($input, array_flip(['day', 'start', 'duration', 'from', 'to', 'clinic_id', 'authorization_id', 'status', 'reason', 'notes']));
            foreach ($values as $key => $value) {
                if (is_string($value)) {
                    $values[$key] = trim($value);
                }
            }
            foreach (['authorization_id', 'reason', 'notes'] as $key) {
                if (($values[$key] ?? null) === '') {
                    $values[$key] = null;
                }
            }
            $data = Validator::make($values, [
                'day' => 'required|integer|between:1,7', 'start' => 'required|date_format:H:i', 'duration' => 'required|integer|in:30,45,60',
                'from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from',
                'clinic_id' => 'required|integer|exists:clinicas,cli_id', 'authorization_id' => 'nullable|integer|exists:autorizaciones,aut_id',
                'status' => $id ? 'required|in:activo,cancelado' : 'required|in:activo',
                'reason' => ($id ? 'required' : 'nullable').'|string|max:1000', 'notes' => 'nullable|string|max:3000',
            ], ['reason.required' => 'Indicá el motivo del cambio para conservar el historial.', 'to.after_or_equal' => 'La vigencia final no puede ser anterior al inicio.'], [
                'day' => 'día de la semana', 'start' => 'hora de inicio', 'duration' => 'duración', 'from' => 'vigencia desde', 'to' => 'vigencia hasta', 'clinic_id' => 'sede', 'authorization_id' => 'autorización', 'reason' => 'motivo', 'status' => 'estado',
            ])->validate();
            [$hours, $minutes] = array_map('intval', explode(':', $data['start']));
            $end = $hours * 60 + $minutes + (int) $data['duration'];
            if ($end > 1440) {
                throw ValidationException::withMessages(['start' => 'La sesión debe finalizar dentro del mismo día.']);
            }
            if (WeeklyScheduleRules::firstDate($data['from'], (int) $data['day'])->toDateString() > $data['to']) {
                throw ValidationException::withMessages(['from' => 'La vigencia no contiene el día de la semana seleccionado.']);
            }
            $endTime = sprintf('%02d:%02d', intdiv($end, 60), $end % 60);
            $authorization = ! empty($data['authorization_id']) ? Autorizacion::where('aut_pac_id', $patientId)->lockForUpdate()->find($data['authorization_id']) : null;
            if (! empty($data['authorization_id']) && ! $authorization) {
                throw ValidationException::withMessages(['authorization_id' => 'La autorización no pertenece a este paciente.']);
            }
            if ($data['status'] === 'activo') {
                if ($patient->pac_estado !== 'activo') {
                    throw ValidationException::withMessages(['status' => 'No se puede programar o reactivar una franja para un paciente dado de baja.']);
                }
                if ($authorization) {
                    if ($authorization->aut_estado !== 'validada' || ! $authorization->aut_vigente_desde || ! $authorization->aut_vigente_hasta || $data['from'] < $authorization->aut_vigente_desde->toDateString() || $data['to'] > $authorization->aut_vigente_hasta->toDateString()) {
                        throw ValidationException::withMessages(['authorization_id' => 'La autorización debe estar validada y cubrir toda la vigencia del horario.']);
                    }
                    $confirmed = $authorization->aut_datos_confirmados ?? [];
                    if (($confirmed['unidad'] ?? null) === 'semana' && ! empty($confirmed['sesiones'])) {
                        $siblings = HorarioPaciente::where('hor_aut_id', $authorization->aut_id)->where('hor_estado', 'activo')->when($id, fn ($q) => $q->whereKeyNot($id))->lockForUpdate()->get();
                        $slots = self::slots($siblings);
                        $slots[] = ['day' => $data['day'], 'from' => $data['from'], 'to' => $data['to']];
                        if (WeeklyScheduleRules::exceedsWeeklyLimit($slots, (int) $confirmed['sesiones'])) {
                            throw ValidationException::withMessages(['authorization_id' => 'Las franjas superarían las sesiones semanales confirmadas en esta autorización.']);
                        }
                    }
                }
                $candidates = HorarioPaciente::with('pac')->where('hor_estado', 'activo')->where('hor_dia', $data['day'])
                    ->where('hor_inicio', '<', $endTime.':00')->where('hor_fin', '>', $data['start'].':00')
                    ->where('hor_desde', '<=', $data['to'])->where('hor_hasta', '>=', $data['from'])
                    ->when($id, fn ($q) => $q->whereKeyNot($id))->lockForUpdate()->get();
                foreach ($candidates as $other) {
                    if (WeeklyScheduleRules::sharesDate($data['from'], $data['to'], $other->hor_desde->toDateString(), $other->hor_hasta->toDateString(), (int) $data['day'])) {
                        throw ValidationException::withMessages(['start' => 'El horario se superpone con '.$other->pac->pac_nombre_completo.' ('.substr($other->hor_inicio, 0, 5).' a '.substr($other->hor_fin, 0, 5).'). Elegí otra franja o ajustá la vigencia.']);
                    }
                }
            }
            $before = $id ? $row->getAttributes() : null;
            $contextBefore = $id ? $this->context($row) : null;
            $row->fill(['hor_pac_id' => $patientId, 'hor_cli_id' => $data['clinic_id'], 'hor_aut_id' => $authorization?->aut_id,
                'hor_dia' => $data['day'], 'hor_inicio' => $data['start'].':00', 'hor_fin' => $endTime.':00', 'hor_duracion' => $data['duration'],
                'hor_desde' => $data['from'], 'hor_hasta' => $data['to'], 'hor_estado' => $data['status'], 'hor_motivo' => $data['reason'] ?? null, 'hor_notas' => $data['notes'] ?? null]);
            $row->save();
            app(AuditService::class)->record($row, ! $id ? 'alta' : ($data['status'] === 'cancelado' ? 'cancelacion' : 'edicion'), $before, ['antes' => $contextBefore, 'despues' => $this->context($row)]);

            return $row->fresh();
        }, 3);
    }

    private function context(HorarioPaciente $row): array
    {
        return ['paciente' => Paciente::find($row->hor_pac_id)?->pac_nombre_completo, 'sede' => Clinica::find($row->hor_cli_id)?->cli_nombre,
            'autorizacion' => $row->hor_aut_id ? (Autorizacion::find($row->hor_aut_id)?->aut_numero ?: '#'.$row->hor_aut_id) : 'Sin vincular'];
    }
}
