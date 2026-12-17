<div>
<div class="page-heading">
    <div>
        <span class="section-kicker">GESTIÓN DE PACIENTES</span>
        <h1>Pacientes</h1>
        <p class="muted">Fichas, sedes y coberturas en un mismo lugar.</p>
    </div>
    @can('create',App\Models\Paciente::class)
        <button type="button" class="btn btn-primary" wire:click="create"><x-icon name="plus"/> Agregar paciente</button>
    @endcan
</div>
@if(session('status'))<div class="alert alert-success app-status" role="status">✓ {{ session('status') }}</div>@endif

<div class="workflow-ribbon" aria-label="Ciclo operativo del consultorio">
    <strong>Ciclo:</strong>
    <span class="workflow-step is-current">1. Paciente</span>
    <span aria-hidden="true">→</span>
    <span class="workflow-step">2. Autorización</span>
    <span aria-hidden="true">→</span>
    <span class="workflow-step">3. Factura y presentación</span>
    <span aria-hidden="true">→</span>
    <span class="workflow-step">4. Cobro</span>
    <span aria-hidden="true">→</span>
    <span class="workflow-step">5. Comisión</span>
</div>

<div class="patient-summary">
    <span><strong>{{ $total }}</strong> fichas registradas</span>
    <span><i class="dot"></i><strong>{{ $active }}</strong> pacientes activos</span>
</div>

@if($clinics->isEmpty()||$coverages->isEmpty())
    <div class="notice">
        <strong>Primero, completá los datos de referencia.</strong>
        <p>Para registrar pacientes necesitás al menos una sede y una obra social.</p>
        @can('administrar')
            <a class="btn btn-link text-button" href="{{ route('catalog',$clinics->isEmpty()?'clinicas':'obras-sociales') }}">Configurar {{ $clinics->isEmpty()?'sedes':'obras sociales' }} ↗</a>
        @endcan
    </div>
@endif

