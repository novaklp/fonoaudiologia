<?php

namespace App\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class InvoiceData
{
    public function validate(array $input, bool $credit = false): array
    {
        $keys = ['patient_id', 'clinic_id', 'coverage_id', 'authorization_id', 'document_id', 'resolution_id', 'institutional', 'point', 'number', 'cae', 'cae_expires', 'issued_on', 'period', 'sessions', 'unit_value', 'amount', 'percentage', 'description', 'notes'];
        if ($credit) {
            $keys = ['point', 'number', 'cae', 'cae_expires', 'issued_on', 'document_id', 'description', 'notes'];
        }
        $data = array_intersect_key($input, array_flip($keys));
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $data[$key] = trim($value);
            }
            if (($data[$key] ?? null) === '') {
                $data[$key] = null;
            }
        }
        $rules = ['point' => ['required', 'string', 'regex:/^[0-9]{1,5}$/D'], 'number' => ['required', 'string', 'regex:/^[0-9]{1,8}$/D'],
            'cae' => 'nullable|string|max:100', 'cae_expires' => 'nullable|required_with:cae|date_format:Y-m-d',
            'issued_on' => 'required|date_format:Y-m-d|before_or_equal:'.now(config('consultorio.timezone'))->toDateString(),
            'document_id' => 'nullable|integer|exists:documentos_periodo,doc_id', 'description' => 'required|string|max:5000', 'notes' => 'nullable|string|max:5000'];
        if (! $credit) {
            $rules += ['institutional' => 'required|boolean', 'patient_id' => (in_array($data['institutional'] ?? null, [true, 1, '1'], true) ? 'nullable' : 'required').'|integer|exists:pacientes,pac_id',
                'clinic_id' => 'required|integer|exists:clinicas,cli_id', 'coverage_id' => 'required|integer|exists:obras_sociales,os_id',
                'authorization_id' => 'nullable|integer|exists:autorizaciones,aut_id', 'resolution_id' => 'nullable|integer|exists:resoluciones_arancelarias,res_id',
                'period' => 'required|date_format:Y-m', 'sessions' => 'required|integer|between:0,65535',
                'unit_value' => 'required|string', 'amount' => 'required|string', 'percentage' => 'required|string'];
        }
        $data = Validator::make($data, $rules, [], ['point' => 'punto de venta', 'number' => 'número', 'cae_expires' => 'vencimiento de CAE', 'issued_on' => 'fecha de emisión', 'description' => 'descripción', 'patient_id' => 'paciente', 'clinic_id' => 'sede', 'coverage_id' => 'obra social', 'period' => 'período', 'sessions' => 'sesiones', 'unit_value' => 'valor unitario', 'amount' => 'importe', 'percentage' => 'porcentaje'])->validate();
        foreach (['point' => 5, 'number' => 8] as $key => $length) {
            if ((int) $data[$key] === 0) {
                throw ValidationException::withMessages([$key => 'Ingresá un número mayor que cero.']);
            }
            $data[$key] = str_pad((string) (int) $data[$key], $length, '0', STR_PAD_LEFT);
        }
        if (! $credit) {
            foreach (['unit_value', 'amount', 'percentage'] as $key) {
                $value = ExactDecimal::canonical($data[$key]);
                if ($value === null || ($key === 'amount' && ExactDecimal::minor($value) === 0) || ($key === 'percentage' && (ExactDecimal::minor($value) === 0 || ExactDecimal::minor($value) > 10000))) {
                    throw ValidationException::withMessages([$key => 'Ingresá un decimal válido, sin separadores de miles y con hasta dos decimales. Importe y porcentaje deben ser positivos; porcentaje hasta 100.']);
                }
                $data[$key] = $value;
            }
            if (! $data['institutional'] && (int) $data['sessions'] < 1) {
                throw ValidationException::withMessages(['sessions' => 'Confirmá las sesiones del comprobante ambulatorio.']);
            }
            if ($data['institutional'] && (! empty($data['patient_id']) || ! empty($data['authorization_id']) || ! empty($data['document_id']))) {
                throw ValidationException::withMessages(['patient_id' => 'Un comprobante institucional no se vincula a una ficha o documento individual.']);
            }
        }

        return $data;
    }
}
