<div>
<div class="page-heading"><div><span class="section-kicker">COMPROBANTES Y SEGUIMIENTO</span><h1>Facturas</h1><p class="muted">Registrá los comprobantes ya emitidos en ARCA y seguí sus presentaciones.</p></div>@can('create',App\Models\Factura::class)<button class="btn btn-primary" wire:click="create"><x-icon name="plus"/> Registrar factura</button>@endcan</div>
@if(session('status'))<div class="alert alert-success app-status" role="status">✓ {{ session('status') }}</div>@endif
<section class="card panel"><div class="card-header table-toolbar document-toolbar filter-grid-four"><label class="search"><span class="filter-caption">Buscar</span><x-icon name="search"/><input class="form-control" type="search" wire:model.live.debounce.300ms="search" placeholder="Número, paciente u obra social…" aria-label="Buscar comprobantes"></label><label class="filter-label"><span class="filter-caption">Período</span><input class="form-control" type="month" wire:model.live="period" aria-label="Filtrar por período"></label><label class="filter-label"><span class="filter-caption">Estado</span><select class="form-select" wire:model.live="status" aria-label="Filtrar por estado"><option value="">Todos los estados</option>@foreach($states as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label><label class="filter-label"><span class="filter-caption">Paciente</span><select class="form-select" wire:model.live="patient" aria-label="Filtrar por paciente"><option value="">Todos / institucionales</option>@foreach($patients as $item)<option value="{{ $item->pac_id }}">{{ $item->pac_nombre_completo }}</option>@endforeach</select></label></div>
<div class="table-responsive table-wrap" tabindex="0" role="region" aria-label="Tabla de registros; podés desplazarla horizontalmente si es necesario"><table class="table table-vcenter"><thead><tr><th>Comprobante</th><th>Paciente / cobertura</th><th>Período</th><th>Importe real</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>@forelse($rows as $row)<tr wire:key="invoice-{{ $row->fac_id }}"><td data-label="Comprobante"><span class="cell-stack"><strong>{{ $row->identificacion }}</strong><small>{{ $row->fac_fecha_emision->format('d/m/Y') }}</small></span></td><td data-label="Paciente / cobertura"><span class="cell-stack"><strong>{{ $row->fac_contexto['paciente'] ?? ($row->fac_es_institucional?'Institucional':'Contexto no registrado') }}</strong><small>{{ $row->fac_contexto['obra_social'] ?? 'Sin contexto histórico' }}</small></span></td><td data-label="Período">{{ $row->fac_periodo }}</td><td data-label="Importe real">{{ $row->fac_tipo==='NC'?'NC · ':'' }}$ {{ App\Services\ExactDecimal::display($row->fac_importe_bruto) }}</td><td data-label="Estado">@if(in_array($row->fac_id,$gapIds))<a class="badge amber" href="{{ route('collection-alerts') }}">SALTO — Mes post. cobrado</a>@endif<span class="badge {{ in_array($row->fac_estado,['anulada_nc','observada','reemplazada'])?'amber':'green' }}">{{ $states[$row->fac_estado] }}</span>@if($row->ultimaPresentacion)<small class="muted d-block">{{ App\Models\Presentacion::STATES[$row->ultimaPresentacion->pre_estado_portal] }} · {{ $row->ultimaPresentacion->pre_fecha->timezone(config('consultorio.timezone'))->format('d/m/Y H:i') }}</small>@endif @if(count($row->fac_contexto['advertencias'] ?? []))<small class="muted">Revisión pendiente</small>@endif</td><td data-label="Acciones"><button class="btn btn-link text-button" wire:click="show({{ $row->fac_id }})" aria-label="Ver {{ $row->identificacion }}">Ver detalle</button></td></tr>@empty<tr><td colspan="6"><div class="empty-state"><span class="empty-icon"><x-icon name="file-text"/></span><h3>{{ $search||$period||$status||$patient?'No encontramos coincidencias':'Tu registro de comprobantes' }}</h3><p>Los importes se conservan tal como figuran en el comprobante emitido.</p>@if($search||$period||$status||$patient)<button class="btn btn-outline-secondary" wire:click="clearFilters">Limpiar filtros</button>@else @can('create',App\Models\Factura::class)<button class="btn btn-primary" wire:click="create">Registrar factura</button>@endcan @endif</div></td></tr>@endforelse</tbody></table></div><div class="app-pagination">{{ $rows->links() }}</div></section>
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
$detectedDni = $verification['matched']['detected_dni'] ?? null;
$patientStatus = $verification['matched']['patient_status'] ?? null;
$selectedPatientObj = ! empty($form['patient_id']) ? $activePatients->firstWhere('pac_id', (int) $form['patient_id']) : null;
$selectedCoverageObj = ! empty($form['coverage_id']) ? $coverages->firstWhere('os_id', (int) $form['coverage_id']) : null;
$invoiceDniMismatch = ! ($form['institutional'] ?? false) && $detectedDni && $selectedPatientObj && $selectedPatientObj->pac_dni !== $detectedDni;
$patientBlocked = ! ($form['institutional'] ?? false) && in_array($patientStatus, ['not_found', 'inactive'], true);
@endphp
<div class="app-backdrop" wire:key="invoice-form-modal" x-data x-on:keydown.escape.window="$wire.set('showForm',false)"><section class="modal-content app-dialog" role="dialog" aria-modal="true" aria-labelledby="invoice-form-title" x-trap.inert.noscroll="true"><div class="modal-header modal-heading"><div><span class="section-kicker">EMITIDO FUERA DEL SISTEMA</span><h2 id="invoice-form-title">{{ $creditSource?'Registrar NC total':'Registrar Factura C' }}</h2></div><button class="btn btn-icon btn-ghost-secondary icon-button" wire:click="$set('showForm',false)" aria-label="Cerrar formulario"><x-icon name="x"/></button></div>
@if($creditSource && $current)<div class="notice"><strong>Anulación total de {{ $current->identificacion }}</strong><p>$ {{ App\Services\ExactDecimal::display($current->fac_importe_bruto) }} · {{ $current->fac_periodo }}. Se conservará la factura y quedará fuera de la cartera exigible.</p></div>@endif
@unless($creditSource)
<nav class="wizard-steps" aria-label="Etapas de carga de facturación">
<button type="button" class="wizard-step {{ $wizardStep===1?'is-active':($maxValidatedStep>=1?'is-done':'') }}" wire:click="setWizardStep(1)"><span class="wizard-step-num">{{ ($maxValidatedStep>=1 && $wizardStep!==1)?'✓':'1' }}</span><span class="wizard-step-label">Factura C y datos</span></button>
<button type="button" class="wizard-step {{ $wizardStep===2?'is-active':($maxValidatedStep>=2?'is-done':'') }}" wire:click="setWizardStep(2)" @disabled($maxValidatedStep < 1 && $wizardStep < 2)><span class="wizard-step-num">{{ ($maxValidatedStep>=2 && $wizardStep!==2)?'✓':'2' }}</span><span class="wizard-step-label">Planilla e informe</span></button>
<button type="button" class="wizard-step {{ $wizardStep===3?'is-active':'' }}" wire:click="setWizardStep(3)" @disabled($maxValidatedStep < 2 && $wizardStep < 3)><span class="wizard-step-num">3</span><span class="wizard-step-label">Resumen y entrega</span></button>
</nav>
@endunless
<form wire:submit="save" wire:key="invoice-save-form"><div class="form-grid">@error('form.record')<p class="error wide" role="alert">{{ $message }}</p>@enderror @error('form.token')<p class="error wide" role="alert">{{ $message }}</p>@enderror
@unless($creditSource)
@if($wizardStep === 1)
<div class="detail-context wide" wire:key="invoice-guided-upload">
<h3>Etapa 1 · Subir y verificar Factura C</h3>
<p class="muted">Subí la Factura C (PDF digital de ARCA o imagen) y presioná Verificar comprobante para completar los datos automáticamente y validar el paciente.</p>
<label><span>Factura C (PDF, JPG o PNG · hasta 10 MiB)</span><input class="form-control" type="file" wire:model="invoiceUpload" wire:key="invoice-guided-fc" accept="application/pdf,image/jpeg,image/png">@error('invoiceUpload')<span class="error" role="alert">{{ $message }}</span>@enderror @error('invoiceUploadFile.file')<span class="error" role="alert">{{ $message }}</span>@enderror</label>
@error('verificationForm.file')<p class="error" role="alert">{{ $message }}</p>@enderror
<div class="upload-action-row">
<button type="button" class="btn btn-primary" wire:click="verifyUpload" wire:loading.attr="disabled" wire:target="verifyUpload,invoiceUpload,attendanceUpload">Verificar comprobante</button>
<span class="muted" wire:loading wire:target="invoiceUpload,verifyUpload">Analizando archivo y validando contra el paciente…</span>
</div>
@if($verification)
@php($sourceLabel = ['pdf_local' => 'Lectura PDF local', 'gemini' => 'Lectura Gemini API', 'hibrido' => 'Lectura híbrida (PDF + Gemini)', 'manual' => 'Carga manual requerida'][$verification['source']] ?? 'Verificación')
@php($cardTone = ($invoiceDniMismatch || $patientBlocked) ? 'is-error' : ($remainingMissing !== [] || !empty($verification['warnings']) ? 'is-warn' : 'is-ok'))
<div class="verification-card {{ $cardTone }}" wire:key="invoice-verification-result" role="status">
<div class="verification-card-header">
<span class="verification-card-title">{{ $patientStatus === 'not_found' ? '✕ Paciente no registrado en el sistema · guardado bloqueado' : ($patientStatus === 'inactive' ? '✕ Paciente inactivo en el sistema · guardado bloqueado' : ($invoiceDniMismatch ? '✕ Conflicto de paciente · guardado bloqueado' : ($remainingMissing === [] ? '✓ Verificación completa · revisá antes de continuar' : 'Faltan datos por completar manualmente'))) }}</span>
<span class="badge blue">{{ $sourceLabel }}</span>
</div>
@if(!($form['institutional'] ?? false))
<div class="verification-match-bar {{ ($invoiceDniMismatch || $patientBlocked) ? 'match-error' : ($selectedPatientObj && $detectedDni ? 'match-ok' : 'match-warn') }}">
@if($patientStatus === 'not_found')✕ El paciente detectado ({{ $verification['matched']['detected_name'] ?? ('DNI '.$detectedDni) }}) no está registrado en el sistema. Dalo de alta en <a href="{{ route('patients') }}" target="_blank" rel="noopener">Pacientes ↗</a> antes de continuar.
@elseif($patientStatus === 'inactive')✕ {{ $verification['matched']['inactive_patient_name'] ?? 'El paciente' }} figura inactivo en el sistema. Solo se permite facturar a pacientes activos (<a href="{{ route('patients') }}" target="_blank" rel="noopener">revisar en Pacientes ↗</a>).
@elseif($invoiceDniMismatch)✕ El comprobante indica DNI {{ $detectedDni }} y no coincide con {{ $selectedPatientObj->pac_nombre_completo }} (DNI {{ $selectedPatientObj->pac_dni }}). Seleccioná el paciente correcto.
@elseif($selectedPatientObj && $detectedDni)✓ Paciente validado: {{ $selectedPatientObj->pac_nombre_completo }} (DNI {{ $selectedPatientObj->pac_dni }}).
@else⚠ Seleccioná o verificá manualmente el paciente correspondiente al comprobante.@endif
</div>
@endif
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
<h3 class="form-section-title wide">Paciente y prestación</h3><label class="check wide"><input class="form-check-input" type="checkbox" wire:model.live="form.institutional"> Comprobante institucional (sin paciente individual)</label>
@if(!($form['institutional']??false))<x-form-field label="Paciente" model="form.patient_id" type="select" :wide="true" :live="true" :state="$fieldState('patient_id')"><option value="">Seleccionar paciente activo</option>@foreach($activePatients as $item)<option value="{{ $item->pac_id }}">{{ $item->pac_nombre_completo }} · {{ $item->pac_dni }}</option>@endforeach</x-form-field>@else<p class="muted wide">El importe institucional se registra del comprobante global. No se calcula desde sesiones de pacientes.</p>@endif
<x-form-field label="Sede del comprobante" model="form.clinic_id" type="select" :state="$fieldState('clinic_id')"><option value="">Seleccionar sede</option>@foreach($clinics as $item)<option value="{{ $item->cli_id }}">{{ $item->cli_nombre }}</option>@endforeach</x-form-field><x-form-field label="Obra social del comprobante" model="form.coverage_id" type="select" :live="true" :state="$fieldState('coverage_id')"><option value="">Seleccionar obra social</option>@foreach($coverages as $item)<option value="{{ $item->os_id }}">{{ $item->os_nombre }}</option>@endforeach</x-form-field>
<x-form-field label="Período prestacional" model="form.period" type="month" :live="true" :state="$fieldState('period')"/>
@if(!($form['institutional']??false))<x-form-field label="Autorización (opcional)" model="form.authorization_id" type="select" :state="$fieldState('authorization_id')"><option value="">Sin vincular</option>@foreach($authorizations as $item)<option value="{{ $item->aut_id }}">{{ $item->aut_numero ?: '#'.$item->aut_id }} · {{ $item->aut_estado }}</option>@endforeach</x-form-field>
@if($quickAuthStatus)<div class="notice info wide" role="status">✓ {{ $quickAuthStatus }}</div>@endif
@if(!empty($form['patient_id']) && $authorizations->isEmpty())
<div class="notice error wide" wire:key="invoice-missing-auth-alert" role="alert">
<strong>Este paciente no tiene ninguna autorización cargada en su ficha.</strong>
<p>Para facturar debés registrar primero la autorización del paciente. Podés cargarla acá mismo sin salir de Facturas.</p>
<div class="upload-action-row"><button type="button" class="btn btn-primary" wire:click="openQuickAuth">+ Cargar autorización ahora</button></div>
</div>
@endif
@if($showQuickAuth)
<div class="detail-context wide" wire:key="invoice-quick-auth-panel">
<h3>Carga rápida de autorización</h3>
<p class="muted">Registrá la autorización para {{ $selectedPatientObj?->pac_nombre_completo ?? 'este paciente' }} sin perder los datos de la Factura C.</p>
<div class="form-grid" style="padding:8px 0 0">
@error('quickAuth.record')<p class="error wide" role="alert">{{ $message }}</p>@enderror
<x-form-field label="Vigencia desde" model="quickAuth.from" type="date"/>
<x-form-field label="Vigencia hasta" model="quickAuth.to" type="date"/>
<x-form-field label="Prestación autorizada" model="quickAuth.service" :wide="true"/>
<x-form-field label="Número de autorización (opcional)" model="quickAuth.number"/>
<x-form-field label="Obra social" model="quickAuth.coverage_id" type="select"><option value="">Seleccionar obra social</option>@foreach($coverages as $item)<option value="{{ $item->os_id }}">{{ $item->os_nombre }}</option>@endforeach</x-form-field>
<x-form-field label="Cantidad de sesiones (opcional)" model="quickAuth.sessions" type="number" step="1"/>
<x-form-field label="Unidad de sesiones" model="quickAuth.unit" type="select"><option value="">Sin especificar</option><option value="total">Total de la autorización</option><option value="mes">Por mes</option><option value="semana">Por semana</option></x-form-field>
<label class="wide"><span>Original de autorización (opcional · PDF, JPG o PNG)</span><input class="form-control" type="file" wire:model="quickAuthUpload" accept="application/pdf,image/jpeg,image/png">@error('quickAuthUpload')<span class="error" role="alert">{{ $message }}</span>@enderror @error('quickAuthUploadFile.file')<span class="error" role="alert">{{ $message }}</span>@enderror</label>
</div>
<div class="upload-action-row">
<button type="button" class="btn btn-outline-secondary" wire:click="cancelQuickAuth">Cancelar</button>
<button type="button" class="btn btn-primary" wire:click="saveQuickAuth" wire:loading.attr="disabled" wire:target="saveQuickAuth,quickAuthUpload">Guardar autorización y continuar</button>
</div>
</div>
@endif
@endif
<h3 class="form-section-title wide">Importes del comprobante</h3><x-form-field label="Sesiones del comprobante" model="form.sessions" type="number" step="1" :state="$fieldState('sessions')"/><x-form-field label="Valor unitario registrado ($)" model="form.unit_value" :state="$fieldState('unit_value')"/><x-form-field label="Importe real del comprobante ($)" model="form.amount" :state="$fieldState('amount')"/><x-form-field label="Porcentaje aplicado (%)" model="form.percentage" :state="$fieldState('percentage')"/>
<x-form-field label="Resolución de referencia (opcional)" model="form.resolution_id" type="select" :wide="true"><option value="">Sin referencia arancelaria</option>@foreach($resolutions as $item)<option value="{{ $item->res_id }}">{{ $item->res_codigo }} · {{ $item->res_anio }}-{{ str_pad($item->res_mes,2,'0',STR_PAD_LEFT) }} · $ {{ App\Services\ExactDecimal::display($item->res_valor_sesion) }}</option>@endforeach</x-form-field>
<h3 class="form-section-title wide">Datos fiscales y descripción</h3><x-form-field label="Punto de venta" model="form.point" :state="$fieldState('point')"/><x-form-field label="Número de comprobante" model="form.number" :state="$fieldState('number')"/><x-form-field label="Fecha de emisión" model="form.issued_on" type="date" :state="$fieldState('issued_on')"/><x-form-field label="CAE (opcional si aún no está transcripto)" model="form.cae" :state="$fieldState('cae')"/><x-form-field label="Vencimiento de CAE" model="form.cae_expires" type="date" :state="$fieldState('cae_expires')"/>
<x-form-field label="Original ya cargado (opcional)" model="form.document_id" type="select"><option value="">Sin original vinculado</option>@foreach($documents as $item)<option value="{{ $item->doc_id }}">#{{ $item->doc_id }} · {{ $item->doc_nombre_original }}</option>@endforeach</x-form-field>
<x-form-field label="Descripción del comprobante" model="form.description" type="textarea" :wide="true" :state="$fieldState('description')"/><x-form-field label="Observaciones internas" model="form.notes" type="textarea" :wide="true"/>
<p class="muted wide">Ingresá importes sin separadores de miles (por ejemplo 1234,56). Registrar no emite ni envía comprobantes a ARCA.</p>
@elseif($wizardStep === 2)
@php($reqAttendance = $selectedCoverageObj ? (bool) $selectedCoverageObj->os_req_planilla : true)
<div class="detail-context wide" wire:key="invoice-step-2-docs">
<h3>Etapa 2 · Planilla de asistencia e Informe de tratamiento</h3>
@if($form['institutional'] ?? false)
<p class="muted">Este comprobante es institucional: no requiere planilla de asistencia ni informe individual de paciente. Podés avanzar al resumen.</p>
@else
<p class="muted">Adjuntá la documentación que acompaña la presentación del período {{ $form['period'] ?: 'seleccionado' }} ante {{ $selectedCoverageObj?->os_nombre ?? 'la obra social' }}. Todo archivo se conserva en Documentos del paciente.</p>
@if($selectedCoverageObj && ($selectedCoverageObj->os_req_autorizacion || $selectedCoverageObj->os_req_informe || ! $reqAttendance))
<div class="notice info" style="margin:10px 0">
<strong>Requisitos configurados en {{ $selectedCoverageObj->os_nombre }}</strong>
<ul>
<li>Planilla de asistencia: <strong>{{ $reqAttendance ? 'Obligatoria' : 'Opcional (no exigida por esta obra social)' }}</strong>.</li>
@if($selectedCoverageObj->os_req_autorizacion)<li>Exige adjuntar copia de la autorización al presentar.</li>@endif
@if($selectedCoverageObj->os_req_informe)<li>Requiere informe de tratamiento periódico{{ $selectedCoverageObj->os_req_informe_meses ? ' cada '.$selectedCoverageObj->os_req_informe_meses.' mes(es)' : '' }}.</li>@endif
</ul>
</div>
@endif
<label><span>Planilla de asistencia ({{ $reqAttendance ? 'obligatoria según obra social' : 'opcional según obra social' }} · PDF, JPG o PNG · hasta 10 MiB)</span><input class="form-control" type="file" wire:model="attendanceUpload" wire:key="invoice-guided-att" accept="application/pdf,image/jpeg,image/png">@error('attendanceUpload')<span class="error" role="alert">{{ $message }}</span>@enderror @error('attendanceUploadFile.file')<span class="error" role="alert">{{ $message }}</span>@enderror</label>
@if($attendanceUpload)
<div class="upload-action-row">
<button type="button" class="btn btn-outline-secondary" wire:click="verifyUpload" wire:loading.attr="disabled" wire:target="verifyUpload,attendanceUpload">Cruzar planilla con Factura C</button>
<span class="muted" wire:loading wire:target="attendanceUpload,verifyUpload">Verificando sesiones y DNI…</span>
</div>
@endif
<hr class="my-3">
<label class="check"><input class="form-check-input" type="checkbox" wire:model.live="requiresReport"> Este período requiere informe de tratamiento (semestral / evaluación)</label>
@if($requiresReport)
<label class="mt-2"><span>Informe de tratamiento (obligatorio al marcar esta opción · PDF, JPG o PNG · hasta 10 MiB)</span><input class="form-control" type="file" wire:model="reportUpload" wire:key="invoice-guided-report" accept="application/pdf,image/jpeg,image/png">@error('reportUpload')<span class="error" role="alert">{{ $message }}</span>@enderror @error('reportUploadFile.file')<span class="error" role="alert">{{ $message }}</span>@enderror</label>
<p class="muted">Se guardará automáticamente en Documentos del paciente como Informe de tratamiento del período {{ $form['period'] ?: 'indicado' }}.</p>
@else
<p class="muted">Si este período no corresponde entregar informe semestral, dejá esta opción desmarcada.</p>
@endif
@endif
</div>
@elseif($wizardStep === 3)
<div class="detail-context wide" wire:key="invoice-step-3-summary">
<h3>Etapa 3 · Resumen del paquete y entrega a la Obra Social</h3>
<div class="verification-kv-grid">
<div class="verification-kv-item"><span class="verification-kv-label">Paciente</span><strong class="verification-kv-value">{{ ($form['institutional'] ?? false) ? 'Institucional' : ($selectedPatientObj?->pac_nombre_completo ?? 'Sin seleccionar') }}</strong></div>
<div class="verification-kv-item"><span class="verification-kv-label">Obra social</span><strong class="verification-kv-value">{{ $selectedCoverageObj?->os_nombre ?? 'Sin seleccionar' }}</strong></div>
<div class="verification-kv-item"><span class="verification-kv-label">Comprobante</span><strong class="verification-kv-value">{{ ($form['point'] ?? '') !== '' && ($form['number'] ?? '') !== '' ? str_pad((string)$form['point'],5,'0',STR_PAD_LEFT).'-'.str_pad((string)$form['number'],8,'0',STR_PAD_LEFT) : 'Pendiente' }}</strong></div>
<div class="verification-kv-item"><span class="verification-kv-label">Período / Importe</span><strong class="verification-kv-value">{{ $form['period'] ?: '—' }} · {{ ($form['amount'] ?? '') !== '' ? '$ '.$form['amount'] : '—' }}</strong></div>
</div>
<div class="mt-3">
<div class="verification-group-title">Documentación incluida en este alta</div>
<ul class="wizard-checklist">
<li><span>Factura C (comprobante fiscal)</span><span class="badge {{ $invoiceUpload ? 'green' : '' }}">{{ $invoiceUpload ? 'Adjunta' : 'Solo datos' }}</span></li>
@unless($form['institutional'] ?? false)
<li><span>Planilla de asistencia</span><span class="badge {{ $attendanceUpload ? 'green' : ($selectedCoverageObj && ! $selectedCoverageObj->os_req_planilla ? '' : 'amber') }}">{{ $attendanceUpload ? 'Adjunta' : ($selectedCoverageObj && ! $selectedCoverageObj->os_req_planilla ? 'Opcional (no exigida por OS)' : 'Pendiente') }}</span></li>
<li><span>Informe de tratamiento</span><span class="badge {{ $requiresReport && $reportUpload ? 'green' : ($requiresReport ? 'amber' : '') }}">{{ $requiresReport ? ($reportUpload ? 'Adjunto' : 'Requerido sin archivo') : 'No requerido en este período' }}</span></li>
@endunless
</ul>
</div>
</div>
@php($osChannel = $selectedCoverageObj?->presentacionCanal())
@php($osDest = $selectedCoverageObj?->presentacionDestino($osChannel))
<div class="wizard-method-card wide" wire:key="invoice-step-3-methodology">
<div class="wizard-method-header">
<strong>Metodología de presentación · {{ $selectedCoverageObj?->os_nombre ?? 'Obra social' }}</strong>
<a class="btn btn-link text-button" href="{{ route('catalog', ['kind' => 'obras-sociales']) }}" target="_blank" rel="noopener">Editar en Obras sociales ↗</a>
</div>
@if($selectedCoverageObj)
<p class="muted">@if($osChannel === 'portal')<strong>Canal habitual:</strong> Portal de prestadores ({{ $osDest ?: 'URL sin cargar en Obras sociales' }}).@elseif($osChannel === 'email')<strong>Canal habitual:</strong> Email de facturación ({{ $osDest ?: 'Correo sin cargar en Obras sociales' }}).@elseif($osChannel === 'whatsapp')<strong>Canal habitual:</strong> WhatsApp ({{ $osDest ?: 'Contacto sin cargar en Obras sociales' }}).@elseif($osChannel === 'otro')<strong>Canal habitual:</strong> Otro método ({{ $osDest ?: 'Detalle sin cargar en Obras sociales' }}).@else<strong>Metodología sin definir:</strong> podés configurar el método en Obras sociales para heredarlo automáticamente.@endif</p>
<p class="muted"><strong>Requisitos configurados:</strong> Planilla {{ $selectedCoverageObj->os_req_planilla ? 'obligatoria' : 'opcional' }} · Autorización {{ $selectedCoverageObj->os_req_autorizacion ? 'exigida al presentar' : 'en ficha del paciente' }} · Informe {{ $selectedCoverageObj->os_req_informe ? ('periódico'.($selectedCoverageObj->os_req_informe_meses ? ' cada '.$selectedCoverageObj->os_req_informe_meses.' mes(es)' : '')) : 'a demanda' }}.</p>
@if($selectedCoverageObj->os_reglas_facturacion)<p><strong>Reglas de la obra social:</strong> {{ $selectedCoverageObj->os_reglas_facturacion }}</p>@endif
@else
<p class="muted">Seleccioná una obra social en la Etapa 1 para ver su metodología de entrega.</p>
@endif
<label class="check"><input class="form-check-input" type="checkbox" wire:model.live="registerPresentationNow"> Registrar esta factura como ya enviada / presentada ahora (usando la metodología de la obra social)</label>
@if($registerPresentationNow)
<div class="form-grid" style="padding:8px 0 0">
<x-form-field label="Fecha y hora de envío" model="initialPresentation.date" type="datetime-local"/>
<x-form-field label="Canal de entrega" model="initialPresentation.channel" type="select" :live="true"><option value="">Seleccioná el canal</option><option value="portal">Portal de prestadores</option><option value="email">Email de facturación</option><option value="whatsapp">WhatsApp</option><option value="otro">Otro método</option></x-form-field>
<x-form-field label="Destino (portal, correo o contacto)" model="initialPresentation.destination" :wide="true"/>
<x-form-field label="Detalle del envío (opcional)" model="initialPresentation.notes" type="textarea" :wide="true"/>
</div>
@endif
</div>
@endif
@else
<h3 class="form-section-title wide">Datos fiscales y original</h3><x-form-field label="Punto de venta" model="form.point" :state="$fieldState('point')"/><x-form-field label="Número de comprobante" model="form.number" :state="$fieldState('number')"/><x-form-field label="Fecha de emisión" model="form.issued_on" type="date" :state="$fieldState('issued_on')"/><x-form-field label="CAE (opcional si aún no está transcripto)" model="form.cae" :state="$fieldState('cae')"/><x-form-field label="Vencimiento de CAE" model="form.cae_expires" type="date" :state="$fieldState('cae_expires')"/>
<x-form-field label="Original ya cargado (opcional)" model="form.document_id" type="select"><option value="">Sin original vinculado</option>@foreach($documents as $item)<option value="{{ $item->doc_id }}">#{{ $item->doc_id }} · {{ $item->doc_nombre_original }}</option>@endforeach</x-form-field>
<x-form-field label="Descripción del comprobante" model="form.description" type="textarea" :wide="true" :state="$fieldState('description')"/><x-form-field label="Observaciones internas" model="form.notes" type="textarea" :wide="true"/>
@endunless
</div><div class="modal-footer form-actions">
<button type="button" class="btn btn-outline-secondary" wire:click="$set('showForm',false)">Cancelar</button>
@if(!$creditSource && $wizardStep > 1)<button type="button" class="btn btn-outline-secondary" wire:click="prevWizardStep">← Anterior</button>@endif
@if(!$creditSource && $wizardStep < 3)<button type="button" class="btn btn-primary" wire:click="nextWizardStep" wire:loading.attr="disabled" wire:target="nextWizardStep,verifyUpload,invoiceUpload,attendanceUpload,reportUpload" @disabled($wizardStep===1 && ($patientBlocked || $invoiceDniMismatch))>{{ $wizardStep===1 ? 'Siguiente: Planilla e informe →' : 'Siguiente: Resumen y entrega →' }}</button>@else<button class="btn btn-primary" wire:loading.attr="disabled" wire:target="save" @disabled(! $creditSource && ($patientBlocked || $invoiceDniMismatch))>{{ $creditSource?'Registrar NC y anular factura':'Guardar comprobante' }}</button>@endif
</div></form></section></div>@endif
@if($showDetails && $current)<div class="app-backdrop" x-data x-on:keydown.escape.window="$wire.set('showDetails',false)"><section class="modal-content app-dialog" role="dialog" aria-modal="true" aria-labelledby="invoice-detail-title" x-trap.inert.noscroll="true"><div class="modal-header modal-heading"><div><span class="section-kicker">CONTEXTO CONSERVADO AL REGISTRAR</span><h2 id="invoice-detail-title">{{ $current->identificacion }}</h2></div><button class="btn btn-icon btn-ghost-secondary icon-button" wire:click="$set('showDetails',false)" aria-label="Cerrar detalle"><x-icon name="x"/></button></div>
<dl class="detail-grid"><div><dt>Paciente</dt><dd>{{ $current->fac_contexto['paciente'] ?? ($current->fac_es_institucional?'Institucional':'Sin contexto histórico') }}</dd></div><div><dt>DNI / afiliado</dt><dd>{{ $current->fac_contexto['dni'] ?? '—' }} / {{ $current->fac_contexto['afiliado'] ?? '—' }}</dd></div><div><dt>Sede</dt><dd>{{ $current->fac_contexto['sede'] ?? '—' }}</dd></div><div><dt>Obra social</dt><dd>{{ $current->fac_contexto['obra_social'] ?? '—' }}</dd></div><div><dt>Período / emisión</dt><dd>{{ $current->fac_periodo }} · {{ $current->fac_fecha_emision->format('d/m/Y') }}</dd></div><div><dt>Estado</dt><dd>{{ $states[$current->fac_estado] }}</dd></div><div><dt>Importe real</dt><dd>$ {{ App\Services\ExactDecimal::display($current->fac_importe_bruto) }}</dd></div><div><dt>Sesiones / valor / porcentaje</dt><dd>{{ $current->fac_sesiones }} / $ {{ App\Services\ExactDecimal::display($current->fac_valor_unitario) }} / {{ $current->fac_porcentaje_aplicado }}%</dd></div><div><dt>CAE / vencimiento</dt><dd>{{ $current->fac_cae ?: 'Sin transcribir' }} · {{ $current->fac_cae_vencimiento?->format('d/m/Y') ?? '—' }}</dd></div><div><dt>Emisor conservado</dt><dd>{{ $current->fac_contexto['fiscal']['razon_social'] ?? 'Sin registrar' }} · {{ $current->fac_contexto['fiscal']['cuit'] ?? 'Sin CUIT registrado' }}</dd></div><div class="wide"><dt>Descripción</dt><dd>{{ $current->fac_descripcion ?: '—' }}</dd></div>@if($current->fac_observaciones)<div class="wide"><dt>Observaciones</dt><dd>{{ $current->fac_observaciones }}</dd></div>@endif</dl>
@if($current->fac_tipo==='FC'&&$current->imputaciones()->exists())@php($paid=(string)$current->imputaciones()->sum('imp_monto_asignado'))<div class="detail-context"><h3>Cobros registrados</h3><p class="muted">Imputado: $ {{ App\Services\ExactDecimal::display($paid) }} · Saldo: $ {{ App\Services\ExactDecimal::display(App\Services\CollectionService::decimal(App\Services\ExactDecimal::minor($current->fac_importe_bruto)-App\Services\ExactDecimal::minor($paid))) }}</p><a class="btn btn-link text-button" href="{{ route('collections',['factura'=>$current->fac_id]) }}">Ver acreditaciones e imputaciones</a></div>@endif
@if($current->facturaAnulada)<div class="notice">Anula totalmente a <button class="btn btn-link text-button" wire:click="show({{ $current->fac_nc_de_id }})">{{ $current->facturaAnulada->identificacion }}</button>. Esta NC no integra la cartera exigible.</div>@endif
@if($current->notaCredito)<div class="notice">Factura anulada mediante <button class="btn btn-link text-button" wire:click="show({{ $current->notaCredito->fac_id }})">{{ $current->notaCredito->identificacion }}</button>. Excluida de la cartera exigible.</div>@endif
@if(count($current->fac_contexto['advertencias'] ?? []))<div class="notice"><strong>Advertencias de la carga · revisar contra el original</strong><ul>@foreach($current->fac_contexto['advertencias'] as $warning)<li>{{ $warning }}</li>@endforeach</ul></div>@endif
@if($current->documento)<div class="detail-context"><h3>Original vinculado</h3><p>{{ $current->documento->doc_nombre_original }}</p><a class="btn btn-outline-secondary" href="{{ route('documents.file',['patientId'=>$current->fac_pac_id,'documentId'=>$current->fac_doc_id]) }}" target="_blank" rel="noopener">Abrir original ↗</a></div>@endif
<div class="detail-context"><h3>Originales del comprobante</h3>@forelse($current->getMedia('original') as $media)<article class="history-entry"><strong>{{ $media->getCustomProperty('nombre_original') }}</strong><p class="muted">{{ $media->created_at->timezone(config('consultorio.timezone'))->format('d/m/Y H:i') }}</p><div class="document-hash">SHA-256: {{ $media->getCustomProperty('sha256') }}</div><div class="row-actions"><a class="btn btn-link text-button" href="{{ $media->getUrl() }}" target="_blank" rel="noopener">Ver original ↗</a><a class="btn btn-link text-button" href="{{ $media->getUrl() }}?download=1">Descargar original</a></div></article>@empty<p class="muted">Sin originales propios adjuntos.</p>@endforelse
@can('create',App\Models\Factura::class)<form wire:submit="attach"><label><span>Adjuntar original PDF, JPG o PNG · hasta 10 MiB</span><input class="form-control" type="file" wire:model="attachment" accept="application/pdf,image/jpeg,image/png"></label>@error('attachment')<p class="error" role="alert">{{ $message }}</p>@enderror @error('attachmentForm.file')<p class="error" role="alert">{{ $message }}</p>@enderror @error('attachmentForm.token')<p class="error" role="alert">{{ $message }}</p>@enderror<p class="muted" wire:loading wire:target="attachment">Cargando archivo…</p><button class="btn btn-outline-secondary" wire:loading.attr="disabled" wire:target="attachment,attach">Conservar original</button></form>@endcan</div>
<div class="detail-context"><h3>Envíos, controles y respuestas</h3>@forelse($current->presentaciones as $item)<article class="history-entry"><strong>{{ App\Models\Presentacion::STATES[$item->pre_estado_portal] }}</strong><p class="muted">{{ $item->pre_fecha->timezone(config('consultorio.timezone'))->format('d/m/Y H:i') }} · {{ $item->pre_canal }} · {{ $item->pre_destino }}</p><p>{{ $item->pre_observacion }}</p></article>@empty<p class="muted">Sin presentaciones registradas. Registrar una novedad conserva los antecedentes; no envía correos ni accede al portal.</p>@endforelse</div>
@if($current->reemplazada_por)<div class="notice"><strong>Reemplazada por <button class="btn btn-link text-button" wire:click="show({{ $current->fac_reemplazada_por_id }})">{{ $current->reemplazada_por->identificacion }}</button></strong><p>{{ $current->fac_reemplazo_motivo }}</p><p class="muted">{{ $current->fac_reemplazo_at?->timezone(config('consultorio.timezone'))->format('d/m/Y H:i') ?? 'Fecha no registrada' }} · {{ $current->reemplazoAutor?->usu_nombre ?? 'Actor no registrado' }}. La anterior no integra la cartera exigible.</p></div>@endif
@if($current->reemplazaA->isNotEmpty())<div class="detail-context"><h3>Comprobantes anteriores reemplazados</h3>@foreach($current->reemplazaA as $previous)<p><button class="btn btn-link text-button" wire:click="show({{ $previous->fac_id }})">{{ $previous->identificacion }}</button> · {{ $previous->fac_periodo }}</p><p class="muted">{{ $previous->fac_reemplazo_motivo }}</p>@endforeach</div>@endif
<x-audit-timeline :logs="$history" :presenter="$presenter"/>
<div class="modal-footer form-actions"><button class="btn btn-outline-secondary" wire:click="$set('showDetails',false)">Cerrar</button>@can('create',App\Models\Factura::class)@if($current->fac_tipo==='FC' && !$current->fac_reemplazada_por_id && $current->fac_estado==='anulada_nc')<button class="btn btn-primary" wire:click="replaceInvoice({{ $current->fac_id }})">Vincular factura de reemplazo</button>@endif @if($current->fac_tipo==='FC' && !in_array($current->fac_estado,['anulada_nc','reemplazada','cobrada']))@if(!$current->imputaciones()->exists() && !$current->recibos()->exists() && !App\Models\ComisionDetalle::where('com_fac_id',$current->fac_id)->exists())<button class="btn btn-outline-secondary" wire:click="credit({{ $current->fac_id }})">Registrar NC total</button>@endif<button class="btn btn-primary" wire:click="present({{ $current->fac_id }})">Registrar envío / control / respuesta</button>@endif @endcan</div></section></div>@endif
@if($showPresentation && $current)<div class="app-backdrop" x-data x-on:keydown.escape.window="$wire.set('showPresentation',false)"><section class="modal-content app-dialog" role="dialog" aria-modal="true" aria-labelledby="presentation-title" x-trap.inert.noscroll="true"><div class="modal-header modal-heading"><h2 id="presentation-title">Seguimiento de {{ $current->identificacion }}</h2><button class="btn btn-icon btn-ghost-secondary icon-button" wire:click="$set('showPresentation',false)" aria-label="Cerrar presentación"><x-icon name="x"/></button></div><form wire:submit="savePresentation"><div class="form-grid">@error('presentation.record')<p class="error wide" role="alert">{{ $message }}</p>@enderror
<div class="wizard-method-card wide"><div class="wizard-method-header"><strong>Metodología heredada · {{ $current->os?->os_nombre ?? ($current->fac_contexto['obra_social'] ?? 'Obra social') }}</strong><a class="btn btn-link text-button" href="{{ route('catalog', ['kind' => 'obras-sociales']) }}" target="_blank" rel="noopener">Editar en Obras sociales ↗</a></div><p class="muted">Canal y destino se precargan automáticamente desde la ficha de la obra social (podés ajustarlos para esta novedad sin alterar otras facturas).</p>@if($current->os?->os_reglas_facturacion)<p><strong>Reglas de la obra social:</strong> {{ $current->os->os_reglas_facturacion }}</p>@endif</div>
<x-form-field label="Fecha y hora local" model="presentation.date" type="datetime-local"/><x-form-field label="Canal" model="presentation.channel" type="select" :live="true"><option value="">Seleccioná el canal</option><option value="portal">Portal</option><option value="email">Email</option><option value="whatsapp">WhatsApp</option><option value="otro">Otro método</option></x-form-field><x-form-field label="Destino / portal / correo / contacto" model="presentation.destination" :wide="true"/><x-form-field label="Situación comprobada" model="presentation.status" type="select">@foreach(App\Models\Presentacion::STATES as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</x-form-field><x-form-field label="Detalle del control / respuesta recibida" model="presentation.notes" type="textarea" :wide="true"/><div class="notice info wide"><strong>Documentación de la presentación</strong>@if(($presentation['channel'] ?? '')==='email')<p>Por email: autorización, factura y planilla de asistencia.</p>@elseif(($presentation['channel'] ?? '')==='portal')<p>{{ $current->os?->os_req_autorizacion ? 'Por portal: factura, planilla de asistencia y autorización (exigida por esta obra social).' : 'Por portal: factura y planilla de asistencia; no se incluye la autorización.' }}</p>@elseif(in_array($presentation['channel'] ?? '', ['whatsapp', 'otro'], true))<p>Por {{ App\Models\Presentacion::CHANNELS[$presentation['channel']] }}: acompañá factura y la documentación exigida por la obra social.</p>@else<p>Elegí el canal para consultar la documentación que acompañás.</p>@endif<p>El informe de tratamiento se acompaña según la frecuencia configurada en la obra social.</p>@if($current->fac_pac_id)<a href="{{ route('patient-documents',['patientId'=>$current->fac_pac_id]) }}">Consultar documentos del paciente</a>@endif</div><p class="muted wide">Registrá lo que enviaste o comprobaste en el portal o email. Enviada no implica recibida; aprobada no significa cobrada.</p></div><div class="modal-footer form-actions"><button type="button" class="btn btn-outline-secondary" wire:click="$set('showPresentation',false)">Cancelar</button><button class="btn btn-primary" wire:loading.attr="disabled">Guardar novedad</button></div></form></section></div>@endif
@if($showReplacement && $current)<div class="app-backdrop" wire:key="replacement-modal-{{ $current->fac_id }}" x-data x-on:keydown.escape.window="$wire.set('showReplacement',false)"><section class="modal-content app-dialog" role="dialog" aria-modal="true" aria-labelledby="replacement-title" x-trap.inert.noscroll="true"><div class="modal-header modal-heading"><div><span class="section-kicker">CONSERVAR LA TRAZABILIDAD</span><h2 id="replacement-title">Vincular reemplazo de {{ $current->identificacion }}</h2></div><button class="btn btn-icon btn-ghost-secondary icon-button" wire:click="$set('showReplacement',false)" aria-label="Cerrar reemplazo"><x-icon name="x"/></button></div>
<div class="notice"><strong>Comprobante anulado con NC total</strong><p>La factura anterior tiene su NC total registrada. Para dar de alta la nueva, cerrá esta ventana y usá Registrar factura. Vincular conserva importes, originales y presentaciones; no transfiere cobros ni comisiones.</p></div>
<form wire:submit="reviewReplacement" wire:key="replacement-review-form"><div class="form-grid"><label class="wide"><span>Buscar la nueva factura por número, paciente o período</span><input class="form-control" type="search" wire:model.live.debounce.300ms="replacementSearch"></label><label class="wide"><span id="replacement-target-label">Factura nueva ya registrada</span><select class="form-select" wire:model.live="replacementTarget" aria-labelledby="replacement-target-label"><option value="">Seleccionar factura</option>@foreach($replacementChoices as $choice)<option value="{{ $choice->fac_id }}">{{ $choice->identificacion }} · {{ $choice->fac_contexto['paciente'] ?? ($choice->fac_es_institucional?'Institucional':'Sin contexto') }} · {{ $choice->fac_periodo }} · $ {{ App\Services\ExactDecimal::display($choice->fac_importe_bruto) }}</option>@endforeach</select>@error('replacementForm.target_id')<span class="error" role="alert">{{ $message }}</span>@enderror</label><p class="muted wide">Se muestran hasta 30 resultados. Acotá la búsqueda si falta la factura.</p></div><div class="modal-footer form-actions"><button class="btn btn-outline-secondary" wire:loading.attr="disabled" wire:target="reviewReplacement,replacementTarget,replacementSearch">Revisar comparación</button></div></form>
@error('replacementForm.record')<div class="notice error" role="alert">{{ $message }}</div>@enderror
@if($replacementPreview)<div wire:key="replacement-preview-{{ $replacementReviewed }}"><div class="detail-context"><h3>Comparación antes de confirmar</h3><p class="muted">Anterior → Nueva. Las diferencias se muestran para revisión; los datos de los comprobantes permanecen intactos.</p><dl class="detail-grid">@foreach($replacementPreview['comparison'] as $field)<div class="wide"><dt>{{ $field['label'] }} @if($field['different'])<span class="badge amber">Diferente</span>@endif</dt><dd>{{ $field['source'] }} → {{ $field['target'] }}</dd></div>@endforeach</dl></div>
<form wire:submit="saveReplacement" wire:key="replacement-save-form"><div class="form-grid"><x-form-field label="Motivo del reemplazo" model="replacementForm.reason" type="textarea" :wide="true"/><label class="check wide"><input class="form-check-input" type="checkbox" wire:model="replacementForm.confirmed"> Revisé ambos comprobantes y confirmo que esta factura reemplaza a la anterior.@error('replacementForm.confirmed')<span class="error" role="alert">{{ $message }}</span>@enderror</label></div><div class="modal-footer form-actions"><button type="button" class="btn btn-outline-secondary" wire:click="$set('showReplacement',false)">Cancelar</button><button class="btn btn-primary" wire:loading.attr="disabled" wire:target="saveReplacement">Confirmar vínculo de reemplazo</button></div></form></div>@endif
</section></div>@endif
</div>
