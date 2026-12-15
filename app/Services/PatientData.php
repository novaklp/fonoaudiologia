<?php

namespace App\Services;

use Illuminate\Support\Facades\Validator;

class PatientData
{
    public function validate(array $input): array
    {
        $data = array_intersect_key($input, array_flip(['name', 'dni', 'affiliate', 'clinic_id', 'coverage_id', 'sessions', 'status', 'status_note', 'discharged_on']));
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $data[$key] = trim($value);
            }
        }
        if (isset($data['dni']) && is_string($data['dni'])) {
            $data['dni'] = preg_replace('/[.\s-]/u', '', $data['dni']);
        }
        foreach (['affiliate', 'sessions', 'status_note', 'discharged_on'] as $key) {
            if (($data[$key] ?? null) === '') {
                $data[$key] = null;
            }
        }

        return Validator::make($data, [
            'name' => 'required|string|max:255', 'dni' => ['required', 'string', 'regex:/^[0-9]{7,9}$/'],
            'affiliate' => 'nullable|string|max:100', 'clinic_id' => 'required|integer|exists:clinicas,cli_id',
            'coverage_id' => 'required|integer|exists:obras_sociales,os_id', 'sessions' => 'nullable|integer|min:1|max:65535',
            'status' => 'required|in:activo,baja', 'status_note' => 'nullable|required_if:status,baja|string|max:5000',
            'discharged_on' => 'exclude_unless:status,baja|required|date|before_or_equal:'.now(config('consultorio.timezone'))->toDateString(),
        ], ['dni.regex' => 'Ingresá un DNI numérico de 7 a 9 dígitos (podés incluir puntos).', 'sessions.min' => 'Las sesiones autorizadas deben ser al menos 1 (o dejá el campo vacío).', 'clinic_id.exists' => 'La sede seleccionada ya no existe. Recargá las opciones.', 'coverage_id.exists' => 'La cobertura seleccionada ya no existe. Recargá las opciones.', 'discharged_on.before_or_equal' => 'La fecha de baja no puede estar en el futuro.'], [
            'name' => 'nombre completo', 'dni' => 'DNI', 'affiliate' => 'número de afiliado', 'clinic_id' => 'sede', 'coverage_id' => 'obra social', 'sessions' => 'sesiones autorizadas', 'status' => 'estado', 'status_note' => 'motivo de baja', 'discharged_on' => 'fecha de baja',
        ])->validate();
    }
}
