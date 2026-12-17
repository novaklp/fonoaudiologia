<?php

namespace App\Livewire;

use App\Models\AgendaEvento;
use App\Models\AuditoriaLog;
use App\Models\Autorizacion;
use App\Models\Clinica;
use App\Models\HorarioPaciente;
use App\Models\Paciente;
use App\Services\AgendaEventService;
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

    #[Locked]
    public ?int $editingEventId = null;

    public string $viewMode = 'week';

    public string $weekOf = '';

    public string $anchorDate = '';

    public string $clinic = '';

    public bool $showForm = false;

    public bool $showDetails = false;

    public bool $showEventForm = false;

    public bool $showQuickAction = false;

    public bool $showEmptySlotChoice = false;

    public ?array $quickTarget = null;

    public array $emptySlot = ['date' => '', 'start' => ''];

    public array $form = [];

    public array $eventForm = [];

    public function mount(?int $patientId = null): void
    {
        Gate::authorize('viewAny', HorarioPaciente::class);
        if ($patientId) {
            Gate::authorize('view', Paciente::findOrFail($patientId));
        }
        $this->patientId = $patientId;
        $today = CarbonImmutable::now(config('consultorio.timezone'));
        $this->anchorDate = $today->toDateString();
        $this->weekOf = $today->startOfWeek(1)->toDateString();
    }

    private function anchor(): CarbonImmutable
    {
        $tz = config('consultorio.timezone');
        if (Validator::make(['date' => $this->anchorDate], ['date' => 'required|date_format:Y-m-d'])->passes()) {
            return CarbonImmutable::parse($this->anchorDate, $tz)->startOfDay();
        }
        if (Validator::make(['date' => $this->weekOf], ['date' => 'required|date_format:Y-m-d'])->passes()) {
            return CarbonImmutable::parse($this->weekOf, $tz)->startOfDay();
        }

        return CarbonImmutable::now($tz)->startOfDay();
    }

    private function week(): CarbonImmutable
    {
        $tz = config('consultorio.timezone');
        if (Validator::make(['date' => $this->weekOf], ['date' => 'required|date_format:Y-m-d'])->passes()) {
            return CarbonImmutable::parse($this->weekOf, $tz)->startOfWeek(1)->startOfDay();
        }

        return $this->anchor()->startOfWeek(1)->startOfDay();
    }

    public function updatedWeekOf(): void
    {
        $this->validate(['weekOf' => 'required|date_format:Y-m-d']);
        $this->anchorDate = $this->weekOf;
        $this->dispatch('agenda-goto', date: $this->anchorDate);
    }

    public function updatedAnchorDate(): void
    {
        $this->validate(['anchorDate' => 'required|date_format:Y-m-d']);
        $this->weekOf = CarbonImmutable::parse($this->anchorDate, config('consultorio.timezone'))
            ->startOfWeek(1)
            ->toDateString();
        $this->dispatch('agenda-goto', date: $this->anchorDate);
    }

    public function updatedClinic(): void
    {
        $this->dispatch('agenda-filter-changed', clinic: $this->clinic);
    }

    public function setViewMode(string $mode): void
    {
        if (in_array($mode, ['day', 'week', 'month', 'list'], true)) {
            $this->viewMode = $mode;
            $fcView = match ($mode) {
                'day' => 'timeGridDay',
                'month' => 'dayGridMonth',
                'list' => 'listWeek',
                default => 'timeGridWeek',
            };
            $this->dispatch('agenda-set-view', view: $fcView, date: $this->anchorDate);
        }
    }

    public function openDay(string $date): void
    {
        if (! Validator::make(['date' => $date], ['date' => 'required|date_format:Y-m-d'])->passes()) {
            return;
        }
        $parsed = CarbonImmutable::parse($date, config('consultorio.timezone'));
        $this->anchorDate = $parsed->toDateString();
        $this->weekOf = $parsed->startOfWeek(1)->toDateString();
        $this->viewMode = 'day';
        $this->resetValidation(['weekOf', 'anchorDate']);
        $this->dispatch('agenda-set-view', view: 'timeGridDay', date: $this->anchorDate);
    }

    public function today(): void
    {
        $today = CarbonImmutable::now(config('consultorio.timezone'));
        $this->anchorDate = $today->toDateString();
        $this->weekOf = $today->startOfWeek(1)->toDateString();
        $this->resetValidation(['weekOf', 'anchorDate']);
        $this->dispatch('agenda-goto', date: $this->anchorDate);
    }

    public function previousWeek(): void
    {
        $week = $this->week()->subWeek();
        $this->weekOf = $week->toDateString();
        $this->anchorDate = $week->toDateString();
        $this->resetValidation(['weekOf', 'anchorDate']);
        $this->dispatch('agenda-goto', date: $this->anchorDate);
    }

    public function nextWeek(): void
    {
        $week = $this->week()->addWeek();
        $this->weekOf = $week->toDateString();
        $this->anchorDate = $week->toDateString();
        $this->resetValidation(['weekOf', 'anchorDate']);
        $this->dispatch('agenda-goto', date: $this->anchorDate);
    }

    public function previousPeriod(): void
    {
        $current = $this->anchor();
        $next = match ($this->viewMode) {
            'day' => $current->subDay(),
            'month' => $current->subMonthNoOverflow(),
            default => $this->week()->subWeek(),
        };
        $this->anchorDate = $next->toDateString();
        $this->weekOf = $next->startOfWeek(1)->toDateString();
        $this->resetValidation(['weekOf', 'anchorDate']);
        $this->dispatch('agenda-goto', date: $this->anchorDate);
    }

    public function nextPeriod(): void
    {
        $current = $this->anchor();
        $next = match ($this->viewMode) {
            'day' => $current->addDay(),
            'month' => $current->addMonthNoOverflow(),
            default => $this->week()->addWeek(),
        };
        $this->anchorDate = $next->toDateString();
        $this->weekOf = $next->startOfWeek(1)->toDateString();
        $this->resetValidation(['weekOf', 'anchorDate']);
        $this->dispatch('agenda-goto', date: $this->anchorDate);
    }

    public function clearFilters(): void
    {
        $this->clinic = '';
        $this->dispatch('agenda-filter-changed', clinic: '');
    }

    public function syncCalendarDate(string $date, string $view): void
    {
        if (! Validator::make(['date' => $date], ['date' => 'required|date_format:Y-m-d'])->passes()) {
            return;
        }
        $parsed = CarbonImmutable::parse($date, config('consultorio.timezone'));
        $this->anchorDate = $parsed->toDateString();
        $this->weekOf = $parsed->startOfWeek(1)->toDateString();
        $this->viewMode = match ($view) {
            'timeGridDay' => 'day',
            'dayGridMonth' => 'month',
            'listWeek' => 'list',
            default => 'week',
        };
    }

    private function scoped(int $id): HorarioPaciente
    {
        $row = HorarioPaciente::when($this->patientId, fn($q) => $q->where('hor_pac_id', $this->patientId))->whereKey($id)->first();
        abort_unless($row, 404);
        Gate::authorize('view', $row);

        return $row;
    }

    public function create(): void
    {
        Gate::authorize('create', HorarioPaciente::class);
        $this->reset('editing', 'editingPatientId', 'selected', 'version', 'editingEventId');
        $patient = $this->patientId ? Paciente::findOrFail($this->patientId) : null;
        $this->form = ['patient_id' => $this->patientId ? (string) $this->patientId : '', 'day' => '', 'start' => '', 'duration' => '', 'from' => '', 'to' => '', 'clinic_id' => $patient ? (string) $patient->pac_cli_id : '', 'authorization_id' => '', 'status' => 'activo', 'reason' => '', 'notes' => ''];
        $this->showDetails = false;
        $this->showEventForm = false;
        $this->showQuickAction = false;
        $this->showEmptySlotChoice = false;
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
        $this->showEventForm = false;
        $this->showQuickAction = false;
        $this->showEmptySlotChoice = false;
        $this->showForm = true;
        $this->resetValidation();
    }

    public function show(int $id): void
    {
        $this->scoped($id);
        $this->selected = $id;
        $this->showDetails = true;
        $this->showForm = false;
        $this->showEventForm = false;
        $this->showQuickAction = false;
        $this->showEmptySlotChoice = false;
        $this->resetPage('historyPage');
    }

    private function formPatient(): ?int
    {
        $value = $this->patientId ?? $this->editingPatientId ?? ($this->form['patient_id'] ?? null);

        return filter_var($value, FILTER_VALIDATE_INT) && (int) $value > 0 ? (int) $value : null;
    }

    public function useAuthorizationDates(): void
    {
        Gate::authorize(
            $this->editing ? 'update' : 'create',
            $this->editing ? $this->scoped($this->editing) : HorarioPaciente::class
        );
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
            $patient = filter_var($value, FILTER_VALIDATE_INT)
                ? Paciente::where('pac_estado', 'activo')->find((int) $value)
                : null;
            $this->form['clinic_id'] = $patient ? (string) $patient->pac_cli_id : '';
        }
    }

    public function updatedEventForm($value, $key): void
    {
        if ($key === 'patient_id' && ($this->eventForm['type'] ?? '') === 'turno_puntual') {
            $patient = filter_var($value, FILTER_VALIDATE_INT)
                ? Paciente::where('pac_estado', 'activo')->find((int) $value)
                : null;
            if ($patient) {
                $this->eventForm['clinic_id'] = (string) $patient->pac_cli_id;
            }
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
                $errors['form.' . $key] = $messages;
            }
            throw ValidationException::withMessages($errors);
        }
        $this->resetValidation();
        $this->showForm = false;
        $this->resetPage();
        $this->dispatch('agenda-updated');
        session()->flash('status', 'La franja horaria se guardó con su historial.');
    }

    public function inspectSlot(int $scheduleId, string $date): void
    {
        $slot = $this->scoped($scheduleId)->load(['pac', 'cli', 'aut']);
        if (! Validator::make(['date' => $date], ['date' => 'required|date_format:Y-m-d'])->passes()) {
            return;
        }
        $dateObj = CarbonImmutable::parse($date, config('consultorio.timezone'));
        $entry = collect(app(AgendaEventService::class)->dayEntries($dateObj, null))
            ->first(fn (array $item) => $item['kind'] === 'slot' && $item['schedule_id'] === $slot->hor_id);

        $this->quickTarget = [
            'kind' => 'slot',
            'schedule_id' => $slot->hor_id,
            'event_id' => $entry['event_id'] ?? null,
            'patient_id' => $slot->hor_pac_id,
            'title' => $slot->pac?->pac_nombre_completo ?? 'Paciente',
            'clinic_name' => $slot->cli?->cli_nombre ?? '',
            'date' => $dateObj->toDateString(),
            'date_label' => (WeeklyScheduleRules::DAYS[$dateObj->dayOfWeekIso] ?? '').' '.$dateObj->format('d/m/Y'),
            'start' => substr($slot->hor_inicio, 0, 5),
            'end' => substr($slot->hor_fin, 0, 5),
            'duration' => (int) $slot->hor_duracion,
            'tone' => $entry['tone'] ?? 'authorized',
            'status_label' => $entry['status_label'] ?? 'Programado',
            'note' => $entry['note'] ?? $slot->hor_notas,
        ];
        $this->showForm = false;
        $this->showDetails = false;
        $this->showEventForm = false;
        $this->showEmptySlotChoice = false;
        $this->showQuickAction = true;
    }

    public function inspectEvent(int $eventId): void
    {
        Gate::authorize('viewAny', HorarioPaciente::class);
        $event = AgendaEvento::with(['pac', 'cli'])->findOrFail($eventId);
        $dateObj = CarbonImmutable::parse($event->age_fecha->toDateString(), config('consultorio.timezone'));
        $tone = $event->age_tipo === 'descanso' ? 'break' : 'punctual';
        $this->quickTarget = [
            'kind' => 'event',
            'schedule_id' => null,
            'event_id' => $event->age_id,
            'patient_id' => $event->age_pac_id,
            'title' => $event->age_tipo === 'descanso' ? 'DESCANSO' : ($event->pac?->pac_nombre_completo ?? 'Turno puntual'),
            'clinic_name' => $event->cli?->cli_nombre ?? 'Todas las sedes',
            'date' => $dateObj->toDateString(),
            'date_label' => (WeeklyScheduleRules::DAYS[$dateObj->dayOfWeekIso] ?? '').' '.$dateObj->format('d/m/Y'),
            'start' => substr((string) $event->age_inicio, 0, 5),
            'end' => substr((string) $event->age_fin, 0, 5),
            'duration' => (int) $event->age_duracion,
            'tone' => $tone,
            'status_label' => AgendaEventService::TYPES[$event->age_tipo] ?? $event->age_tipo,
            'note' => $event->age_nota,
        ];
        $this->showForm = false;
        $this->showDetails = false;
        $this->showEventForm = false;
        $this->showEmptySlotChoice = false;
        $this->showQuickAction = true;
    }

    public function quickMarkSlot(int $scheduleId, string $date, string $type): void
    {
        Gate::authorize('create', HorarioPaciente::class);
        if (! in_array($type, ['asistencia_confirmada', 'no_asiste'], true)) {
            return;
        }
        $slot = $this->scoped($scheduleId);
        app(AgendaEventService::class)->save(null, [
            'date' => $date,
            'type' => $type,
            'schedule_id' => $slot->hor_id,
        ]);
        $this->showQuickAction = false;
        $this->quickTarget = null;
        $this->dispatch('agenda-updated');
        session()->flash('status', $type === 'no_asiste'
            ? 'Se marcó «No asiste» para esa fecha y quedó libre el hueco del día.'
            : 'Se confirmó la asistencia operativa para esa fecha.');
    }

    public function openEmptySlot(string $date, string $start): void
    {
        Gate::authorize('create', HorarioPaciente::class);
        if (! Validator::make(['date' => $date, 'start' => $start], ['date' => 'required|date_format:Y-m-d', 'start' => 'required|date_format:H:i'])->passes()) {
            return;
        }
        $this->emptySlot = ['date' => $date, 'start' => $start];
        $this->showForm = false;
        $this->showDetails = false;
        $this->showEventForm = false;
        $this->showQuickAction = false;
        $this->showEmptySlotChoice = true;
    }

    public function createAtSlot(string $date, string $start): void
    {
        Gate::authorize('create', HorarioPaciente::class);
        if (! Validator::make(['date' => $date, 'start' => $start], ['date' => 'required|date_format:Y-m-d', 'start' => 'required|date_format:H:i'])->passes()) {
            return;
        }
        $parsed = CarbonImmutable::parse($date, config('consultorio.timezone'));
        $this->create();
        $this->form['day'] = (string) $parsed->dayOfWeekIso;
        $this->form['start'] = $start;
        $this->form['from'] = $parsed->toDateString();
        $this->form['to'] = $parsed->addMonthsNoOverflow(3)->endOfMonth()->toDateString();
        if ($this->clinic !== '') {
            $this->form['clinic_id'] = $this->clinic;
        }
    }

    public function openEventAtSlot(string $date, string $start, string $type = 'turno_puntual'): void
    {
        Gate::authorize('create', HorarioPaciente::class);
        if (! Validator::make(['date' => $date, 'start' => $start], ['date' => 'required|date_format:Y-m-d', 'start' => 'required|date_format:H:i'])->passes()) {
            return;
        }
        $this->openEventForm($date, $type);
        $this->eventForm['start'] = $start;
        $this->eventForm['duration'] = $type === 'descanso' ? '15' : '30';
        if ($this->clinic !== '') {
            $this->eventForm['clinic_id'] = $this->clinic;
        }
    }

    public function openEventForm(?string $date = null, string $type = 'descanso'): void
    {
        Gate::authorize('create', HorarioPaciente::class);
        $this->reset('editingEventId');
        $targetDate = $date && Validator::make(['d' => $date], ['d' => 'date_format:Y-m-d'])->passes()
            ? $date
            : $this->anchor()->toDateString();
        $this->eventForm = [
            'date' => $targetDate,
            'type' => in_array($type, ['turno_puntual', 'descanso'], true) ? $type : 'descanso',
            'schedule_id' => '',
            'patient_id' => '',
            'clinic_id' => $this->clinic,
            'start' => '12:15',
            'duration' => '15',
            'note' => '',
        ];
        $this->showForm = false;
        $this->showDetails = false;
        $this->showQuickAction = false;
        $this->showEmptySlotChoice = false;
        $this->showEventForm = true;
        $this->resetValidation();
    }

    public function openSlotEvent(int $scheduleId, string $date): void
    {
        Gate::authorize('create', HorarioPaciente::class);
        $slot = $this->scoped($scheduleId);
        $existing = AgendaEvento::where('age_fecha', $date)->where('age_hor_id', $slot->hor_id)->first();
        $this->editingEventId = $existing?->age_id;
        $this->eventForm = [
            'date' => $date,
            'type' => $existing?->age_tipo ?? 'asistencia_confirmada',
            'schedule_id' => (string) $slot->hor_id,
            'patient_id' => (string) $slot->hor_pac_id,
            'clinic_id' => (string) $slot->hor_cli_id,
            'start' => substr($slot->hor_inicio, 0, 5),
            'duration' => (string) $slot->hor_duracion,
            'note' => $existing?->age_nota ?? '',
        ];
        $this->showForm = false;
        $this->showDetails = false;
        $this->showQuickAction = false;
        $this->showEmptySlotChoice = false;
        $this->showEventForm = true;
        $this->resetValidation();
    }

    public function editEvent(int $eventId): void
    {
        Gate::authorize('create', HorarioPaciente::class);
        $event = AgendaEvento::findOrFail($eventId);
        $this->editingEventId = $event->age_id;
        $this->eventForm = [
            'date' => $event->age_fecha->toDateString(),
            'type' => $event->age_tipo,
            'schedule_id' => $event->age_hor_id ? (string) $event->age_hor_id : '',
            'patient_id' => $event->age_pac_id ? (string) $event->age_pac_id : '',
            'clinic_id' => $event->age_cli_id ? (string) $event->age_cli_id : '',
            'start' => $event->age_inicio ? substr((string) $event->age_inicio, 0, 5) : '',
            'duration' => $event->age_duracion ? (string) $event->age_duracion : '',
            'note' => $event->age_nota ?? '',
        ];
        $this->showForm = false;
        $this->showDetails = false;
        $this->showQuickAction = false;
        $this->showEmptySlotChoice = false;
        $this->showEventForm = true;
        $this->resetValidation();
    }

    public function saveEvent(): void
    {
        Gate::authorize('create', HorarioPaciente::class);
        try {
            app(AgendaEventService::class)->save($this->editingEventId, $this->eventForm);
        } catch (ValidationException $error) {
            $errors = [];
            foreach ($error->errors() as $key => $messages) {
                $errors['eventForm.' . $key] = $messages;
            }
            throw ValidationException::withMessages($errors);
        }
        $this->resetValidation();
        $this->showEventForm = false;
        $this->reset('editingEventId');
        $this->dispatch('agenda-updated');
        session()->flash('status', 'La novedad de agenda se guardó correctamente.');
    }

    public function removeEvent(int $eventId): void
    {
        Gate::authorize('create', HorarioPaciente::class);
        app(AgendaEventService::class)->remove($eventId);
        $this->showEventForm = false;
        $this->showQuickAction = false;
        $this->quickTarget = null;
        $this->reset('editingEventId');
        $this->dispatch('agenda-updated');
        session()->flash('status', 'La novedad operativa se quitó de la fecha.');
    }

    public function render()
    {
        Gate::authorize('viewAny', HorarioPaciente::class);
        $patient = $this->patientId ? Paciente::findOrFail($this->patientId) : null;
        if ($patient) {
            Gate::authorize('view', $patient);
        }
        $week = $this->week();
        $anchor = $this->anchor();
        $clinicId = filter_var($this->clinic, FILTER_VALIDATE_INT) && (int) $this->clinic > 0
            ? (int) $this->clinic
            : null;
        $eventService = app(AgendaEventService::class);

        $rows = null;
        $days = [];
        $dayEntries = [];
        $monthWeeks = [];
        $whatsappText = '';
        $pdfUrl = '';

        if ($patient) {
            $rows = HorarioPaciente::with(['pac', 'cli', 'aut'])
                ->where('hor_pac_id', $this->patientId)
                ->orderByDesc('hor_desde')
                ->orderBy('hor_dia')
                ->orderBy('hor_inicio')
                ->paginate(12);
        } else {
            if ($this->viewMode === 'day') {
                $dayEntries = $eventService->dayEntries($anchor, $clinicId);
            } elseif ($this->viewMode === 'month') {
                $monthWeeks = $eventService->monthCalendar($anchor, $clinicId);
            } else {
                $days = $eventService->weekDays($week, $clinicId);
            }
            $whatsappText = $eventService->whatsappText($anchor, $clinicId);
            $pdfUrl = route('agenda-pdf', array_filter([
                'view' => in_array($this->viewMode, ['week', 'list'], true) ? 'week' : 'day',
                'date' => in_array($this->viewMode, ['week', 'list'], true) ? $week->toDateString() : $anchor->toDateString(),
                'clinic' => $clinicId,
            ]));
        }

        $current = $this->showDetails && $this->selected ? $this->scoped($this->selected)->load(['pac', 'cli', 'aut']) : null;
        $history = $current ? AuditoriaLog::with('usu')->where('aud_entidad', 'horarios_paciente')->where('aud_entidad_id', $current->hor_id)->orderByDesc('aud_id')->paginate(8, ['*'], 'historyPage') : null;
        $needActivePatients = ($this->showForm && ! $patient && ! $this->editing) || ($this->showEventForm && ($this->eventForm['type'] ?? '') === 'turno_puntual');

        return view('livewire.schedule-directory', [
            'patient' => $patient,
            'rows' => $rows,
            'days' => $days,
            'dayEntries' => $dayEntries,
            'monthWeeks' => $monthWeeks,
            'week' => $week,
            'anchor' => $anchor,
            'whatsappText' => $whatsappText,
            'pdfUrl' => $pdfUrl,
            'patients' => $needActivePatients ? Paciente::where('pac_estado', 'activo')->orderBy('pac_nombre_completo')->get() : collect(),
            'clinics' => Clinica::orderBy('cli_nombre')->get(),
            'authorizations' => $this->showForm && $this->formPatient()
                ? Autorizacion::where('aut_pac_id', $this->formPatient())->where('aut_estado', 'validada')->orderByDesc('aut_vigente_desde')->get()
                : collect(),
            'current' => $current,
            'history' => $history,
            'presenter' => app(HistoryPresenter::class),
            'weekdays' => WeeklyScheduleRules::DAYS,
            'eventTones' => AgendaEventService::TONES,
        ])->layout('components.layouts.app');
    }
}
