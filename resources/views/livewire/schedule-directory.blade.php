<div class="agenda-shell">
@if($patient)<a href="/pacientes" class="btn btn-link text-button back-link">← Volver a pacientes</a>@endif
<div class="page-heading">
    <div>
        <span class="section-kicker">{{ $patient ? $patient->pac_codigo.' · DNI '.$patient->pac_dni : 'CADA SESIÓN, SU ESPACIO' }}</span>
        <h1>{{ $patient ? 'Horarios del paciente' : ($viewMode === 'day' ? 'Agenda diaria' : ($viewMode === 'month' ? 'Agenda mensual' : ($viewMode === 'list' ? 'Agenda cronológica' : 'Agenda semanal'))) }}</h1>
        <p class="muted">{{ $patient ? $patient->pac_nombre_completo.' · Franjas recurrentes e historial.' : 'Cronograma horario interactivo de atención en todas las sedes.' }}</p>
    </div>
    <div class="heading-actions">
        @if($patient)
            <a class="btn btn-outline-secondary" href="{{ route('agenda') }}">Ver agenda</a>
        @else
            <a class="btn btn-outline-secondary" href="{{ $pdfUrl }}" target="_blank" rel="noopener">Imprimir / PDF</a>
            <div x-data="{ copied: false, statusMsg: '' }" class="d-inline-flex align-items-center gap-2">
                <button type="button" class="btn btn-outline-secondary"
                    x-on:click="(async () => { try { await navigator.clipboard.writeText(@js($whatsappText)); copied = true; statusMsg = 'Agenda copiada al portapapeles para WhatsApp'; setTimeout(() => { copied = false; statusMsg = ''; }, 2400); } catch { statusMsg = 'No se pudo acceder al portapapeles'; } })()">
                    <span x-show="!copied">Copiar WhatsApp</span>
                    <span x-show="copied" x-cloak>✓ Copiado</span>
                </button>
                <span role="status" class="visually-hidden" x-text="statusMsg"></span>
            </div>
            @can('create', App\Models\HorarioPaciente::class)
                <button type="button" class="btn btn-outline-secondary" wire:click="openEventForm(null, 'descanso')">+ Novedad / Descanso</button>
            @endcan
        @endif
        @can('create', App\Models\HorarioPaciente::class)
            <button type="button" class="btn btn-primary" wire:click="create"><x-icon name="plus"/> Agregar franja</button>
        @endcan
    </div>
</div>
@if(session('status'))<div class="alert alert-success app-status" role="status">✓ {{ session('status') }}</div>@endif

@if($patient)
<section class="card panel">
    <div class="card-header table-toolbar">
        <div>
            <strong class="toolbar-title">Franjas semanales</strong>
            <p class="muted">Agregá una franja por día y sesión; por ejemplo, lunes y jueves. Cada franja conserva su vigencia.</p>
        </div>
    </div>
    <div class="table-responsive table-wrap" tabindex="0" role="region" aria-label="Tabla de registros; podés desplazarla horizontalmente si es necesario">
        <table class="table table-vcenter">
            <thead><tr><th>Día y horario</th><th>Sede</th><th>Autorización</th><th>Vigencia</th><th>Estado</th><th>Acciones</th></tr></thead>
            <tbody>
            @forelse($rows as $row)
                <tr wire:key="schedule-{{ $row->hor_id }}">
                    <td data-label="Día y horario"><span class="cell-stack"><strong>{{ $weekdays[$row->hor_dia] }} · {{ substr($row->hor_inicio,0,5) }}–{{ substr($row->hor_fin,0,5) }}</strong><small>{{ $row->hor_duracion }} minutos</small></span></td>
                    <td data-label="Sede">{{ $row->cli->cli_nombre }}</td>
                    <td data-label="Autorización">{{ $row->aut ? ($row->aut->aut_numero ?: '#'.$row->hor_aut_id) : 'Sin vincular' }}</td>
                    <td data-label="Vigencia"><span class="cell-stack"><span>{{ $row->hor_desde->format('d/m/Y') }}</span><small>hasta {{ $row->hor_hasta->format('d/m/Y') }}</small></span></td>
                    <td data-label="Estado"><span class="badge {{ $row->hor_estado==='cancelado'?'amber':'green' }}">{{ $row->hor_estado==='cancelado'?'Cancelado':($row->hor_hasta->toDateString()<now(config('consultorio.timezone'))->toDateString()?'Finalizado':'Programado') }}</span></td>
                    <td data-label="Acciones"><div class="row-actions"><button type="button" class="btn btn-link text-button" wire:click="show({{ $row->hor_id }})" aria-label="Ver franja {{ $row->hor_id }}">Ver</button>@can('update',$row)<button type="button" class="btn btn-link text-button" wire:click="edit({{ $row->hor_id }})" aria-label="Editar franja {{ $row->hor_id }}">Editar</button>@endcan</div></td>
                </tr>
            @empty
                <tr><td colspan="6"><div class="empty-state"><span class="empty-icon">◷</span><h3>Sus horarios, en un mismo lugar</h3><p>Todavía no hay franjas semanales para este paciente.</p>@can('create',App\Models\HorarioPaciente::class)<button type="button" class="btn btn-primary" wire:click="create">Agregar franja</button>@endcan</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="app-pagination">{{ $rows->links() }}</div>
