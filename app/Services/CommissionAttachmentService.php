<?php

namespace App\Services;

use App\Models\LiquidacionClinica;
use App\Models\PrivateMedia;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CommissionAttachmentService
{
    public function attach(int $id, mixed $file, string $token): PrivateMedia
    {
        Gate::authorize('attach', LiquidacionClinica::findOrFail($id));
        Validator::make(['token' => $token], ['token' => 'required|uuid'])->validate();
        $metadata = app(DocumentUploadValidator::class)->validate($file);
        $uuid = (string) Str::uuid();
        $directory = 'originales/'.$uuid.'/';
        $written = false;
        try {
            return DB::transaction(function () use ($id, $file, $metadata, $token, $uuid, &$written) {
                $settlement = LiquidacionClinica::lockForUpdate()->findOrFail($id);
                Gate::authorize('attach', $settlement);
                $existing = $settlement->getMedia('original')->first(fn ($media) => $media->getCustomProperty('carga_id') === $token);
                if ($existing) {
                    if ($existing->getCustomProperty('sha256') !== $metadata['sha256'] || $existing->getCustomProperty('usuario_id') !== Auth::id() || $existing->getCustomProperty('nombre_original') !== $metadata['name']) {
                        throw ValidationException::withMessages(['file' => 'La solicitud de adjunto ya fue utilizada. Abrí una nueva carga.']);
                    }

                    return $existing;
                }
                $written = true;
                $media = $settlement->addMedia($file)->preservingOriginal()->usingFileName(Str::uuid().'.'.$metadata['extension'])->usingName(pathinfo($metadata['name'], PATHINFO_FILENAME))
                    ->withProperties(['uuid' => $uuid])->withCustomProperties(['nombre_original' => $metadata['name'], 'sha256' => $metadata['sha256'], 'usuario_id' => Auth::id(), 'carga_id' => $token])->toMediaCollection('original', 'documents');
                app(AuditService::class)->record($settlement, 'adjunto_rendicion', null, ['despues' => ['archivo' => $metadata['name'], 'sha256' => $metadata['sha256']]]);

                return $media;
            });
        } catch (\Throwable $error) {
            if ($written) {
                Storage::disk('documents')->deleteDirectory($directory);
            }
            throw $error;
        }
    }
}
