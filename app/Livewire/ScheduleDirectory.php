<?php

namespace App\Livewire;

use App\Models\AuditoriaLog;
use App\Models\Autorizacion;
use App\Models\Clinica;
use App\Models\HorarioPaciente;
use App\Models\Paciente;
use App\Services\HistoryPresenter;
use App\Services\ScheduleService;
use App\Services\WeeklyScheduleRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class ScheduleDirectory extends Component
{
    use WithPagination;

    #[Locked]
    public ?int $patientId = null;

    #[Locked]
    public ?int $editing = null;

    #[Locked]
    public ?int $editingPatientId = null;

    #[Locked]
    public ?int $selected = null;

    #[Locked]
    public ?string $version = null;

    public string $weekOf = '';

    public string $clinic = '';

    public bool $showForm = false;

    public bool $showDetails = false;

    public array $form = [];

    public function mount(?int $patientId = null): void
    {
        Gate::authorize('viewAny', HorarioPaciente::class);
        if ($patientId) {
            Gate::authorize('view', Paciente::findOrFail($patientId));
        }
        $this->patientId = $patientId;
        $this->weekOf = now(config('consultorio.timezone'))->startOfWeek(1)->toDateString();
    }

    private function week(): CarbonImmutable
    {
        $valid = Validator::make(['date' => $this->weekOf], ['date' => 'required|date_format:Y-m-d'])->passes();

        return ($valid ? CarbonImmutable::parse($this->weekOf, config('consultorio.timezone')) : CarbonImmutable::now(config('consultorio.timezone')))->startOfWeek(1)->startOfDay();
    }

    public function updatedWeekOf(): void
    {
        $this->validate(['weekOf' => 'required|date_format:Y-m-d']);
    }

    public function previousWeek(): void
    {
        $this->weekOf = $this->week()->subWeek()->toDateString();
        $this->resetValidation('weekOf');
    }

    public function nextWeek(): void
    {
        $this->weekOf = $this->week()->addWeek()->toDateString();
        $this->resetValidation('weekOf');
    }

    private function scoped(int $id): HorarioPaciente
    {
        $row = HorarioPaciente::when($this->patientId, fn ($q) => $q->where('hor_pac_id', $this->patientId))->whereKey($id)->first();
        abort_unless($row, 404);
        Gate::authorize('view', $row);

        return $row;
    }

    public function create(): void
    {
        Gate::authorize('create', HorarioPaciente::class);
        $this->reset('editing', 'editingPatientId', 'selected', 'version');
        $patient = $this->patientId ? Paciente::findOrFail($this->patientId) : null;
        $this->form = ['patient_id' => $this->patientId ? (string) $this->patientId : '', 'day' => '', 'start' => '', 'duration' => '', 'from' => '', 'to' => '', 'clinic_id' => $patient ? (string) $patient->pac_cli_id : '', 'authorization_id' => '', 'status' => 'activo', 'reason' => '', 'notes' => ''];
        $this->showDetails = false;
        $this->showForm = true;
        $this->resetValidation();
    }

    public function edit(int $id): void
    {
        $row = $this->scoped($id);
        Gate::authorize('update', $row);
        $this->editing = $id;
        $this->editingPatientId = $row->hor_pac_id;
        $this->version = ScheduleService::version($row);
        $this->form = ['patient_id' => (string) $row->hor_pac_id, 'day' => (string) $row->hor_dia, 'start' => substr($row->hor_inicio, 0, 5), 'duration' => (string) $row->hor_duracion, 'from' => $row->hor_desde->toDateString(), 'to' => $row->hor_hasta->toDateString(), 'clinic_id' => (string) $row->hor_cli_id, 'authorization_id' => $row->hor_aut_id ? (string) $row->hor_aut_id : '', 'status' => $row->hor_estado, 'reason' => '', 'notes' => $row->hor_notas ?? ''];
        $this->showDetails = false;
        $this->showForm = true;
        $this->resetValidation();
    }

    public function show(int $id): void
    {
        $this->scoped($id);
        $this->selected = $id;
        $this->showDetails = true;
        $this->showForm = false;
        $this->resetPage('historyPage');
    }

    private function formPatient(): ?int
    {
        $value = $this->patientId ?? $this->editingPatientId ?? ($this->form['patient_id'] ?? null);

        return filter_var($value, FILTER_VALIDATE_INT) && (int) $value > 0 ? (int) $value : null;
    }

    public function useAuthorizationDates(): void
    {
        Gate::authorize('create', HorarioPaciente::class);
        $row = Autorizacion::where('aut_pac_id', $this->formPatient())->where('aut_estado', 'validada')->whereKey($this->form['authorization_id'] ?? null)->first();
        if (! $row || ! $row->aut_vigente_desde || ! $row->aut_vigente_hasta) {
            $this->addError('form.authorization_id', 'Seleccioná una autorización validada de este paciente.');

            return;
        }
        $this->form['from'] = $row->aut_vigente_desde->toDateString();
        $this->form['to'] = $row->aut_vigente_hasta->toDateString();
        $this->resetValidation('form.authorization_id');
    }

    public function updatedForm($value, $key): void
    {
        if ($key === 'patient_id' && ! $this->patientId && ! $this->editing) {
            $this->form['authorization_id'] = '';
        }
    }

    public function save(): void
    {
        Gate::authorize($this->editing ? 'update' : 'create', $this->editing ? $this->scoped($this->editing) : HorarioPaciente::class);
        $patientId = $this->formPatient();
        if (! $patientId) {
            $this->addError('form.patient_id', 'Seleccioná un paciente.');

            return;
        }
        try {
            app(ScheduleService::class)->save($patientId, $this->editing, $this->form, $this->version);
        } catch (ValidationException $error) {
            $errors = [];
            foreach ($error->errors() as $key => $messages) {
                $errors['form.'.$key] = $messages;
            }
            throw ValidationException::withMessages($errors);
        }
        $this->resetValidation();
        $this->showForm = false;
        $this->resetPage();
        session()->flash('status', 'La franja horaria se guardó con su historial.');
    }

    public function render()
    {
        Gate::authorize('viewAny', HorarioPaciente::class);
        $patient = $this->patientId ? Paciente::findOrFail($this->patientId) : null;
        if ($patient) {
            Gate::authorize('view', $patient);
        }
        $week = $this->week();
        $query = HorarioPaciente::with(['pac', 'cli', 'aut']);
        $days = [];
        $rows = null;
        if ($patient) {
            $rows = $query->where('hor_pac_id', $this->patientId)->orderByDesc('hor_desde')->orderBy('hor_dia')->orderBy('hor_inicio')->paginate(12);
        } else {
            $entries = $query->where('hor_estado', 'activo')->where('hor_desde', '<=', $week->addDays(6)->toDateString())->where('hor_hasta', '>=', $week->toDateString())->when($this->clinic !== '', fn ($q) => $q->where('hor_cli_id', $this->clinic))->orderBy('hor_inicio')->get();
            foreach (WeeklyScheduleRules::DAYS as $number => $name) {
                $date = $week->addDays($number - 1);
                $days[] = ['name' => $name, 'date' => $date, 'entries' => $entries->filter(fn ($r) => $r->hor_dia === $number && $r->hor_desde->toDateString() <= $date->toDateString() && $r->hor_hasta->toDateString() >= $date->toDateString())];
            }
        }
        $current = $this->showDetails && $this->selected ? $this->scoped($this->selected)->load(['pac', 'cli', 'aut']) : null;
        $history = $current ? AuditoriaLog::with('usu')->where('aud_entidad', 'horarios_paciente')->where('aud_entidad_id', $current->hor_id)->orderByDesc('aud_id')->paginate(8, ['*'], 'historyPage') : null;

        return view('livewire.schedule-directory', ['patient' => $patient, 'rows' => $rows, 'days' => $days, 'week' => $week,
            'patients' => $this->showForm && ! $patient && ! $this->editing ? Paciente::orderBy('pac_nombre_completo')->get() : collect(),
            'clinics' => Clinica::orderBy('cli_nombre')->get(), 'authorizations' => $this->showForm && $this->formPatient() ? Autorizacion::where('aut_pac_id', $this->formPatient())->orderByDesc('aut_vigente_desde')->get() : collect(),
            'current' => $current, 'history' => $history, 'presenter' => app(HistoryPresenter::class), 'weekdays' => WeeklyScheduleRules::DAYS])->layout('components.layouts.app');
    }
}
