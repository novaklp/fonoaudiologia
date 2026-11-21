<?php

namespace App\Livewire;

use App\Models\AuditoriaLog;
use App\Models\ReciboCobro;
use App\Services\HistoryPresenter;
use App\Services\ReceiptAttachmentService;
use App\Services\ReceiptQueueService;
use App\Services\ReceiptTaskService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class ReceiptDirectory extends Component
{
    use WithFileUploads, WithPagination;

    #[Locked]
    public ?string $attachmentToken = null;

    public $attachment;

    public string $search = '';

    #[Url(as: 'estado')]
    public string $status = '';

    #[Url(as: 'plazo')]
    public string $term = '';

    #[Url(as: 'cobro')]
    public string $collection = '';

    #[Locked]
    public ?int $selected = null;

    public bool $showDetails = false;

    public function updated($key): void
    {
        if (in_array($key, ['search', 'status', 'term', 'collection'], true)) {
            $this->resetValidation();
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'term', 'collection');
        $this->resetValidation();
        $this->resetPage();
    }

    public function show(int $id): void
    {
        $task = ReciboCobro::findOrFail($id);
        Gate::authorize('view', $task);
        $this->resetValidation();
        $this->reset('attachment');
        $this->resetPage('historyPage');
        $this->attachmentToken = (string) Str::uuid();
        $this->selected = $id;
        $this->showDetails = true;
    }

    public function attach(): void
    {
        Gate::authorize('administrar');
        try {
            app(ReceiptAttachmentService::class)->attach($this->selected ?? 0, $this->attachment, $this->attachmentToken ?? '');
        } catch (ValidationException $error) {
            foreach ($error->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError('attachmentForm.'.$field, $message);
                }
            }

            return;
        } catch (\Throwable $error) {
            report($error);
            $this->addError('attachmentForm.file', 'No se pudo conservar el archivo. Revisá el detalle y reintentá.');

            return;
        }
        $this->resetValidation();
        $this->reset('attachment');
        $this->attachmentToken = (string) Str::uuid();
        $this->resetPage('historyPage');
        session()->flash('status', 'Original del recibo conservado. El estado de entrega no se modifica.');
    }

    public function render()
    {
        Gate::authorize('viewAny', ReciboCobro::class);
        $queue = app(ReceiptQueueService::class);
        $asOf = $queue->instant();
        try {
            Validator::make(['search' => $this->search, 'status' => $this->status, 'collection' => $this->collection], ['search' => 'nullable|string|max:150', 'status' => 'nullable|in:sin_solicitud,solicitado,enviado,confirmado', 'collection' => 'nullable|integer|min:1|exists:cobros_bancarios,cob_id'], [], ['search' => 'búsqueda', 'status' => 'estado del recibo', 'collection' => 'acreditación'])->validate();
            $query = $queue->query($this->term, $asOf);
        } catch (ValidationException $error) {
            foreach ($error->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }
            $query = ReciboCobro::whereRaw('1 = 0');
        }
        $query->with(['fac', 'cob'])->when(trim($this->search) !== '', function ($q) {
            $term = '%'.trim($this->search).'%';
            $q->where(fn ($q) => $q->whereHas('fac', fn ($q) => $q->where('fac_numero', 'like', $term)->orWhere('fac_contexto->paciente', 'like', $term)->orWhere('fac_contexto->obra_social', 'like', $term))->orWhereHas('cob', fn ($q) => $q->where('cob_op_numero', 'like', $term)));
        })->when($this->collection !== '', fn ($q) => $q->where('rec_cob_id', $this->collection))
            ->when(array_key_exists($this->status, ReceiptTaskService::STATES), fn ($q) => $q->where('rec_estado', $this->status));
        $current = $this->showDetails && $this->selected ? ReciboCobro::with(['fac', 'cob', 'media'])->findOrFail($this->selected) : null;
        if ($current) {
            Gate::authorize('view', $current);
        }

        return view('livewire.receipt-directory', [
            'rows' => $query->orderByRaw('rec_fecha_limite IS NULL DESC')->orderBy('rec_fecha_limite')->orderBy('rec_id')->paginate(12),
            'asOf' => $asOf, 'states' => ReceiptTaskService::STATES, 'current' => $current,
            'history' => $current ? AuditoriaLog::with('usu')->where('aud_entidad', 'recibos_cobro')->where('aud_entidad_id', $current->rec_id)->orderByDesc('aud_id')->paginate(8, ['*'], 'historyPage') : null,
            'presenter' => app(HistoryPresenter::class),
        ])->layout('components.layouts.app');
    }
}
