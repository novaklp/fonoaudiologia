<div>
<div class="page-heading"><div><span class="section-kicker">ACREDITACIONES E IMPUTACIONES</span><h1>Cobros</h1><p class="muted">Acreditaciones y cancelación completa de facturas.</p></div>@can('create',App\Models\CobroBancario::class)<button type="button" class="btn btn-primary" wire:click="create"><x-icon name="plus"/> Registrar cobro</button>@endcan</div>
@if(session('status'))<div class="alert alert-success app-status" role="status">✓ {{ session('status') }}</div>@endif
<div class="workflow-ribbon" aria-label="Ciclo operativo del consultorio">
    <strong>Ciclo:</strong>
    <span class="workflow-step">1. Paciente</span>
    <span aria-hidden="true">→</span>
    <span class="workflow-step">2. Autorización</span>
    <span aria-hidden="true">→</span>
    <span class="workflow-step">3. Factura y presentación</span>
    <span aria-hidden="true">→</span>
    <span class="workflow-step is-current">4. Cobro</span>
    <span aria-hidden="true">→</span>
    <span class="workflow-step">5. Comisión</span>
</div>
<section class="card panel"><div class="card-header table-toolbar document-toolbar"><label class="search"><span class="filter-caption">Buscar</span><x-icon name="search"/><input class="form-control" type="search" wire:model.live.debounce.300ms="search" aria-label="Buscar cobros" placeholder="OP, lote o banco…"></label><label><span class="filter-caption">Obra social</span><select class="form-select" wire:model.live="coverage" aria-label="Filtrar cobros por obra social"><option value="">Todas las obras sociales</option>@foreach($coverages as $os)<option value="{{ $os->os_id }}">{{ $os->os_nombre }}</option>@endforeach</select></label><label><span class="filter-caption">Mes de acreditación</span><input class="form-control" type="month" wire:model.live="period" aria-label="Filtrar cobros por mes"></label></div>
@if($invoiceFilter||$search||$coverage||$period)<div class="document-filter-note"><span class="muted">{{ $invoiceFilter?'Cobros imputados a la factura #'.$invoiceFilter:'Filtros aplicados' }}</span><button type="button" class="btn btn-link text-button" wire:click="clearFilters">Limpiar filtros</button></div>@endif
<div class="table-responsive table-wrap" tabindex="0" role="region" aria-label="Tabla de registros; podés desplazarla horizontalmente si es necesario"><table class="table table-vcenter"><thead><tr><th>Acreditación / OP</th><th>Obra social / banco</th><th>Bruto / retenciones</th><th>Neto transferido</th><th>Sin imputar</th><th>Acciones</th></tr></thead><tbody>@forelse($rows as $row)<tr wire:key="collection-{{ $row->cob_id }}"><td data-label="Acreditación / OP"><span class="cell-stack"><strong>{{ $row->cob_fecha_acreditacion->format('d/m/Y') }} · {{ $row->cob_op_numero }}</strong><small>{{ $row->cob_referencia_lote ?: 'Sin OP oficial / lote adicional' }}</small></span></td><td data-label="Obra social / banco"><span class="cell-stack"><strong>{{ $row->cob_contexto['obra_social']??$row->os->os_nombre }}</strong><small>{{ $row->cob_banco }}@if(!empty($row->cob_contexto['emisor_extracto'])) · {{ $row->cob_contexto['emisor_extracto'] }}@endif</small></span></td><td data-label="Bruto / retenciones"><span class="cell-stack"><span>$ {{ App\Services\ExactDecimal::display($row->cob_importe_bruto_liquidado) }}</span><small>Ret. $ {{ App\Services\ExactDecimal::display($row->cob_retenciones) }}</small></span></td><td data-label="Neto transferido">$ {{ App\Services\ExactDecimal::display($row->cob_importe_neto_acreditado) }}</td><td data-label="Sin imputar"><span class="badge {{ $row->disponible==='0.00'?'green':'amber' }}">$ {{ App\Services\ExactDecimal::display($row->disponible) }}</span></td><td data-label="Acciones"><div class="row-actions"><button type="button" class="btn btn-link text-button" wire:click="show({{ $row->cob_id }})" aria-label="Ver cobro {{ $row->cob_op_numero }}">Ver detalle</button></div></td></tr>@empty<tr><td colspan="6"><div class="empty-state"><span class="empty-icon"><x-icon name="receipt-text"/></span><h3>Sin cobros para mostrar</h3><p>{{ $invoiceFilter||$search||$coverage||$period?'Probá limpiando los filtros para ver todas las acreditaciones.':'Registrá una acreditación real del extracto bancario para imputarla a facturas.' }}</p>@if($invoiceFilter||$search||$coverage||$period)<button type="button" class="btn btn-outline-secondary" wire:click="clearFilters">Limpiar filtros</button>@else @can('create',App\Models\CobroBancario::class)<button type="button" class="btn btn-primary" wire:click="create">Registrar cobro</button>@endcan @endif</div></td></tr>@endforelse</tbody></table></div><div class="app-pagination">{{ $rows->links() }}</div></section>
@if($showForm)<div class="app-backdrop" x-data @keydown.escape.window="$wire.set('showForm',false)"><section class="modal-content app-dialog document-viewer" role="dialog" aria-modal="true" aria-labelledby="collection-form-title" x-trap.inert.noscroll="true"><div class="modal-header modal-heading"><div><span class="section-kicker">REGISTRO E IMPUTACIÓN EN 1 PASO</span><h2 id="collection-form-title">Registrar cobro</h2></div><button type="button" class="btn btn-icon btn-ghost-secondary icon-button" wire:click="$set('showForm',false)" aria-label="Cerrar formulario"><x-icon name="x"/></button></div>
<form wire:submit="save">
<div class="cobro-dropzone" x-data="{ dragging: false }" :class="{ 'is-dragging': dragging }" @dragover.prevent="dragging = true" @dragleave.prevent="dragging = false" @drop.prevent="dragging = false; if ($event.dataTransfer.files.length) { $refs.guidedInput.files = $event.dataTransfer.files; $refs.guidedInput.dispatchEvent(new Event('change', { bubbles: true })); }">
    <div class="cobro-dropzone-head">
        <strong>Subir captura bancaria o Orden de Pago (PDF / Imagen)</strong>
        @if($guidedUpload)
            <div class="row-actions">
                <button type="button" class="btn btn-outline-secondary btn-sm" wire:click="analyzeUpload" wire:loading.attr="disabled" wire:target="guidedUpload,analyzeUpload">Volver a analizar</button>
                <button type="button" class="btn btn-link text-button" wire:click="clearGuidedUpload">Quitar archivo</button>
            </div>
        @endif
    </div>
    <p class="muted" style="margin:0">Opcional: arrastrá o seleccioná un comprobante (JPG, PNG, WEBP o PDF hasta 10 MiB) para precargar los datos y sugerir facturas pendientes. Nunca se guarda automáticamente sin tu confirmación.</p>
    <input x-ref="guidedInput" class="form-control" id="guided-collection-upload" type="file" wire:model="guidedUpload" accept="application/pdf,image/jpeg,image/png,image/webp" aria-label="Subir captura bancaria o Orden de Pago">
    <p class="muted" style="margin:0" wire:loading wire:target="guidedUpload,analyzeUpload" role="status">Analizando comprobante…</p>
    @error('guidedUpload')<p class="error" role="alert">{{ $message }}</p>@enderror
    @error('guidedUpload.file')<p class="error" role="alert">{{ $message }}</p>@enderror
    @if($analysis)
        @php
            $match = $analysis['match'] ?? null;
            $confidence = $match['confidence'] ?? 'sin_coincidencia';
            $bannerClass = ! $analysis['ok']
                ? 'is-error'
                : (in_array($confidence, ['exacto', 'suma_exacta'], true) ? 'is-ok' : 'is-warn');
        @endphp
        <div class="cobro-analysis-banner {{ $bannerClass }}" role="status">
            @if(! $analysis['ok'])
                <strong>No se pudo analizar automáticamente</strong>
                <span>{{ $analysis['error'] }}</span>
            @else
                <div class="cobro-dropzone-head">
                    <strong>
                        @if($confidence === 'exacto')
                            Coincidencia exacta detectada
                        @elseif($confidence === 'suma_exacta')
                            Pago conjunto detectado (suma exacta)
                        @elseif($confidence === 'parcial')
                            Coincidencia parcial — revisá los importes
                        @else
                            Comprobante leído — seleccioná las facturas manualmente
                        @endif
                    </strong>
                    @if(! empty($match['reason']))
                        <span class="badge {{ in_array($confidence, ['exacto', 'suma_exacta'], true) ? 'green' : 'amber' }}">{{ $match['reason'] }}</span>
                    @endif
                </div>
                <span class="muted">
                    @if(! empty($match['coverage_name']))
                        Obra social: <strong>{{ $match['coverage_name'] }}</strong>@if(! empty($match['coverage_reason'])) ({{ $match['coverage_reason'] }})@endif.
                    @else
                        No se identificó automáticamente la obra social; seleccionala abajo.
                    @endif
                    Revisá los campos antes de confirmar.
                </span>
            @endif
        </div>
    @endif
