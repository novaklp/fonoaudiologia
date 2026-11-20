<?php

namespace App\Services;

use App\Models\PrivateMedia;
use App\Models\ReciboCobro;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReceiptAttachmentService
{
    public function attach(int $id, mixed $file, string $token): PrivateMedia
    {
        Gate::authorize('attach', ReciboCobro::findOrFail($id));
        Validator::make(['token' => $token], ['token' => 'required|uuid'])->validate();
        $metadata = app(ReceiptUploadValidator::class)->validate($file);
        $uuid = (string) Str::uuid();
        $directory = 'originales/'.$uuid.'/';
        $written = false;
        try {
            return DB::transaction(function () use ($id, $file, $metadata, $token, $uuid, &$written) {
                $receipt = ReciboCobro::lockForUpdate()->findOrFail($id);
                Gate::authorize('attach', $receipt);
                $existing = $receipt->getMedia('original')->first(fn ($media) => $media->getCustomProperty('carga_id') === $token);
                if ($existing) {
                    if ($existing->getCustomProperty('sha256') !== $metadata['sha256'] || $existing->getCustomProperty('usuario_id') !== Auth::id() || $existing->getCustomProperty('nombre_original') !== $metadata['name']) {
                        throw ValidationException::withMessages(['file' => 'La solicitud de adjunto ya fue utilizada. Abrí una nueva carga.']);
                    }

                    return $existing;
                }
                $written = true;
                $media = $receipt->addMedia($file)->preservingOriginal()->usingFileName(Str::uuid().'.'.$metadata['extension'])->usingName(pathinfo($metadata['name'], PATHINFO_FILENAME))
                    ->withProperties(['uuid' => $uuid, 'mime_type' => $metadata['mime']])->withCustomProperties(['nombre_original' => $metadata['name'], 'sha256' => $metadata['sha256'], 'usuario_id' => Auth::id(), 'carga_id' => $token])->toMediaCollection('original', 'documents');
                app(AuditService::class)->record($receipt, 'adjunto_recibo', null, ['despues' => ['archivo' => $metadata['name'], 'sha256' => $metadata['sha256']]]);

                return $media;
            });
        } catch (\Throwable $error) {
            if ($written) {
                Storage::disk('documents')->deleteDirectory($directory);
            } throw $error;
        }
    }
}
