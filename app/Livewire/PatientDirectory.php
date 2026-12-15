<?php

namespace App\Livewire;

use App\Models\AuditoriaLog;
use App\Models\Clinica;
use App\Models\HorarioPaciente;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Services\HistoryPresenter;
use App\Services\PatientService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class PatientDirectory extends Component
{
    use WithPagination;

    public string $search = '';

    public string $status = '';

    public string $clinic = '';

    public bool $showForm = false;

    public bool $showDetails = false;

    #[Locked]
    public ?int $editing = null;

    #[Locked]
    public ?int $selected = null;

    #[Locked]
    public ?string $version = null;

    public array $form = [];

    public function mount(): void
    {
        Gate::authorize('viewAny', Paciente::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedClinic(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'clinic');
        $this->resetPage();
    }

    public function create(): void
    {
        Gate::authorize('create', Paciente::class);
        $this->editing = null;
        $this->version = null;
        $this->showDetails = false;
        $this->resetValidation();
        $this->form = ['name' => '', 'dni' => '', 'affiliate' => '', 'clinic_id' => '', 'coverage_id' => '', 'sessions' => '', 'status' => 'activo', 'status_note' => '', 'discharged_on' => ''];
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $patient = Paciente::findOrFail($id);
        Gate::authorize('update', $patient);
        $this->editing = $id;
        $this->version = PatientService::version($patient);
        $this->showDetails = false;
        $this->resetValidation();
        $this->form = ['name' => $patient->pac_nombre_completo, 'dni' => $patient->pac_dni, 'affiliate' => $patient->pac_numero_afiliado ?? '', 'clinic_id' => (string) $patient->pac_cli_id, 'coverage_id' => (string) $patient->pac_os_id, 'sessions' => $patient->pac_sesiones_autorizadas ?? '', 'status' => $patient->pac_estado, 'status_note' => $patient->pac_nota_estado ?? '', 'discharged_on' => $patient->pac_fecha_baja?->format('Y-m-d') ?? ''];
        $this->showForm = true;
    }

    public function show(int $id): void
    {
        $patient = Paciente::findOrFail($id);
        Gate::authorize('view', $patient);
        $this->selected = $id;
        $this->resetPage('historyPage');
        $this->showForm = false;
        $this->showDetails = true;
    }

    public function save(): void
    {
        $cancelledCount = $this->editing && ($this->form['status'] ?? '') === 'baja'
            ? HorarioPaciente::where('hor_pac_id', $this->editing)->where('hor_estado', 'activo')->count()
            : 0;
        try {
            $patient = app(PatientService::class)->save($this->editing, $this->form, $this->version);
        } catch (ValidationException $e) {
            $errors = [];
            foreach ($e->errors() as $key => $messages) {
                $errors['form.'.$key] = $messages;
            }
            throw ValidationException::withMessages($errors);
        }
        $this->resetValidation();
        $this->showForm = false;
        $this->selected = $patient->getKey();
        $this->resetPage();
        session()->flash('status', $cancelledCount > 0
            ? 'La ficha se guardó correctamente y se cancelaron automáticamente '.$cancelledCount.' horario(s) activo(s) en la agenda.'
            : 'La ficha se guardó correctamente.');
    }

    public function render()
    {
        Gate::authorize('viewAny', Paciente::class);
        $rows = Paciente::query()->with(['cli', 'os'])->when($this->search, function ($q) {
            $term = trim($this->search);
            $digits = preg_replace('/[.\s-]/u', '', $term);
            $q->where(fn ($nested) => $nested->where('pac_nombre_completo', 'like', '%'.$term.'%')->orWhere('pac_codigo', 'like', '%'.$term.'%')->when($digits !== '', fn ($query) => $query->orWhere('pac_dni', 'like', '%'.$digits.'%'))->orWhere('pac_numero_afiliado', 'like', '%'.$term.'%'));
        })->when(in_array($this->status, ['activo', 'baja'], true), fn ($q) => $q->where('pac_estado', $this->status))->when($this->clinic !== '', fn ($q) => $q->where('pac_cli_id', $this->clinic))->orderBy('pac_nombre_completo')->paginate(12);
        $patient = $this->showDetails && $this->selected ? Paciente::with(['cli', 'os'])->withCount(['facturas', 'autorizaciones', 'documentos'])->findOrFail($this->selected) : null;
        if ($patient) {
            Gate::authorize('view', $patient);
        }

        $activeSchedulesCount = $this->showForm && $this->editing && ($this->form['status'] ?? '') === 'baja'
            ? HorarioPaciente::where('hor_pac_id', $this->editing)->where('hor_estado', 'activo')->count()
            : 0;

        return view('livewire.patient-directory', ['rows' => $rows, 'patient' => $patient, 'activeSchedulesCount' => $activeSchedulesCount, 'clinics' => Clinica::orderBy('cli_nombre')->get(), 'coverages' => ObraSocial::orderBy('os_nombre')->get(), 'total' => Paciente::count(), 'active' => Paciente::where('pac_estado', 'activo')->count(), 'history' => $patient ? AuditoriaLog::with('usu')->where('aud_entidad', 'pacientes')->where('aud_entidad_id', $patient->pac_id)->orderByDesc('aud_id')->paginate(8, ['*'], 'historyPage') : null, 'presenter' => app(HistoryPresenter::class)])->layout('components.layouts.app');
    }
}
