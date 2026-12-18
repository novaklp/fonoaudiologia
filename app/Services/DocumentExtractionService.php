<?php

namespace App\Services;

use App\Models\Autorizacion;
use App\Models\Factura;
use App\Models\ObraSocial;
use App\Models\Paciente;
use Carbon\CarbonImmutable;
use Composer\CaBundle\CaBundle;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Smalot\PdfParser\Parser;

/** Read-only hybrid document extraction and cross-verification against patients and coverages. */
class DocumentExtractionService
{
    private const MONTHS = [
        'enero' => '01', 'febrero' => '02', 'marzo' => '03', 'abril' => '04',
        'mayo' => '05', 'junio' => '06', 'julio' => '07', 'agosto' => '08',
        'septiembre' => '09', 'setiembre' => '09', 'octubre' => '10', 'noviembre' => '11', 'diciembre' => '12',
    ];

    public function extractInvoice(mixed $invoiceFile, mixed $attendanceFile = null): array
    {
        Gate::authorize('create', Factura::class);
        if (! $invoiceFile && ! $attendanceFile) {
            throw ValidationException::withMessages(['file' => 'Subí la Factura C o la planilla de asistencia antes de verificar.']);
        }

        $validator = app(DocumentUploadValidator::class);
        $invoiceMeta = $invoiceFile ? $validator->validate($invoiceFile) : null;
        $attendanceMeta = $attendanceFile ? $validator->validate($attendanceFile) : null;

        $warnings = [];
        $usedLocal = false;
        $usedGemini = false;

        $raw = [];
        if ($invoiceFile instanceof UploadedFile && $invoiceMeta) {
            [$local, $textLength, $pdfError] = $invoiceMeta['mime'] === 'application/pdf'
                ? $this->parseInvoicePdf($invoiceFile)
                : [[], 0, null];
            if ($textLength >= 30) {
                $usedLocal = true;
            }
            if ($pdfError) {
                $warnings[] = $pdfError;
            }
            $raw = $local;

            if ($this->shouldCallGemini($invoiceMeta['mime'], $textLength, $raw, ['point', 'number', 'issued_on', 'amount', 'patient_dni'])) {
                [$gemini, $geminiWarning] = $this->callGemini($invoiceFile, $invoiceMeta['mime'], $this->invoiceGeminiPrompt());
                if ($gemini !== []) {
                    $usedGemini = true;
                    $raw = $this->mergeMissing($raw, $gemini);
                } elseif ($geminiWarning) {
                    $warnings[] = $geminiWarning;
                }
            }
        }

        $attendanceRaw = [];
        if ($attendanceFile instanceof UploadedFile && $attendanceMeta) {
            [$attLocal, $attLen, $attErr] = $attendanceMeta['mime'] === 'application/pdf'
                ? $this->parseAttendancePdf($attendanceFile)
                : [[], 0, null];
            if ($attLen >= 20) {
                $usedLocal = true;
            }
            if ($attErr) {
                $warnings[] = $attErr;
            }
            $attendanceRaw = $attLocal;

            if ($this->shouldCallGemini($attendanceMeta['mime'], $attLen, $attendanceRaw, ['sessions', 'period', 'patient_dni'])) {
                [$attGemini, $attGemWarn] = $this->callGemini($attendanceFile, $attendanceMeta['mime'], $this->attendanceGeminiPrompt());
                if ($attGemini !== []) {
                    $usedGemini = true;
                    $attendanceRaw = $this->mergeMissing($attendanceRaw, $attGemini);
                } elseif ($attGemWarn && $invoiceFile === null) {
                    $warnings[] = $attGemWarn;
                }
            }
        }

        if (! empty($raw['sessions']) && ! empty($attendanceRaw['sessions']) && (int) $raw['sessions'] !== (int) $attendanceRaw['sessions']) {
            $warnings[] = 'La cantidad de sesiones de la factura ('.$raw['sessions'].') no coincide con la planilla de asistencia ('.$attendanceRaw['sessions'].'). Revisala antes de guardar.';
        }
        if (! empty($raw['patient_dni']) && ! empty($attendanceRaw['patient_dni']) && $raw['patient_dni'] !== $attendanceRaw['patient_dni']) {
            $warnings[] = 'El DNI en la factura ('.$raw['patient_dni'].') no coincide con el DNI en la planilla ('.$attendanceRaw['patient_dni'].').';
        }
        $raw = $this->mergeMissing($raw, array_intersect_key($attendanceRaw, array_flip(['sessions', 'period', 'patient_dni', 'patient_name'])));

        $matchedPatient = $this->matchPatient($raw['patient_dni'] ?? null, $raw['patient_name'] ?? null);
        $detectedCoverage = $this->matchCoverage($raw['coverage_cuit'] ?? null, $raw['coverage_name'] ?? null);

        $inactivePatient = null;
        $patient = null;
        if ($matchedPatient && $matchedPatient->pac_estado === 'activo') {
            $patient = $matchedPatient;
            $patientStatus = 'active';
        } elseif ($matchedPatient) {
            $inactivePatient = $matchedPatient;
            $patientStatus = 'inactive';
            $warnings[] = 'El paciente '.$inactivePatient->pac_nombre_completo.' (DNI '.$inactivePatient->pac_dni.') figura '.$inactivePatient->pac_estado.' en el sistema. No se permite continuar la facturación para un paciente inactivo.';
        } elseif (! empty($raw['patient_dni']) || ! empty($raw['patient_name'])) {
            $patientStatus = 'not_found';
            $ref = trim(($raw['patient_name'] ?? '').(! empty($raw['patient_dni']) ? ' · DNI '.$raw['patient_dni'] : ''), ' ·');
            $warnings[] = 'El paciente leído en el archivo ('.$ref.') no está registrado en el sistema. Primero debés darlo de alta como paciente activo en Pacientes.';
        } else {
            $patientStatus = 'unknown';
            $warnings[] = 'No se pudo identificar automáticamente al paciente en el archivo. Seleccionalo manualmente abajo antes de finalizar.';
        }

        $clinic = $patient?->cli;
        $coverage = $detectedCoverage ?? $patient?->os;
        if ($patient && $detectedCoverage && $detectedCoverage->os_id !== $patient->pac_os_id) {
            $warnings[] = 'La obra social detectada en el comprobante ('.$detectedCoverage->os_nombre.') difiere de la ficha del paciente ('.$patient->os->os_nombre.'). Verificá cuál corresponde.';
        }

        $period = $raw['period'] ?? null;
        $periodFromFile = ! empty($raw['period']);
        if (! $period && ! empty($raw['issued_on']) && preg_match('/^(\d{4}-\d{2})-\d{2}$/', $raw['issued_on'], $m)) {
            $period = $m[1];
            $periodFromFile = true;
        }

        $authorization = $this->matchAuthorization($patient, $coverage, $period);
        $percentageFromFile = ! empty($raw['percentage']);
        $percentage = $raw['percentage'] ?? ($coverage ? ExactDecimal::canonical((string) $coverage->os_porcentaje_facturacion) : null);

        $fields = [
            'institutional' => false,
            'patient_id' => $patient ? (string) $patient->pac_id : '',
            'clinic_id' => $clinic ? (string) $clinic->cli_id : '',
            'coverage_id' => $coverage ? (string) $coverage->os_id : '',
            'authorization_id' => $authorization ? (string) $authorization->aut_id : '',
            'point' => $raw['point'] ?? '',
            'number' => $raw['number'] ?? '',
            'cae' => $raw['cae'] ?? '',
            'cae_expires' => $raw['cae_expires'] ?? '',
            'issued_on' => $raw['issued_on'] ?? '',
            'period' => $period ?? '',
            'sessions' => isset($raw['sessions']) ? (string) $raw['sessions'] : '',
            'unit_value' => $raw['unit_value'] ?? '',
            'amount' => $raw['amount'] ?? '',
            'percentage' => $percentage ?? '',
            'description' => $raw['description'] ?? '',
        ];

        $extractedKeys = [];
        if ($patient) {
            $extractedKeys[] = 'patient_id';
        }
        if ($detectedCoverage) {
            $extractedKeys[] = 'coverage_id';
        }
        if ($periodFromFile && $fields['period'] !== '') {
            $extractedKeys[] = 'period';
        }
        if ($percentageFromFile && $fields['percentage'] !== '') {
            $extractedKeys[] = 'percentage';
        }
        foreach (['point', 'number', 'cae', 'cae_expires', 'issued_on', 'sessions', 'unit_value', 'amount', 'description'] as $key) {
            if ($fields[$key] !== '') {
                $extractedKeys[] = $key;
            }
        }

        $profileKeys = [];
        if ($clinic) {
            $profileKeys[] = 'clinic_id';
        }
        if (! $detectedCoverage && $coverage) {
            $profileKeys[] = 'coverage_id';
        }
        if ($authorization) {
            $profileKeys[] = 'authorization_id';
        }
        if (! $percentageFromFile && $fields['percentage'] !== '') {
            $profileKeys[] = 'percentage';
        }

        $requiredLabels = [
            'patient_id' => 'Paciente',
            'clinic_id' => 'Sede / clínica',
            'coverage_id' => 'Obra social',
            'point' => 'Punto de venta',
            'number' => 'Número de comprobante',
            'issued_on' => 'Fecha de emisión',
            'period' => 'Período prestacional',
            'sessions' => 'Sesiones',
            'unit_value' => 'Valor unitario',
            'amount' => 'Importe real',
            'percentage' => 'Porcentaje aplicado',
            'description' => 'Descripción del comprobante',
        ];
        $missing = [];
        foreach ($requiredLabels as $key => $label) {
            if ($fields[$key] === '') {
                $missing[] = ['key' => $key, 'label' => $label];
            }
        }
        if ($fields['cae'] === '') {
            $warnings[] = 'CAE no detectado automáticamente: podés transcribirlo o guardar dejando constancia de revisión.';
        }

        $detected = $this->buildDetectedList([
            'Paciente en archivo' => $patient ? $patient->pac_nombre_completo.' (DNI '.$patient->pac_dni.')' : ($inactivePatient ? $inactivePatient->pac_nombre_completo.' (DNI '.$inactivePatient->pac_dni.' · '.$inactivePatient->pac_estado.')' : ($raw['patient_name'] ?? $raw['patient_dni'] ?? null)),
            'Obra social en archivo' => $detectedCoverage?->os_nombre ?? ($raw['coverage_name'] ?? (! empty($raw['coverage_cuit']) ? 'CUIT '.$raw['coverage_cuit'] : null)),
            'Comprobante' => ($fields['point'] !== '' && $fields['number'] !== '') ? str_pad($fields['point'], 5, '0', STR_PAD_LEFT).'-'.str_pad($fields['number'], 8, '0', STR_PAD_LEFT) : ($fields['number'] ?: null),
            'CAE' => $fields['cae'] ?: null,
            'Vencimiento CAE' => $fields['cae_expires'] ?: null,
            'Fecha de emisión' => $fields['issued_on'] ?: null,
            'Período prestacional' => $periodFromFile && $fields['period'] !== '' ? $fields['period'] : null,
            'Sesiones' => $fields['sessions'] ?: null,
            'Valor unitario' => $fields['unit_value'] !== '' ? '$ '.$fields['unit_value'] : null,
            'Importe real' => $fields['amount'] !== '' ? '$ '.$fields['amount'] : null,
            'Porcentaje en archivo' => $percentageFromFile && $fields['percentage'] !== '' ? $fields['percentage'].' %' : null,
            'Descripción' => $fields['description'] ?: null,
        ]);

        $profileSummary = $this->buildDetectedList([
            'Paciente en ficha' => $patient ? $patient->pac_nombre_completo.' (DNI '.$patient->pac_dni.')' : null,
            'Sede de ficha' => $clinic?->cli_nombre,
            'Obra social de ficha' => ($patient && ! $detectedCoverage) ? $coverage?->os_nombre : null,
            'Autorización sugerida' => $authorization ? ($authorization->aut_numero ?: '#'.$authorization->aut_id) : null,
            'Porcentaje según obra social' => (! $percentageFromFile && $fields['percentage'] !== '') ? $fields['percentage'].' %' : null,
        ]);

        return [
            'source' => $this->resolveSource($usedLocal, $usedGemini),
            'ready' => $missing === [] && ! in_array($patientStatus, ['inactive', 'not_found'], true),
            'fields' => $fields,
            'extracted_keys' => array_values(array_unique($extractedKeys)),
            'profile_keys' => array_values(array_unique($profileKeys)),
            'missing_keys' => array_column($missing, 'key'),
            'detected' => $detected,
            'profile_summary' => $profileSummary,
            'missing' => $missing,
            'warnings' => array_values(array_unique($warnings)),
            'matched' => [
                'patient_id' => $patient?->pac_id,
                'clinic_id' => $clinic?->cli_id,
                'coverage_id' => $coverage?->os_id,
                'authorization_id' => $authorization?->aut_id,
                'detected_dni' => $raw['patient_dni'] ?? null,
                'detected_name' => $raw['patient_name'] ?? null,
                'patient_status' => $patientStatus,
                'inactive_patient_name' => $inactivePatient?->pac_nombre_completo,
                'inactive_patient_state' => $inactivePatient?->pac_estado,
            ],
        ];
    }

