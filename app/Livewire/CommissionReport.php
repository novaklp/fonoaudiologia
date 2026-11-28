<?php

namespace App\Livewire;

use App\Models\Clinica;
use App\Services\CommissionReportService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;

class CommissionReport extends Component
{
    #[Url(as: 'clinica')]
    public string $clinic = '';

    #[Url(as: 'desde')]
    public string $from = '';

    #[Url(as: 'hasta')]
    public string $to = '';

    public function updated($property): void
    {
        if (in_array($property, ['clinic', 'from', 'to'], true)) {
            $this->resetValidation();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('clinic', 'from', 'to');
        $this->resetValidation();
    }

    public function render()
    {
        CommissionReportService::authorize();
        $valid = true;
        try {
            $snapshot = app(CommissionReportService::class)->snapshot([
                'clinic' => $this->clinic,
                'from' => $this->from,
                'to' => $this->to,
            ]);
        } catch (ValidationException $error) {
            $valid = false;
            foreach ($error->errors() as $key => $messages) {
                foreach ($messages as $message) {
                    $this->addError($key, $message);
                }
            }
            $snapshot = [
                'groups' => collect(),
                'totals' => [
                    'clinics_count' => 0,
                    'settlements_count' => 0,
                    'paid_items_count' => 0,
                    'paid_total' => '0',
                    'pending_count' => 0,
                    'pending_gross' => '0',
                    'pending_with_issue' => 0,
                ],
            ];
        }

        return view('livewire.commission-report', [
            'groups' => $snapshot['groups'],
            'totals' => $snapshot['totals'],
            'valid' => $valid,
            'filters' => ['clinic' => $this->clinic, 'from' => $this->from, 'to' => $this->to],
            'clinics' => Clinica::orderBy('cli_nombre')->get(['cli_id', 'cli_nombre']),
        ])->layout('components.layouts.app');
    }
}
