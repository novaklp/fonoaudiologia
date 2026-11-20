<?php

namespace App\Services;

use DOMDocument;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class ReceiptUploadValidator
{
    private function reject(): never
    {
        throw ValidationException::withMessages(['file' => 'Seleccioná un Word DOCX válido sin macros, PDF, JPG o PNG.']);
    }

    private function xml(ZipArchive $zip, string $name): DOMDocument
    {
        $xml = $zip->getFromName($name);
        if (! is_string($xml) || stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            $this->reject();
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $document = new DOMDocument;
            if (! $document->loadXML($xml, LIBXML_NONET)) {
                $this->reject();
            }

            return $document;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    public function validate(mixed $file): array
    {
        Validator::make(['file' => $file], ['file' => ['required', 'file', 'extensions:docx,pdf,jpg,jpeg,png', 'max:'.config('documents.max_file_kb')]], [], ['file' => 'archivo'])->validate();
        if (strtolower($file->getClientOriginalExtension()) !== 'docx') {
            return app(DocumentUploadValidator::class)->validate($file);
        }
        $name = $file->getClientOriginalName();
        if (mb_strlen($name) > 255 || preg_match('/[\x00-\x1F\x7F]/u', $name)) {
            throw ValidationException::withMessages(['file' => 'El nombre del archivo es demasiado largo o contiene caracteres no permitidos.']);
        }
        $zip = new ZipArchive;
        // libzip on Windows may reject long Livewire filenames. Inspect a bounded private copy.
        $temporary = tempnam(sys_get_temp_dir(), 'rec-');
        $opened = false;
        try {
            if ($temporary === false || ! @copy($file->getRealPath(), $temporary)) {
                throw ValidationException::withMessages(['file' => 'No se pudo verificar el Word. Volvé a seleccionarlo.']);
            }
            if ($zip->open($temporary, ZipArchive::CHECKCONS) !== true) {
                $this->reject();
            }
            $opened = true;
            if ($zip->numFiles > 2048) {
                $this->reject();
            }
            $expanded = 0;
            $names = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                if (! $entry || preg_match('~(^/|(^|/)\.\.(/|$)|\\\\|vbaproject)~i', $entry['name']) || isset($names[$entry['name']])) {
                    $this->reject();
                }
                $names[$entry['name']] = true;
                $expanded += $entry['size'];
                if ($expanded > 50 * 1024 * 1024) {
                    throw ValidationException::withMessages(['file' => 'El DOCX contiene más de 50 MiB descomprimidos.']);
                }
            }
            $types = $this->xml($zip, '[Content_Types].xml');
            foreach ($types->getElementsByTagName('*') as $type) {
                if (stripos($type->getAttribute('ContentType'), 'macroenabled') !== false || stripos($type->getAttribute('ContentType'), 'vbaproject') !== false) {
                    $this->reject();
                }
            }
            $relations = $this->xml($zip, '_rels/.rels');
            $main = null;
            foreach ($relations->getElementsByTagNameNS('http://schemas.openxmlformats.org/package/2006/relationships', 'Relationship') as $relation) {
                if (in_array($relation->getAttribute('Type'), ['http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument', 'http://purl.oclc.org/ooxml/officeDocument/relationships/officeDocument'], true)) {
                    if ($main !== null || $relation->getAttribute('TargetMode') === 'External') {
                        $this->reject();
                    }
                    $main = ltrim($relation->getAttribute('Target'), '/');
                }
            }
            if (! $main || ! isset($names[$main])) {
                $this->reject();
            }
            $contentType = null;
            foreach ($types->getElementsByTagNameNS('http://schemas.openxmlformats.org/package/2006/content-types', 'Override') as $type) {
                if ($type->getAttribute('PartName') === '/'.$main) {
                    $contentType = $type->getAttribute('ContentType');
                }
            }
            if ($contentType === null) {
                foreach ($types->getElementsByTagNameNS('http://schemas.openxmlformats.org/package/2006/content-types', 'Default') as $type) {
                    if ($type->getAttribute('Extension') === pathinfo($main, PATHINFO_EXTENSION)) {
                        $contentType = $type->getAttribute('ContentType');
                    }
                }
            }
            if ($contentType !== 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml') {
                $this->reject();
            }
            $document = $this->xml($zip, $main)->documentElement;
            if ($document?->localName !== 'document' || ! in_array($document->namespaceURI, ['http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'http://purl.oclc.org/ooxml/wordprocessingml/main'], true)) {
                $this->reject();
            }
        } finally {
            if ($opened) {
                $zip->close();
            }
            if (is_string($temporary) && is_file($temporary)) {
                unlink($temporary);
            }
        }

        $hash = hash_file('sha256', $file->getRealPath());
        if ($hash === false) {
            throw ValidationException::withMessages(['file' => 'No se pudo leer el archivo. Volvé a seleccionarlo.']);
        }

        return ['name' => $name, 'mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'size' => $file->getSize(), 'sha256' => $hash, 'extension' => 'docx'];
    }
}