    public function extractAuthorization(int $patientId, mixed $authFile): array
    {
        $patient = Paciente::with(['cli', 'os'])->findOrFail($patientId);
        Gate::authorize('view', $patient);
        Gate::authorize('create', Autorizacion::class);
        if (! $authFile) {
            throw ValidationException::withMessages(['file' => 'Seleccioná el archivo de la autorización antes de verificar.']);
        }

        $meta = app(DocumentUploadValidator::class)->validate($authFile);
        $warnings = [];
        $usedLocal = false;
        $usedGemini = false;
        $raw = [];

        if ($authFile instanceof UploadedFile) {
            [$local, $textLength, $pdfError] = $meta['mime'] === 'application/pdf'
                ? $this->parseAuthorizationPdf($authFile)
                : [[], 0, null];
            if ($textLength >= 30) {
                $usedLocal = true;
            }
            if ($pdfError) {
                $warnings[] = $pdfError;
            }
            $raw = $local;

            if ($this->shouldCallGemini($meta['mime'], $textLength, $raw, ['from', 'to', 'service', 'sessions'])) {
                [$gemini, $geminiWarning] = $this->callGemini($authFile, $meta['mime'], $this->authorizationGeminiPrompt());
                if ($gemini !== []) {
                    $usedGemini = true;
                    $raw = $this->mergeMissing($raw, $gemini);
                } elseif ($geminiWarning) {
                    $warnings[] = $geminiWarning;
                }
            }
        }

        if (! empty($raw['patient_dni']) && $raw['patient_dni'] !== $patient->pac_dni) {
            $warnings[] = 'El DNI detectado en el archivo ('.$raw['patient_dni'].') no coincide con el paciente actual ('.$patient->pac_nombre_completo.' · DNI '.$patient->pac_dni.'). Verificá que el archivo corresponda a este paciente.';
        } elseif (empty($raw['patient_dni'])) {
            $warnings[] = 'No se detectó el DNI del paciente en el archivo; verificá visualmente que pertenezca a '.$patient->pac_nombre_completo.'.';
        }

        $detectedCoverage = $this->matchCoverage($raw['coverage_cuit'] ?? null, $raw['coverage_name'] ?? null);
        $coverage = $detectedCoverage ?? $patient->os;
        if ($detectedCoverage && $detectedCoverage->os_id !== $patient->pac_os_id) {
            $warnings[] = 'La obra social detectada en la autorización ('.$detectedCoverage->os_nombre.') difiere de la obra social actual del paciente ('.$patient->os->os_nombre.').';
        }

        $fields = [
            'number' => $raw['number'] ?? '',
            'coverage_id' => $coverage ? (string) $coverage->os_id : '',
            'from' => $raw['from'] ?? '',
            'to' => $raw['to'] ?? '',
            'service' => $raw['service'] ?? '',
            'sessions' => isset($raw['sessions']) ? (string) $raw['sessions'] : '',
            'unit' => $raw['unit'] ?? '',
            'affiliate' => $raw['affiliate'] ?? ($patient->pac_numero_afiliado ?? ''),
            'conditions' => $raw['conditions'] ?? '',
        ];

        $requiredLabels = [
            'coverage_id' => 'Obra social',
            'from' => 'Vigencia desde',
            'to' => 'Vigencia hasta',
            'service' => 'Prestación autorizada',
        ];
        $missing = [];
        foreach ($requiredLabels as $key => $label) {
            if ($fields[$key] === '') {
                $missing[] = ['key' => $key, 'label' => $label];
            }
        }
        if ($fields['sessions'] !== '' && $fields['unit'] === '') {
            $missing[] = ['key' => 'unit', 'label' => 'Unidad de las sesiones'];
        }

        $extractedKeys = [];
        if ($detectedCoverage) {
            $extractedKeys[] = 'coverage_id';
        }
        foreach (['number', 'from', 'to', 'service', 'sessions', 'unit', 'affiliate', 'conditions'] as $key) {
            if (($raw[$key] ?? '') !== '' && $fields[$key] !== '') {
                $extractedKeys[] = $key;
            }
        }

        $profileKeys = [];
        if (! $detectedCoverage && $coverage) {
            $profileKeys[] = 'coverage_id';
        }
        if (($raw['affiliate'] ?? '') === '' && $fields['affiliate'] !== '') {
            $profileKeys[] = 'affiliate';
        }

        $detected = $this->buildDetectedList([
            'DNI en archivo' => $raw['patient_dni'] ?? null,
            'Obra social en archivo' => $detectedCoverage?->os_nombre ?? ($raw['coverage_name'] ?? (! empty($raw['coverage_cuit']) ? 'CUIT '.$raw['coverage_cuit'] : null)),
            'Número de autorización' => $fields['number'] ?: null,
            'Vigencia desde' => $fields['from'] ?: null,
            'Vigencia hasta' => $fields['to'] ?: null,
            'Prestación autorizada' => $fields['service'] ?: null,
            'Sesiones' => $fields['sessions'] ?: null,
            'Unidad' => $fields['unit'] ?: null,
            'Afiliado en archivo' => $raw['affiliate'] ?? null,
            'Condiciones' => $fields['conditions'] ?: null,
        ]);

        $profileSummary = $this->buildDetectedList([
            'Paciente en ficha' => $patient->pac_nombre_completo.' (DNI '.$patient->pac_dni.')',
            'Sede en ficha' => $patient->cli?->cli_nombre,
            'Obra social en ficha' => $detectedCoverage ? null : $coverage?->os_nombre,
            'Afiliado en ficha' => empty($raw['affiliate']) && $fields['affiliate'] !== '' ? $fields['affiliate'] : null,
        ]);

        return [
            'source' => $this->resolveSource($usedLocal, $usedGemini),
            'ready' => $missing === [],
            'fields' => $fields,
            'extracted_keys' => array_values(array_unique($extractedKeys)),
            'profile_keys' => array_values(array_unique($profileKeys)),
            'missing_keys' => array_column($missing, 'key'),
            'detected' => $detected,
            'profile_summary' => $profileSummary,
            'missing' => $missing,
            'warnings' => array_values(array_unique($warnings)),
            'matched' => [
                'patient_id' => $patient->pac_id,
                'clinic_id' => $patient->pac_cli_id,
                'coverage_id' => $coverage?->os_id,
                'detected_dni' => $raw['patient_dni'] ?? null,
                'dni_matches' => empty($raw['patient_dni']) ? null : $raw['patient_dni'] === $patient->pac_dni,
            ],
        ];
    }

