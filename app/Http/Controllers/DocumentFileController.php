<?php

namespace App\Http\Controllers;

use App\Models\DocumentoPeriodo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class DocumentFileController
{
    public function __invoke(Request $request, int $patientId, int $documentId)
    {
        $document = DocumentoPeriodo::with('media')->where('doc_pac_id', $patientId)->whereKey($documentId)->firstOrFail();
        Gate::authorize('view', $document);
        $media = $document->getFirstMedia('original');
        abort_unless($media && $media->disk === 'documents' && isset(config('documents.mime_extensions')[$media->mime_type]), 404);
        $relative = $media->getPathRelativeToRoot();
        abort_unless($document->doc_ruta_privada === $relative && Storage::disk('documents')->exists($relative), 404);
        $path = Storage::disk('documents')->path($relative);
        $hash = @hash_file('sha256', $path);
        abort_unless(is_string($hash) && hash_equals($document->doc_sha256, $hash), 409, 'No se pudo verificar la integridad del original.');
        $headers = ['Content-Type' => $media->mime_type, 'Cache-Control' => 'private, no-store, max-age=0', 'Pragma' => 'no-cache', 'Expires' => '0', 'X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'SAMEORIGIN', 'Content-Security-Policy' => "default-src 'none'; object-src 'self'; frame-ancestors 'self'"];

        $response = $request->boolean('download') ? response()->download($path, $document->doc_nombre_original, $headers) : response()->file($path, $headers);
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');

        return $response;
    }
}