<section class="card panel">
    <div class="card-header table-toolbar patient-toolbar">
        <label class="search"><span class="filter-caption">Buscar</span><x-icon name="search"/><input class="form-control" type="search" wire:model.live.debounce.300ms="search" placeholder="Nombre, DNI, código o afiliado…" aria-label="Buscar pacientes"></label>
        <label class="filter-label"><span class="filter-caption">Estado del paciente</span><select class="form-select" wire:model.live="status" aria-label="Filtrar por estado"><option value="">Todos los estados</option><option value="activo">Activos</option><option value="baja">De baja</option></select></label>
        <label class="filter-label"><span class="filter-caption">Sede</span><select class="form-select" wire:model.live="clinic" aria-label="Filtrar por sede"><option value="">Todas las sedes</option>@foreach($clinics as $item)<option value="{{ $item->cli_id }}">{{ $item->cli_nombre }}</option>@endforeach</select></label>
    </div>
    <div class="table-responsive table-wrap has-action-menus" tabindex="0" role="region" aria-label="Tabla de registros; podés desplazarla horizontalmente si es necesario">
        <table class="table table-vcenter">
            <thead>
                <tr><th>Paciente</th><th>DNI / afiliado</th><th>Sede</th><th>Obra social</th><th>Estado</th><th>Acciones</th></tr>
            </thead>
            <tbody>
            @forelse($rows as $row)
                @php
                    $parts = preg_split('/\s+/u', trim($row->pac_nombre_completo)) ?: [];
                    $initials = mb_strtoupper(mb_substr($parts[0] ?? 'P', 0, 1).mb_substr($parts[1] ?? ($parts[0] ?? ''), 0, 1));
                    $menuUp = $loop->count > 2 && $loop->remaining < 2;
                @endphp
                <tr wire:key="patient-{{ $row->pac_id }}">
                    <td data-label="Paciente">
                        <div class="patient-identity">
                            <span class="patient-avatar" aria-hidden="true">{{ $initials }}</span>
                            <span class="cell-stack">
                                <strong>{{ $row->pac_nombre_completo }}</strong>
                                <small>{{ $row->pac_codigo }}</small>
                            </span>
                        </div>
                    </td>
                    <td data-label="DNI / afiliado">
                        <span class="cell-stack">
                            <span>{{ $row->pac_dni }}</span>
                            <small>{{ $row->pac_numero_afiliado ?: 'Sin número de afiliado' }}</small>
                        </span>
                    </td>
                    <td data-label="Sede"><span class="sede-pill">{{ $row->cli->cli_nombre }}</span></td>
                    <td data-label="Obra social">{{ $row->os->os_nombre }}</td>
                    <td data-label="Estado"><span class="badge {{ $row->pac_estado==='activo'?'green':'amber' }}">{{ $row->pac_estado==='activo'?'Activo':'De baja' }}</span></td>
                    <td data-label="Acciones">
                        <div class="row-actions">
                            <a class="action-pill is-primary-soft" href="{{ route('authorizations',$row->pac_id) }}" aria-label="Autorizaciones de {{ $row->pac_nombre_completo }}"><x-icon name="shield-check"/> Autorizaciones</a>
                            <a class="action-pill" href="{{ route('invoices',['paciente'=>$row->pac_id]) }}"><x-icon name="receipt-text"/> Facturas</a>
                            <div class="action-menu-wrap" x-data="{ open: false }" @keydown.escape.window="open = false" @click.outside="open = false">
                                <button type="button" class="action-menu-trigger" @click="open = !open" :aria-expanded="open" aria-haspopup="menu" aria-label="Más acciones para {{ $row->pac_nombre_completo }}" title="Más acciones">
                                    <x-icon name="ellipsis"/>
                                </button>
                                <div class="action-menu-panel {{ $menuUp ? 'is-up' : '' }}" role="menu" x-cloak x-show="open" @click="open = false">
                                    <a class="action-menu-item" role="menuitem" href="{{ route('patient-documents',$row->pac_id) }}" aria-label="Documentos de {{ $row->pac_nombre_completo }}"><x-icon name="file-text"/> Documentos</a>
                                    <a class="action-menu-item" role="menuitem" href="{{ route('patient-schedules',$row->pac_id) }}" aria-label="Horarios de {{ $row->pac_nombre_completo }}"><x-icon name="calendar-days"/> Horarios</a>
                                    <button type="button" class="action-menu-item" role="menuitem" wire:click="show({{ $row->pac_id }})" aria-label="Ver ficha de {{ $row->pac_nombre_completo }}"><x-icon name="users"/> Ver ficha</button>
                                    @can('update',$row)
                                        <button type="button" class="action-menu-item" role="menuitem" wire:click="edit({{ $row->pac_id }})" aria-label="Editar {{ $row->pac_nombre_completo }}"><x-icon name="settings-2"/> Editar</button>
                                    @endcan
                                </div>
                            </div>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6">
                        <div class="empty-state">
                            <span class="empty-icon"><x-icon name="users"/></span>
                            <h3>{{ $search||$status||$clinic?'No encontramos coincidencias':'Cada historia empieza con una ficha' }}</h3>
                            <p>{{ $search||$status||$clinic?'Probá con otros filtros o datos de búsqueda.':'Agregá el primer paciente para organizar su sede, cobertura y estado.' }}</p>
                            @if($search||$status||$clinic)
                                <button type="button" class="btn btn-outline-secondary" wire:click="clearFilters">Limpiar filtros</button>
                            @else
                                @can('create',App\Models\Paciente::class)
                                    <button type="button" class="btn btn-primary" wire:click="create">Agregar paciente</button>
                                @endcan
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
<div class="app-backdrop" x-data x-on:keydown.escape.window="$wire.set('showForm',false)">
    <section class="modal-content app-dialog" role="dialog" aria-modal="true" aria-labelledby="patient-form-title" x-trap.inert.noscroll="true">
        <div class="modal-header modal-heading">
            <div><span class="section-kicker">{{ $editing?'ACTUALIZAR FICHA':'NUEVA FICHA' }}</span><h2 id="patient-form-title">{{ $editing?'Editar paciente':'Agregar paciente' }}</h2></div>
            <button type="button" class="btn btn-icon btn-ghost-secondary icon-button" wire:click="$set('showForm',false)" aria-label="Cerrar formulario"><x-icon name="x"/></button>
        </div>
        <form wire:submit="save">
            <div class="form-grid">
                @error('form.record')<p class="error wide" role="alert">{{ $message }}</p>@enderror
                <x-form-field label="Nombre completo" model="form.name" :wide="true"/>
                <x-form-field label="DNI" model="form.dni"/>
                <x-form-field label="Número de afiliado" model="form.affiliate"/>
                <x-form-field label="Sede" model="form.clinic_id" type="select"><option value="">Seleccionar sede</option>@foreach($clinics as $item)<option value="{{ $item->cli_id }}">{{ $item->cli_nombre }}</option>@endforeach</x-form-field>
                <x-form-field label="Obra social" model="form.coverage_id" type="select"><option value="">Seleccionar cobertura</option>@foreach($coverages as $item)<option value="{{ $item->os_id }}">{{ $item->os_nombre }}</option>@endforeach</x-form-field>
                <x-form-field label="Sesiones autorizadas al mes (opcional)" model="form.sessions" type="number" step="1"/>
                <label><span>Estado</span><select class="form-select" wire:model.live="form.status"><option value="activo">Activo</option><option value="baja">De baja</option></select>@error('form.status')<span class="error">{{ $message }}</span>@enderror</label>
                @if(($form['status']??'')==='baja')
                    @if($activeSchedulesCount > 0)<div class="notice info wide" role="status"><strong>Cancelación automática de agenda</strong><p>Al guardar la baja se cancelarán automáticamente {{ $activeSchedulesCount }} horario(s) activo(s) de este paciente en la agenda, conservando su historial.</p></div>@endif
                    <x-form-field label="Fecha de baja" model="form.discharged_on" type="date"/><x-form-field label="Motivo de baja" model="form.status_note" type="textarea" :wide="true"/>
                @elseif($editing && !empty($form['status_note']))
                    <p class="muted wide">El motivo previo se conserva en la ficha y en su historial de cambios.</p>
                @endif
                <p class="muted wide form-hint">El código interno se asigna automáticamente. Las sesiones de esta ficha no reemplazan la validación de la autorización de cada período.</p>
            </div>
            <div class="modal-footer form-actions">
                <button class="btn btn-outline-secondary" type="button" wire:click="$set('showForm',false)">Cancelar</button>
                <button class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">Guardar ficha</button>
            </div>
        </form>
    </section>
