<?php

namespace App\Http\Controllers;

use App\Models\CobroBancario;
use App\Services\CobroExtractorService;
use App\Services\CobroMatcherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class CobroAnalyzeController
{
    public function __invoke(Request $request): JsonResponse
    {
        Gate::authorize('create', CobroBancario::class);

        $data = Validator::make($request->all(), [
            'file' => 'required|file|max:10240',
        ], [
            'file.required' => 'Subí una captura bancaria o un PDF de Orden de Pago.',
            'file.max' => 'El archivo no puede superar los 10 MiB.',
        ])->validate();

        $extraction = app(CobroExtractorService::class)->extract($data['file']);
        $match = app(CobroMatcherService::class)->match($extraction['data']);

        return response()->json([
            'ok' => $extraction['ok'],
            'error' => $extraction['error'],
            'extracted' => $extraction['data'],
            'match' => $match,
        ], 200, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
