<div>
<div class="page-heading">
    <div>
        <span class="section-kicker">CONFIGURACIÓN DEL CONSULTORIO</span>
        <h1>{{ $definition['title'] }}</h1>
        <p class="muted">Información organizada, disponible cuando la necesitás.</p>
    </div>
    <button class="btn btn-primary" wire:click="create"><x-icon name="plus"/> Agregar {{ $definition['singular'] }}</button>
</div>
@if(session('status'))<div role="status" class="alert alert-success app-status">✓ {{ session('status') }}</div>@endif
<section class="card panel">
    <div class="card-header table-toolbar">
        <label class="search">
            <span class="filter-caption">Buscar</span>
            <x-icon name="search"/>
            <input class="form-control" type="search" wire:model.live.debounce.300ms="search" placeholder="{{ $kind === 'usuarios' ? 'Buscar por nombre o correo…' : 'Buscar por nombre o código…' }}" aria-label="Buscar registros">
        </label>
        <span class="muted">{{ $rows->total() }} registros</span>
    </div>
    <div class="table-responsive table-wrap" tabindex="0" role="region" aria-label="Tabla de registros; podés desplazarla horizontalmente si es necesario">
        <table class="table table-vcenter">
            <thead>
                <tr>
                    @foreach($definition['fields'] as $key => $spec)
                        @if($spec[1] !== 'password' && $spec[1] !== 'textarea' && ($spec[4] ?? true))
                            <th>{{ $spec[0] }}</th>
                        @endif
                    @endforeach
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $row)
                    <tr wire:key="{{ $kind }}-{{ $row->getKey() }}">
                        @foreach($definition['fields'] as $key => $spec)
                            @if($spec[1] !== 'password' && $spec[1] !== 'textarea' && ($spec[4] ?? true))
                                <td data-label="{{ $spec[0] }}">
                                    @php($value = $row->{$definition['prefix'].'_'.$key})
                                    @if($spec[1] === 'checkbox')
                                        <span class="badge {{ $value ? 'green' : '' }}">{{ $value ? 'Sí' : 'No' }}</span>
                                    @elseif($spec[1] === 'date')
                                        {{ $value?->format('d/m/Y') ?? '—' }}
                                    @elseif($spec[1] === 'select')
                                        @php($options = $spec[3] ?? ['profesional' => 'Profesional', 'admin' => 'Administrador'])
                                        {{ $value !== null && $value !== '' ? ($options[$value] ?? $value) : '—' }}
                                    @elseif($spec[1] === 'number' && $value !== null)
                                        {{ str_replace('.', ',', (string) $value) }}
                                    @else
                                        {{ $value ?: '—' }}
                                    @endif
                                </td>
                            @endif
                        @endforeach
                        <td data-label="Acciones">
                            <div class="row-actions">
                                <button class="btn btn-link text-button" wire:click="edit({{ $row->getKey() }})">Editar</button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="12">
                            <div class="empty-state">
                                <span class="empty-icon"><x-icon name="list-filter"/></span>
                                <h3>{{ $search ? 'No encontramos coincidencias' : 'Todavía no hay registros' }}</h3>
                                <p>{{ $search ? 'Probá con otros términos o limpiá la búsqueda.' : 'Agregá el primero para comenzar a organizar tu consultorio.' }}</p>
                                @if($search)
                                    <button class="btn btn-outline-secondary" type="button" wire:click="clearFilters">Limpiar filtros</button>
                                @else
                                    <button class="btn btn-primary" wire:click="create">Agregar {{ $definition['singular'] }}</button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="app-pagination">{{ $rows->links() }}</div>
</section>
@if($showForm)
<div class="app-backdrop" x-data x-on:keydown.escape.window="$wire.set('showForm', false)">
    <section class="modal-content app-dialog" role="dialog" aria-modal="true" aria-labelledby="form-title" x-trap.inert.noscroll="true">
        <div class="modal-header modal-heading">
            <div>
                <span class="section-kicker">{{ $editing ? 'ACTUALIZAR REGISTRO' : 'NUEVO REGISTRO' }}</span>
                <h2 id="form-title">{{ $editing ? 'Editar' : 'Agregar' }} {{ $definition['singular'] }}</h2>
            </div>
            <button class="btn btn-icon btn-ghost-secondary icon-button" type="button" wire:click="$set('showForm', false)" aria-label="Cerrar formulario"><x-icon name="x"/></button>
        </div>
        <form wire:submit="save">
            <div class="form-grid">
                @if($kind === 'resoluciones' && $editing && $referencedInvoicesCount > 0)
                    <div class="notice info wide" role="status">
                        <strong>Resolución referenciada por {{ $referencedInvoicesCount }} {{ $referencedInvoicesCount === 1 ? 'factura' : 'facturas' }}</strong>
                        <p>Podés actualizar los datos de referencia, pero las facturas ya registradas conservan su valor histórico original y no se recalculan.</p>
                    </div>
                @endif
                @foreach($definition['fields'] as $key => $spec)
                    @php($fieldLabel = ($key === 'password' && ! $editing) ? 'Contraseña (mínimo 12 caracteres)' : $spec[0])
                    @php($isLiveCheckbox = $kind === 'clinicas' && $key === 'es_propio')
                    <label @class(['wide' => $spec[1] === 'textarea', 'check' => $spec[1] === 'checkbox'])>
                        @if($spec[1] === 'checkbox')
                            <input class="form-check-input" type="checkbox" {{ $isLiveCheckbox ? 'wire:model.live' : 'wire:model' }}="form.{{ $key }}">
                            {{ $fieldLabel }}
                        @else
                            <span>{{ $fieldLabel }}</span>
                            @if($spec[1] === 'textarea')
                                <textarea class="form-control" wire:model="form.{{ $key }}" rows="3"></textarea>
                            @elseif($spec[1] === 'select')
                                <select class="form-select" wire:model="form.{{ $key }}">
                                    @foreach(($spec[3] ?? ['profesional' => 'Profesional', 'admin' => 'Administrador']) as $option => $label)
                                        <option value="{{ $option }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            @else
                                <input class="form-control" type="{{ $spec[1] }}" wire:model="form.{{ $key }}" @if($spec[1] === 'number') step="{{ str_contains($spec[2], 'integer') ? '1' : '0.01' }}" @endif @if($spec[1] === 'password') autocomplete="new-password" @endif>
                            @endif
                        @endif
                        @error('form.'.$key)<span class="error" role="alert">{{ $message }}</span>@enderror
                    </label>
                @endforeach
            </div>
            <div class="modal-footer form-actions">
                <button type="button" class="btn btn-outline-secondary" wire:click="$set('showForm', false)">Cancelar</button>
                <button class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">Guardar cambios</button>
            </div>
        </form>
    </section>
</div>
@endif
</div>
