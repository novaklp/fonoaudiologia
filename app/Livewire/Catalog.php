<?php

namespace App\Livewire;

use App\Services\CatalogService;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class Catalog extends Component
{
    use WithPagination;

    #[Locked]
    public string $kind;

    public string $search = '';

    public array $form = [];

    #[Locked]
    public ?int $editing = null;

    #[Locked]
    public int $referencedInvoicesCount = 0;

    public bool $showForm = false;

    public function mount(string $kind)
    {
        abort_unless(config('catalogs.'.$kind), 404);
        $this->kind = $kind;
        Gate::authorize('administrar');
    }

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function clearFilters()
    {
        $this->search = '';
        $this->resetPage();
    }

    public function updatedFormEsPropio($value)
    {
        if ($this->kind === 'clinicas' && (bool) $value) {
            $this->form['porcentaje_comision'] = '0.00';
        }
    }

    public function create()
    {
        Gate::authorize('administrar');
        $this->editing = null;
        $this->referencedInvoicesCount = 0;
        $this->form = [];
        foreach ($this->definition()['fields'] as $key => $field) {
            $this->form[$key] = $field[1] === 'checkbox' ? false : '';
        }

        if ($this->kind === 'clinicas') {
            $this->form['porcentaje_comision'] = '0.00';
        }

        if ($this->kind === 'obras-sociales') {
            $this->form['req_planilla'] = true;
        }

        if ($this->kind === 'resoluciones') {
            $now = now(config('consultorio.timezone'));
            $this->form['anio'] = (string) $now->year;
            $this->form['mes'] = (string) $now->month;
        }

        if ($this->kind === 'usuarios') {
            $this->form['activo'] = true;
            $this->form['rol'] = 'profesional';
        }

        $this->resetValidation();
        $this->showForm = true;
    }

    private function definition()
    {
        return config('catalogs.'.$this->kind);
    }

    public function edit(int $id)
    {
        Gate::authorize('administrar');
        $d = $this->definition();
        $class = 'App\\Models\\'.$d['model'];
        $row = $class::findOrFail($id);
        $this->editing = $id;
        $this->referencedInvoicesCount = $this->kind === 'resoluciones' ? $row->facturas()->count() : 0;
        $this->form = [];
        foreach ($d['fields'] as $key => $field) {
            $value = $row->{$d['prefix'].'_'.$key};
            $this->form[$key] = $field[1] === 'password' ? '' : ($field[1] === 'date' ? $value?->format('Y-m-d') : ($value ?? ''));
        }

        $this->resetValidation();
        $this->showForm = true;
    }

    public function save()
    {
        Gate::authorize('administrar');
        $d = $this->definition();
        $rules = [];
        $attributes = [];
        foreach ($d['fields'] as $key => $field) {
            $rules['form.'.$key] = $field[2];
            $attributes['form.'.$key] = $field[0];
        }

        if ($this->kind === 'usuarios' && ! $this->editing) {
            $rules['form.password'] = 'required|string|min:12|max:255';
        }

        foreach (['nombre', 'codigo', 'email'] as $trimKey) {
            if (isset($this->form[$trimKey]) && is_string($this->form[$trimKey])) {
                $this->form[$trimKey] = trim($this->form[$trimKey]);
            }
        }

        if ($this->kind === 'obras-sociales' && isset($this->form['cuit']) && is_string($this->form['cuit'])) {
            $this->form['cuit'] = preg_replace('/[.\-\s]/', '', trim($this->form['cuit']));
        }

        $validated = $this->validate($rules, [], $attributes)['form'];
        app(CatalogService::class)->save($this->kind, $this->editing, $validated);
        $this->showForm = false;
        $this->resetPage();
        session()->flash('status', 'Los cambios se guardaron correctamente.');
    }

    public function render()
    {
        Gate::authorize('administrar');
        $d = $this->definition();
        $class = 'App\\Models\\'.$d['model'];

        $query = $class::query()->when($this->search !== '', function ($q) use ($d) {
            $term = '%'.trim($this->search).'%';
            if ($this->kind === 'usuarios') {
                $q->where(fn ($sub) => $sub->where('usu_nombre', 'like', $term)->orWhere('usu_email', 'like', $term));
            } else {
                $q->where($d['label'], 'like', $term);
            }
        });

        if ($this->kind === 'resoluciones') {
            $query->orderByDesc('res_anio')->orderByDesc('res_mes')->orderByDesc('res_id');
        } else {
            $query->orderBy($d['prefix'].'_id', 'desc');
        }

        return view('livewire.catalog', ['definition' => $d, 'rows' => $query->paginate(12)])->layout('components.layouts.app');
    }
}
