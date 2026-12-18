<?php

namespace App\Livewire;

use App\Models\AuditoriaLog;
use App\Models\Clinica;
use App\Models\Factura;
use App\Models\LiquidacionClinica;
use App\Services\CommissionAttachmentService;
use App\Services\CommissionService;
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

    public bool $showForm = false;

    public bool $showSpecialForm = false;

    public array $draft = [];

    public array $special = [];

    public array $entries = [];

    #[Locked]
    public array $invoiceIds = [];

    #[Locked]
    public ?array $review = null;

    #[Locked]
    public ?array $specialReview = null;

    #[Locked]
    public ?string $operationToken = null;

    #[Locked]
    public ?string $specialToken = null;

    public bool $confirmed = false;

    public bool $specialConfirmed = false;

    public string $pendingSearch = '';

    public string $pendingBankId = '';

    public function create(): void
    {
        Gate::authorize('create', LiquidacionClinica::class);
        $this->draft = ['clinic_id' => ctype_digit($this->clinic) ? $this->clinic : '', 'date' => '', 'reference' => '', 'notes' => '', 'ioma' => '', 'private' => ''];
        $this->invoiceIds = $this->entries = [];
        $this->pendingSearch = '';
        $this->pendingBankId = '';
        $this->review = null;
        $this->confirmed = false;
        $this->operationToken = (string) Str::uuid();
        $this->resetValidation();
        $this->resetPage('pendingPage');
        $this->showDetails = false;
        $this->showSpecialForm = false;
        $this->showForm = true;
    }

    public function createForClinic(int $clinicId): void
    {
        $this->create();
        $this->draft['clinic_id'] = (string) $clinicId;
    }

    public function createSpecial(): void
    {
        Gate::authorize('create', LiquidacionClinica::class);
        $this->special = ['clinic_id' => ctype_digit($this->clinic) ? $this->clinic : '', 'invoice_id' => '', 'type' => 'anticipada', 'date' => '', 'amount' => '', 'ioma' => '', 'private' => '', 'reference' => '', 'reason' => '', 'notes' => ''];
        $this->specialReview = null;
        $this->specialConfirmed = false;
        $this->specialToken = (string) Str::uuid();
        $this->resetValidation();
        $this->showDetails = false;
        $this->showForm = false;
        $this->showSpecialForm = true;
    }

    public function addInvoice(int $id): void
    {
        Gate::authorize('create', LiquidacionClinica::class);
        if (! is_scalar($this->draft['clinic_id'] ?? null) || ! ctype_digit((string) $this->draft['clinic_id'])) {
            $this->addError('draft.clinic_id', 'Seleccioná una clínica válida.');

            return;
        }
        $service = app(CommissionService::class);
        $invoice = $service->pendingQuery((int) ($this->draft['clinic_id'] ?? 0))->findOrFail($id);
        $candidate = $service->candidate($invoice);
        if ($candidate['issue']) {
            $this->addError('draft.record', $candidate['issue']);

            return;
        }
        if (! in_array($id, $this->invoiceIds, true)) {
            $this->invoiceIds[] = $id;
            $this->entries[$id] = [
                'net_base' => $candidate['suggested_base'] ?? '',
                'amount' => $candidate['suggested_amount'] ?? '',
            ];
        }
        $this->review = null;
        $this->confirmed = false;
    }

    public function removeInvoice(int $id): void
    {
        Gate::authorize('create', LiquidacionClinica::class);
        $this->invoiceIds = array_values(array_filter($this->invoiceIds, fn ($selected) => $selected !== $id));
        unset($this->entries[$id]);
        $this->review = null;
        $this->confirmed = false;
    }

    private function entry(): array
    {
        return array_merge(array_intersect_key($this->draft, array_flip(['clinic_id', 'date', 'reference', 'notes', 'ioma', 'private'])), ['items' => array_map(fn ($id) => ['invoice_id' => $id, 'net_base' => $this->entries[$id]['net_base'] ?? '', 'amount' => $this->entries[$id]['amount'] ?? ''], $this->invoiceIds)]);
    }

    private function specialEntry(): array
    {
        return array_intersect_key($this->special, array_flip(['clinic_id', 'invoice_id', 'type', 'date', 'amount', 'ioma', 'private', 'reference', 'reason', 'notes']));
    }

    private function draftErrors(ValidationException $error): void
    {
        foreach ($error->errors() as $field => $messages) {
            foreach ($messages as $message) {
                $this->addError('draft.'.$field, $message);
            }
        }
    }

    private function specialErrors(ValidationException $error): void
    {
        foreach ($error->errors() as $field => $messages) {
            foreach ($messages as $message) {
                $this->addError('special.'.$field, $message);
            }
        }
    }

    public function reviewPayment(): void
    {
        Gate::authorize('create', LiquidacionClinica::class);
        $this->resetValidation();
        $this->review = null;
        $this->confirmed = false;
        try {
            $this->review = app(CommissionService::class)->preview($this->entry());
        } catch (ValidationException $error) {
            $this->draftErrors($error);
        }
    }

    public function save(): void
    {
        Gate::authorize('create', LiquidacionClinica::class);
        $this->resetValidation();
        if (! $this->review) {
            $this->addError('draft.record', 'Primero revisá la rendición y sus importes.');

            return;
        }
        try {
            $settlement = app(CommissionService::class)->register($this->entry(), $this->review['version'], $this->operationToken ?? '', $this->confirmed);
        } catch (ValidationException $error) {
            $this->draftErrors($error);

            return;
        } catch (\Throwable $error) {
            report($error);
            $this->addError('draft.record', 'No se pudo conservar la rendición. Revisá el listado antes de reintentar.');

            return;
        }
        $this->show($settlement->liq_id);
        session()->flash('status', 'Rendición registrada. Las comisiones seleccionadas se conservaron completas.');
    }

    public function reviewSpecial(): void
    {
        Gate::authorize('create', LiquidacionClinica::class);
        $this->resetValidation();
        $this->specialReview = null;
        $this->specialConfirmed = false;
        try {
            $this->specialReview = app(CommissionService::class)->previewSpecial($this->specialEntry());
        } catch (ValidationException $error) {
            $this->specialErrors($error);
        }
    }

    public function saveSpecial(): void
    {
        Gate::authorize('create', LiquidacionClinica::class);
        $this->resetValidation();
        if (! $this->specialReview) {
            $this->addError('special.record', 'Primero revisá los datos del anticipo o ajuste.');

            return;
        }
        try {
            $settlement = app(CommissionService::class)->registerSpecial($this->specialEntry(), $this->specialReview['version'], $this->specialToken ?? '', $this->specialConfirmed);
        } catch (ValidationException $error) {
            $this->specialErrors($error);

            return;
        } catch (\Throwable $error) {
            report($error);
            $this->addError('special.record', 'No se pudo conservar el movimiento. Revisá el listado antes de reintentar.');

            return;
        }
        $this->show($settlement->liq_id);
        session()->flash('status', 'Movimiento manual de comisión registrado con su motivo.');
    }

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
        if (str_starts_with($property, 'draft.') || str_starts_with($property, 'entries.')) {
            $this->review = null;
            $this->confirmed = false;
            if ($property === 'draft.clinic_id') {
                $this->invoiceIds = $this->entries = [];
                $this->pendingSearch = '';
                $this->pendingBankId = '';
                $this->resetPage('pendingPage');
            }
        }
        if (in_array($property, ['pendingSearch', 'pendingBankId'], true)) {
            $this->resetPage('pendingPage');
        }
        if (str_starts_with($property, 'special.')) {
            $this->specialReview = null;
            $this->specialConfirmed = false;
            if ($property === 'special.clinic_id') {
                $this->special['invoice_id'] = '';
            }
        }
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
        $this->showForm = false;
        $this->showSpecialForm = false;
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
                ->when($this->period !== '', function ($query) {
                    $start = CarbonImmutable::createFromFormat('!Y-m', $this->period)->startOfMonth()->toDateString();
                    $end = CarbonImmutable::createFromFormat('!Y-m', $this->period)->endOfMonth()->toDateString();
                    $query->whereBetween('liq_fecha_rendicion', [$start, $end]);
                });
        } catch (ValidationException $error) {
            foreach ($error->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }
            $query->whereRaw('1 = 0');
        }
        $current = $this->showDetails && $this->selected ? LiquidacionClinica::with(['cli', 'autor', 'detalles.fac', 'detalles.imputacion.cob', 'media'])->findOrFail($this->selected) : null;
        if ($current) {
            Gate::authorize('view', $current);
        }

        $pending = null;
        $pendingBanks = collect();
        $draftRows = collect();
        $service = app(CommissionService::class);
        if ($this->showForm) {
            Gate::authorize('create', LiquidacionClinica::class);
            $draftClinic = $this->draft['clinic_id'] ?? '';
            if (is_scalar($draftClinic) && ctype_digit((string) $draftClinic)) {
                $basePending = $service->pendingQuery((int) $draftClinic);
                $pendingBanks = (clone $basePending)->get()
                    ->flatMap(fn (Factura $inv) => $inv->imputaciones->pluck('cob'))
                    ->filter()
                    ->unique('cob_id')
                    ->sortByDesc('cob_fecha_acreditacion')
                    ->values();

                $filteredPending = (clone $basePending)
                    ->when($this->pendingBankId !== '' && ctype_digit($this->pendingBankId), fn ($q) => $q->whereHas('imputaciones', fn ($imp) => $imp->where('imp_cob_id', (int) $this->pendingBankId)))
                    ->when(trim($this->pendingSearch) !== '', function ($q) {
                        $term = '%'.trim($this->pendingSearch).'%';
                        $q->where(fn ($sub) => $sub
                            ->where('fac_numero', 'like', $term)
                            ->orWhere('fac_periodo', 'like', $term)
                            ->orWhere('fac_contexto->paciente', 'like', $term)
                            ->orWhere('fac_contexto->obra_social', 'like', $term)
                            ->orWhereHas('imputaciones.cob', fn ($cob) => $cob->where('cob_op_numero', 'like', $term)));
                    });

                $pending = $filteredPending->orderBy('fac_periodo')->orderBy('fac_id')->paginate(8, ['*'], 'pendingPage');
                $pending->setCollection($pending->getCollection()->map(fn ($invoice) => $service->candidate($invoice)));
            }
            $draftRows = Factura::with('imputaciones.cob')->whereIn('fac_id', $this->invoiceIds)->orderBy('fac_id')->get()->map(fn ($invoice) => $service->candidate($invoice));
        }

        $specialInvoices = collect();
        if ($this->showSpecialForm) {
            Gate::authorize('create', LiquidacionClinica::class);
            $specialClinic = $this->special['clinic_id'] ?? '';
            if (is_scalar($specialClinic) && ctype_digit((string) $specialClinic)) {
                $specialInvoices = $service->specialInvoicesQuery((int) $specialClinic)->orderByDesc('fac_periodo')->orderByDesc('fac_id')->limit(100)->get();
            }
        }

        return view('livewire.commission-directory', [
            'rows' => $query->orderByDesc('liq_fecha_rendicion')->orderByDesc('liq_id')->paginate(12),
            'clinics' => Clinica::orderBy('cli_nombre')->get(['cli_id', 'cli_nombre']), 'current' => $current,
            'pendingSummary' => $service->pendingSummaryByClinic(),
            'pending' => $pending, 'pendingBanks' => $pendingBanks, 'draftRows' => $draftRows, 'specialInvoices' => $specialInvoices,
            'history' => $current ? AuditoriaLog::with('usu')->where('aud_entidad', 'liquidaciones_clinicas')->where('aud_entidad_id', $current->liq_id)->orderByDesc('aud_id')->paginate(8, ['*'], 'historyPage') : null,
            'presenter' => app(HistoryPresenter::class),
        ])->layout('components.layouts.app');
    }
}
