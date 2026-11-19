<?php

namespace App\Services;

use App\Models\Paciente;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PatientService
{
    public static function version(Paciente $patient): string
    {
        $values = $patient->getRawOriginal();
        ksort($values);
        foreach ($values as &$value) {
            if ($value !== null) {
                $value = (string) $value;
            }
        }unset($value);

        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }

    public function save(?int $id, array $input, ?string $version = null): Paciente
    {
        return DB::transaction(function () use ($id, $input, $version) {
            $patient = $id ? Paciente::lockForUpdate()->findOrFail($id) : new Paciente;
            Gate::authorize($id ? 'update' : 'create', $id ? $patient : Paciente::class);
            if ($id && (! $version || ! hash_equals(self::version($patient), $version))) {
                throw ValidationException::withMessages(['record' => 'Esta ficha cambió desde que la abriste. Cerrá el formulario y volvé a abrirlo para conservar los cambios más recientes.']);
            }
            $data = app(PatientData::class)->validate($input);
            if (Paciente::where('pac_dni', $data['dni'])->when($id, fn ($q) => $q->whereKeyNot($id))->exists()) {
                throw ValidationException::withMessages(['dni' => 'Ya existe una ficha con este DNI. Revisala antes de crear otra; el alcance de los duplicados está pendiente de confirmar.']);
            }
            $before = $id ? $patient->getAttributes() : null;
            $patient->fill(['pac_nombre_completo' => $data['name'], 'pac_dni' => $data['dni'], 'pac_numero_afiliado' => $data['affiliate'] ?? null, 'pac_cli_id' => $data['clinic_id'], 'pac_os_id' => $data['coverage_id'], 'pac_sesiones_autorizadas' => $data['sessions'] ?? null, 'pac_estado' => $data['status'], 'pac_nota_estado' => $data['status_note'] ?? null, 'pac_fecha_baja' => $data['status'] === 'baja' ? ($data['discharged_on'] ?? null) : null]);
            if (! $id) {
                $patient->pac_codigo = 'TEMP-'.Str::uuid();
            }
            $patient->save();
            if (! $id) {
                $patient->pac_codigo = 'PAC-'.str_pad((string) $patient->getKey(), 3, '0', STR_PAD_LEFT);
                $patient->save();
            }
            $action = ! $id ? 'alta' : (($before['pac_estado'] ?? null) !== $patient->pac_estado ? ($patient->pac_estado === 'baja' ? 'baja' : 'reactivacion') : 'edicion');
            app(AuditService::class)->record($patient, $action, $before);

            return $patient->fresh();
        }, 3);
    }
}
