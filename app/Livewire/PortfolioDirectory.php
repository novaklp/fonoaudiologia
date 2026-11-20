<?php

namespace App\Livewire;

use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Services\PortfolioService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

class PortfolioDirectory extends Component
{
    use WithPagination;

    public string $search = '';

    public string $period = '';

    public string $patient = '';

    public string $coverage = '';

    public function updated($key): void
    {
        if (in_array($key, ['search', 'period', 'patient', 'coverage'], true)) {
            $this->resetValidation();
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'period', 'patient', 'coverage');
        $this->resetValidation();
        $this->resetPage();
    }

    public function render()
    {
        $valid = true;
        try {
            $snapshot = app(PortfolioService::class)->snapshot(['search' => $this->search, 'period' => $this->period, 'patient' => $this->patient, 'coverage' => $this->coverage]);
        } catch (ValidationException $error) {
            $valid = false;
            foreach ($error->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }
            $snapshot = ['rows' => collect(), 'totals' => ['count' => 0, 'amount' => '0', 'paid' => '0', 'balance' => '0'], 'filters' => []];
        }
        $page = max(1, $this->getPage());
        $rows = new LengthAwarePaginator($snapshot['rows']->forPage($page, 12)->values(), $snapshot['rows']->count(), 12, $page, ['path' => route('portfolio')]);

        return view('livewire.portfolio-directory', ['rows' => $rows, 'totals' => $snapshot['totals'], 'filters' => $snapshot['filters'], 'valid' => $valid, 'patients' => Paciente::orderBy('pac_nombre_completo')->get(['pac_id', 'pac_nombre_completo']), 'coverages' => ObraSocial::orderBy('os_nombre')->get(['os_id', 'os_nombre'])])->layout('components.layouts.app');
    }
}
