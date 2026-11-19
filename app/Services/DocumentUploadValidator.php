<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class DocumentUploadValidator
{
    /** Validate only: this method never writes files, records or audit events. */
    public function validate(mixed $file): array
    {
        Validator::make(['file' => $file], [
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:'.config('documents.max_file_kb')],
        ], [
            'file.mimes' => 'El archivo debe contener un PDF, una imagen JPEG o una imagen PNG.',
            'file.extensions' => 'La extensión del archivo debe ser PDF, JPG, JPEG o PNG.',
            'file.max' => 'El archivo supera el tamaño máximo permitido de '.config('documents.max_file_kb').' KiB.',
        ], ['file' => 'archivo'])->validate();

        /** @var UploadedFile $file */
        $name = $file->getClientOriginalName();
        if (mb_strlen($name) > 255 || preg_match('/[\x00-\x1F\x7F]/u', $name)) {
            throw ValidationException::withMessages(['file' => 'El nombre del archivo es demasiado largo o contiene caracteres no permitidos.']);
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        $extensions = config('documents.mime_extensions');
        if (! isset($extensions[$mime])) {
            throw ValidationException::withMessages(['file' => 'El contenido del archivo no corresponde a un formato permitido.']);
        }
        $hash = hash_file('sha256', $file->getRealPath());
        if ($hash === false) {
            throw ValidationException::withMessages(['file' => 'No se pudo leer el archivo. Volvé a seleccionarlo.']);
        }

        return ['name' => $name, 'mime' => $mime, 'size' => $file->getSize(), 'sha256' => $hash, 'extension' => $extensions[$mime]];
    }
}
