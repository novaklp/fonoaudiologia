<?php

namespace App\Services;

use App\Models\Autorizacion;
use App\Models\DocumentoPeriodo;
use App\Models\Paciente;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DocumentService
{
    public const TYPES = ['asistencia' => 'Planilla de asistencia', 'autorizacion' => 'Original de autorización', 'factura' => 'Comprobante adjunto', 'informe' => 'Informe de tratamiento', 'otro' => 'Otro documento'];

    public function upload(int $patientId, array $input, mixed $file, string $token): DocumentoPeriodo
    {
        Gate::authorize('create', DocumentoPeriodo::class);
        $metadata = app(DocumentUploadValidator::class)->validate($file);
        $data = array_intersect_key($input, array_flip(['type', 'period', 'authorization_id', 'notes']));
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $data[$key] = trim($value);
            }
        }
        foreach (['period', 'authorization_id', 'notes'] as $key) {
            if (($data[$key] ?? null) === '') {
                $data[$key] = null;
            }
        }
        $data['token'] = $token;
        $data = Validator::make($data, [
            'type' => 'required|in:'.implode(',', array_keys(self::TYPES)),
            'period' => ['exclude_if:type,autorizacion', 'required', 'date_format:Y-m'],
            'authorization_id' => 'nullable|required_if:type,autorizacion|integer|exists:autorizaciones,aut_id',
            'notes' => 'nullable|string|max:3000', 'token' => 'required|uuid',
        ], ['authorization_id.required_if' => 'Seleccioná la autorización a la que pertenece este original.'], ['type' => 'tipo de documento', 'period' => 'período', 'authorization_id' => 'autorización', 'notes' => 'observaciones'])->validate();
        // Never repeat a transaction that has written files: SQL retries cannot roll files back.
        $directory = 'originales/'.Str::uuid().'/';
        $stored = false;
        try {
            return DB::transaction(function () use ($patientId, $data, $file, $metadata, $directory, &$stored) {
                $patient = Paciente::lockForUpdate()->findOrFail($patientId);
                Gate::authorize('view', $patient);
                $authorization = ! empty($data['authorization_id']) ? Autorizacion::with('os')->where('aut_pac_id', $patientId)->find($data['authorization_id']) : null;
                if (! empty($data['authorization_id']) && ! $authorization) {
                    throw ValidationException::withMessages(['authorization_id' => 'La autorización no pertenece a este paciente.']);
                }
                $existing = DocumentoPeriodo::where('doc_carga_id', $data['token'])->first();
                if ($existing) {
                    if ($existing->doc_pac_id !== $patientId || $existing->doc_usu_id !== Auth::id() || $existing->doc_sha256 !== $metadata['sha256'] || $existing->doc_tipo !== $data['type'] || $existing->doc_periodo !== ($data['period'] ?? null) || $existing->doc_aut_id !== $authorization?->aut_id) {
                        throw ValidationException::withMessages(['record' => 'Esta carga ya fue utilizada. Cerrá el formulario y abrí una nueva carga.']);
                    }

                    return $existing;
                }
                $patient->load(['cli', 'os']);
                $confirmed = $authorization?->aut_datos_confirmados ?? [];
                $context = ['paciente' => $patient->pac_nombre_completo, 'dni' => $patient->pac_dni, 'sede' => $patient->cli->cli_nombre,
                    'obra_social' => $confirmed['obra_social']['nombre'] ?? $authorization?->os->os_nombre ?? $patient->os->os_nombre,
                    'autorizacion' => $authorization ? ($authorization->aut_numero ?: '#'.$authorization->aut_id) : null,
                    'vigente_desde' => $authorization?->aut_vigente_desde?->toDateString(), 'vigente_hasta' => $authorization?->aut_vigente_hasta?->toDateString(), 'estado_autorizacion' => $authorization?->aut_estado];
                $document = DocumentoPeriodo::create(['doc_pac_id' => $patientId, 'doc_periodo' => $data['period'] ?? null, 'doc_tipo' => $data['type'], 'doc_aut_id' => $authorization?->aut_id,
                    'doc_nombre_original' => $metadata['name'], 'doc_ruta_privada' => '', 'doc_sha256' => $metadata['sha256'], 'doc_usu_id' => Auth::id(), 'doc_carga_id' => $data['token'], 'doc_contexto' => $context, 'doc_observaciones' => $data['notes'] ?? null]);
                // UUID is chosen before writing, so compensation also works if the copy fails mid-operation.
                $stored = true;
                $media = $document->addMedia($file)->preservingOriginal()->usingFileName(Str::uuid().'.'.$metadata['extension'])
                    ->usingName(pathinfo($metadata['name'], PATHINFO_FILENAME))->withProperties(['uuid' => basename(rtrim($directory, '/'))])->toMediaCollection('original', 'documents');
                $document->doc_ruta_privada = $media->getPathRelativeToRoot();
                $document->save();
                app(AuditService::class)->record($document, 'carga_documento');

                return $document->load('media');
            });
        } catch (\Throwable $error) {
            if ($stored) {
                Storage::disk('documents')->deleteDirectory($directory);
            }
            throw $error;
        }
    }
}
