<?php

namespace App\Livewire;

use App\Models\AuditoriaLog;
use App\Models\CobroBancario;
use App\Models\CobroImputacion;
use App\Models\Factura;
use App\Models\ObraSocial;
use App\Models\ReciboCobro;
use App\Services\CollectionAttachmentService;
use App\Services\CollectionService;
use App\Services\ExactDecimal;
use App\Services\HistoryPresenter;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class CollectionDirectory extends Component
{
    use WithFileUploads,WithPagination;

    public string $search = '';

    public string $coverage = '';

    public string $period = '';

    public string $invoiceSearch = '';

    #[Url(as: 'factura')]
    public string $invoiceFilter = '';

    #[Locked]
    public ?int $selected = null;

    #[Locked]
    public ?string $token = null;

    #[Locked]
    public ?string $allocationToken = null;

    #[Locked]
    public ?string $attachmentToken = null;

    #[Locked]
    public ?int $deallocationId = null;

    #[Locked]
    public ?string $deallocationVersion = null;

    public bool $showForm = false;

    public bool $showDetails = false;

    public bool $showDeallocation = false;

    public array $form = [];

    public array $deallocationForm = ['reason' => '', 'confirmed' => false];

    public array $selectedInvoices = [];

    public $attachment;

    public function mount(): void
    {
        Gate::authorize('viewAny', CobroBancario::class);
        if (request()->filled('acreditacion')) {
            abort_unless(ctype_digit((string) request('acreditacion')), 404);
            $this->show((int) request('acreditacion'));
        }
    }

    public function updated($key): void
    {
        if (in_array($key, ['search', 'coverage', 'period', 'invoiceFilter'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'coverage', 'period', 'invoiceFilter');
        $this->resetPage();
    }

    public function create(): void
    {
        Gate::authorize('create', CobroBancario::class);
        $this->resetValidation();
        $this->token = (string) Str::uuid();
        $this->form = ['coverage_id' => '', 'bank' => '', 'accredited_at' => '', 'op' => '', 'reference' => '', 'gross' => '', 'withheld' => '', 'net' => '', 'notes' => ''];
        $this->showDetails = false;
        $this->showDeallocation = false;
        $this->showForm = true;
    }

    private function errors(ValidationException $e, string $prefix): never
    {
        $errors = [];
        foreach ($e->errors() as $key => $messages) {
            $errors[$prefix.'.'.$key] = $messages;
        }
        throw ValidationException::withMessages($errors);
    }

    public function save(): void
    {
        Gate::authorize('create', CobroBancario::class);
        try {
            $row = app(CollectionService::class)->register($this->form, $this->token ?? '');
        } catch (ValidationException $e) {
            $this->errors($e, 'form');
        } catch (\Throwable $e) {
            report($e);
            $this->addError('form.record', 'No se pudo registrar la acreditación. Revisá la conexión y reintentá con este formulario.');

            return;
        }
        $this->show($row->cob_id);
        session()->flash('status', 'Acreditación registrada. Distribuí el importe entre las facturas correspondientes.');
    }

    public function show(int $id): void
    {
        $row = CobroBancario::findOrFail($id);
        Gate::authorize('view', $row);
        $this->selected = $id;
        $this->resetValidation();
        $this->reset('attachment', 'invoiceSearch');
        $this->selectedInvoices = [];
        $this->allocationToken = (string) Str::uuid();
        $this->attachmentToken = (string) Str::uuid();
        $this->deallocationId = null;
        $this->deallocationVersion = null;
        $this->deallocationForm = ['reason' => '', 'confirmed' => false];
        $this->showForm = false;
        $this->showDeallocation = false;
        $this->showDetails = true;
        $this->resetPage('historyPage');
    }

    public function startDeallocation(int $allocationId): void
    {
        Gate::authorize('create', CobroBancario::class);
        $bank = CobroBancario::findOrFail($this->selected ?? 0);
        $allocation = CobroImputacion::where('imp_cob_id', $bank->cob_id)->findOrFail($allocationId);
        $invoice = Factura::findOrFail($allocation->imp_fac_id);
        $receipt = ReciboCobro::where('rec_cob_id', $bank->cob_id)->where('rec_fac_id', $invoice->fac_id)->first();
        $this->deallocationId = $allocation->imp_id;
        $this->deallocationVersion = CollectionService::allocationVersion($bank, $allocation, $invoice, $receipt);
        $this->deallocationForm = ['reason' => '', 'confirmed' => false];
        $this->resetValidation();
        $this->showForm = false;
        $this->showDetails = false;
        $this->showDeallocation = true;
    }

    public function deallocate(): void
    {
        Gate::authorize('create', CobroBancario::class);
        try {
            app(CollectionService::class)->deallocate(
                $this->selected ?? 0,
                $this->deallocationId ?? 0,
                $this->deallocationForm['reason'] ?? '',
                $this->deallocationForm['confirmed'] ?? false,
                $this->deallocationVersion ?? ''
            );
        } catch (ValidationException $e) {
            $this->errors($e, 'deallocationForm');
        } catch (\Throwable $e) {
            report($e);
            $this->addError('deallocationForm.record', 'No se pudo desimputar el cobro. Recargá el detalle antes de reintentar.');

            return;
        }
        $this->show($this->selected);
        session()->flash('status', 'Imputación anulada. El saldo regresó a la acreditación y la factura volvió a cartera exigible.');
    }

    public function allocate(): void
    {
        Gate::authorize('create', CobroBancario::class);
        try {
            $row = app(CollectionService::class)->allocate($this->selected ?? 0, array_map(fn ($id) => ['invoice_id' => $id], $this->selectedInvoices), $this->allocationToken ?? '');
        } catch (ValidationException $e) {
            $this->errors($e, 'allocation');
        } catch (\Throwable $e) {
            report($e);
            $this->addError('allocation.record', 'No se pudo completar la imputación. Recargá el detalle y verificá sus saldos antes de reintentar.');

            return;
        }
        $this->show($row->cob_id);
        session()->flash('status', 'Imputación registrada. Los saldos y el estado de las facturas se actualizaron.');
    }

    public function attach(): void
    {
        Gate::authorize('create', CobroBancario::class);
        try {
            app(CollectionAttachmentService::class)->attach($this->selected ?? 0, $this->attachment, $this->attachmentToken ?? '');
        } catch (ValidationException $e) {
            $this->errors($e, 'attachmentForm');
        } catch (\Throwable $e) {
            report($e);
            $this->addError('attachmentForm.file', 'No se pudo conservar el original. Revisá el almacenamiento y reintentá.');

            return;
        }
        $this->resetValidation();
        $this->reset('attachment');
        $this->attachmentToken = (string) Str::uuid();
        session()->flash('status', 'Original bancario conservado con su huella y auditoría.');
    }

    public function render()
    {
        Gate::authorize('viewAny', CobroBancario::class);
        $query = CobroBancario::with('os')->withSum('imputaciones', 'imp_monto_asignado')
            ->when($this->search !== '', fn ($q) => $q->where(fn ($q) => $q->where('cob_op_numero', 'like', '%'.trim($this->search).'%')->orWhere('cob_referencia_lote', 'like', '%'.trim($this->search).'%')->orWhere('cob_banco', 'like', '%'.trim($this->search).'%')))
            ->when($this->coverage !== '', fn ($q) => $q->where('cob_os_id', $this->coverage))
            ->when(preg_match('/^\d{4}-\d{2}$/D', $this->period), fn ($q) => $q->where('cob_fecha_acreditacion', 'like', $this->period.'%'))
            ->when($this->invoiceFilter !== '', fn ($q) => $q->whereHas('imputaciones', fn ($q) => $q->where('imp_fac_id', $this->invoiceFilter)));
        $current = ($this->showDetails || $this->showDeallocation) && $this->selected ? CobroBancario::with(['os', 'autor', 'media', 'imputaciones.fac'])->findOrFail($this->selected) : null;
        $deallocationTarget = $this->showDeallocation && $current && $this->deallocationId ? $current->imputaciones->firstWhere('imp_id', $this->deallocationId) : null;
        $choices = collect();
        if ($current) {
            Gate::authorize('view', $current);
            if (auth()->user()->can('create', CobroBancario::class)) {
                $choices = Factura::exigibles()->whereDoesntHave('imputaciones')->where('fac_os_id', $current->cob_os_id)->withSum('imputaciones', 'imp_monto_asignado')
                    ->when($this->invoiceSearch !== '', fn ($q) => $q->where(fn ($q) => $q->where('fac_numero', 'like', '%'.trim($this->invoiceSearch).'%')->orWhere('fac_periodo', 'like', '%'.trim($this->invoiceSearch).'%')->orWhere('fac_contexto->paciente', 'like', '%'.trim($this->invoiceSearch).'%')))->orderBy('fac_periodo')->orderBy('fac_id')->limit(50)->get();
            }
        }
        $selectionTotal = '0.00';
        if ($current && auth()->user()->can('create', CobroBancario::class)) {
            $selectedRows = Factura::exigibles()->whereDoesntHave('imputaciones')->where('fac_os_id', $current->cob_os_id)->whereIn('fac_id', array_slice(array_filter($this->selectedInvoices, fn ($id) => (is_int($id) || is_string($id)) && filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false), 0, 100))->get();
            $selectionTotal = CollectionService::decimal($selectedRows->sum(fn ($invoice) => ExactDecimal::minor($invoice->fac_importe_bruto)));
        }
        $history = AuditoriaLog::where('aud_entidad', 'cobros_bancarios')->where('aud_entidad_id', $this->selected ?? 0)->orderByDesc('aud_id')->paginate(8, ['*'], 'historyPage');

        return view('livewire.collection-directory', ['rows' => $query->orderByDesc('cob_fecha_acreditacion')->orderByDesc('cob_id')->paginate(15), 'coverages' => ObraSocial::orderBy('os_nombre')->get(), 'current' => $current, 'deallocationTarget' => $deallocationTarget, 'choices' => $choices, 'selectionTotal' => $selectionTotal, 'history' => $history, 'presenter' => app(HistoryPresenter::class)])->layout('components.layouts.app');
    }
}
