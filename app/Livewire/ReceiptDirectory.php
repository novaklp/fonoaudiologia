<?php

namespace App\Livewire;

use App\Models\AuditoriaLog;
use App\Models\ReciboCobro;
use App\Services\HistoryPresenter;
use App\Services\ReceiptTaskService;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class ReceiptDirectory extends Component
{
    use WithPagination;

    public string $search = '';

    public string $status = '';

    public string $term = '';

    #[Url(as: 'cobro')]
    public string $collection = '';

    #[Locked]
    public ?int $selected = null;

    public bool $showDetails = false;

    public function updated($key): void
    {
        if (in_array($key, ['search', 'status', 'term', 'collection'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'term', 'collection');
        $this->resetPage();
    }

    public function show(int $id): void
    {
        $task = ReciboCobro::findOrFail($id);
        Gate::authorize('view', $task);
        $this->selected = $id;
        $this->showDetails = true;
    }

    public function render()
    {
        Gate::authorize('viewAny', ReciboCobro::class);
        $query = ReciboCobro::with(['fac', 'cob'])->when(trim($this->search) !== '', function ($q) {
            $term = '%'.trim($this->search).'%';
            $q->where(fn ($q) => $q->whereHas('fac', fn ($q) => $q->where('fac_numero', 'like', $term)->orWhere('fac_contexto->paciente', 'like', $term)->orWhere('fac_contexto->obra_social', 'like', $term))->orWhereHas('cob', fn ($q) => $q->where('cob_op_numero', 'like', $term)));
        })->when($this->collection !== '', fn ($q) => $q->where('rec_cob_id', $this->collection))
            ->when(array_key_exists($this->status, ReceiptTaskService::STATES), fn ($q) => $q->where('rec_estado', $this->status));
        if (in_array($this->term, ['elapsed', 'within_term', 'incomplete'], true)) {
            $query->whereIn('rec_estado', ['sin_solicitud', 'solicitado']);
            if ($this->term === 'incomplete') {
                $query->whereNull('rec_fecha_limite');
            } else {
                $query->where('rec_fecha_limite', $this->term === 'elapsed' ? '<' : '>=', now('UTC'));
            }
        }
        $current = $this->showDetails && $this->selected ? ReciboCobro::with(['fac', 'cob'])->findOrFail($this->selected) : null;
        if ($current) {
            Gate::authorize('view', $current);
        }

        return view('livewire.receipt-directory', [
            'rows' => $query->orderByRaw('rec_fecha_limite IS NULL DESC')->orderBy('rec_fecha_limite')->orderBy('rec_id')->paginate(12),
            'states' => ReceiptTaskService::STATES, 'current' => $current,
            'history' => $current ? AuditoriaLog::with('usu')->where('aud_entidad', 'recibos_cobro')->where('aud_entidad_id', $current->rec_id)->orderByDesc('aud_id')->paginate(8, ['*'], 'historyPage') : null,
            'presenter' => app(HistoryPresenter::class),
        ])->layout('components.layouts.app');
    }
}