</section>
@else
<section class="card panel agenda-controls" role="toolbar" focusgroup="toolbar wrap" aria-label="Controles del cronograma" aria-controls="agenda-fc-root">
    <div class="agenda-heading-block">
        @if($viewMode === 'day')
            <strong class="toolbar-title">{{ $weekdays[$anchor->dayOfWeekIso] ?? '' }} {{ $anchor->format('d/m/Y') }}</strong>
        @elseif($viewMode === 'month')
            <strong class="toolbar-title">{{ ucfirst($anchor->locale('es')->translatedFormat('F Y')) }}</strong>
        @else
            <strong class="toolbar-title">Semana del {{ $week->format('d/m/Y') }} al {{ $week->addDays(6)->format('d/m/Y') }}</strong>
        @endif
        <p class="muted">Tocá un turno para marcar asistencia o editar, o tocá un horario libre para agendar.</p>
        <div class="agenda-view-tabs" role="group" aria-label="Modo de vista del cronograma">
            <button type="button" aria-pressed="{{ $viewMode === 'day' ? 'true' : 'false' }}" class="btn {{ $viewMode === 'day' ? 'btn-primary' : 'btn-outline-secondary' }}" wire:click="setViewMode('day')">Día</button>
            <button type="button" aria-pressed="{{ $viewMode === 'week' ? 'true' : 'false' }}" class="btn {{ $viewMode === 'week' ? 'btn-primary' : 'btn-outline-secondary' }}" wire:click="setViewMode('week')">Semana</button>
            <button type="button" aria-pressed="{{ $viewMode === 'month' ? 'true' : 'false' }}" class="btn {{ $viewMode === 'month' ? 'btn-primary' : 'btn-outline-secondary' }}" wire:click="setViewMode('month')">Mes</button>
            <button type="button" aria-pressed="{{ $viewMode === 'list' ? 'true' : 'false' }}" class="btn {{ $viewMode === 'list' ? 'btn-primary' : 'btn-outline-secondary' }}" wire:click="setViewMode('list')">Lista</button>
        </div>
    </div>
    <div class="agenda-filters" role="group" aria-label="Navegación y filtro por sede">
        <button type="button" class="btn btn-outline-secondary" wire:click="previousPeriod" aria-label="Período anterior" title="Período anterior">←</button>
        <button type="button" class="btn btn-outline-secondary" wire:click="today">Hoy</button>
        <label><span class="filter-caption">Fecha</span><input class="form-control" type="date" aria-label="Fecha de referencia" wire:model.live="anchorDate"></label>
        <button type="button" class="btn btn-outline-secondary" wire:click="nextPeriod" aria-label="Período siguiente" title="Período siguiente">→</button>
        <label><span class="filter-caption">Filtrar por sede</span><select class="form-select" aria-label="Filtrar por sede" wire:model.live="clinic"><option value="">Todas las sedes</option>@foreach($clinics as $clinicRow)<option value="{{ $clinicRow->cli_id }}">{{ $clinicRow->cli_nombre }}</option>@endforeach</select></label>
        @if($clinic !== '')
            <button type="button" class="btn btn-outline-secondary" wire:click="clearFilters">Limpiar filtro</button>
        @endif
    </div>
    @error('weekOf')<p class="error wide" role="alert">{{ $message }}</p>@enderror
    @error('anchorDate')<p class="error wide" role="alert">{{ $message }}</p>@enderror