</div>

<div class="form-grid">
@error('form.record')<p class="error wide" role="alert">{{ $message }}</p>@enderror @error('form.token')<p class="error wide" role="alert">{{ $message }}</p>@enderror
<x-form-field label="Obra social" model="form.coverage_id" type="select" :live="true" :wide="true"><option value="">Seleccionar obra social</option>@foreach($coverages as $os)<option value="{{ $os->os_id }}">{{ $os->os_nombre }}</option>@endforeach</x-form-field>
<x-form-field label="Banco / cuenta receptora" model="form.bank"/><x-form-field label="Fecha y hora local de acreditación" model="form.accredited_at" type="datetime-local"/><x-form-field label="Referencia bancaria / OP del extracto" model="form.op"/><x-form-field label="N° de OP oficial / lote (opcional)" model="form.reference"/><x-form-field label="Emisor en extracto bancario (opcional, si difiere de la OS)" model="form.issuer" :wide="true"/>
<x-form-field label="Bruto liquidado ($)" model="form.gross" :live="true"/><x-form-field label="Retenciones documentadas ($)" model="form.withheld" :live="true"/><x-form-field label="Neto transferido ($ · calculado)" model="form.net"/><x-form-field label="Observaciones (opcional)" model="form.notes" type="textarea" :wide="true"/>
<p class="muted wide">Bruto = neto + retenciones. Ingresá los importes reales con hasta dos decimales y sin separadores de miles. Si no tildás facturas ahora, la acreditación queda guardada para distribuirla después.</p>
</div>

