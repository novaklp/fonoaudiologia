<?php

namespace App\Livewire;

use App\Models\AuditoriaLog;
use App\Models\Autorizacion;
use App\Models\DocumentoPeriodo;
use App\Models\Paciente;
use App\Services\DocumentService;
use App\Services\HistoryPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class DocumentDirectory extends Component
{
    use WithFileUploads, WithPagination;

    #[Locked]
    public int $patientId;

    #[Locked]
    public ?int $selected = null;

    #[Locked]
    public ?string $uploadToken = null;

    #[Url(as: 'autorizacion')]
    public string $authorization = '';

    public string $period = '';

    public string $type = '';

    public bool $showForm = false;

    public bool $showDetails = false;

    public array $form = [];

    public $file;

    public function mount(int $patientId): void
    {
        $this->patientId = $patientId;
        Gate::authorize('view', Paciente::findOrFail($patientId));
        Gate::authorize('viewAny', DocumentoPeriodo::class);
    }

    public function updatedPeriod(): void
    {
        $this->resetPage();
    }

    public function updatedType(): void
    {
        $this->resetPage();
    }

    public function updatedAuthorization(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('period', 'type', 'authorization');
        $this->resetPage();
    }

    private function scoped(int $id): DocumentoPeriodo
    {
        $document = DocumentoPeriodo::where('doc_pac_id', $this->patientId)->whereKey($id)->first();
        abort_unless($document, 404);
        Gate::authorize('view', $document);

        return $document;
    }

    public function create(bool $original = false): void
    {
        Gate::authorize('create', DocumentoPeriodo::class);
        $validAuthorization = $this->authorization !== '' ? Autorizacion::where('aut_pac_id', $this->patientId)->whereKey($this->authorization)->first() : null;
        $this->form = ['type' => $original ? 'autorizacion' : 'asistencia', 'period' => '', 'authorization_id' => $validAuthorization ? (string) $validAuthorization->aut_id : '', 'notes' => ''];
        $this->reset('file');
        $this->resetValidation();
        $this->uploadToken = (string) Str::uuid();
        $this->showDetails = false;
        $this->showForm = true;
    }

    public function show(int $id): void
    {
        $this->scoped($id);
        $this->selected = $id;
        $this->showForm = false;
        $this->showDetails = true;
        $this->resetPage('historyPage');
    }

    public function save(): void
    {
        Gate::authorize('create', DocumentoPeriodo::class);
        if (! $this->uploadToken) {
            $this->addError('form.record', 'Abrí una nueva carga antes de guardar.');

            return;
        }
        try {
            $document = app(DocumentService::class)->upload($this->patientId, $this->form, $this->file, $this->uploadToken);
        } catch (ValidationException $error) {
            $errors = [];
            foreach ($error->errors() as $key => $messages) {
                $errors['form.'.$key] = $messages;
            }
            throw ValidationException::withMessages($errors);
        } catch (\Throwable $error) {
            report($error);
            $this->addError('form.file', 'No se pudo guardar el archivo. Volvé a intentar; si continúa, revisá el almacenamiento.');

            return;
        }
        $this->resetValidation();
        $this->reset('file');
        $this->showForm = false;
        $this->selected = $document->doc_id;
        $this->showDetails = true;
        $this->resetPage();
        $this->resetPage('historyPage');
        session()->flash('status', 'El documento se guardó conservando su original.');
    }

    public function render()
    {
        $patient = Paciente::findOrFail($this->patientId);
        Gate::authorize('view', $patient);
        Gate::authorize('viewAny', DocumentoPeriodo::class);
        $query = DocumentoPeriodo::with(['media', 'aut', 'usu'])->where('doc_pac_id', $this->patientId);
        if ($this->period !== '' && Validator::make(['period' => $this->period], ['period' => 'date_format:Y-m'])->passes()) {
            $start = CarbonImmutable::createFromFormat('!Y-m', $this->period)->startOfMonth()->toDateString();
            $end = CarbonImmutable::parse($start)->endOfMonth()->toDateString();
            $query->where(fn ($q) => $q->where('doc_periodo', $this->period)->orWhere(fn ($q) => $q->whereNull('doc_periodo')->where('doc_tipo', 'autorizacion')->whereHas('aut', fn ($a) => $a->where('aut_vigente_desde', '<=', $end)->where('aut_vigente_hasta', '>=', $start))));
        }
        if (array_key_exists($this->type, DocumentService::TYPES)) {
            $query->where('doc_tipo', $this->type);
        }
        if ($this->authorization !== '') {
            $query->where('doc_aut_id', $this->authorization);
        }
        $current = $this->showDetails && $this->selected ? $this->scoped($this->selected)->load(['media', 'aut', 'usu']) : null;
        $history = $current ? AuditoriaLog::with('usu')->where('aud_entidad', 'documentos_periodo')->where('aud_entidad_id', $current->doc_id)->orderByDesc('aud_id')->paginate(8, ['*'], 'historyPage') : null;

        return view('livewire.document-directory', ['patient' => $patient, 'rows' => $query->orderByDesc('doc_id')->paginate(12), 'authorizations' => Autorizacion::where('aut_pac_id', $this->patientId)->orderByDesc('aut_vigente_desde')->get(), 'types' => DocumentService::TYPES, 'current' => $current, 'history' => $history, 'presenter' => app(HistoryPresenter::class)])->layout('components.layouts.app');
    }
}
