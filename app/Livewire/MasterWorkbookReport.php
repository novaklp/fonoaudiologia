<?php

namespace App\Livewire;

use App\Services\MasterWorkbookService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;

class MasterWorkbookReport extends Component
{
    #[Url(as: 'desde')]
    public string $from = '';

    #[Url(as: 'hasta')]
    public string $to = '';

    public function updated($property): void
    {
        if (in_array($property, ['from', 'to'], true)) {
            $this->resetValidation();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('from', 'to');
        $this->resetValidation();
    }

    public function render()
    {
        MasterWorkbookService::authorize();
        $valid = true;
        try {
            $snapshot = app(MasterWorkbookService::class)->snapshot([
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
                'totals' => array_merge(
                    array_fill_keys([
                        'amb_invoiced', 'amb_collected', 'amb_pending',
                        'inst_invoiced', 'inst_collected', 'inst_pending',
                        'banks_gross', 'banks_withheld', 'banks_net', 'banks_assigned', 'banks_unassigned',
                        'commissions_os', 'commissions_ioma', 'commissions_private', 'commissions_total',
                    ], '0'),
                    ['amb_count' => 0, 'inst_count' => 0, 'banks_count' => 0, 'settlements_count' => 0]
                ),
            ];
        }

        return view('livewire.master-workbook-report', [
            'totals' => $snapshot['totals'],
            'valid' => $valid,
            'filters' => ['from' => $this->from, 'to' => $this->to],
        ])->layout('components.layouts.app');
    }
}