</div>
@endif

@if($showDetails && $patient)
<div class="app-backdrop" x-data x-on:keydown.escape.window="$wire.set('showDetails',false)">
    <section class="modal-content app-dialog" role="dialog" aria-modal="true" aria-labelledby="patient-details-title" x-trap.inert.noscroll="true">
        <div class="modal-header modal-heading">
            <div><span class="section-kicker">{{ $patient->pac_codigo }}</span><h2 id="patient-details-title">{{ $patient->pac_nombre_completo }}</h2></div>
            <button type="button" class="btn btn-icon btn-ghost-secondary icon-button" wire:click="$set('showDetails',false)" aria-label="Cerrar ficha"><x-icon name="x"/></button>
        </div>
        <dl class="detail-grid">
            <div><dt>DNI</dt><dd>{{ $patient->pac_dni }}</dd></div>
            <div><dt>Estado</dt><dd><span class="badge {{ $patient->pac_estado==='activo'?'green':'amber' }}">{{ $patient->pac_estado==='activo'?'Activo':'De baja' }}</span></dd></div>
            <div><dt>Sede actual</dt><dd>{{ $patient->cli->cli_nombre }}</dd></div>
            <div><dt>Obra social actual</dt><dd>{{ $patient->os->os_nombre }}</dd></div>
            <div><dt>Número de afiliado</dt><dd>{{ $patient->pac_numero_afiliado ?: 'Sin registrar' }}</dd></div>
            <div><dt>Sesiones autorizadas al mes</dt><dd>{{ $patient->pac_sesiones_autorizadas ?? 'Pendiente de confirmar' }}</dd></div>
            @if($patient->pac_fecha_baja)<div><dt>Fecha de baja</dt><dd>{{ $patient->pac_fecha_baja->format('d/m/Y') }}</dd></div>@endif
            @if($patient->pac_nota_estado)<div class="wide"><dt>{{ $patient->pac_estado==='baja'?'Motivo de baja':'Nota de estado anterior' }}</dt><dd>{{ $patient->pac_nota_estado }}</dd></div>@endif
        </dl>
        <div class="detail-context">
            <h3>Registros relacionados</h3>
            <p class="muted">{{ $patient->facturas_count }} comprobantes · {{ $patient->autorizaciones_count }} autorizaciones · {{ $patient->documentos_count }} documentos.</p>
            <p class="muted">Autorizaciones, horarios y documentos disponibles. Comprobantes emitidos en ARCA disponibles desde Facturas.</p>
        </div>
        <x-audit-timeline :logs="$history" :presenter="$presenter"/>
        <div class="modal-footer form-actions">
            <a class="btn btn-outline-secondary" href="{{ route('patient-documents',$patient->pac_id) }}">Documentos</a>
            <a class="btn btn-outline-secondary" href="{{ route('patient-schedules',$patient->pac_id) }}">Horarios</a>
            <a class="btn btn-outline-secondary" href="{{ route('authorizations',$patient->pac_id) }}">Autorizaciones</a>
            <button type="button" class="btn btn-outline-secondary" wire:click="$set('showDetails',false)">Cerrar</button>
            @can('update',$patient)<button type="button" class="btn btn-primary" wire:click="edit({{ $patient->pac_id }})">Editar ficha</button>@endcan
        </div>
    </section>
</div>
@endif
</div>
