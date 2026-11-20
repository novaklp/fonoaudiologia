<?php

namespace App\Livewire;

use App\Models\Factura;
use App\Services\SaltoCronologicoService;
use Livewire\Component;
use Livewire\WithPagination;

class CollectionAlerts extends Component
{
    use WithPagination;

    public string $search = '';

    public string $period = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedPeriod(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'period');
        $this->resetPage();
    }

    public function render()
    {
        $query = app(SaltoCronologicoService::class)->query()
            ->when(trim($this->search) !== '', function ($query) {
                $term = '%'.trim($this->search).'%';
                $query->where(fn ($q) => $q->where('fac_numero', 'like', $term)->orWhere('fac_contexto->paciente', 'like', $term)->orWhere('fac_contexto->dni', 'like', $term)->orWhere('fac_contexto->obra_social', 'like', $term));
            })
            ->when($this->period !== '', fn ($q) => $q->where('fac_periodo', $this->period));
        $rows = $query->orderBy('fac_periodo')->orderBy('fac_id')->paginate(12);
        $later = Factura::whereKey($rows->getCollection()->pluck('fac_alerta_posterior_id')->all())->get()->keyBy('fac_id');

        return view('livewire.collection-alerts', compact('rows', 'later'))->layout('components.layouts.app');
    }
}