    private function parseInvoicePdf(UploadedFile $file): array
    {
        [$text, $error] = $this->readPdfText($file);
        if ($text === '') {
            return [[], 0, $error];
        }

        $data = [];
        if (preg_match('/Punto\s+de\s+Venta\s*[:#]?\s*0*([0-9]{1,5}).{0,120}?Comp\.?\s*Nro\.?\s*[:#]?\s*0*([0-9]{1,8})/isu', $text, $m)
            || preg_match('/\b0*([0-9]{1,5})\s*-\s*0*([0-9]{4,8})\b/', $text, $m)) {
            $data['point'] = (string) (int) $m[1];
            $data['number'] = (string) (int) $m[2];
        }
        if (preg_match('/C\.?\s*A\.?\s*E\.?\s*(?:N°|Nº|Nro\.?)?\s*[:#]?\s*([0-9]{14})\b/iu', $text, $m)) {
            $data['cae'] = $m[1];
        }
        if (preg_match('/(?:Fecha\s+de\s+Vto\.?\s*(?:de\s*)?CAE|Vto\.?\s*CAE|Vencimiento\s*(?:de\s*)?CAE)\s*[:#]?\s*([0-9]{2}[\/\-][0-9]{2}[\/\-][0-9]{4}|[0-9]{4}-[0-9]{2}-[0-9]{2})/iu', $text, $m)) {
            $data['cae_expires'] = $this->normalizeDate($m[1]);
        }
        if (preg_match('/(?:Fecha\s+de\s+Emisi[oó]n|Emisi[oó]n)\s*[:#]?\s*([0-9]{2}[\/\-][0-9]{2}[\/\-][0-9]{4}|[0-9]{4}-[0-9]{2}-[0-9]{2})/iu', $text, $m)) {
            $data['issued_on'] = $this->normalizeDate($m[1]);
        }
        if (preg_match('/Per[ií]odo\s*(?:Facturado\s*Desde|Facturado|Prestacional)?\s*[:#]?\s*([^\r\n]{4,50})/iu', $text, $m)) {
            $data['period'] = $this->normalizePeriod($m[1]);
        }
        if (preg_match('/(?:Importe\s+Total|Total\s+Comprobante)\s*[:$]?\s*\$?\s*([0-9][0-9.,]*)/iu', $text, $m)) {
            $data['amount'] = $this->parseDecimal($m[1]);
        }
        if (preg_match('/(?:Precio\s+Unit\.?|Valor\s+Unitario|P\.?\s*Unit\.?)\s*[:$]?\s*\$?\s*([0-9][0-9.,]*)/iu', $text, $m)) {
            $data['unit_value'] = $this->parseDecimal($m[1]);
        }
        if (preg_match('/(?:Cantidad|Sesiones)\s*[:#]?\s*([0-9]{1,4})(?:[.,]00)?\b/iu', $text, $m)
            || preg_match('/\b([0-9]{1,3})\s+sesiones?\b/iu', $text, $m)) {
            $sessions = (int) $m[1];
            if ($sessions >= 1 && $sessions <= 65535) {
                $data['sessions'] = $sessions;
            }
        }
        if (preg_match('/(?:Concepto|Descripci[oó]n|Detalle|Producto\s*\/\s*Servicio)\h*[:#]\h*([^\r\n]{4,250})/iu', $text, $m)) {
            $data['description'] = trim($m[1]);
        }
        if (preg_match('/(?:DNI|D\.N\.I\.?|Documento)\h*[:#]?\h*([0-9][0-9.\h]{5,12}[0-9])/iu', $text, $m)) {
            $dni = preg_replace('/\D+/', '', $m[1]);
            if (strlen($dni) >= 7 && strlen($dni) <= 9) {
                $data['patient_dni'] = $dni;
            }
        }
        if (preg_match('/(?:Paciente|Beneficiario)\h*[:#]\h*([^\r\n]{3,120})/iu', $text, $m)) {
            $data['patient_name'] = trim($m[1]);
        }
        if (preg_match_all('/\b([0-9]{2}-?[0-9]{8}-?[0-9])\b/', $text, $matches)) {
            $cuits = array_map(fn ($v) => preg_replace('/\D+/', '', $v), $matches[1]);
            $matchedCuit = $this->firstKnownCoverageCuit($cuits);
            if ($matchedCuit !== null) {
                $data['coverage_cuit'] = $matchedCuit;
            } elseif (! empty($cuits)) {
                $data['coverage_cuit'] = end($cuits);
            }
        }
        if (preg_match('/(?:Apellido\s+y\s+Nombre\s*\/\s*Raz[oó]n\s+Social|Raz[oó]n\s+Social|Obra\s+Social)\h*[:#]\h*([^\r\n]{3,120})/iu', $text, $m)) {
            $data['coverage_name'] = trim($m[1]);
        }

        return [array_filter($data, fn ($v) => $v !== null && $v !== ''), mb_strlen($text), $error];
    }

