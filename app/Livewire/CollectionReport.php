<?php

namespace App\Livewire;

use App\Models\ObraSocial;
use App\Services\CollectionReportService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class CollectionReport extends Component
{
    use WithPagination;

    #[Url(as: 'desde')]
    public string $from = '';

    #[Url(as: 'hasta')]
    public string $to = '';

    #[Url(as: 'cobertura')]
    public string $coverage = '';

    public function updated($property): void
    {
        if (in_array($property, ['from', 'to', 'coverage'], true)) {
            $this->resetValidation();
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('from', 'to', 'coverage');
        $this->resetValidation();
        $this->resetPage();
    }

    public function render()
    {
        CollectionReportService::authorize();
        $valid = true;
        try {
            $snapshot = app(CollectionReportService::class)->snapshot(['from' => $this->from, 'to' => $this->to, 'coverage' => $this->coverage]);
        } catch (ValidationException $error) {
            $valid = false;
            foreach ($error->errors() as $key => $messages) {
                foreach ($messages as $message) {
                    $this->addError($key, $message);
                }
            }
            $snapshot = ['groups' => collect(), 'totals' => array_fill_keys(['count', 'gross', 'withheld', 'net', 'assigned', 'unassigned', 'commission'], '0')];
        }
        $page = max(1, $this->getPage());
        $groups = new LengthAwarePaginator($snapshot['groups']->forPage($page, 6)->values(), $snapshot['groups']->count(), 6, $page, ['path' => route('collection-report')]);

        return view('livewire.collection-report', ['groups' => $groups, 'totals' => $snapshot['totals'], 'valid' => $valid,
            'filters' => ['from' => $this->from, 'to' => $this->to, 'coverage' => $this->coverage],
            'coverages' => ObraSocial::orderBy('os_nombre')->get(['os_id', 'os_nombre'])])->layout('components.layouts.app');
    }
}
