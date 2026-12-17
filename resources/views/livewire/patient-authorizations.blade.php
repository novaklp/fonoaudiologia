<div>
<a href="/pacientes" class="btn btn-link text-button back-link">← Volver a pacientes</a><div class="page-heading"><div><span class="section-kicker">{{ $patient->pac_codigo }} · DNI {{ $patient->pac_dni }}</span><h1>Autorizaciones</h1><p class="muted">{{ $patient->pac_nombre_completo }} · Vigencias y renovaciones a lo largo del tiempo.</p></div>@can('create',App\Models\Autorizacion::class)<button class="btn btn-primary" wire:click="create"><x-icon name="plus"/> Agregar autorización</button>@endcan</div>
@if(session('status'))<div class="alert alert-success app-status" role="status">✓ {{ session('status') }}</div>@endif
<section class="card panel"><div class="card-header table-toolbar patient-toolbar authorization-toolbar"><div><strong class="toolbar-title">Historial de autorizaciones</strong><p class="muted">Cada renovación conserva el registro anterior.</p></div><label class="filter-label"><span class="filter-caption">Período cubierto</span><input class="form-control" type="month" wire:model.live="period" aria-label="Filtrar por período"></label><label class="filter-label"><span class="filter-caption">Estado de validación</span><select class="form-select" wire:model.live="state" aria-label="Filtrar por validación"><option value="">Todos los estados</option><option value="pendiente_validacion">Pendientes</option><option value="validada">Validadas</option></select></label></div>
<div class="table-responsive table-wrap" tabindex="0" role="region" aria-label="Tabla de registros; podés desplazarla horizontalmente si es necesario"><table class="table table-vcenter"><thead><tr><th>Autorización</th><th>Obra social</th><th>Vigencia</th><th>Validación</th><th>Acciones</th></tr></thead><tbody>@forelse($rows as $row)<tr wire:key="authorization-{{ $row->aut_id }}"><td data-label="Autorización"><span class="cell-stack"><strong>{{ $row->aut_numero ?: 'Sin número informado' }}</strong><small>{{ $row->aut_datos_cargados['prestacion'] ?? $row->aut_datos_confirmados['prestacion'] ?? 'Prestación pendiente' }}</small>@if($row->aut_renueva_id)<small>Renueva #{{ $row->aut_renueva_id }}</small>@endif @if($row->renovaciones_count)<small>{{ $row->renovaciones_count }} renovación/es vinculadas</small>@endif</span></td><td data-label="Obra social">{{ $row->aut_datos_confirmados['obra_social']['nombre'] ?? $row->os->os_nombre }}</td><td data-label="Vigencia"><span class="cell-stack"><span>{{ $row->aut_vigente_desde?->format('d/m/Y') ?? 'Inicio pendiente' }}</span><small>hasta {{ $row->aut_vigente_hasta?->format('d/m/Y') ?? 'fin pendiente' }}</small></span></td><td data-label="Validación"><span class="badge {{ $row->aut_estado==='validada'?'green':'amber' }}">{{ $row->aut_estado==='validada'?'Validada':'Pendiente' }}</span></td><td data-label="Acciones"><div class="row-actions"><button class="btn btn-link text-button" wire:click="show({{ $row->aut_id }})" aria-label="Ver autorización {{ $row->aut_numero ?: $row->aut_id }}">Ver</button>@can('update',$row)<button class="btn btn-link text-button" wire:click="edit({{ $row->aut_id }})" aria-label="Editar autorización {{ $row->aut_numero ?: $row->aut_id }}">Editar</button><button class="btn btn-link text-button" wire:click="renew({{ $row->aut_id }})" aria-label="Renovar autorización {{ $row->aut_numero ?: $row->aut_id }}">Renovar ↗</button>@endcan</div></td></tr>@empty<tr><td colspan="5"><div class="empty-state"><span class="empty-icon"><x-icon name="file-text"/></span><h3>{{ $period||$state?'No hay autorizaciones con estos filtros':'Cada período conserva su respaldo' }}</h3><p>{{ $period||$state?'Las autorizaciones con vigencia incompleta no aparecen en el filtro por período.':'Cargá la primera autorización y guardá su vigencia y cobertura.' }}</p>@if($period||$state)<button class="btn btn-outline-secondary" wire:click="clearFilters">Limpiar filtros</button>@else @can('create',App\Models\Autorizacion::class)<button class="btn btn-primary" wire:click="create">Agregar autorización</button>@endcan @endif</div></td></tr>@endforelse</tbody></table></div><div class="app-pagination">{{ $rows->links() }}</div></section>
@if($showForm)
@php
$fieldState = function (string $key) use ($verification, $form): ?string {
    if (! $verification) {
        return null;
    }
    $val = trim((string) ($form[$key] ?? ''));
    if ($val === '' && in_array($key, $verification['missing_keys'] ?? [], true)) {
        return 'missing';
    }
    if (in_array($key, $verification['extracted_keys'] ?? [], true)) {
        return 'extracted';
    }
    if (in_array($key, $verification['profile_keys'] ?? [], true)) {
        return 'profile';
    }

    return null;
};
$remainingMissing = [];
if ($verification) {
    foreach ($verification['missing'] ?? [] as $item) {
        if (trim((string) ($form[$item['key']] ?? '')) === '') {
            $remainingMissing[] = $item['label'];
        }
    }
}
$dniMatches = $verification['matched']['dni_matches'] ?? null;
$detectedDni = $verification['matched']['detected_dni'] ?? null;
$dniMismatch = $dniMatches === false;
@endphp
<div class="app-backdrop" wire:key="authorization-form-modal" x-data x-on:keydown.escape.window="$wire.set('showForm',false)"><section class="modal-content app-dialog" role="dialog" aria-modal="true" aria-labelledby="authorization-form-title" x-trap.inert.noscroll="true"><div class="modal-header modal-heading"><div><span class="section-kicker">{{ $renewalId&&!$editing?'NUEVA RENOVACIÓN':'DATOS DE LA AUTORIZACIÓN' }}</span><h2 id="authorization-form-title">{{ $editing?'Editar autorización':($renewalId?'Renovar autorización':'Agregar autorización') }}</h2></div><button class="btn btn-icon btn-ghost-secondary icon-button" wire:click="$set('showForm',false)" aria-label="Cerrar formulario"><x-icon name="x"/></button></div><form wire:submit="save" wire:key="authorization-save-form"><div class="form-grid">
@error('form.record')<p class="error wide" role="alert">{{ $message }}</p>@enderror
@if($renewalId&&!$editing)<p class="muted wide">Se creará otra autorización vinculada a #{{ $renewalId }}. Confirmá la cobertura y las nuevas fechas; el registro anterior se conserva.</p>@endif
<div class="detail-context wide" wire:key="authorization-guided-upload">
<h3>1. Adjuntar y verificar autorización</h3>
<p class="muted">Subí la autorización (PDF, JPG o PNG) y presioná Verificar autorización para completar lo que el archivo informe y validar identidad contra {{ $patient->pac_nombre_completo }}.</p>
<label><span>Original de autorización (opcional · PDF, JPG o PNG · hasta 10 MiB)</span><input class="form-control" type="file" wire:model="authUpload" wire:key="authorization-upload-input" accept="application/pdf,image/jpeg,image/png">@error('authUpload')<span class="error" role="alert">{{ $message }}</span>@enderror @error('authUploadFile.file')<span class="error" role="alert">{{ $message }}</span>@enderror @error('verificationForm.file')<span class="error" role="alert">{{ $message }}</span>@enderror</label>
<div class="upload-action-row">
<button type="button" class="btn btn-primary" wire:click="verifyUpload" wire:loading.attr="disabled" wire:target="verifyUpload,authUpload">Verificar autorización</button>
<span class="muted" wire:loading wire:target="authUpload,verifyUpload">Analizando documento y validando contra el paciente…</span>
</div>
@if($verification)
@php($sourceLabel = ['pdf_local' => 'Lectura PDF local', 'gemini' => 'Lectura Gemini API', 'hibrido' => 'Lectura híbrida (PDF + Gemini)', 'manual' => 'Carga manual requerida'][$verification['source']] ?? 'Verificación')
@php($cardTone = $dniMismatch ? 'is-error' : ($remainingMissing !== [] || !empty($verification['warnings']) ? 'is-warn' : 'is-ok'))
<div class="verification-card {{ $cardTone }}" wire:key="authorization-verification-result" role="status">
<div class="verification-card-header">
<span class="verification-card-title">{{ $dniMismatch ? '✕ Conflicto de paciente · guardado bloqueado' : ($remainingMissing === [] ? '✓ Datos obligatorios completos · revisá antes de guardar' : 'Faltan datos obligatorios de la autorización por completar') }}</span>
<span class="badge blue">{{ $sourceLabel }}</span>
</div>
<div class="verification-match-bar {{ $dniMatches === true ? 'match-ok' : ($dniMismatch ? 'match-error' : 'match-warn') }}">
@if($dniMatches === true)✓ Identidad validada: DNI {{ $patient->pac_dni }} coincide con {{ $patient->pac_nombre_completo }}.
@elseif($dniMismatch)✕ El archivo indica DNI {{ $detectedDni }} y no coincide con {{ $patient->pac_nombre_completo }} (DNI {{ $patient->pac_dni }}). No se permite guardar una autorización de otro paciente.
@else⚠ No se detectó el DNI en el archivo: verificá visualmente que pertenezca a {{ $patient->pac_nombre_completo }} (DNI {{ $patient->pac_dni }}).@endif
</div>
<div class="verification-card-body">
<div>
<div class="verification-group-title">Datos leídos del archivo</div>
@if(!empty($verification['detected']))
<div class="verification-kv-grid">@foreach($verification['detected'] as $item)<div class="verification-kv-item"><span class="verification-kv-label">{{ $item['label'] }}</span><strong class="verification-kv-value">{{ $item['value'] }}</strong></div>@endforeach</div>
@else<p class="muted">No se encontraron datos legibles automáticamente en el archivo.</p>@endif
</div>
@if(!empty($verification['profile_summary']))
<div>
<div class="verification-group-title">Completado desde la ficha del paciente</div>
<div class="verification-kv-grid">@foreach($verification['profile_summary'] as $item)<div class="verification-kv-item is-profile"><span class="verification-kv-label">{{ $item['label'] }}</span><strong class="verification-kv-value">{{ $item['value'] }}</strong></div>@endforeach</div>
</div>
@endif
@if($remainingMissing !== [])
<div class="verification-missing-strip"><strong>Completar manualmente abajo:</strong>@foreach($remainingMissing as $label)<span class="field-pill field-pill-missing">{{ $label }}</span>@endforeach</div>
@endif
@if(!empty($verification['warnings']))<ul class="verification-warnings">@foreach($verification['warnings'] as $warning)<li>{{ $warning }}</li>@endforeach</ul>@endif
</div>
<div class="verification-card-footer"><span class="muted">Guía en los campos:</span><span class="field-pill field-pill-extracted">✓ Leído del archivo</span><span class="field-pill field-pill-missing">Falta completar</span><span class="field-pill field-pill-profile">De la ficha</span></div>
</div>
@endif
</div>
<h3 class="form-section-title wide">2. Datos propios de la autorización (del comprobante)</h3>
<p class="form-subsection-note wide">Datos obligatorios del documento: vigencia desde/hasta y prestación autorizada (más sesiones y unidad cuando corresponda).</p>
<x-form-field label="Vigencia desde" model="form.from" type="date" :state="$fieldState('from')"/><x-form-field label="Vigencia hasta" model="form.to" type="date" :state="$fieldState('to')"/>
<x-form-field label="Prestación autorizada" model="form.service" :wide="true" :state="$fieldState('service')"/>
<x-form-field label="Cantidad de sesiones (opcional)" model="form.sessions" type="number" step="1" :state="$fieldState('sessions')"/>
<x-form-field label="Unidad de las sesiones" model="form.unit" type="select" :state="$fieldState('unit')"><option value="">Sin especificar</option><option value="total">Total de la autorización</option><option value="mes">Por mes</option><option value="semana">Por semana</option></x-form-field>
<x-form-field label="Número de autorización (opcional)" model="form.number" :state="$fieldState('number')"/>
<x-form-field label="Condiciones y observaciones" model="form.conditions" type="textarea" :wide="true" :state="$fieldState('conditions')"/>
<x-form-field label="Días y horarios declarados en la autorización (opcional, ej. Lunes 10:45-11:30, Jueves 11:00-12:00)" model="form.schedule_note" :wide="true" :blur="true"/>
@if(!empty($scheduleWarnings))
<div class="notice info wide" role="status"><strong>Aviso descriptivo de horarios en autorizaciones:</strong><ul class="mb-0 mt-1">@foreach($scheduleWarnings as $w)<li>{{ $w }}</li>@endforeach</ul></div>
@endif
<h3 class="form-section-title wide">3. Datos del paciente (de la ficha · editar solo si difiere)</h3>
<p class="form-subsection-note wide">Se completan con los datos registrados en la ficha de {{ $patient->pac_nombre_completo }} (DNI {{ $patient->pac_dni }}); modificálos solo si el documento indica otra obra social o afiliado.</p>
<x-form-field label="Obra social de esta autorización" model="form.coverage_id" type="select" :state="$fieldState('coverage_id')"><option value="">Seleccionar obra social</option>@foreach($coverages as $coverage)<option value="{{ $coverage->os_id }}">{{ $coverage->os_nombre }}</option>@endforeach</x-form-field>
<x-form-field label="Número de afiliado en la autorización" model="form.affiliate" :state="$fieldState('affiliate')"/>
@if($requireReason)<x-form-field label="Motivo de corrección" model="form.reason" type="textarea" :wide="true"/>@endif
<label class="check wide"><input class="form-check-input" type="checkbox" wire:model="form.confirm">Revisé los datos contra la autorización y los confirmo.</label>@error('form.confirm')<p class="error wide">{{ $message }}</p>@enderror
<p class="muted wide">Si falta información, guardá sin confirmar: quedará pendiente de validación. Si subiste el archivo original, se conservará en Documentos del paciente vinculado a esta autorización.</p>
</div><div class="modal-footer form-actions"><button type="button" class="btn btn-outline-secondary" wire:click="$set('showForm',false)">Cancelar</button><button class="btn btn-primary" wire:loading.attr="disabled" wire:target="save" @disabled($dniMismatch)>Guardar autorización</button></div></form></section></div>@endif
@if($showDetails&&$current)@php($values=$current->aut_datos_cargados??$current->aut_datos_confirmados??[])<div class="app-backdrop" x-data x-on:keydown.escape.window="$wire.set('showDetails',false)"><section class="modal-content app-dialog" role="dialog" aria-modal="true" aria-labelledby="authorization-details-title" x-trap.inert.noscroll="true"><div class="modal-header modal-heading"><div><span class="section-kicker">AUTORIZACIÓN #{{ $current->aut_id }}</span><h2 id="authorization-details-title">{{ $current->aut_numero ?: 'Autorización sin número' }}</h2></div><button class="btn btn-icon btn-ghost-secondary icon-button" wire:click="$set('showDetails',false)" aria-label="Cerrar autorización"><x-icon name="x"/></button></div><dl class="detail-grid"><div><dt>Obra social registrada</dt><dd>{{ $current->aut_datos_confirmados['obra_social']['nombre']??$current->os->os_nombre }}</dd></div><div><dt>Estado</dt><dd><span class="badge {{ $current->aut_estado==='validada'?'green':'amber' }}">{{ $current->aut_estado==='validada'?'Validada':'Pendiente de validar' }}</span></dd></div><div><dt>Vigencia desde</dt><dd>{{ $current->aut_vigente_desde?->format('d/m/Y')??'Pendiente' }}</dd></div><div><dt>Vigencia hasta</dt><dd>{{ $current->aut_vigente_hasta?->format('d/m/Y')??'Pendiente' }}</dd></div><div class="wide"><dt>Prestación</dt><dd>{{ $values['prestacion']??'Pendiente' }}</dd></div><div><dt>Sesiones</dt><dd>{{ $values['sesiones']??'Sin especificar' }} @if(!empty($values['unidad']))({{ ['total'=>'en total','mes'=>'por mes','semana'=>'por semana'][$values['unidad']]??$values['unidad'] }})@endif</dd></div><div><dt>Afiliado de esta autorización</dt><dd>{{ $values['numero_afiliado']??'Sin registrar' }}</dd></div>@if(!empty($values['condiciones']))<div class="wide"><dt>Condiciones</dt><dd>{{ $values['condiciones'] }}</dd></div>@endif @if(!empty($values['horario_declarado']))<div class="wide"><dt>Días y horarios declarados</dt><dd>{{ $values['horario_declarado'] }}</dd></div>@endif @if($current->aut_datos_confirmados)<div class="wide"><dt>Paciente al confirmar</dt><dd>{{ $current->aut_datos_confirmados['paciente']['nombre']??$patient->pac_nombre_completo }} · DNI {{ $current->aut_datos_confirmados['paciente']['dni']??$patient->pac_dni }}</dd></div><div class="wide"><dt>Confirmada por</dt><dd>{{ $current->validada_por?->usu_nombre }} · {{ $current->aut_validada_at?->timezone(config('consultorio.timezone'))->format('d/m/Y H:i') }}</dd></div>@endif @if($current->aut_renueva_id)<div class="wide"><dt>Renovación vinculada</dt><dd>Renueva la autorización #{{ $current->aut_renueva_id }}. La anterior conserva sus propios datos.</dd></div>@endif @if($current->renovaciones->isNotEmpty())<div class="wide"><dt>Renovaciones posteriores</dt><dd>@foreach($current->renovaciones as $renewed)<button class="btn btn-link text-button" wire:click="show({{ $renewed->aut_id }})">{{ $renewed->aut_numero ?: '#'.$renewed->aut_id }} ↗</button> @endforeach</dd></div>@endif</dl><x-audit-timeline :logs="$history" :presenter="$presenter"/><div class="modal-footer form-actions"><a class="btn btn-outline-secondary" href="{{ route('patient-documents',['patientId'=>$patient->pac_id,'autorizacion'=>$current->aut_id]) }}">Archivos de la autorización</a><button class="btn btn-outline-secondary" wire:click="$set('showDetails',false)">Cerrar</button>@can('update',$current)<button class="btn btn-primary" wire:click="renew({{ $current->aut_id }})">Renovar autorización</button>@endcan</div></section></div>@endif
</div>