    private function parseAttendancePdf(UploadedFile $file): array
    {
        [$text, $error] = $this->readPdfText($file);
        if ($text === '') {
            return [[], 0, $error];
        }

        $data = [];
        if (preg_match('/(?:DNI|D\.N\.I\.?|Documento)\s*[:#]?\s*([0-9][0-9.\s]{5,12}[0-9])/iu', $text, $m)) {
            $dni = preg_replace('/\D+/', '', $m[1]);
            if (strlen($dni) >= 7 && strlen($dni) <= 9) {
                $data['patient_dni'] = $dni;
            }
        }
        if (preg_match('/(?:Paciente|Beneficiario|Alumno)\s*[:#]?\s*([^\r\n]{3,120})/iu', $text, $m)) {
            $data['patient_name'] = trim($m[1]);
        }
        if (preg_match('/(?:Per[ií]odo|Mes)\s*[:#]?\s*([^\r\n]{4,40})/iu', $text, $m)) {
            $data['period'] = $this->normalizePeriod($m[1]);
        }
        if (preg_match('/(?:Total\s+de\s+sesiones|Sesiones\s+asistidas|Sesiones|Cantidad)\s*[:#]?\s*([0-9]{1,3})\b/iu', $text, $m)
            || preg_match('/\b([0-9]{1,3})\s+sesiones?\b/iu', $text, $m)) {
            $sessions = (int) $m[1];
            if ($sessions >= 1 && $sessions <= 65535) {
                $data['sessions'] = $sessions;
            }
        }

        return [array_filter($data, fn ($v) => $v !== null && $v !== ''), mb_strlen($text), $error];
    }

