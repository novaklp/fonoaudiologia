<?php

namespace App\Livewire;

use App\Models\Clinica;
use App\Models\ObraSocial;
use App\Services\MonthlyBalanceService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;

class MonthlyBalanceReport extends Component
{
    #[Url(as: 'desde')]
    public string $from = '';

    #[Url(as: 'hasta')]
    public string $to = '';

    #[Url(as: 'cobertura')]
    public string $coverage = '';

    #[Url(as: 'clinica')]
    public string $clinic = '';

    public function updated($property): void
    {
        if (in_array($property, ['from', 'to', 'coverage', 'clinic'], true)) {
            $this->resetValidation();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('from', 'to', 'coverage', 'clinic');
        $this->resetValidation();
    }

    public function render()
    {
        MonthlyBalanceService::authorize();
        $valid = true;
        try {
            $snapshot = app(MonthlyBalanceService::class)->snapshot([
                'from' => $this->from,
                'to' => $this->to,
                'coverage' => $this->coverage,
                'clinic' => $this->clinic,
            ]);
        } catch (ValidationException $error) {
            $valid = false;
            foreach ($error->errors() as $key => $messages) {
                foreach ($messages as $message) {
                    $this->addError($key, $message);
                }
            }
            $snapshot = [
                'rows' => collect(),
                'totals' => array_merge(
                    array_fill_keys([
                        'amb_collected', 'amb_pending', 'amb_total',
                        'inst_collected', 'inst_pending', 'inst_total',
                        'total_collected', 'total_pending', 'total_invoiced',
                    ], '0'),
                    array_fill_keys(['periods_count', 'amb_count', 'inst_count', 'total_count', 'observed_count', 'collected_count', 'pending_count'], 0)
                ),
            ];
        }

        return view('livewire.monthly-balance-report', [
            'rows' => $snapshot['rows'],
            'totals' => $snapshot['totals'],
            'valid' => $valid,
            'filters' => ['from' => $this->from, 'to' => $this->to, 'coverage' => $this->coverage, 'clinic' => $this->clinic],
            'coverages' => ObraSocial::orderBy('os_nombre')->get(['os_id', 'os_nombre']),
            'clinics' => Clinica::orderBy('cli_nombre')->get(['cli_id', 'cli_nombre']),
        ])->layout('components.layouts.app');
    }
}