</section>

<div class="agenda-legend" aria-label="Referencias de colores de la agenda">
    @foreach($eventTones as $toneKey => $toneLabel)
        <span class="agenda-legend-item tone-{{ $toneKey }}">{{ $toneLabel }}</span>
    @endforeach
</div>

<section class="card panel agenda-calendar-card" wire:ignore>
    <div
        id="agenda-fc-root"
        x-data
        x-init="window.initAgendaCalendar && window.initAgendaCalendar($el, {
            feedUrl: @js(route('agenda-events')),
            viewMode: @js($viewMode),
            anchorDate: @js($anchor->toDateString()),
            clinic: @js($clinic),
            canCreate: @js(auth()->user()?->can('create', App\Models\HorarioPaciente::class) ?? false)
        })"
    ></div>
</section>

<div class="agenda-ssr-fallback" x-data="{ fcReady: false }" x-on:agenda-fc-ready.window="fcReady = true" x-show="!fcReady">
@if($viewMode === 'day')
    <section class="card panel agenda-day-sheet">
        <div class="card-header table-toolbar">
            <div>
                <strong class="toolbar-title">Planilla del día · {{ $weekdays[$anchor->dayOfWeekIso] ?? '' }} {{ $anchor->format('d/m/Y') }}</strong>
                <p class="muted">{{ count($dayEntries) }} {{ count($dayEntries) === 1 ? 'registro' : 'registros' }} en el día.</p>
            </div>
        </div>
        @if(!empty($dayEntries))
            <div class="table-responsive table-wrap" tabindex="0" role="region" aria-label="Planilla diaria de horarios">
                <table class="table table-vcenter">
                    <thead><tr><th>Horario</th><th>Paciente / Espacio</th><th>Sede</th><th>Estado</th><th>Notas operativas</th></tr></thead>
                    <tbody>
                    @foreach($dayEntries as $entry)
                        <tr wire:key="day-entry-{{ $entry['kind'] }}-{{ $entry['schedule_id'] ?? $entry['event_id'] }}">
                            <td data-label="Horario">{{ $entry['start'] }}–{{ $entry['end'] }}</td>
                            <td data-label="Paciente / Espacio">{{ $entry['title'] }}</td>
                            <td data-label="Sede">{{ $entry['clinic_name'] ?: 'Todas las sedes' }}</td>
                            <td data-label="Estado">{{ $entry['status_label'] }}</td>
                            <td data-label="Notas operativas">{{ $entry['note'] ?: '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@elseif($viewMode === 'month')
    <section class="card panel">
        <div class="agenda-month-grid">
            @foreach($monthWeeks as $monthWeek)
                @foreach($monthWeek as $cell)
                    <div class="agenda-month-cell" wire:key="month-cell-{{ $cell['date']->toDateString() }}">
                        <span>{{ $cell['date']->format('d') }}</span>
                        @foreach($cell['entries'] as $mini)
                            <span>{{ $mini['start'] }} {{ $mini['title'] }}</span>
                        @endforeach
                    </div>
                @endforeach
            @endforeach
        </div>
    </section>
@else
    <div class="agenda-grid">
        @foreach($days as $day)
            <section class="card panel agenda-day" wire:key="week-day-{{ $day['date']->toDateString() }}">
                <div class="agenda-day-heading"><h2>{{ $day['name'] }}</h2><span class="muted">{{ $day['date']->format('d/m/Y') }}</span></div>
                @forelse($day['entries'] as $entry)
                    <div class="agenda-entry tone-{{ $entry['tone'] }}" wire:key="week-entry-{{ $day['date']->toDateString() }}-{{ $entry['kind'] }}-{{ $entry['schedule_id'] ?? $entry['event_id'] }}">
                        <strong>{{ $entry['start'] }}–{{ $entry['end'] }}</strong>
                        <span>{{ $entry['title'] }}</span>
                        <span class="muted">{{ $entry['clinic_name'] }} · {{ $entry['status_label'] }}</span>
                    </div>
                @empty
                    <p class="agenda-empty muted">Sin franjas programadas.</p>
                @endforelse
            </section>
        @endforeach
    </div>
@endif
</div>
@endif

@if($showQuickAction && $quickTarget)
<div class="app-backdrop" x-data x-on:keydown.escape.window="$wire.set('showQuickAction',false)">
    <section class="modal-content app-dialog" role="dialog" aria-modal="true" aria-labelledby="quick-action-title" x-trap.inert.noscroll="true">
        <div class="modal-header modal-heading">
            <div>
                <span class="section-kicker">{{ $quickTarget['date_label'] }} · {{ $quickTarget['start'] }}–{{ $quickTarget['end'] }}</span>
                <h2 id="quick-action-title">{{ $quickTarget['title'] }}</h2>
            </div>
            <button type="button" class="btn btn-icon btn-ghost-secondary icon-button" wire:click="$set('showQuickAction',false)" aria-label="Cerrar acciones rápidas"><x-icon name="x"/></button>
        </div>
        <div class="form-grid">
            <div class="wide quick-summary-card tone-{{ $quickTarget['tone'] }}">
                <div class="quick-summary-row">
                    <span class="agenda-tone-pill tone-{{ $quickTarget['tone'] }}">{{ $quickTarget['status_label'] }}</span>
                    <span>{{ $quickTarget['clinic_name'] ?: 'Todas las sedes' }} · {{ $quickTarget['duration'] }} min</span>
                </div>
                @if(!empty($quickTarget['note']))
                    <p class="agenda-entry-note">{{ $quickTarget['note'] }}</p>
                @endif
            </div>

            @if($quickTarget['kind'] === 'slot')
                @can('create', App\Models\HorarioPaciente::class)
                    <div class="wide quick-action-grid">
                        <button type="button" class="btn btn-primary" wire:click="quickMarkSlot({{ $quickTarget['schedule_id'] }}, '{{ $quickTarget['date'] }}', 'asistencia_confirmada')">✓ Asistencia confirmada</button>
                        <button type="button" class="btn btn-outline-secondary" wire:click="quickMarkSlot({{ $quickTarget['schedule_id'] }}, '{{ $quickTarget['date'] }}', 'no_asiste')">✕ No asiste hoy (libera hueco)</button>
                        <button type="button" class="btn btn-outline-secondary" wire:click="openSlotEvent({{ $quickTarget['schedule_id'] }}, '{{ $quickTarget['date'] }}')">Nota / editar novedad</button>
                        @if(!empty($quickTarget['event_id']))
                            <button type="button" class="btn btn-outline-secondary" wire:click="removeEvent({{ $quickTarget['event_id'] }})">Quitar marca del día</button>
                        @endif
                    </div>
                @endcan
                <div class="wide quick-action-links">
                    <button type="button" class="btn btn-link text-button" wire:click="show({{ $quickTarget['schedule_id'] }})">Ver detalle e historial</button>
                    @can('create', App\Models\HorarioPaciente::class)
                        <button type="button" class="btn btn-link text-button" wire:click="edit({{ $quickTarget['schedule_id'] }})">Editar franja recurrente</button>
                    @endcan
                    @if(!empty($quickTarget['patient_id']))
                        <a class="btn btn-link text-button" href="{{ route('patient-schedules', $quickTarget['patient_id']) }}">Horarios del paciente ↗</a>
                    @endif
                </div>
            @else
                @can('create', App\Models\HorarioPaciente::class)
                    <div class="wide quick-action-grid">
                        <button type="button" class="btn btn-primary" wire:click="editEvent({{ $quickTarget['event_id'] }})">Editar novedad / horario</button>
                        <button type="button" class="btn btn-outline-secondary" wire:click="removeEvent({{ $quickTarget['event_id'] }})">Quitar de este día</button>
                    </div>
                @endcan
            @endif
        </div>
        <div class="modal-footer form-actions">
            <button type="button" class="btn btn-outline-secondary" wire:click="$set('showQuickAction',false)">Cerrar</button>
        </div>
    </section>
</div>
@endif

@if($showEmptySlotChoice)
<div class="app-backdrop" x-data x-on:keydown.escape.window="$wire.set('showEmptySlotChoice',false)">
    <section class="modal-content app-dialog" role="dialog" aria-modal="true" aria-labelledby="empty-slot-title" x-trap.inert.noscroll="true">
        <div class="modal-header modal-heading">
            <div>
                <span class="section-kicker">{{ \Carbon\CarbonImmutable::parse($emptySlot['date'])->format('d/m/Y') }} · {{ $emptySlot['start'] }} hs</span>
                <h2 id="empty-slot-title">¿Qué querés agregar en este horario?</h2>
            </div>
            <button type="button" class="btn btn-icon btn-ghost-secondary icon-button" wire:click="$set('showEmptySlotChoice',false)" aria-label="Cerrar selector"><x-icon name="x"/></button>
        </div>
        <div class="form-grid">
            <div class="wide quick-action-grid">
                <button type="button" class="btn btn-primary" wire:click="createAtSlot('{{ $emptySlot['date'] }}', '{{ $emptySlot['start'] }}')">Franja semanal recurrente</button>
                <button type="button" class="btn btn-outline-secondary" wire:click="openEventAtSlot('{{ $emptySlot['date'] }}', '{{ $emptySlot['start'] }}', 'turno_puntual')">Turno puntual solo ese día</button>
                <button type="button" class="btn btn-outline-secondary" wire:click="openEventAtSlot('{{ $emptySlot['date'] }}', '{{ $emptySlot['start'] }}', 'descanso')">Descanso / bloqueo horario</button>
            </div>
        </div>
        <div class="modal-footer form-actions">
            <button type="button" class="btn btn-outline-secondary" wire:click="$set('showEmptySlotChoice',false)">Cancelar</button>
        </div>
    </section>
</div>
@endif

@if($showForm)
<div class="app-backdrop" x-data x-on:keydown.escape.window="$wire.set('showForm',false)">
    <section class="modal-content app-dialog" role="dialog" aria-modal="true" aria-labelledby="schedule-form-title" x-trap.inert.noscroll="true">
        <div class="modal-header modal-heading">
            <div><span class="section-kicker">HORARIO SEMANAL RECURRENTE</span><h2 id="schedule-form-title">{{ $editing?'Editar franja':'Agregar franja' }}</h2></div>
            <button type="button" class="btn btn-icon btn-ghost-secondary icon-button" wire:click="$set('showForm',false)" aria-label="Cerrar formulario"><x-icon name="x"/></button>
        </div>
        <form wire:submit="save">
            <div class="form-grid">
                @error('form.record')<p class="error wide" role="alert">{{ $message }}</p>@enderror
                @if(!$patient&&!$editing)
                    <label class="wide" for="schedule-patient"><span>Paciente activo</span>
                        <select class="form-select" id="schedule-patient" wire:model.live="form.patient_id">
                            <option value="">Seleccionar paciente</option>
                            @foreach($patients as $option)
                                <option value="{{ $option->pac_id }}">{{ $option->pac_nombre_completo }} · DNI {{ $option->pac_dni }}</option>
                            @endforeach
                        </select>
                        @error('form.patient_id')<span class="error" role="alert">{{ $message }}</span>@enderror
                    </label>
                @endif
                <x-form-field label="Día de la semana" model="form.day" type="select"><option value="">Seleccionar día</option>@foreach($weekdays as $number=>$name)<option value="{{ $number }}">{{ $name }}</option>@endforeach</x-form-field>
                <x-form-field label="Hora de inicio" model="form.start" type="time" step="60"/>
                <x-form-field label="Duración de la sesión" model="form.duration" type="select"><option value="">Seleccionar duración</option><option value="30">30 minutos</option><option value="45">45 minutos</option><option value="60">1 hora</option></x-form-field>
                <x-form-field label="Sede de atención" model="form.clinic_id" type="select"><option value="">Seleccionar sede</option>@foreach($clinics as $option)<option value="{{ $option->cli_id }}">{{ $option->cli_nombre }}</option>@endforeach</x-form-field>
                <x-form-field label="Autorización validada vinculada (opcional)" model="form.authorization_id" type="select" :wide="true">
                    <option value="">Sin autorización vinculada</option>
                    @foreach($authorizations as $option)
                        <option value="{{ $option->aut_id }}">{{ $option->aut_numero ?: '#'.$option->aut_id }} · Validada · {{ $option->aut_datos_confirmados['sesiones']??'—' }} {{ ['semana'=>'por semana','mes'=>'por mes','total'=>'en total'][$option->aut_datos_confirmados['unidad']??'']??'' }} · {{ $option->aut_vigente_desde?->format('d/m/Y')??'—' }} a {{ $option->aut_vigente_hasta?->format('d/m/Y')??'—' }}</option>
                    @endforeach
                </x-form-field>
                @if($this->form['patient_id'] ?? $patient)
                    @if($authorizations->isEmpty())
                        <p class="muted wide">Este paciente aún no tiene autorizaciones validadas; podés guardar la franja sin vincular (aparecerá en ámbar como «Esperando autorización»).</p>
                    @else
                        <div class="wide"><button type="button" class="btn btn-link text-button" wire:click="useAuthorizationDates">Tomar vigencia de la autorización</button></div>
                    @endif
                @endif
                <x-form-field label="Vigencia desde" model="form.from" type="date"/><x-form-field label="Vigencia hasta" model="form.to" type="date"/>
                <x-form-field label="Observaciones" model="form.notes" type="textarea" :wide="true"/>
                @if($editing)
                    <x-form-field label="Estado de la franja" model="form.status" type="select"><option value="activo">Programado</option><option value="cancelado">Cancelado</option></x-form-field>
                    <x-form-field label="Motivo del cambio" model="form.reason" type="textarea" :wide="true"/>
                    <p class="muted wide">Cancelar libera toda la franja. Para finalizarla a partir de una fecha, ajustá su vigencia. El historial se conserva.</p>
                @endif
                <p class="muted wide">El fin se calcula con la duración elegida. La agenda impide superposiciones en todas las sedes. Si vinculás una autorización, se comprueban su vigencia y las sesiones por semana cuando estén confirmadas. Esta planificación no registra asistencia contable.</p>
            </div>
            <div class="modal-footer form-actions">
                <button type="button" class="btn btn-outline-secondary" wire:click="$set('showForm',false)">Cancelar</button>
                <button class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">Guardar franja</button>
            </div>
        </form>
    </section>
</div>
@endif

@if($showEventForm)
<div class="app-backdrop" x-data x-on:keydown.escape.window="$wire.set('showEventForm',false)">
    <section class="modal-content app-dialog" role="dialog" aria-modal="true" aria-labelledby="event-form-title" x-trap.inert.noscroll="true">
        <div class="modal-header modal-heading">
            <div><span class="section-kicker">NOVEDAD OPERATIVA POR FECHA</span><h2 id="event-form-title">{{ $editingEventId ? 'Editar novedad' : 'Registrar novedad o descanso' }}</h2></div>
            <button type="button" class="btn btn-icon btn-ghost-secondary icon-button" wire:click="$set('showEventForm',false)" aria-label="Cerrar novedad"><x-icon name="x"/></button>
        </div>
        <form wire:submit="saveEvent">
            <div class="form-grid">
                @error('eventForm.record')<p class="error wide" role="alert">{{ $message }}</p>@enderror
                <x-form-field label="Fecha" model="eventForm.date" type="date"/>
                @if(!empty($eventForm['schedule_id']))
                    <x-form-field label="Estado para esta fecha" model="eventForm.type" type="select">
                        <option value="asistencia_confirmada">Asistencia confirmada</option>
                        <option value="no_asiste">No asiste (libera hueco del día)</option>
                        <option value="nota">Solo nota operativa</option>
                    </x-form-field>
                @else
                    <x-form-field label="Tipo de novedad" model="eventForm.type" type="select" :live="true">
                        <option value="descanso">Descanso / bloqueo visual</option>
                        <option value="turno_puntual">Turno puntual en la fecha</option>
                    </x-form-field>
                    @if(($eventForm['type'] ?? '') === 'turno_puntual')
                        <x-form-field label="Paciente activo" model="eventForm.patient_id" type="select" :wide="true" :live="true">
                            <option value="">Seleccionar paciente</option>
                            @foreach($patients as $option)
                                <option value="{{ $option->pac_id }}">{{ $option->pac_nombre_completo }} · DNI {{ $option->pac_dni }}</option>
                            @endforeach
                        </x-form-field>
                        <x-form-field label="Sede" model="eventForm.clinic_id" type="select">
                            <option value="">Seleccionar sede</option>
                            @foreach($clinics as $option)<option value="{{ $option->cli_id }}">{{ $option->cli_nombre }}</option>@endforeach
                        </x-form-field>
                    @else
                        <x-form-field label="Sede (opcional)" model="eventForm.clinic_id" type="select">
                            <option value="">Todas las sedes</option>
                            @foreach($clinics as $option)<option value="{{ $option->cli_id }}">{{ $option->cli_nombre }}</option>@endforeach
                        </x-form-field>
                    @endif
                    <x-form-field label="Hora de inicio" model="eventForm.start" type="time" step="60"/>
                    <x-form-field label="Duración" model="eventForm.duration" type="select">
                        <option value="15">15 minutos</option>
                        <option value="30">30 minutos</option>
                        <option value="45">45 minutos</option>
                        <option value="60">1 hora</option>
                    </x-form-field>
                @endif
                <x-form-field label="Nota operativa (ej. no toma vacaciones, particular hasta que autoricen)" model="eventForm.note" type="textarea" :wide="true"/>
                <p class="muted wide">Las novedades de agenda son exclusivamente visuales/operativas y nunca modifican la facturación ni reemplazan la planilla firmada.</p>
            </div>
            <div class="modal-footer form-actions">
                @if($editingEventId)
                    <button type="button" class="btn btn-outline-secondary" wire:click="removeEvent({{ $editingEventId }})" wire:loading.attr="disabled">Quitar novedad</button>
                @endif
                <button type="button" class="btn btn-outline-secondary" wire:click="$set('showEventForm',false)">Cancelar</button>
                <button class="btn btn-primary" wire:loading.attr="disabled" wire:target="saveEvent">Guardar novedad</button>
            </div>
        </form>
    </section>
</div>
@endif

@if($showDetails&&$current)
<div class="app-backdrop" x-data x-on:keydown.escape.window="$wire.set('showDetails',false)">
    <section class="modal-content app-dialog" role="dialog" aria-modal="true" aria-labelledby="schedule-details-title" x-trap.inert.noscroll="true">
        <div class="modal-header modal-heading">
            <div><span class="section-kicker">FRANJA #{{ $current->hor_id }}</span><h2 id="schedule-details-title">{{ $current->pac->pac_nombre_completo }}</h2></div>
            <button type="button" class="btn btn-icon btn-ghost-secondary icon-button" wire:click="$set('showDetails',false)" aria-label="Cerrar detalle"><x-icon name="x"/></button>
        </div>
        <dl class="detail-grid">
            <div><dt>Día y horario</dt><dd>{{ $weekdays[$current->hor_dia] }} · {{ substr($current->hor_inicio,0,5) }}–{{ substr($current->hor_fin,0,5) }}</dd></div>
            <div><dt>Duración</dt><dd>{{ $current->hor_duracion }} minutos</dd></div>
            <div><dt>Sede</dt><dd>{{ $current->cli->cli_nombre }}</dd></div>
            <div><dt>Estado</dt><dd>{{ $current->hor_estado==='cancelado'?'Cancelado':'Programado' }}</dd></div>
            <div><dt>Vigencia</dt><dd>{{ $current->hor_desde->format('d/m/Y') }} a {{ $current->hor_hasta->format('d/m/Y') }}</dd></div>
            <div><dt>Autorización</dt><dd>{{ $current->aut ? ($current->aut->aut_numero ?: '#'.$current->hor_aut_id) : 'Sin vincular' }}</dd></div>
            @if($current->hor_notas)<div class="wide"><dt>Observaciones</dt><dd>{{ $current->hor_notas }}</dd></div>@endif
        </dl>
        <x-audit-timeline :logs="$history" :presenter="$presenter"/>
        <div class="modal-footer form-actions">
            <button type="button" class="btn btn-outline-secondary" wire:click="$set('showDetails',false)">Cerrar</button>
            @can('update',$current)<button type="button" class="btn btn-primary" wire:click="edit({{ $current->hor_id }})">Editar franja</button>@endcan
        </div>
    </section>
</div>
@endif
</div>