@if(!empty($form['coverage_id']))
<div class="cobro-guided-invoices">
    <div class="cobro-dropzone-head">
        <h3 style="margin:0">Facturas pendientes de esta obra social</h3>
        <span class="muted">{{ $createChoices->count() }} exigible(s) sin imputar</span>
    </div>
    @error('createAllocation.items')<p class="error" role="alert">{{ $message }}</p>@enderror
    @foreach($errors->getMessages() as $key=>$messages)
        @if(str_starts_with($key,'createAllocation.items.'))
            @foreach($messages as $message)<p class="error" role="alert">{{ $message }}</p>@endforeach
        @endif
    @endforeach
    <div class="invoice-selection" aria-label="Facturas pendientes de la obra social seleccionada">
        @forelse($createChoices as $choice)
            @php $isSuggested = in_array((int) $choice->fac_id, $suggestedInvoiceIds, true); @endphp
            <label class="invoice-choice {{ $isSuggested ? 'is-suggested' : '' }}" wire:key="create-invoice-{{ $choice->fac_id }}">
                <input class="form-check-input" type="checkbox" value="{{ $choice->fac_id }}" wire:model.live="createSelectedInvoices" wire:loading.attr="disabled" wire:target="save">
                <span>
                    <strong>{{ $choice->identificacion }} @if($isSuggested)<span class="badge green">Sugerida</span>@endif</strong>
                    <small>{{ $choice->fac_contexto['paciente'] ?? $choice->pac?->pac_nombre_completo ?? 'Institucional' }} · {{ $choice->fac_periodo }}</small>
                </span>
                <strong class="invoice-choice-amount">$ {{ App\Services\ExactDecimal::display($choice->fac_importe_bruto) }}</strong>
            </label>
        @empty
            <p class="muted" style="margin:0">No hay facturas exigibles pendientes para esta obra social. Podés guardar igualmente la acreditación.</p>
        @endforelse
    </div>
    <div class="cobro-guided-summary" role="status">
        <div>
            <small>Total seleccionado ({{ count($createSelectedInvoices) }})</small>
            <strong>$ {{ App\Services\ExactDecimal::display($createSelectionTotal) }}</strong>
        </div>
        <div>
            <small>Importe bruto del cobro</small>
            <strong>$ {{ App\Services\ExactDecimal::display($createTargetGross) }}</strong>
        </div>
        <div>
            <small>Diferencia</small>
            <strong class="{{ $createDifferenceMinor === 0 && count($createSelectedInvoices) > 0 ? 'text-success' : ($createDifferenceMinor < 0 ? 'text-danger' : '') }}">$ {{ $createDifferenceMinor < 0 ? '-' : '' }}{{ App\Services\ExactDecimal::display(ltrim($createDifference, '-')) }}</strong>
        </div>
    </div>
