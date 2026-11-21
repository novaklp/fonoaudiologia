<?php

namespace App\Livewire;

use App\Models\AuditoriaLog;
use App\Models\Clinica;
use App\Models\LiquidacionClinica;
use App\Services\CommissionAttachmentService;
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

class CommissionDirectory extends Component
{
    use WithFileUploads, WithPagination;

    #[Url(as: 'sede')]
    public string $clinic = '';

    #[Url(as: 'mes')]
    public string $period = '';

    #[Locked]
    public ?int $selected = null;

    #[Locked]
    public ?string $attachmentToken = null;

    public $attachment;

    public bool $showDetails = false;

    public function mount(): void
    {
        Gate::authorize('viewAny', LiquidacionClinica::class);
        if (request()->filled('rendicion')) {
            abort_unless(ctype_digit((string) request('rendicion')), 404);
            $this->show((int) request('rendicion'));
        }
    }

    public function updated($property): void
    {
        if (in_array($property, ['clinic', 'period'], true)) {
            $this->resetValidation();
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('clinic', 'period');
        $this->resetValidation();
        $this->resetPage();
    }

    public function show(int $id): void
    {
        Gate::authorize('view', LiquidacionClinica::findOrFail($id));
        $this->selected = $id;
        $this->reset('attachment');
        $this->resetValidation();
        $this->resetPage('historyPage');
        $this->attachmentToken = (string) Str::uuid();
        $this->showDetails = true;
    }

    public function attach(): void
    {
        Gate::authorize('administrar');
        try {
            app(CommissionAttachmentService::class)->attach($this->selected ?? 0, $this->attachment, $this->attachmentToken ?? '');
        } catch (ValidationException $error) {
            foreach ($error->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError('attachmentForm.'.$field, $message);
                }
            }

            return;
        } catch (\Throwable $error) {
            report($error);
            $this->addError('attachmentForm.file', 'No se pudo conservar el comprobante. Revisá el detalle y reintentá.');

            return;
        }
        $this->resetValidation();
        $this->reset('attachment');
        $this->attachmentToken = (string) Str::uuid();
        $this->resetPage('historyPage');
        session()->flash('status', 'Comprobante de rendición conservado con su historial.');
    }

    public function render()
    {
        Gate::authorize('viewAny', LiquidacionClinica::class);
        $query = LiquidacionClinica::with('cli');
        try {
            Validator::make(['clinic' => $this->clinic, 'period' => $this->period], ['clinic' => 'nullable|integer|exists:clinicas,cli_id', 'period' => 'nullable|date_format:Y-m'], [], ['clinic' => 'clínica', 'period' => 'mes de rendición'])->validate();
            $query->when($this->clinic !== '', fn ($query) => $query->where('liq_cli_id', $this->clinic))
                ->when($this->period !== '', fn ($query) => $query->where('liq_fecha_rendicion', '>=', $this->period.'-01')->where('liq_fecha_rendicion', '<', CarbonImmutable::createFromFormat('!Y-m', $this->period)->addMonth()->format('Y-m-d')));
        } catch (ValidationException $error) {
            foreach ($error->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }
            $query->whereRaw('1 = 0');
        }
        $current = $this->showDetails && $this->selected ? LiquidacionClinica::with(['cli', 'detalles.fac', 'media'])->findOrFail($this->selected) : null;
        if ($current) {
            Gate::authorize('view', $current);
        }

        return view('livewire.commission-directory', [
            'rows' => $query->orderByDesc('liq_fecha_rendicion')->orderByDesc('liq_id')->paginate(12),
            'clinics' => Clinica::orderBy('cli_nombre')->get(['cli_id', 'cli_nombre']), 'current' => $current,
            'history' => $current ? AuditoriaLog::with('usu')->where('aud_entidad', 'liquidaciones_clinicas')->where('aud_entidad_id', $current->liq_id)->orderByDesc('aud_id')->paginate(8, ['*'], 'historyPage') : null,
            'presenter' => app(HistoryPresenter::class),
        ])->layout('components.layouts.app');
    }
}
