<?php

namespace App\Livewire;

use App\Models\AuditoriaLog;
use App\Models\Autorizacion;
use App\Models\Clinica;
use App\Models\Configuracion;
use App\Models\DocumentoPeriodo;
use App\Models\Factura;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\ResolucionArancelaria;
use App\Services\AuthorizationService;
use App\Services\DocumentExtractionService;
use App\Services\DocumentService;
use App\Services\DocumentUploadValidator;
use App\Services\HistoryPresenter;
use App\Services\InvoiceAttachmentService;
use App\Services\InvoiceData;
use App\Services\InvoiceReplacementService;
use App\Services\InvoiceService;
use App\Services\SaltoCronologicoService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class InvoiceDirectory extends Component
{
    use WithFileUploads, WithPagination;

    public $attachment;

    public $invoiceUpload;

    public $attendanceUpload;

    public $reportUpload;

    public int $wizardStep = 1;

    #[Locked]
    public int $maxValidatedStep = 0;

    public bool $requiresReport = false;

    public bool $registerPresentationNow = false;

    public array $initialPresentation = ['date' => '', 'channel' => '', 'destination' => '', 'notes' => ''];

    public bool $showQuickAuth = false;

    public array $quickAuth = [];

    public $quickAuthUpload;

    #[Locked]
    public ?string $quickAuthUploadToken = null;

    public ?string $quickAuthStatus = null;

    public ?array $verification = null;

    #[Locked]
    public ?string $attachmentToken = null;

    #[Locked]
    public ?string $invoiceUploadToken = null;

    #[Locked]
    public ?string $attendanceUploadToken = null;

    #[Locked]
    public ?string $reportUploadToken = null;

    public function attach(): void
    {
        Gate::authorize('create', Factura::class);
        try {
            app(InvoiceAttachmentService::class)->attach($this->selected ?? 0, $this->attachment, $this->attachmentToken ?? '');
        } catch (ValidationException $e) {
            $this->errors($e, 'attachmentForm');
        } catch (\Throwable $error) {
            report($error);
            $this->addError('attachmentForm.file', 'No se pudo guardar el archivo. Reintentá la carga; si continúa revisá el almacenamiento.');

            return;
        }
        $this->resetValidation();
        $this->reset('attachment');
        $this->attachmentToken = (string) Str::uuid();
        session()->flash('status', 'Original conservado con su huella y auditoría.');
    }

    public string $search = '';

    public string $period = '';

    public string $status = '';

    #[Url(as: 'paciente')]
    public string $patient = '';

    public bool $showForm = false;

    public bool $showDetails = false;

    public bool $showPresentation = false;

    #[Locked]
    public ?int $selected = null;

    #[Locked]
    public ?int $creditSource = null;

    #[Locked]
    public ?string $token = null;

    #[Locked]
    public ?string $version = null;

    public array $form = [];

    public array $presentation = [];

    public bool $showReplacement = false;

    public string $replacementSearch = '';

    public string $replacementTarget = '';

    public array $replacementForm = ['reason' => '', 'confirmed' => false];

    #[Locked]
    public ?int $replacementReviewed = null;

    #[Locked]
    public ?string $replacementVersion = null;

    public function updatedReplacementTarget(): void
    {
        $this->replacementReviewed = null;
        $this->replacementVersion = null;
        $this->replacementForm['confirmed'] = false;
    }

    public function replaceInvoice(int $id): void
    {
        Gate::authorize('create', Factura::class);
        $source = Factura::findOrFail($id);
        Gate::authorize('view', $source);
        abort_unless($source->fac_tipo === 'FC', 422);
        $this->selected = $id;
        $this->resetValidation();
        $this->replacementSearch = '';
        $this->replacementTarget = '';
        $this->replacementReviewed = null;
        $this->replacementVersion = null;
        $this->replacementForm = ['reason' => '', 'confirmed' => false];
        $this->showForm = false;
        $this->showPresentation = false;
        $this->showDetails = false;
        $this->showReplacement = true;
    }

    public function reviewReplacement(): void
    {
        Gate::authorize('create', Factura::class);
        try {
            Validator::make(['target_id' => $this->replacementTarget], ['target_id' => 'required|integer|min:1|exists:facturas,fac_id'], [], ['target_id' => 'factura nueva'])->validate();
            $preview = app(InvoiceReplacementService::class)->preview($this->selected ?? 0, (int) $this->replacementTarget);
        } catch (ValidationException $e) {
            $this->errors($e, 'replacementForm');
        }
        $this->resetValidation();
        $this->replacementReviewed = $preview['target']->fac_id;
        $this->replacementVersion = $preview['version'];
        $this->replacementForm['confirmed'] = false;
    }

    public function saveReplacement(): void
    {
        Gate::authorize('create', Factura::class);
        try {
            if (! $this->replacementReviewed || ! $this->replacementVersion) {
                throw ValidationException::withMessages(['record' => 'Primero seleccioná la factura nueva y revisá la comparación.']);
            }
            $row = app(InvoiceReplacementService::class)->link($this->selected ?? 0, $this->replacementReviewed, $this->replacementForm['reason'] ?? '', $this->replacementForm['confirmed'] ?? false, $this->replacementVersion);
        } catch (ValidationException $e) {
            $this->errors($e, 'replacementForm');
        }
        $this->resetValidation();
        $this->showReplacement = false;
        $this->show($row->fac_id);
        session()->flash('status', $row->notaCredito()->exists() ? 'Reemplazo vinculado. Se conservaron ambos comprobantes y su NC.' : 'Reemplazo administrativo vinculado sin NC. La factura anterior salió de cartera exigible.');
    }

    public function mount(): void
    {
        Gate::authorize('viewAny', Factura::class);
        if (request()->filled('comprobante')) {
            abort_unless(ctype_digit((string) request('comprobante')), 404);
            $this->show((int) request('comprobante'));
        }
    }

    public function updated($property): void
    {
        if (in_array($property, ['search', 'period', 'status', 'patient'], true)) {
            $this->resetPage();
        }
        if ($property === 'form.institutional') {
            $this->form['patient_id'] = '';
            $this->form['authorization_id'] = '';
            $this->form['document_id'] = '';
            $this->requiresReport = false;
            $this->reset('attendanceUpload', 'reportUpload');
        }
        if (in_array($property, ['form.patient_id', 'form.period'], true)) {
            $this->form['authorization_id'] = '';
            $this->form['document_id'] = '';
        }
        if ($property === 'form.patient_id') {
            $this->showQuickAuth = false;
            $this->quickAuthStatus = null;
        }
        if ($property === 'form.coverage_id') {
            $this->syncInitialPresentationFromCoverage(true);
        }
        if ($property === 'initialPresentation.channel') {
            $coverage = ! empty($this->form['coverage_id']) ? ObraSocial::find($this->form['coverage_id']) : null;
            $dest = $coverage?->presentacionDestino($this->initialPresentation['channel'] ?? null);
            if ($dest) {
                $this->initialPresentation['destination'] = $dest;
            }
        }
        if ($property === 'presentation.channel' && $this->selected) {
            $invoice = Factura::with('os')->find($this->selected);
            $dest = $invoice?->os?->presentacionDestino($this->presentation['channel'] ?? null);
            if ($dest) {
                $this->presentation['destination'] = $dest;
            }
        }
        if (in_array($property, ['invoiceUpload', 'attendanceUpload'], true)) {
            $this->verification = null;
        }
        if ($property === 'invoiceUpload' || str_starts_with($property, 'form.')) {
            $this->maxValidatedStep = 0;
        }
        if (in_array($property, ['attendanceUpload', 'requiresReport', 'reportUpload'], true) && $this->maxValidatedStep >= 2) {
            $this->maxValidatedStep = 1;
        }
    }

    private function validateStepOne(): void
    {
        if (! ($this->form['institutional'] ?? false)) {
            $status = $this->verification['matched']['patient_status'] ?? null;
            if ($status === 'not_found') {
                $ref = trim(($this->verification['matched']['detected_name'] ?? '').(! empty($this->verification['matched']['detected_dni']) ? ' · DNI '.$this->verification['matched']['detected_dni'] : ''), ' ·');
                throw ValidationException::withMessages([
                    'form.patient_id' => 'El paciente leído en el archivo ('.($ref ?: 'sin identificar').') no está registrado en el sistema. Dalo de alta como paciente activo en Pacientes antes de continuar.',
                ]);
            }
            if ($status === 'inactive') {
                $name = $this->verification['matched']['inactive_patient_name'] ?? 'El paciente';
                throw ValidationException::withMessages([
                    'form.patient_id' => $name.' figura inactivo en el sistema. No se permite continuar la facturación para un paciente inactivo.',
                ]);
            }
            if (! empty($this->verification['matched']['detected_dni']) && ! empty($this->form['patient_id'])) {
                $selectedPatient = Paciente::find($this->form['patient_id']);
                $detectedDni = (string) $this->verification['matched']['detected_dni'];
                if ($selectedPatient && $selectedPatient->pac_dni !== $detectedDni) {
                    throw ValidationException::withMessages([
                        'form.patient_id' => 'El comprobante verificado corresponde al DNI '.$detectedDni.', pero el paciente seleccionado es '.$selectedPatient->pac_nombre_completo.' (DNI '.$selectedPatient->pac_dni.'). Seleccioná el paciente correcto antes de continuar.',
                    ]);
                }
            }
        }
        if ($this->invoiceUpload) {
            try {
                app(DocumentUploadValidator::class)->validate($this->invoiceUpload);
            } catch (ValidationException $e) {
                $this->errors($e, 'invoiceUploadFile');
            }
        }
        try {
            app(InvoiceData::class)->validate($this->form, false);
        } catch (ValidationException $e) {
            $this->errors($e, 'form');
        }
        if (! ($this->form['institutional'] ?? false) && ! empty($this->form['patient_id'])) {
            $patient = Paciente::find($this->form['patient_id']);
            if ($patient && $patient->pac_estado !== 'activo') {
                throw ValidationException::withMessages([
                    'form.patient_id' => 'El paciente '.$patient->pac_nombre_completo.' figura inactivo en el sistema. Solo se permite facturar a pacientes activos.',
                ]);
            }
            if (! Autorizacion::where('aut_pac_id', $this->form['patient_id'])->exists()) {
                throw ValidationException::withMessages([
                    'form.authorization_id' => 'Este paciente no tiene ninguna autorización cargada en su ficha. Cargala con el acceso rápido "+ Cargar autorización ahora" antes de continuar.',
                ]);
            }
        }
        $this->maxValidatedStep = max($this->maxValidatedStep, 1);
    }

    private function validateStepTwo(): void
    {
        if ($this->form['institutional'] ?? false) {
            if ($this->attendanceUpload) {
                throw ValidationException::withMessages(['attendanceUpload' => 'La planilla de asistencia individual solo se adjunta en facturas ambulatorias con paciente.']);
            }
            if ($this->reportUpload) {
                throw ValidationException::withMessages(['reportUpload' => 'El informe de tratamiento individual solo se adjunta en facturas ambulatorias con paciente.']);
            }
            $this->maxValidatedStep = max($this->maxValidatedStep, 2);

            return;
        }
        $coverage = ! empty($this->form['coverage_id']) ? ObraSocial::find($this->form['coverage_id']) : null;
        $requiresAttendance = $coverage ? (bool) $coverage->os_req_planilla : true;
        if ($requiresAttendance && ! $this->attendanceUpload) {
            throw ValidationException::withMessages([
                'attendanceUpload' => 'La planilla de asistencia es obligatoria para '.($coverage?->os_nombre ?? 'esta obra social').' para avanzar a la Etapa 3.',
            ]);
        }
        if ($this->attendanceUpload) {
            try {
                app(DocumentUploadValidator::class)->validate($this->attendanceUpload);
            } catch (ValidationException $e) {
                $this->errors($e, 'attendanceUploadFile');
            }
        }
        if ($this->requiresReport) {
            if (! $this->reportUpload) {
                throw ValidationException::withMessages([
                    'reportUpload' => 'Marcaste que este período requiere informe de tratamiento: adjuntá el archivo del informe para continuar.',
                ]);
            }
            try {
                app(DocumentUploadValidator::class)->validate($this->reportUpload);
            } catch (ValidationException $e) {
                $this->errors($e, 'reportUploadFile');
            }
        }
        $this->maxValidatedStep = max($this->maxValidatedStep, 2);
    }

    public function openQuickAuth(): void
    {
        Gate::authorize('create', Autorizacion::class);
        $patientId = (int) ($this->form['patient_id'] ?? 0);
        abort_unless($patientId > 0, 422);
        $patient = Paciente::findOrFail($patientId);
        Gate::authorize('view', $patient);
        $this->resetValidation();
        $this->reset('quickAuthUpload');
        $this->quickAuthUploadToken = (string) Str::uuid();
        $this->quickAuthStatus = null;
        $this->quickAuth = [
            'number' => '',
            'coverage_id' => (string) (($this->form['coverage_id'] ?? '') ?: $patient->pac_os_id),
            'from' => '',
            'to' => '',
            'service' => '',
            'sessions' => '',
            'unit' => '',
            'affiliate' => $patient->pac_numero_afiliado ?? '',
            'conditions' => '',
            'confirm' => true,
        ];
        $this->showQuickAuth = true;
    }

    public function cancelQuickAuth(): void
    {
        $this->showQuickAuth = false;
        $this->reset('quickAuthUpload');
    }

    public function saveQuickAuth(): void
    {
        Gate::authorize('create', Autorizacion::class);
        $patientId = (int) ($this->form['patient_id'] ?? 0);
        abort_unless($patientId > 0, 422);
        if ($this->quickAuthUpload) {
            try {
                app(DocumentUploadValidator::class)->validate($this->quickAuthUpload);
            } catch (ValidationException $e) {
                $this->errors($e, 'quickAuthUploadFile');
            }
        }
        try {
            $saved = app(AuthorizationService::class)->save($patientId, null, $this->quickAuth);
        } catch (ValidationException $e) {
            $this->errors($e, 'quickAuth');
        }
        if ($this->quickAuthUpload) {
            app(DocumentService::class)->upload(
                $patientId,
                ['type' => 'autorizacion', 'authorization_id' => $saved->aut_id, 'notes' => 'Original adjunto desde carga rápida en Facturación'],
                $this->quickAuthUpload,
                $this->quickAuthUploadToken ?? (string) Str::uuid()
            );
        }
        $this->form['authorization_id'] = (string) $saved->aut_id;
        $this->showQuickAuth = false;
        $this->reset('quickAuthUpload');
        $this->resetValidation();
        $this->quickAuthStatus = 'Autorización '.($saved->aut_numero ?: '#'.$saved->aut_id).' cargada y vinculada. Ya podés continuar.';
    }

    public function setWizardStep(int $step): void
    {
        $target = max(1, min(3, $step));
        if ($target <= $this->wizardStep) {
            $this->wizardStep = $target;
            $this->resetValidation();

            return;
        }
        if ($target >= 2) {
            try {
                $this->validateStepOne();
            } catch (ValidationException $e) {
                $this->wizardStep = 1;
                throw $e;
            }
        }
        if ($target === 3) {
            try {
                $this->validateStepTwo();
            } catch (ValidationException $e) {
                $this->wizardStep = 2;
                throw $e;
            }
            $this->syncInitialPresentationFromCoverage(false);
        }
        $this->wizardStep = $target;
        $this->resetValidation();
    }

    public function nextWizardStep(): void
    {
        $this->setWizardStep($this->wizardStep + 1);
    }

    public function prevWizardStep(): void
    {
        $this->setWizardStep($this->wizardStep - 1);
    }

    private function syncInitialPresentationFromCoverage(bool $force): void
    {
        $coverage = ! empty($this->form['coverage_id']) ? ObraSocial::find($this->form['coverage_id']) : null;
        if (($this->initialPresentation['date'] ?? '') === '') {
            $this->initialPresentation['date'] = now(config('consultorio.timezone'))->format('Y-m-d\TH:i');
        }
        if (! $coverage) {
            return;
        }
        $channel = $coverage->presentacionCanal() ?? '';
        $destination = $coverage->presentacionDestino($channel ?: null) ?? '';
        if ($force || ($this->initialPresentation['channel'] ?? '') === '') {
            $this->initialPresentation['channel'] = $channel;
        }
        if ($force || ($this->initialPresentation['destination'] ?? '') === '') {
            $this->initialPresentation['destination'] = $destination;
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'period', 'status', 'patient');
        $this->resetPage();
    }

    public function create(): void
    {
        Gate::authorize('create', Factura::class);
        $this->resetValidation();
        $this->reset('invoiceUpload', 'attendanceUpload', 'reportUpload', 'quickAuthUpload');
        $this->wizardStep = 1;
        $this->maxValidatedStep = 0;
        $this->requiresReport = false;
        $this->registerPresentationNow = false;
        $this->showQuickAuth = false;
        $this->quickAuthStatus = null;
        $this->initialPresentation = ['date' => now(config('consultorio.timezone'))->format('Y-m-d\TH:i'), 'channel' => '', 'destination' => '', 'notes' => ''];
        $this->verification = null;
        $this->creditSource = null;
        $this->token = (string) Str::uuid();
        $this->invoiceUploadToken = (string) Str::uuid();
        $this->attendanceUploadToken = (string) Str::uuid();
        $this->reportUploadToken = (string) Str::uuid();
        $this->form = ['institutional' => false, 'patient_id' => Paciente::whereKey($this->patient)->where('pac_estado', 'activo')->exists() ? $this->patient : '', 'clinic_id' => '', 'coverage_id' => '', 'authorization_id' => '', 'document_id' => '', 'resolution_id' => '',
            'point' => Configuracion::where('cfg_clave', 'punto_venta')->value('cfg_valor') ?? '', 'number' => '', 'cae' => '', 'cae_expires' => '', 'issued_on' => '', 'period' => '', 'sessions' => '', 'unit_value' => '', 'amount' => '', 'percentage' => '', 'description' => '', 'notes' => ''];
        $this->showReplacement = false;
        $this->showDetails = false;
        $this->showPresentation = false;
        $this->showForm = true;
    }

    public function verifyUpload(): void
    {
        Gate::authorize('create', Factura::class);
        abort_if($this->creditSource !== null, 422);
        $this->resetValidation();
        try {
            $result = app(DocumentExtractionService::class)->extractInvoice($this->invoiceUpload, $this->attendanceUpload);
        } catch (ValidationException $e) {
            $this->errors($e, 'verificationForm');
        }
        $this->verification = $result;
        $this->maxValidatedStep = 0;
        foreach ($result['fields'] as $key => $value) {
            if ($key === 'institutional') {
                $this->form['institutional'] = (bool) $value;
            } elseif ($value !== '' && $value !== null) {
                $this->form[$key] = (string) $value;
            }
        }
        $this->syncInitialPresentationFromCoverage(true);
    }

    public function credit(int $id): void
    {
        Gate::authorize('create', Factura::class);
        $invoice = Factura::findOrFail($id);
        Gate::authorize('view', $invoice);
        abort_unless($invoice->fac_tipo === 'FC', 422);
        $this->resetValidation();
        $this->reset('invoiceUpload', 'attendanceUpload');
        $this->verification = null;
        $this->creditSource = $id;
        $this->selected = $id;
        $this->token = (string) Str::uuid();
        $this->form = ['point' => '', 'number' => '', 'cae' => '', 'cae_expires' => '', 'issued_on' => '', 'document_id' => '', 'description' => '', 'notes' => ''];
        $this->showDetails = false;
        $this->showPresentation = false;
        $this->showForm = true;
    }

    public function show(int $id): void
    {
        $invoice = Factura::findOrFail($id);
        Gate::authorize('view', $invoice);
        $this->selected = $id;
        $this->reset('attachment', 'invoiceUpload', 'attendanceUpload', 'reportUpload', 'quickAuthUpload');
        $this->wizardStep = 1;
        $this->maxValidatedStep = 0;
        $this->requiresReport = false;
        $this->registerPresentationNow = false;
        $this->showQuickAuth = false;
        $this->quickAuthStatus = null;
        $this->verification = null;
        $this->resetValidation();
        $this->attachmentToken = (string) Str::uuid();
        $this->showReplacement = false;
        $this->showForm = false;
        $this->showPresentation = false;
        $this->showDetails = true;
        $this->resetPage('historyPage');
    }

    private function errors(ValidationException $e, string $prefix): never
    {
        $errors = [];
        foreach ($e->errors() as $key => $messages) {
            $errors[$prefix.'.'.$key] = $messages;
        } throw ValidationException::withMessages($errors);
    }

    public function save(): void
    {
        Gate::authorize('create', Factura::class);
        if (! $this->creditSource) {
            try {
                $this->validateStepOne();
            } catch (ValidationException $e) {
                $this->wizardStep = 1;
                throw $e;
            }
            try {
                $this->validateStepTwo();
            } catch (ValidationException $e) {
                $this->wizardStep = 2;
                throw $e;
            }
            if ($this->registerPresentationNow) {
                try {
                    Validator::make($this->initialPresentation, [
                        'date' => 'required|date_format:Y-m-d\TH:i',
                        'channel' => 'required|in:portal,email,whatsapp,otro',
                        'destination' => 'required|string|max:255',
                        'notes' => 'nullable|string|max:3000',
                    ], [], ['date' => 'fecha y hora', 'channel' => 'canal', 'destination' => 'destino', 'notes' => 'detalle'])->validate();
                } catch (ValidationException $e) {
                    $this->wizardStep = 3;
                    $this->errors($e, 'initialPresentation');
                }
            }
        }
        try {
            $row = $this->creditSource ? app(InvoiceService::class)->credit($this->creditSource, $this->form, $this->token ?? '') : app(InvoiceService::class)->register($this->form, $this->token ?? '');
        } catch (ValidationException $e) {
            if (! $this->creditSource) {
                $this->wizardStep = 1;
            }
            $this->errors($e, 'form');
        }
        $attachedNotes = [];
        if (! $this->creditSource && $this->invoiceUpload) {
            app(InvoiceAttachmentService::class)->attach($row->fac_id, $this->invoiceUpload, $this->invoiceUploadToken ?? (string) Str::uuid());
            $attachedNotes[] = 'original de Factura C';
        }
        if (! $this->creditSource && $this->attendanceUpload && ! $row->fac_es_institucional && $row->fac_pac_id) {
            app(DocumentService::class)->upload(
                $row->fac_pac_id,
                ['type' => 'asistencia', 'period' => $row->fac_periodo, 'authorization_id' => $row->fac_aut_id, 'notes' => 'Planilla adjunta al registrar '.$row->identificacion],
                $this->attendanceUpload,
                $this->attendanceUploadToken ?? (string) Str::uuid()
            );
            $attachedNotes[] = 'planilla de asistencia en documentos del paciente';
        }
        if (! $this->creditSource && $this->requiresReport && $this->reportUpload && ! $row->fac_es_institucional && $row->fac_pac_id) {
            app(DocumentService::class)->upload(
                $row->fac_pac_id,
                ['type' => 'informe', 'period' => $row->fac_periodo, 'authorization_id' => $row->fac_aut_id, 'notes' => 'Informe de tratamiento adjunto al registrar '.$row->identificacion],
                $this->reportUpload,
                $this->reportUploadToken ?? (string) Str::uuid()
            );
            $attachedNotes[] = 'informe de tratamiento en documentos del paciente';
        }
        if (! $this->creditSource && $this->registerPresentationNow) {
            app(InvoiceService::class)->present($row->fac_id, [
                'date' => $this->initialPresentation['date'],
                'channel' => $this->initialPresentation['channel'],
                'destination' => $this->initialPresentation['destination'],
                'status' => 'enviada',
                'notes' => trim((string) ($this->initialPresentation['notes'] ?? '')) ?: 'Presentación registrada junto al alta del comprobante.',
            ], InvoiceService::version($row->fresh()));
            $attachedNotes[] = 'presentación inicial registrada';
        }
        $this->resetValidation();
        $this->show($row->fac_id);
        $this->resetPage();
        session()->flash('status', $attachedNotes
            ? 'Comprobante registrado con su contexto histórico y adjuntos ('.implode(' y ', $attachedNotes).').'
            : 'Comprobante registrado con su contexto histórico.');
    }

    public function present(int $id): void
    {
        Gate::authorize('create', Factura::class);
        $row = Factura::with('os')->findOrFail($id);
        $this->selected = $id;
        $this->version = InvoiceService::version($row);
        $last = $row->presentaciones()->orderByDesc('pre_fecha')->orderByDesc('pre_id')->first();
        $channel = $last?->pre_canal ?? $row->os?->presentacionCanal() ?? '';
        $destination = $last?->pre_destino ?? $row->os?->presentacionDestino($channel ?: null) ?? '';
        $this->presentation = [
            'date' => '',
            'channel' => $channel,
            'destination' => $destination,
            'status' => $last?->pre_estado_portal ?? 'enviada',
            'notes' => '',
        ];
        $this->resetValidation();
        $this->showDetails = false;
        $this->showForm = false;
        $this->showPresentation = true;
    }

    public function savePresentation(): void
    {
        Gate::authorize('create', Factura::class);
        try {
            app(InvoiceService::class)->present($this->selected ?? 0, $this->presentation, $this->version ?? '');
        } catch (ValidationException $e) {
            $this->errors($e, 'presentation');
        }
        $this->resetValidation();
        $this->show($this->selected);
        session()->flash('status', 'Novedad de presentación registrada.');
    }

    public function render()
    {
        Gate::authorize('viewAny', Factura::class);
        $query = Factura::with('ultimaPresentacion')->when($this->search !== '', function ($q) {
            $term = '%'.trim($this->search).'%';
            $q->where(fn ($q) => $q->where('fac_numero', 'like', $term)->orWhere('fac_contexto->paciente', 'like', $term)->orWhere('fac_contexto->obra_social', 'like', $term));
        })->when(preg_match('/^[0-9]{4}-[0-9]{2}$/D', $this->period), fn ($q) => $q->where('fac_periodo', $this->period))
            ->when(array_key_exists($this->status, InvoiceService::STATES), fn ($q) => $q->where('fac_estado', $this->status))->when($this->patient !== '', fn ($q) => $q->where('fac_pac_id', $this->patient));
        $current = $this->selected && ($this->showDetails || $this->showPresentation || $this->creditSource || $this->showReplacement) ? Factura::with(['os', 'reemplazada_por', 'reemplazaA', 'reemplazoAutor', 'media', 'documento.media', 'facturaAnulada', 'notaCredito', 'presentaciones' => fn ($q) => $q->orderByDesc('pre_fecha')->orderByDesc('pre_id')])->findOrFail($this->selected) : null;
        if ($current) {
            Gate::authorize('view', $current);
        }
        $patientId = $this->creditSource ? $current?->fac_pac_id : ($this->form['patient_id'] ?? null);
        $formPeriod = $this->creditSource ? $current?->fac_periodo : ($this->form['period'] ?? null);

        $replacementChoices = collect();
        $replacementPreview = null;
        if ($this->showReplacement) {
            Gate::authorize('create', Factura::class);
            $replacementChoices = Factura::where('fac_tipo', 'FC')->whereKeyNot($this->selected)
                ->when($this->replacementSearch !== '', function ($q) {
                    $term = '%'.trim($this->replacementSearch).'%';
                    $q->where(fn ($q) => $q->where('fac_numero', 'like', $term)->orWhere('fac_contexto->paciente', 'like', $term)->orWhere('fac_periodo', 'like', $term));
                })
                ->orderByDesc('fac_fecha_emision')->orderByDesc('fac_id')->limit(30)->get();
            if ($this->replacementReviewed) {
                $target = Factura::find($this->replacementReviewed);
                if ($target && $current) {
                    $replacementPreview = ['target' => $target, 'comparison' => app(InvoiceReplacementService::class)->comparison($current, $target)];
                }
            }
        }

        $rows = $query->orderByDesc('fac_fecha_emision')->orderByDesc('fac_id')->paginate(12);
        $gapIds = app(SaltoCronologicoService::class)->idsFor($rows->getCollection()->modelKeys());

        return view('livewire.invoice-directory', [
            'gapIds' => $gapIds,
            'replacementChoices' => $replacementChoices, 'replacementPreview' => $replacementPreview,
            'rows' => $rows, 'current' => $current, 'states' => InvoiceService::STATES,
            'patients' => Paciente::orderBy('pac_nombre_completo')->get(),
            'activePatients' => Paciente::where('pac_estado', 'activo')->orderBy('pac_nombre_completo')->get(),
            'clinics' => Clinica::orderBy('cli_nombre')->get(), 'coverages' => ObraSocial::orderBy('os_nombre')->get(),
            'resolutions' => ResolucionArancelaria::orderByDesc('res_anio')->orderByDesc('res_mes')->get(),
            'authorizations' => $patientId ? Autorizacion::where('aut_pac_id', $patientId)->orderByDesc('aut_vigente_desde')->get() : collect(),
            'documents' => $patientId ? DocumentoPeriodo::where('doc_pac_id', $patientId)->where('doc_tipo', 'factura')->where('doc_periodo', $formPeriod)->orderByDesc('doc_id')->get() : collect(),
            'history' => $current ? AuditoriaLog::with('usu')->where('aud_entidad', 'facturas')->where('aud_entidad_id', $current->fac_id)->orderByDesc('aud_id')->paginate(8, ['*'], 'historyPage') : null,
            'presenter' => app(HistoryPresenter::class),
        ])->layout('components.layouts.app');
    }
}
