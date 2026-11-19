<?php

namespace App\Livewire;

use App\Models\Configuracion;
use App\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class Settings extends Component
{
    public array $form = [];

    public function mount()
    {
        Gate::authorize('administrar');
        foreach (config('settings') as $key => $spec) {
            $value = Configuracion::where('cfg_clave', $key)->value('cfg_valor');
            $this->form[$key] = $spec[2] === 'checkbox' ? (bool) $value : ($value ?? '');
        }
    }

    public function save()
    {
        Gate::authorize('administrar');
        $rules = [];
        $labels = [];
        foreach (config('settings') as $key => $spec) {
            $rules['form.'.$key] = $spec[3];
            $labels['form.'.$key] = $spec[0];
        }

        $values = $this->validate($rules, [], $labels)['form'];
        DB::transaction(function () use ($values) {
            foreach (config('settings') as $key => $spec) {
                $row = Configuracion::firstOrNew(['cfg_clave' => $key]);
                $before = $row->exists ? $row->getAttributes() : null;
                $row->fill(['cfg_valor' => $values[$key] === '' ? null : $values[$key], 'cfg_grupo' => $spec[1], 'cfg_descripcion' => $spec[0]])->save();
                app(AuditService::class)->record($row, $before ? 'edicion' : 'alta', $before);
            }
        });
        session()->flash('status', 'La configuración fue actualizada.');
    }

    public function render()
    {
        Gate::authorize('administrar');

        return view('livewire.settings')->layout('components.layouts.app');
    }
}