    private function parseAuthorizationPdf(UploadedFile $file): array
    {
        [$text, $error] = $this->readPdfText($file);
        if ($text === '') {
            return [[], 0, $error];
        }

        $data = [];
        if (preg_match('/(?:Autorizaci[oó]n\s*(?:N°|Nº|Nro\.?)|Orden\s*(?:N°|Nº|Nro\.?)|N[uú]mero\s*(?:de\s*Autorizaci[oó]n)?)\h*[:#]\h*([A-Z0-9\-\/]{3,40})/iu', $text, $m)) {
            $data['number'] = trim($m[1]);
        }
        if (preg_match('/Vigencia\h*[:#]?\h*([0-9]{2}[\/\-][0-9]{2}[\/\-][0-9]{4}|[0-9]{4}-[0-9]{2}-[0-9]{2})\s*(?:al|a|hasta|-)\s*([0-9]{2}[\/\-][0-9]{2}[\/\-][0-9]{4}|[0-9]{4}-[0-9]{2}-[0-9]{2})/iu', $text, $m)) {
            $data['from'] = $this->normalizeDate($m[1]);
            $data['to'] = $this->normalizeDate($m[2]);
        } else {
            if (preg_match('/(?:Vigente\s+desde|Vigencia\s+desde|Desde)\h*[:#]\h*([0-9]{2}[\/\-][0-9]{2}[\/\-][0-9]{4}|[0-9]{4}-[0-9]{2}-[0-9]{2})/iu', $text, $m)) {
                $data['from'] = $this->normalizeDate($m[1]);
            }
            if (preg_match('/(?:Vigente\s+hasta|Vigencia\s+hasta|Hasta)\h*[:#]\h*([0-9]{2}[\/\-][0-9]{2}[\/\-][0-9]{4}|[0-9]{4}-[0-9]{2}-[0-9]{2})/iu', $text, $m)) {
                $data['to'] = $this->normalizeDate($m[1]);
            }
        }
        if (preg_match('/(?:Prestaci[oó]n(?:\s+autorizada)?|Pr[aá]ctica|M[oó]dulo)\h*[:#]\h*([^\r\n]{3,200})/iu', $text, $m)) {
            $data['service'] = trim($m[1]);
        }
        if (preg_match('/([0-9]{1,3})\s*sesiones?\s*(por\s+mes|mensuales?|por\s+semana|semanales?|en\s+total|totales?)?/iu', $text, $m)) {
            $sessions = (int) $m[1];
            if ($sessions >= 1 && $sessions <= 65535) {
                $data['sessions'] = $sessions;
            }
            if (! empty($m[2])) {
                $data['unit'] = $this->normalizeUnit($m[2]);
            }
        } elseif (preg_match('/(?:Cantidad(?:\s+de)?\s+sesiones|Sesiones)\s*[:#]?\s*([0-9]{1,3})\b/iu', $text, $m)) {
            $sessions = (int) $m[1];
            if ($sessions >= 1 && $sessions <= 65535) {
                $data['sessions'] = $sessions;
            }
        }
        if (empty($data['unit']) && preg_match('/\b(por\s+mes|mensual(?:es)?|por\s+semana|semanal(?:es)?|en\s+total|total(?:es)?)\b/iu', $text, $m)) {
            $data['unit'] = $this->normalizeUnit($m[1]);
        }
        if (preg_match('/(?:N°?\s*de?\s*Afiliado|Afiliado|Credencial)\s*[:#]?\s*([A-Z0-9\-\/]{4,40})/iu', $text, $m)) {
            $data['affiliate'] = trim($m[1]);
        }
        if (preg_match('/(?:Observaciones|Condiciones)\s*[:#]?\s*([^\r\n]{3,400})/iu', $text, $m)) {
            $data['conditions'] = trim($m[1]);
        }
        if (preg_match('/(?:DNI|D\.N\.I\.?|Documento)\s*[:#]?\s*([0-9][0-9.\s]{5,12}[0-9])/iu', $text, $m)) {
            $dni = preg_replace('/\D+/', '', $m[1]);
            if (strlen($dni) >= 7 && strlen($dni) <= 9) {
                $data['patient_dni'] = $dni;
            }
        }
        if (preg_match_all('/\b([0-9]{2}-?[0-9]{8}-?[0-9])\b/', $text, $matches)) {
            $cuits = array_map(fn ($v) => preg_replace('/\D+/', '', $v), $matches[1]);
            $matchedCuit = $this->firstKnownCoverageCuit($cuits);
            if ($matchedCuit !== null) {
                $data['coverage_cuit'] = $matchedCuit;
            }
        }
        if (preg_match('/(?:Obra\s+Social|Cobertura)\s*[:#]?\s*([^\r\n]{3,120})/iu', $text, $m)) {
            $data['coverage_name'] = trim($m[1]);
        }

        return [array_filter($data, fn ($v) => $v !== null && $v !== ''), mb_strlen($text), $error];
    }