</div>
@endif

<div class="modal-footer form-actions"><button class="btn btn-outline-secondary" type="button" wire:click="$set('showForm',false)">Cancelar</button><button class="btn btn-primary" wire:loading.attr="disabled" wire:target="save,guidedUpload,analyzeUpload">{{ count($createSelectedInvoices) > 0 ? 'Confirmar cobro e imputación' : 'Guardar acreditación' }}</button></div></form></section></div>@endif
@if($showDetails&&$current)<div class="app-backdrop" x-data @keydown.escape.window="$wire.set('showDetails',false)"><section class="modal-content app-dialog document-viewer" role="dialog" aria-modal="true" aria-labelledby="collection-details-title" x-trap.inert.noscroll="true"><div class="modal-header modal-heading"><div><span class="section-kicker">ACREDITACIÓN CONSERVADA</span><h2 id="collection-details-title">Cobro · {{ $current->cob_op_numero }}</h2></div><button type="button" class="btn btn-icon btn-ghost-secondary icon-button" wire:click="$set('showDetails',false)" aria-label="Cerrar cobro"><x-icon name="x"/></button></div>
<dl class="detail-grid"><div><dt>Obra social registrada</dt><dd>{{ $current->cob_contexto['obra_social']??$current->os->os_nombre }}@if(!empty($current->cob_contexto['emisor_extracto']))<br><small class="muted">Emisor extracto: {{ $current->cob_contexto['emisor_extracto'] }}</small>@endif</dd></div><div><dt>Acreditación local</dt><dd>{{ $current->cob_acreditado_at?->timezone(config('consultorio.timezone'))->format('d/m/Y H:i') ?? $current->cob_fecha_acreditacion->format('d/m/Y').' · hora no registrada' }}</dd></div><div><dt>Banco / OP oficial o lote</dt><dd>{{ $current->cob_banco }} · {{ $current->cob_referencia_lote?:'Sin lote adicional' }}</dd></div><div><dt>Bruto liquidado</dt><dd>$ {{ App\Services\ExactDecimal::display($current->cob_importe_bruto_liquidado) }}</dd></div><div><dt>Neto / retenciones documentadas</dt><dd>$ {{ App\Services\ExactDecimal::display($current->cob_importe_neto_acreditado) }} / $ {{ App\Services\ExactDecimal::display($current->cob_retenciones) }}</dd></div><div><dt>Saldo sin imputar</dt><dd>$ {{ App\Services\ExactDecimal::display($current->disponible) }}</dd></div>@if($current->cob_observaciones)<div class="wide"><dt>Observaciones</dt><dd>{{ $current->cob_observaciones }}</dd></div>@endif</dl>
@foreach($current->cob_contexto['advertencias']??[] as $warning)<p class="notice">{{ $warning }}</p>@endforeach
<x-receipt-deadline :collection="$current"/>
<div class="detail-context"><h3>Imputaciones conservadas</h3><p class="muted">El importe aplicado incluye neto y retenciones documentadas; no se prorratean retenciones por factura.</p>@forelse($current->imputaciones as $imp)<article class="history-event collection-allocation"><strong>{{ $imp->imp_contexto['comprobante']??$imp->fac->identificacion }} · $ {{ App\Services\ExactDecimal::display($imp->imp_monto_asignado) }}</strong><p class="muted">{{ $imp->imp_contexto['paciente']??'Contexto anterior no registrado' }} · {{ $imp->imp_contexto['periodo']??$imp->fac->fac_periodo }}</p><div class="row-actions"><a class="btn btn-link text-button" href="{{ route('invoices',['comprobante'=>$imp->imp_fac_id]) }}">Ver factura</a>@can('create',App\Models\CobroBancario::class)<button type="button" class="btn btn-link text-button" wire:click="startDeallocation({{ $imp->imp_id }})">Desimputar</button>@endcan</div></article>@empty<p class="muted">Esta acreditación todavía no tiene importes asignados.</p>@endforelse</div>
@can('create',App\Models\CobroBancario::class)@if($current->disponible!=='0.00')<div class="detail-context"><h3>Distribuir entre facturas</h3><p class="muted">Seleccioná facturas completas de esta obra social. El sistema usa su importe total; no se admiten pagos parciales. Se muestran hasta 50 resultados; buscá para acotar.</p><label class="collection-search">Buscar factura por número, paciente o período<input class="form-control" type="search" wire:model.live.debounce.300ms="invoiceSearch"></label>
<form wire:submit="allocate">@error('allocation.record')<p class="error" role="alert">{{ $message }}</p>@enderror @error('allocation.token')<p class="error" role="alert">{{ $message }}</p>@enderror @error('allocation.items')<p class="error" role="alert">{{ $message }}</p>@enderror
@foreach($errors->getMessages() as $key=>$messages) @if(str_starts_with($key,'allocation.items.')) @foreach($messages as $message)<p class="error" role="alert">{{ $message }}</p>@endforeach @endif @endforeach
<div class="invoice-selection" aria-label="Facturas completas disponibles">
@forelse($choices as $choice)<label class="invoice-choice" wire:key="complete-invoice-{{ $choice->fac_id }}"><input class="form-check-input" type="checkbox" value="{{ $choice->fac_id }}" wire:model.live="selectedInvoices" wire:loading.attr="disabled" wire:target="allocate"><span><strong>{{ $choice->identificacion }}</strong><small>{{ $choice->fac_contexto['paciente']??'Institucional' }} · {{ $choice->fac_periodo }}</small></span><strong class="invoice-choice-amount">$ {{ App\Services\ExactDecimal::display($choice->fac_importe_bruto) }}</strong></label>@empty<p class="muted">No hay facturas completas disponibles con estos filtros.</p>@endforelse
</div><div class="allocation-summary"><span role="status">Seleccionadas: {{ count($selectedInvoices) }} · Total <strong>$ {{ App\Services\ExactDecimal::display($selectionTotal) }}</strong></span><button class="btn btn-primary" wire:loading.attr="disabled" wire:target="allocate,selectedInvoices" @disabled(count($selectedInvoices)===0)>Confirmar imputación</button></div></form></div>@endif @endcan
<div class="detail-context"><h3>Respaldos bancarios privados</h3>@forelse($current->getMedia('original') as $media)<article class="history-event collection-allocation"><strong>{{ $media->getCustomProperty('nombre_original') }}</strong><p class="document-hash">SHA-256: {{ $media->getCustomProperty('sha256') }}</p><div class="row-actions"><a class="btn btn-link text-button" href="{{ $media->getUrl() }}" target="_blank" rel="noopener">Ver original</a><a class="btn btn-link text-button" href="{{ $media->getUrl() }}?download=1">Descargar original</a></div></article>@empty<p class="muted">Sin originales adjuntos.</p>@endforelse
@can('create',App\Models\CobroBancario::class)<form wire:submit="attach" class="collection-search"><label for="collection-upload">Respaldo PDF, JPG o PNG · hasta 10 MiB<input class="form-control" id="collection-upload" type="file" wire:model="attachment" accept="application/pdf,image/jpeg,image/png"></label>@error('attachment')<p class="error" role="alert">{{ $message }}</p>@enderror @error('attachmentForm.file')<p class="error" role="alert">{{ $message }}</p>@enderror @error('attachmentForm.token')<p class="error" role="alert">{{ $message }}</p>@enderror<p class="muted" wire:loading wire:target="attachment">Subiendo original…</p><button class="btn btn-outline-secondary" wire:loading.attr="disabled" wire:target="attachment,attach">Conservar respaldo</button></form>@endcan</div>
<div class="detail-context"><a class="btn btn-outline-secondary" href="{{ route('receipts',['cobro'=>$current->cob_id]) }}">Ver tareas de recibos</a></div><x-audit-timeline :logs="$history" :presenter="$presenter"/><div class="modal-footer form-actions"><button type="button" class="btn btn-outline-secondary" wire:click="$set('showDetails',false)">Cerrar</button></div></section></div>@endif
@if($showDeallocation&&$current&&$deallocationTarget)<div class="app-backdrop" x-data @keydown.escape.window="$wire.show({{ $current->cob_id }})"><section class="modal-content app-dialog" role="dialog" aria-modal="true" aria-labelledby="deallocation-title" x-trap.inert.noscroll="true"><div class="modal-header modal-heading"><div><span class="section-kicker">CORRECCIÓN CONTABLE AUDITADA</span><h2 id="deallocation-title">Desimputar {{ $deallocationTarget->imp_contexto['comprobante']??$deallocationTarget->fac->identificacion }}</h2></div><button type="button" class="btn btn-icon btn-ghost-secondary icon-button" wire:click="show({{ $current->cob_id }})" aria-label="Cerrar desimputación"><x-icon name="x"/></button></div>
<div class="notice"><strong>$ {{ App\Services\ExactDecimal::display($deallocationTarget->imp_monto_asignado) }} · {{ $deallocationTarget->imp_contexto['paciente']??'Contexto anterior no registrado' }}</strong><p>El saldo regresará a la acreditación {{ $current->cob_op_numero }} y la factura volverá a su último estado exigible. Se bloquea si la factura ya tiene comisiones liquidadas o recibo enviado, confirmado o con archivos adjuntos.</p></div>
<form wire:submit="deallocate"><div class="form-grid">@error('deallocationForm.record')<p class="error wide" role="alert">{{ $message }}</p>@enderror @error('deallocationForm.allocation_id')<p class="error wide" role="alert">{{ $message }}</p>@enderror
<x-form-field label="Motivo de la desimputación" model="deallocationForm.reason" type="textarea" :wide="true"/>
<label class="check wide"><input class="form-check-input" type="checkbox" wire:model="deallocationForm.confirmed"> Confirmo anular esta imputación de cobro conservando el historial de auditoría.@error('deallocationForm.confirmed')<span class="error" role="alert">{{ $message }}</span>@enderror</label>
</div><div class="modal-footer form-actions"><button type="button" class="btn btn-outline-secondary" wire:click="show({{ $current->cob_id }})">Cancelar</button><button class="btn btn-primary" wire:loading.attr="disabled" wire:target="deallocate">Confirmar desimputación</button></div></form></section></div>@endif
</div>
