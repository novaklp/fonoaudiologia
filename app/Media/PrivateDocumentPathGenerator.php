<?php

namespace App\Media;

use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\PathGenerator\PathGenerator;

class PrivateDocumentPathGenerator implements PathGenerator
{
    public function getPath(Media $media): string
    {
        if (! Str::isUuid($media->uuid)) {
            throw new \RuntimeException('El archivo no tiene identificador privado válido.');
        }

        return 'originales/'.$media->uuid.'/';
    }

    public function getPathForConversions(Media $media): string
    {
        return $this->getPath($media).'conversions/';
    }

    public function getPathForResponsiveImages(Media $media): string
    {
        return $this->getPath($media).'responsive/';
    }
}