    private function readPdfText(UploadedFile $file): array
    {
        try {
            $text = (new Parser)->parseFile($file->getRealPath())->getText();
            $normalized = trim((string) preg_replace("/[ \t]+/", ' ', $text));

            return [$normalized, null];
        } catch (\Throwable) {
            return ['', 'El PDF no contiene texto digital legible localmente; completá los datos manualmente o habilitá lectura con Gemini API para escaneos.'];
        }
    }

    private function shouldCallGemini(string $mime, int $textLength, array $local, array $keyFields): bool
    {
        if (str_starts_with($mime, 'image/')) {
            return true;
        }
        if ($textLength < 40) {
            return true;
        }
        foreach ($keyFields as $field) {
            if (empty($local[$field])) {
                return true;
            }
        }

        return false;
    }

    private function callGemini(UploadedFile $file, string $mime, string $prompt): array
    {
        $apiKey = (string) config('services.gemini.api_key');
        if ($apiKey === '') {
            if (str_starts_with($mime, 'image/')) {
                return [[], 'La lectura automática de imágenes o PDFs escaneados requiere configurar GEMINI_API_KEY en .env. Podés completar los datos manualmente en este formulario.'];
            }

            return [[], null];
        }

        $model = (string) config('services.gemini.model', 'gemini-3-flash-preview');
        $endpoint = rtrim((string) config('services.gemini.endpoint', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $bytes = file_get_contents($file->getRealPath());
        if ($bytes === false) {
            return [[], 'No se pudo leer el archivo para enviarlo a verificación.'];
        }

        $guard = app(GeminiGuardService::class);
        $cacheScope = 'doc:'.substr(hash('sha256', $prompt), 0, 12);
        $sha256 = hash('sha256', $bytes);
        $cached = $guard->getCached($cacheScope, $sha256);
        if ($cached !== null) {
            return [$cached, null];
        }

        $quotaError = $guard->consumeQuota();
        if ($quotaError !== null) {
            return [[], $quotaError];
        }

        try {
            $response = Http::timeout(30)
                ->withOptions(['verify' => CaBundle::getSystemCaRootBundlePath()])
                ->acceptJson()
                ->post($endpoint.'/models/'.$model.':generateContent?key='.urlencode($apiKey), [
                    'contents' => [[
                        'parts' => [
                            ['text' => $prompt],
                            ['inline_data' => ['mime_type' => $mime, 'data' => base64_encode($bytes)]],
                        ],
                    ]],
                    'generationConfig' => [
                        'response_mime_type' => 'application/json',
                        'temperature' => 0,
                        'maxOutputTokens' => 4096,
                    ],
                ]);
        } catch (ConnectionException) {
            return [[], 'No se pudo conectar con Gemini API (revisá tu conexión a internet o certificados TLS). Completá los datos manualmente.'];
        } catch (\Throwable) {
            return [[], 'No hubo respuesta de Gemini API al analizar el documento. Completá los datos manualmente.'];
        }

        if (! $response->successful()) {
            $status = $response->status();

            return [[], match (true) {
                in_array($status, [401, 403], true) => 'La clave GEMINI_API_KEY configurada en .env fue rechazada por Gemini API (HTTP '.$status.'). Verificá la clave o completá los datos manualmente.',
                $status === 429 => 'Gemini API alcanzó el límite de cuota o solicitudes (HTTP 429). Reintentá en unos segundos o completá los datos manualmente.',
                in_array($status, [400, 404], true) => 'Gemini API rechazó la solicitud o el modelo configurado (HTTP '.$status.'). Verificá GEMINI_MODEL en .env o completá los datos manualmente.',
                default => 'Gemini API no pudo procesar el archivo (HTTP '.$status.'). Podés completar los datos manualmente.',
            }];
        }

        $text = data_get($response->json(), 'candidates.0.content.parts.0.text');
        if (! is_string($text) || trim($text) === '') {
            return [[], 'Gemini API no devolvió contenido legible para este archivo. Completá los datos manualmente.'];
        }

        $decoded = json_decode($text, true);
        if (! is_array($decoded)) {
            $trimmed = preg_replace('/^```(?:json)?\s*|\s*```$/', '', trim($text));
            $decoded = json_decode((string) $trimmed, true);
        }

        if (! is_array($decoded)) {
            return [[], 'Gemini API respondió en un formato no interpretable para este archivo. Completá los datos manualmente.'];
        }

        $sanitized = $this->sanitizeGeminiPayload($decoded);
        $guard->putCached($cacheScope, $sha256, $sanitized);

        return [$sanitized, null];
    }

    private function sanitizeGeminiPayload(array $raw): array
    {
        $out = [];
        if (isset($raw['point']) && preg_match('/0*([0-9]{1,5})/', (string) $raw['point'], $m) && (int) $m[1] > 0) {
            $out['point'] = (string) (int) $m[1];
        }
        if (isset($raw['number']) && is_scalar($raw['number'])) {
            $val = trim((string) $raw['number']);
            if ($val !== '') {
                $out['number'] = preg_match('/^0*[0-9]{1,8}$/', $val) ? (string) (int) $val : mb_substr($val, 0, 255);
            }
        }
        if (isset($raw['cae']) && preg_match('/([0-9]{14})/', (string) $raw['cae'], $m)) {
            $out['cae'] = $m[1];
        }
        foreach (['cae_expires', 'issued_on', 'from', 'to'] as $dateKey) {
            if (! empty($raw[$dateKey]) && is_string($raw[$dateKey])) {
                $normalized = $this->normalizeDate($raw[$dateKey]);
                if ($normalized !== null) {
                    $out[$dateKey] = $normalized;
                }
            }
        }
        if (! empty($raw['period']) && is_string($raw['period'])) {
            $period = $this->normalizePeriod($raw['period']);
            if ($period !== null) {
                $out['period'] = $period;
            }
        }
        if (isset($raw['sessions']) && is_numeric($raw['sessions'])) {
            $sessions = (int) $raw['sessions'];
            if ($sessions >= 1 && $sessions <= 65535) {
                $out['sessions'] = $sessions;
            }
        }
        foreach (['unit_value', 'amount', 'percentage'] as $decimalKey) {
            if (isset($raw[$decimalKey]) && is_scalar($raw[$decimalKey])) {
                $dec = $this->parseDecimal((string) $raw[$decimalKey]);
                if ($dec !== null) {
                    $out[$decimalKey] = $dec;
                }
            }
        }
        if (! empty($raw['unit']) && is_string($raw['unit'])) {
            $unit = $this->normalizeUnit($raw['unit']);
            if ($unit !== null) {
                $out['unit'] = $unit;
            }
        }
        if (! empty($raw['patient_dni']) && is_scalar($raw['patient_dni'])) {
            $dni = preg_replace('/\D+/', '', (string) $raw['patient_dni']);
            if (strlen($dni) >= 7 && strlen($dni) <= 9) {
                $out['patient_dni'] = $dni;
            }
        }
        if (! empty($raw['coverage_cuit']) && is_scalar($raw['coverage_cuit'])) {
            $cuit = preg_replace('/\D+/', '', (string) $raw['coverage_cuit']);
            if (strlen($cuit) === 11) {
                $out['coverage_cuit'] = $cuit;
            }
        }
        foreach (['patient_name', 'coverage_name', 'description', 'service', 'affiliate', 'conditions'] as $strKey) {
            if (! empty($raw[$strKey]) && is_string($raw[$strKey])) {
                $val = trim($raw[$strKey]);
                if ($val !== '' && strtolower($val) !== 'null') {
                    $out[$strKey] = mb_substr($val, 0, 500);
                }
            }
        }

        return $out;
    }

    private function invoiceGeminiPrompt(): string
    {
        return 'Analizá este comprobante argentino (Factura C de ARCA/AFIP) y devolvé ÚNICAMENTE un objeto JSON válido con las claves exactas: {"point": string|null, "number": string|null, "cae": string|null, "cae_expires": "YYYY-MM-DD"|null, "issued_on": "YYYY-MM-DD"|null, "period": "YYYY-MM"|null, "sessions": int|null, "unit_value": "1234.56"|null, "amount": "1234.56"|null, "percentage": "100.00"|null, "description": string|null, "patient_dni": string|null, "patient_name": string|null, "coverage_cuit": string|null, "coverage_name": string|null}. NO inventes datos faltantes: si un campo no aparece explícitamente legible, usá null.';
    }

    private function attendanceGeminiPrompt(): string
    {
        return 'Analizá esta planilla de asistencia fonoaudiológica y devolvé ÚNICAMENTE un objeto JSON válido con: {"patient_dni": string|null, "patient_name": string|null, "period": "YYYY-MM"|null, "sessions": int|null}. NO inventes ni supongas datos que no figuren en el documento.';
    }

    private function authorizationGeminiPrompt(): string
    {
        return 'Analizá esta autorización médica/prestacional y devolvé ÚNICAMENTE un objeto JSON válido con las claves exactas: {"number": string|null, "from": "YYYY-MM-DD"|null, "to": "YYYY-MM-DD"|null, "service": string|null, "sessions": int|null, "unit": "total"|"mes"|"semana"|null, "affiliate": string|null, "conditions": string|null, "patient_dni": string|null, "patient_name": string|null, "coverage_cuit": string|null, "coverage_name": string|null}. NO inventes datos faltantes: si no es legible, usá null.';
    }

    private function normalizeDate(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
        }
        if (preg_match('/^(\d{2})[\/\-](\d{2})[\/\-](\d{4})$/', $value, $m)) {
            $year = (int) $m[3];
            $month = (int) $m[2];
            $day = (int) $m[1];

            return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
        }

        return null;
    }

    private function normalizePeriod(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('/\b(20\d{2})[-\/](0[1-9]|1[0-2])\b/', $value, $m)) {
            return $m[1].'-'.$m[2];
        }
        if (preg_match('/\b(?:0?[1-9]|[12]\d|3[01])[\/\-](0[1-9]|1[0-2])[\/\-](20\d{2})\b/', $value, $m)) {
            return $m[2].'-'.$m[1];
        }
        if (preg_match('/\b(0[1-9]|1[0-2])[\/\-](20\d{2})\b/', $value, $m)) {
            return $m[2].'-'.$m[1];
        }
        $lower = mb_strtolower($value);
        foreach (self::MONTHS as $name => $month) {
            if (str_contains($lower, $name) && preg_match('/\b(20\d{2})\b/', $lower, $ym)) {
                return $ym[1].'-'.$month;
            }
        }

        return null;
    }

