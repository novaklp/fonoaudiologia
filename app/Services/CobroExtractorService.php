<?php

namespace App\Services;

use App\Models\CobroBancario;
use Carbon\CarbonImmutable;
use Composer\CaBundle\CaBundle;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;

class CobroExtractorService
{
    private const MAX_BYTES = 10485760;

    private const ALLOWED_MIMES = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    /** @return array{ok: bool, error: ?string, data: array<string, mixed>} */
    public function extract(UploadedFile $file): array
    {
        Gate::authorize('create', CobroBancario::class);

        $empty = $this->emptyPayload();

        if (! $file->isValid()) {
            return ['ok' => false, 'error' => 'El archivo no se recibió correctamente. Podés completar los datos manualmente.', 'data' => $empty];
        }

        $size = (int) $file->getSize();
        if ($size <= 0 || $size > self::MAX_BYTES) {
            return ['ok' => false, 'error' => 'El archivo supera el límite de 10 MiB o está vacío. Completá los datos manualmente.', 'data' => $empty];
        }

        $path = $file->getRealPath();
        $mime = $path ? (new \finfo(FILEINFO_MIME_TYPE))->file($path) : $file->getMimeType();
        if (! in_array($mime, self::ALLOWED_MIMES, true)) {
            return ['ok' => false, 'error' => 'Formato no admitido. Subí un archivo PDF, JPG, PNG o WEBP.', 'data' => $empty];
        }

        $apiKey = trim((string) config('services.gemini.api_key', ''));
        if ($apiKey === '') {
            return ['ok' => false, 'error' => 'No hay clave GEMINI_API_KEY configurada en .env. Podés cargar el cobro manualmente.', 'data' => $empty];
        }

        $model = trim((string) config('services.gemini.model', 'gemini-3-flash-preview')) ?: 'gemini-3-flash-preview';
        $endpoint = rtrim((string) config('services.gemini.endpoint', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $rawBytes = $path ? file_get_contents($path) : false;
        if ($rawBytes === false) {
            return ['ok' => false, 'error' => 'No se pudo leer el archivo subido. Completá los datos manualmente.', 'data' => $empty];
        }

        $guard = app(GeminiGuardService::class);
        $sha256 = hash('sha256', $rawBytes);
        $cached = $guard->getCached('cobro', $sha256);
        if ($cached !== null) {
            return [
                'ok' => true,
                'error' => null,
                'data' => $cached,
            ];
        }

        $quotaError = $guard->consumeQuota();
        if ($quotaError !== null) {
            return ['ok' => false, 'error' => $quotaError, 'data' => $empty];
        }

        try {
            $response = Http::timeout(30)
                ->withOptions(['verify' => CaBundle::getSystemCaRootBundlePath()])
                ->acceptJson()
                ->post($endpoint.'/models/'.$model.':generateContent?key='.urlencode($apiKey), [
                    'contents' => [[
                        'parts' => [
                            ['text' => $this->prompt()],
                            ['inline_data' => ['mime_type' => $mime, 'data' => base64_encode($rawBytes)]],
                        ],
                    ]],
                    'generationConfig' => [
                        'response_mime_type' => 'application/json',
                        'temperature' => 0,
                        'maxOutputTokens' => 4096,
                    ],
                ]);
        } catch (ConnectionException) {
            return ['ok' => false, 'error' => 'No se pudo conectar con Gemini API. Revisá tu conexión o completá el formulario manualmente.', 'data' => $empty];
        } catch (\Throwable $e) {
            report($e);

            return ['ok' => false, 'error' => 'Ocurrió un error al consultar Gemini API. Podés continuar cargando manualmente.', 'data' => $empty];
        }

        if (! $response->successful()) {
            $status = $response->status();
            $message = match (true) {
                in_array($status, [401, 403], true) => 'La clave GEMINI_API_KEY fue rechazada por Gemini API (HTTP '.$status.'). Continuá manualmente.',
                $status === 429 => 'Gemini API alcanzó el límite temporal de consultas (HTTP 429). Reintentá en unos segundos o continuá manualmente.',
                $status === 503 => 'Gemini API está temporalmente sobrecargada (HTTP 503). Reintentá en unos segundos o continuá manualmente.',
                in_array($status, [400, 404], true) => 'Gemini API rechazó el modelo o la solicitud (HTTP '.$status.'). Verificá GEMINI_MODEL en .env.',
                default => 'Gemini API no pudo analizar el comprobante (HTTP '.$status.'). Continuá manualmente.',
            };

            return ['ok' => false, 'error' => $message, 'data' => $empty];
        }

        $text = data_get($response->json(), 'candidates.0.content.parts.0.text');
        if (! is_string($text) || trim($text) === '') {
            return ['ok' => false, 'error' => 'Gemini API no devolvió datos legibles para este archivo. Completá el formulario manualmente.', 'data' => $empty];
        }

        $decoded = json_decode($text, true);
        if (! is_array($decoded)) {
            $trimmed = preg_replace('/^```(?:json)?\s*|\s*```$/', '', trim($text));
            $decoded = json_decode((string) $trimmed, true);
        }

        if (! is_array($decoded)) {
            return ['ok' => false, 'error' => 'La respuesta de Gemini API no tuvo un formato JSON válido. Continuá manualmente.', 'data' => $empty];
        }

        $sanitized = $this->sanitize($decoded);
        $guard->putCached('cobro', $sha256, $sanitized);

        return [
            'ok' => true,
            'error' => null,
            'data' => $sanitized,
        ];
    }

    private function prompt(): string
    {
        return <<<'PROMPT'
Analizá este comprobante bancario argentino (captura de transferencia / extracto bancario o PDF de Orden de Pago de obra social / prepaga).
Devolvé ÚNICAMENTE un objeto JSON válido con estas claves exactas:
{
  "tipo_documento": "transferencia_bancaria" | "orden_pago_pdf" | "otro",
  "fecha_acreditacion": "YYYY-MM-DD" | null,
  "banco": "BNA" | "Provincia" | "LINK" | string | null,
  "emisor_nombre": string | null,
  "emisor_cuit": "11 digitos sin guiones" | null,
  "referencia_bancaria": string | null,
  "nro_op_oficial": string | null,
  "nro_facturas_mencionadas": ["string"],
  "importe_bruto": "12345.67" | null,
  "retencion": "0.00" | null,
  "importe_neto": "12345.67" | null,
  "observaciones_detectadas": string | null
}
Reglas estrictas:
- NO inventes datos faltantes: si un campo no es legible, devolvé null (o [] en nro_facturas_mencionadas).
- Expresá los importes con punto decimal y sin separadores de miles (ej. "147447.39").
- Si el comprobante solo informa el importe acreditado sin retenciones, colocá ese importe en importe_neto e importe_bruto y "0.00" en retencion.
- En nro_facturas_mencionadas incluí todos los números de Factura C que aparezcan explícitamente (ej. "00002-00000203" o "203").
PROMPT;
    }

    /** @return array<string, mixed> */
    private function emptyPayload(): array
    {
        return [
            'tipo_documento' => 'otro',
            'fecha_acreditacion' => null,
            'banco' => null,
            'emisor_nombre' => null,
            'emisor_cuit' => null,
            'referencia_bancaria' => null,
            'nro_op_oficial' => null,
            'nro_facturas_mencionadas' => [],
            'importe_bruto' => null,
            'retencion' => '0.00',
            'importe_neto' => null,
            'observaciones_detectadas' => null,
        ];
    }

    /** @return array<string, mixed> */
    private function sanitize(array $raw): array
    {
        $out = $this->emptyPayload();

        $docType = is_string($raw['tipo_documento'] ?? null) ? trim($raw['tipo_documento']) : 'otro';
        $out['tipo_documento'] = in_array($docType, ['transferencia_bancaria', 'orden_pago_pdf', 'otro'], true) ? $docType : 'otro';

        if (! empty($raw['fecha_acreditacion']) && is_string($raw['fecha_acreditacion'])) {
            $out['fecha_acreditacion'] = $this->normalizeDate($raw['fecha_acreditacion']);
        }

        foreach (['banco', 'emisor_nombre', 'referencia_bancaria', 'nro_op_oficial', 'observaciones_detectadas'] as $textKey) {
            if (isset($raw[$textKey]) && is_scalar($raw[$textKey])) {
                $val = trim((string) $raw[$textKey]);
                if ($val !== '') {
                    $out[$textKey] = mb_substr($val, 0, $textKey === 'observaciones_detectadas' ? 1000 : 255);
                }
            }
        }

        if (! empty($raw['emisor_cuit']) && is_scalar($raw['emisor_cuit'])) {
            $cuit = preg_replace('/\D+/', '', (string) $raw['emisor_cuit']);
            if (strlen((string) $cuit) === 11) {
                $out['emisor_cuit'] = $cuit;
            }
        }

        if (is_array($raw['nro_facturas_mencionadas'] ?? null)) {
            $mentions = [];
            foreach ($raw['nro_facturas_mencionadas'] as $item) {
                if (is_scalar($item)) {
                    $clean = trim((string) $item);
                    if ($clean !== '') {
                        $mentions[] = mb_substr($clean, 0, 50);
                    }
                }
            }
            $out['nro_facturas_mencionadas'] = array_values(array_unique($mentions));
        }

        $gross = $this->parseMoney($raw['importe_bruto'] ?? null);
        $withheld = $this->parseMoney($raw['retencion'] ?? null);
        $net = $this->parseMoney($raw['importe_neto'] ?? null);

        if ($withheld === null) {
            $withheld = '0.00';
        }
        if ($gross === null && $net !== null) {
            $gross = CollectionService::decimal(ExactDecimal::minor($net) + ExactDecimal::minor($withheld));
        } elseif ($net === null && $gross !== null) {
            $grossMinor = ExactDecimal::minor($gross);
            $withheldMinor = ExactDecimal::minor($withheld);
            $net = $grossMinor >= $withheldMinor
                ? CollectionService::decimal($grossMinor - $withheldMinor)
                : $gross;
        }

        $out['importe_bruto'] = $gross;
        $out['retencion'] = $withheld;
        $out['importe_neto'] = $net;

        return $out;
    }

    private function normalizeDate(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $m[1].'-'.$m[2].'-'.$m[3] : null;
        }
        if (preg_match('/^(\d{2})[\/\-](\d{2})[\/\-](\d{4})/', $value, $m)) {
            return checkdate((int) $m[2], (int) $m[1], (int) $m[3]) ? $m[3].'-'.$m[2].'-'.$m[1] : null;
        }

        try {
            return CarbonImmutable::parse($value, config('consultorio.timezone'))->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function parseMoney(mixed $value): ?string
    {
        if ($value === null || $value === '' || is_bool($value) || is_array($value)) {
            return null;
        }
        $str = trim((string) $value);
        $str = preg_replace('/[^0-9,.\-]/', '', $str) ?? '';
        if ($str === '' || str_starts_with($str, '-')) {
            return null;
        }

        if (str_contains($str, ',') && str_contains($str, '.')) {
            $lastComma = strrpos($str, ',');
            $lastDot = strrpos($str, '.');
            if ($lastComma > $lastDot) {
                $str = str_replace('.', '', $str);
                $str = str_replace(',', '.', $str);
            } else {
                $str = str_replace(',', '', $str);
            }
        } elseif (str_contains($str, ',')) {
            $parts = explode(',', $str);
            $str = count($parts) === 2 && strlen($parts[1]) <= 2
                ? $parts[0].'.'.$parts[1]
                : str_replace(',', '', $str);
        }

        return ExactDecimal::canonical($str);
    }
}
