<?php

namespace App\Livewire;

use App\Models\AuditoriaLog;
use App\Models\Autorizacion;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Services\AuthorizationService;
use App\Services\DocumentExtractionService;
use App\Services\DocumentService;
use App\Services\DocumentUploadValidator;
use App\Services\HistoryPresenter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class PatientAuthorizations extends Component
{
    use WithFileUploads, WithPagination;

    #[Locked]
    public int $patientId;

    #[Locked]
    public ?int $editing = null;

    #[Locked]
    public ?int $renewalId = null;

    #[Locked]
    public ?int $selected = null;

    #[Locked]
    public ?string $version = null;

    #[Locked]
    public bool $requireReason = false;

    public bool $showForm = false;

    public bool $showDetails = false;

    public array $form = [];

    public $authUpload;

    public ?array $verification = null;

    #[Locked]
    public ?string $authUploadToken = null;

    public string $period = '';

    public string $state = '';

    public function mount(int $patientId): void
    {
        $patient = Paciente::findOrFail($patientId);
        Gate::authorize('view', $patient);
        Gate::authorize('viewAny', Autorizacion::class);
        $this->patientId = $patientId;
    }

    public function updatedPeriod(): void
    {
        $this->resetPage();
    }

    public function updatedState(): void
    {
        $this->resetPage();
    }

    public function updatedAuthUpload(): void
    {
        $this->verification = null;
    }

    public function clearFilters(): void
    {
        $this->reset('period', 'state');
        $this->resetPage();
    }

    private function scoped(int $id): Autorizacion
    {
        $row = Autorizacion::where('aut_pac_id', $this->patientId)->whereKey($id)->first();
        abort_unless($row, 404);
        Gate::authorize('view', $row);

        return $row;
    }

    private function prepare(?Autorizacion $row = null, bool $renewal = false): void
    {
        $patient = Paciente::findOrFail($this->patientId);
        $manual = $row?->aut_datos_cargados ?? $row?->aut_datos_confirmados ?? [];
        $this->form = ['number' => $row && ! $renewal ? ($row->aut_numero ?? '') : '', 'coverage_id' => (string) ($renewal || ! $row ? $patient->pac_os_id : $row->aut_os_id), 'from' => $row && ! $renewal ? ($row->aut_vigente_desde?->format('Y-m-d') ?? '') : '', 'to' => $row && ! $renewal ? ($row->aut_vigente_hasta?->format('Y-m-d') ?? '') : '', 'service' => $manual['prestacion'] ?? '', 'sessions' => $manual['sesiones'] ?? '', 'unit' => $manual['unidad'] ?? '', 'conditions' => $manual['condiciones'] ?? '', 'schedule_note' => $manual['horario_declarado'] ?? '', 'affiliate' => $renewal || ! $row ? ($patient->pac_numero_afiliado ?? '') : ($manual['numero_afiliado'] ?? ''), 'confirm' => false, 'reason' => ''];
        $this->reset('authUpload');
        $this->verification = null;
        $this->authUploadToken = (string) Str::uuid();
        $this->showDetails = false;
        $this->showForm = true;
        $this->resetValidation();
    }

    public function verifyUpload(): void
    {
        $patient = Paciente::findOrFail($this->patientId);
        Gate::authorize('view', $patient);
        Gate::authorize('create', Autorizacion::class);
        $this->resetValidation();
        try {
            $result = app(DocumentExtractionService::class)->extractAuthorization($this->patientId, $this->authUpload);
        } catch (ValidationException $error) {
            $errors = [];
            foreach ($error->errors() as $key => $messages) {
                $errors['verificationForm.'.$key] = $messages;
            }
            throw ValidationException::withMessages($errors);
        }
        $this->verification = $result;
        foreach ($result['fields'] as $key => $value) {
            if ($value !== '' && $value !== null) {
                $this->form[$key] = (string) $value;
            }
        }
    }

    public function create(): void
    {
        Gate::authorize('create', Autorizacion::class);
        $this->editing = null;
        $this->version = null;
        $this->renewalId = null;
        $this->requireReason = false;
        $this->prepare();
    }

    public function renew(int $id): void
    {
        Gate::authorize('create', Autorizacion::class);
        $row = $this->scoped($id);
        $this->editing = null;
        $this->version = null;
        $this->renewalId = $id;
        $this->requireReason = false;
        $this->prepare($row, true);
    }

    public function edit(int $id): void
    {
        $row = $this->scoped($id);
        Gate::authorize('update', $row);
        $this->editing = $id;
        $this->version = AuthorizationService::version($row);
        $this->renewalId = $row->aut_renueva_id;
        $this->requireReason = $row->aut_estado === 'validada';
        $this->prepare($row);
    }

    public function show(int $id): void
    {
        $this->scoped($id);
        $this->selected = $id;
        $this->reset('authUpload');
        $this->verification = null;
        $this->showDetails = true;
        $this->showForm = false;
        $this->resetPage('historyPage');
    }

    public function save(): void
    {
        if (($this->verification['matched']['dni_matches'] ?? null) === false) {
            $patient = Paciente::findOrFail($this->patientId);
            $detectedDni = $this->verification['matched']['detected_dni'] ?? 'otro documento';
            throw ValidationException::withMessages([
                'form.record' => 'El archivo verificado corresponde al DNI '.$detectedDni.', que no coincide con '.$patient->pac_nombre_completo.' (DNI '.$patient->pac_dni.'). Verificá el archivo o cargalo en el paciente correcto.',
            ]);
        }
        if ($this->authUpload) {
            try {
                app(DocumentUploadValidator::class)->validate($this->authUpload);
            } catch (ValidationException $error) {
                $errors = [];
                foreach ($error->errors() as $key => $messages) {
                    $errors['authUploadFile.'.$key] = $messages;
                }
                throw ValidationException::withMessages($errors);
            }
        }
        try {
            $saved = app(AuthorizationService::class)->save($this->patientId, $this->editing, $this->form, $this->version, $this->renewalId);
        } catch (ValidationException $error) {
            $errors = [];
            foreach ($error->errors() as $key => $messages) {
                $errors['form.'.$key] = $messages;
            }
            throw ValidationException::withMessages($errors);
        }
        $attached = false;
        if ($this->authUpload) {
            app(DocumentService::class)->upload(
                $this->patientId,
                ['type' => 'autorizacion', 'authorization_id' => $saved->aut_id, 'notes' => 'Original adjunto al cargar la autorización'],
                $this->authUpload,
                $this->authUploadToken ?? (string) Str::uuid()
            );
            $attached = true;
        }
        $this->resetValidation();
        $this->reset('authUpload');
        $this->verification = null;
        $this->showForm = false;
        $this->resetPage();
        session()->flash('status', $attached
            ? 'La autorización y su archivo original se guardaron con su historial.'
            : 'La autorización se guardó con su historial.');
    }

    public function render()
    {
        $patient = Paciente::findOrFail($this->patientId);
        Gate::authorize('view', $patient);
        Gate::authorize('viewAny', Autorizacion::class);
        $query = Autorizacion::where('aut_pac_id', $this->patientId)->with(['os', 'renueva', 'validada_por'])->withCount('renovaciones');
        if (preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/', $this->period)) {
            $start = Carbon::createFromFormat('!Y-m', $this->period)->startOfMonth()->toDateString();
            $end = Carbon::parse($start)->endOfMonth()->toDateString();
            $query->whereDate('aut_vigente_desde', '<=', $end)->whereDate('aut_vigente_hasta', '>=', $start);
        }
        if (in_array($this->state, ['validada', 'pendiente_validacion'], true)) {
            $query->where('aut_estado', $this->state);
        }
        $current = $this->showDetails && $this->selected ? $this->scoped($this->selected)->load(['os', 'renueva', 'renovaciones', 'validada_por']) : null;
        $history = $current ? AuditoriaLog::with('usu')->where('aud_entidad', 'autorizaciones')->where('aud_entidad_id', $current->aut_id)->orderByDesc('aud_id')->paginate(8, ['*'], 'historyPage') : null;
        $scheduleWarnings = $this->showForm
            ? AuthorizationService::scheduleOverlapWarnings($this->patientId, $this->form['schedule_note'] ?? null, $this->form['from'] ?? null ?: null, $this->form['to'] ?? null ?: null)
            : [];

        return view('livewire.patient-authorizations', ['patient' => $patient, 'rows' => $query->orderByDesc('aut_vigente_desde')->orderByDesc('aut_id')->paginate(10), 'current' => $current, 'history' => $history, 'presenter' => app(HistoryPresenter::class), 'coverages' => ObraSocial::orderBy('os_nombre')->get(), 'scheduleWarnings' => $scheduleWarnings])->layout('components.layouts.app');
    }
}