    private function parseDecimal(string $raw): ?string
    {
        $raw = preg_replace('/[^\d.,]/', '', trim($raw));
        if ($raw === '' || $raw === null) {
            return null;
        }
        if (str_contains($raw, ',') && str_contains($raw, '.')) {
            $normalized = strrpos($raw, ',') > strrpos($raw, '.')
                ? str_replace(['.', ','], ['', '.'], $raw)
                : str_replace(',', '', $raw);
        } elseif (str_contains($raw, ',')) {
            $parts = explode(',', $raw);
            $normalized = count($parts) === 2 && strlen($parts[1]) <= 2
                ? $parts[0].'.'.$parts[1]
                : str_replace(',', '', $raw);
        } else {
            $normalized = $raw;
        }

        return ExactDecimal::canonical($normalized);
    }

    private function normalizeUnit(string $value): ?string
    {
        $lower = mb_strtolower(trim($value));
        if (str_contains($lower, 'mes') || str_contains($lower, 'mensual')) {
            return 'mes';
        }
        if (str_contains($lower, 'seman')) {
            return 'semana';
        }
        if (str_contains($lower, 'total')) {
            return 'total';
        }

        return null;
    }

    private function firstKnownCoverageCuit(array $cuits): ?string
    {
        $known = ObraSocial::whereNotNull('os_cuit')->pluck('os_cuit')
            ->map(fn ($cuit) => preg_replace('/\D+/', '', (string) $cuit))
            ->filter(fn ($cuit) => strlen($cuit) === 11)
            ->all();
        foreach ($cuits as $cuit) {
            if (in_array($cuit, $known, true)) {
                return $cuit;
            }
        }

        return null;
    }

