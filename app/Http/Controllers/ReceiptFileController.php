<?php

namespace App\Http\Controllers;

use App\Models\ReciboCobro;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class ReceiptFileController
{
    public function __invoke(Request $request, int $receiptId, int $mediaId)
    {
        $receipt = ReciboCobro::findOrFail($receiptId);
        Gate::authorize('view', $receipt);
        $media = $receipt->media()->whereKey($mediaId)->where('collection_name', 'original')->firstOrFail();
        abort_unless($media->disk === 'documents' && isset(config('receipts.mime_extensions')[$media->mime_type]), 404);
        $path = $media->getPathRelativeToRoot();
        abort_unless(Storage::disk('documents')->exists($path), 404);
        $absolute = Storage::disk('documents')->path($path);
        $hash = @hash_file('sha256', $absolute);
        $expected = $media->getCustomProperty('sha256');
        abort_unless(is_string($hash) && is_string($expected) && hash_equals($expected, $hash), 409, 'No se pudo verificar la integridad del original.');
        $headers = ['Content-Type' => $media->mime_type, 'X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'SAMEORIGIN', 'Content-Security-Policy' => "default-src 'none'; object-src 'self'; frame-ancestors 'self'", 'Pragma' => 'no-cache', 'Expires' => '0'];
        $response = ($media->mime_type === 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' || $request->boolean('download')) ? response()->download($absolute, $media->getCustomProperty('nombre_original'), $headers) : response()->file($absolute, $headers);
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');

        return $response;
    }
}
