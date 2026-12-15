<?php

namespace App\Services;

use App\Models\Clinica;
use App\Models\HorarioPaciente;
use App\Models\ObraSocial;
use App\Models\Paciente;
use Illuminate\Database\UniqueConstraintViolationException;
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
        }
        unset($value);

        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }

    public function save(?int $id, array $input, ?string $version = null): Paciente
    {
        try {
            return DB::transaction(function () use ($id, $input, $version) {
                $patient = $id ? Paciente::lockForUpdate()->findOrFail($id) : new Paciente;
                Gate::authorize($id ? 'update' : 'create', $id ? $patient : Paciente::class);
                if ($id && (! $version || ! hash_equals(self::version($patient), $version))) {
                    throw ValidationException::withMessages(['record' => 'Esta ficha cambió desde que la abriste. Cerrá el formulario y volvé a abrirlo para conservar los cambios más recientes.']);
                }
                $data = app(PatientData::class)->validate($input);
                if (Paciente::where('pac_dni', $data['dni'])->when($id, fn ($q) => $q->whereKeyNot($id))->exists()) {
                    throw ValidationException::withMessages(['dni' => 'Este DNI ya tiene una ficha de paciente. Usá esa ficha para agregar autorizaciones o cambiar la cobertura.']);
                }
                $before = $id ? $patient->getAttributes() : null;
                $contextBefore = $id ? $this->context($patient) : null;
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
                app(AuditService::class)->record($patient, $action, $before, ['antes' => $contextBefore, 'despues' => $this->context($patient)]);

                if ($patient->pac_estado === 'baja') {
                    $activeSchedules = HorarioPaciente::where('hor_pac_id', $patient->pac_id)->where('hor_estado', 'activo')->lockForUpdate()->get();
                    if ($activeSchedules->isNotEmpty()) {
                        AgendaLock::acquire();
                        $cancelReason = mb_substr('Cancelación automática por baja del paciente: '.($data['status_note'] ?? ''), 0, 1000);
                        foreach ($activeSchedules as $schedule) {
                            $scheduleBefore = $schedule->getAttributes();
                            $schedule->fill(['hor_estado' => 'cancelado', 'hor_motivo' => $cancelReason])->save();
                            app(AuditService::class)->record($schedule, 'cancelacion', $scheduleBefore, [
                                'despues' => ['motivo_sistema' => 'baja_paciente', 'paciente' => $patient->pac_nombre_completo],
                            ]);
                        }
                    }
                }

                return $patient->fresh();
            }, 3);
        } catch (UniqueConstraintViolationException $error) {
            if (str_contains($error->getMessage(), 'pac_dni')) {
                throw ValidationException::withMessages(['dni' => 'Este DNI ya tiene una ficha. Recargá el listado para consultarla.']);
            }
            throw $error;
        }
    }

    private function context(Paciente $patient): array
    {
        $coverage = ObraSocial::find($patient->pac_os_id);
        $clinic = Clinica::find($patient->pac_cli_id);

        return ['obra_social' => $coverage?->os_nombre, 'cuit_obra_social' => $coverage?->os_cuit, 'sede' => $clinic?->cli_nombre, 'afiliado' => $patient->pac_numero_afiliado];
    }
}