    private function matchPatient(?string $dni, ?string $name): ?Paciente
    {
        if ($dni) {
            $byDni = Paciente::with(['cli', 'os'])->where('pac_dni', $dni)->first();
            if ($byDni) {
                return $byDni;
            }
        }
        if ($name) {
            $clean = mb_strtolower(trim($name));
            $matches = Paciente::with(['cli', 'os'])->get()->filter(function (Paciente $p) use ($clean) {
                $target = mb_strtolower(trim($p->pac_nombre_completo));

                return $target === $clean || (mb_strlen($clean) >= 6 && (str_contains($clean, $target) || str_contains($target, $clean)));
            });
            if ($matches->count() === 1) {
                return $matches->first();
            }
        }

        return null;
    }

    private function matchCoverage(?string $cuit, ?string $name): ?ObraSocial
    {
        if ($cuit) {
            $cleanCuit = preg_replace('/\D+/', '', $cuit);
            $match = ObraSocial::whereNotNull('os_cuit')->get()->first(fn (ObraSocial $os) => preg_replace('/\D+/', '', (string) $os->os_cuit) === $cleanCuit);
            if ($match) {
                return $match;
            }
        }
        if ($name) {
            $clean = mb_strtolower(trim($name));
            $matches = ObraSocial::orderBy('os_id')->get()->filter(function (ObraSocial $os) use ($clean) {
                $target = mb_strtolower(trim($os->os_nombre));

                return $target === $clean || (mb_strlen($clean) >= 4 && (str_contains($clean, $target) || str_contains($target, $clean)));
            });
            if ($matches->count() === 1) {
                return $matches->first();
            }
        }

        return null;
    }

    private function matchAuthorization(?Paciente $patient, ?ObraSocial $coverage, ?string $period): ?Autorizacion
    {
        if (! $patient) {
            return null;
        }
        $query = Autorizacion::where('aut_pac_id', $patient->pac_id)->where('aut_estado', 'validada');
        if ($coverage) {
            $query->where('aut_os_id', $coverage->os_id);
        }
        if ($period && preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $period)) {
            $start = CarbonImmutable::createFromFormat('!Y-m', $period)->startOfMonth()->toDateString();
            $end = CarbonImmutable::createFromFormat('!Y-m', $period)->endOfMonth()->toDateString();
            $query->whereDate('aut_vigente_desde', '<=', $end)->whereDate('aut_vigente_hasta', '>=', $start);
        }
        $rows = $query->orderByDesc('aut_vigente_hasta')->get();

        return $rows->count() === 1 ? $rows->first() : null;
    }

    private function mergeMissing(array $primary, array $secondary): array
    {
        foreach ($secondary as $key => $value) {
            if (($primary[$key] ?? null) === null || $primary[$key] === '') {
                $primary[$key] = $value;
            }
        }

        return $primary;
    }

    private function resolveSource(bool $usedLocal, bool $usedGemini): string
    {
        if ($usedLocal && $usedGemini) {
            return 'hibrido';
        }
        if ($usedGemini) {
            return 'gemini';
        }
        if ($usedLocal) {
            return 'pdf_local';
        }

        return 'manual';
    }

    private function buildDetectedList(array $pairs): array
    {
        $items = [];
        foreach ($pairs as $label => $value) {
            if ($value !== null && $value !== '') {
                $items[] = ['label' => $label, 'value' => (string) $value];
            }
        }

        return $items;
    }
}
