<div>
    <div class="page-heading"><div><span class="section-kicker">CLÍNICAS Y RENDICIONES</span><h1>Comisiones</h1><p class="muted">Comisiones normales sobre períodos cobrados, anticipos, ajustes de saldo y rendiciones a clínicas.</p></div>@can('create',App\Models\LiquidacionClinica::class)<div class="heading-actions"><button type="button" class="btn btn-outline-secondary" wire:click="createSpecial"><x-icon name="plus"/> Anticipo / ajuste</button><button type="button" class="btn btn-primary" wire:click="create"><x-icon name="plus"/> Registrar rendición</button></div>@endcan</div>
    @if(session('status'))<div class="alert alert-success app-status" role="status">✓ {{ session('status') }}</div>@endif
    <div class="workflow-ribbon" aria-label="Ciclo operativo del consultorio">
        <strong>Ciclo:</strong>
        <span class="workflow-step">1. Paciente</span>
        <span aria-hidden="true">→</span>
        <span class="workflow-step">2. Autorización</span>
        <span aria-hidden="true">→</span>
        <span class="workflow-step">3. Factura y presentación</span>
        <span aria-hidden="true">→</span>
        <span class="workflow-step">4. Cobro</span>
        <span aria-hidden="true">→</span>
        <span class="workflow-step is-current">5. Comisión</span>
    </div>
    @if($pendingSummary->isNotEmpty())
        <section class="commission-pending-strip" aria-label="Períodos cobrados pendientes de rendir por clínica">
            @foreach($pendingSummary as $summary)
                <article class="card panel commission-pending-card" wire:key="pending-clinic-{{ $summary['clinic_id'] }}">
                    <div class="commission-pending-head">
                        <strong>{{ $summary['clinic_name'] }}</strong>
                        <span class="badge amber">Pendiente</span>
                    </div>
                    <p class="muted" style="margin:0">{{ $summary['count'] }} {{ $summary['count'] === 1 ? 'período cobrado' : 'períodos cobrados' }} · {{ $summary['banks_count'] }} {{ $summary['banks_count'] === 1 ? 'transferencia' : 'transferencias' }}</p>
                    <div class="commission-pending-metrics">
                        <div><small>Cobrado</small><strong>$ {{ App\Services\ExactDecimal::display($summary['gross_total']) }}</strong></div>
                        <div><small>Comisión estimada</small><strong>$ {{ App\Services\ExactDecimal::display($summary['estimated_commission']) }}</strong></div>
                    </div>
                    @can('create',App\Models\LiquidacionClinica::class)
                        <button type="button" class="btn btn-outline-secondary btn-sm" wire:click="createForClinic({{ $summary['clinic_id'] }})">Rendir esta clínica</button>
                    @endcan
                </article>
            @endforeach
        </section>
    @endif
    <section class="card panel">
        <div class="card-header table-toolbar document-toolbar">
            <label class="filter-label"><span class="filter-caption">Clínica</span><select class="form-select" wire:model.live="clinic" aria-label="Filtrar rendiciones por clínica"><option value="">Todas las clínicas</option>@foreach($clinics as $item)<option value="{{ $item->cli_id }}">{{ $item->cli_nombre }}</option>@endforeach</select></label>
            <label class="filter-label"><span class="filter-caption">Mes de rendición</span><input class="form-control" type="month" wire:model.live="period" aria-label="Filtrar mes de rendición"></label>
        </div>
        @foreach(['clinic','period'] as $filter)@error($filter)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        @if($clinic||$period)<div class="document-filter-note"><span class="muted">Filtros aplicados a las rendiciones.</span><button type="button" class="btn btn-link text-button" wire:click="clearFilters">Limpiar filtros</button></div>@endif
        <div class="table-responsive table-wrap" tabindex="0" role="region" aria-label="Rendiciones a clínicas"><table class="table table-vcenter"><thead><tr><th>Rendición</th><th>Clínica</th><th>Estado / tipo</th><th>Total entregado</th><th>Referencia</th><th>Acciones</th></tr></thead><tbody>
            @forelse($rows as $row)
                @php
                    $rowType = $row->liq_contexto['tipo'] ?? 'normal';
                    $typeLabel = ['normal' => 'Pagada', 'anticipada' => 'Anticipo', 'ajuste_saldo' => 'Ajuste'][$rowType] ?? 'Pagada';
                    $typeBadge = ['normal' => 'green', 'anticipada' => 'blue', 'ajuste_saldo' => 'amber'][$rowType] ?? 'green';
                @endphp
                <tr wire:key="settlement-{{ $row->liq_id }}"><td data-label="Rendición"><span class="cell-stack"><strong>#{{ $row->liq_id }}</strong><small>{{ $row->liq_fecha_rendicion->format('d/m/Y') }}</small></span></td><td data-label="Clínica">{{ $row->liq_contexto['sede'] ?? $row->cli->cli_nombre }}@if(!$row->liq_contexto)<small class="d-block muted">Nombre actual</small>@endif</td><td data-label="Estado / tipo"><span class="badge {{ $typeBadge }}">{{ $typeLabel }}</span></td><td data-label="Total entregado">$ {{ App\Services\ExactDecimal::display($row->liq_monto_entregado) }}</td><td data-label="Referencia">{{ filled($row->liq_referencia_hoja) ? $row->liq_referencia_hoja : 'Sin referencia' }}</td><td data-label="Acciones"><div class="row-actions"><button type="button" class="btn btn-link text-button" wire:click="show({{ $row->liq_id }})" aria-label="Ver rendición {{ $row->liq_id }}">Ver detalle</button></div></td></tr>
            @empty<tr><td colspan="6"><div class="empty-state"><span class="empty-icon"><x-icon name="receipt-text"/></span><h3>{{ $clinic||$period?'No encontramos rendiciones con estos filtros':'Sin rendiciones registradas' }}</h3><p>Las rendiciones conservan sus detalles y comprobantes.</p>@if($clinic||$period)<button type="button" class="btn btn-outline-secondary" wire:click="clearFilters">Limpiar filtros</button>@endif</div></td></tr>@endforelse
        </tbody></table></div><div class="app-pagination">{{ $rows->links() }}</div>
    </section>
    @if($showDetails && $current)
        <div class="app-backdrop" x-data @keydown.escape.window="$wire.set('showDetails',false)"><section class="modal-content app-dialog" role="dialog" aria-modal="true" aria-labelledby="settlement-title" x-trap.inert.noscroll="true">
            <div class="modal-header modal-heading"><h2 id="settlement-title">Rendición #{{ $current->liq_id }}</h2><button type="button" class="btn btn-icon btn-ghost-secondary icon-button" wire:click="$set('showDetails',false)" aria-label="Cerrar rendición"><x-icon name="x"/></button></div>
            <dl class="detail-grid"><div><dt>{{ $current->liq_contexto ? 'Clínica conservada' : 'Clínica actual del registro' }}</dt><dd>{{ $current->liq_contexto['sede'] ?? $current->cli->cli_nombre }}</dd></div><div><dt>Fecha de rendición</dt><dd>{{ $current->liq_fecha_rendicion->format('d/m/Y') }}</dd></div><div><dt>Total entregado</dt><dd>$ {{ App\Services\ExactDecimal::display($current->liq_monto_entregado) }}</dd></div><div><dt>Referencia de hoja</dt><dd>{{ filled($current->liq_referencia_hoja) ? $current->liq_referencia_hoja : 'Sin referencia' }}</dd></div><div><dt>IOMA incluido</dt><dd>$ {{ App\Services\ExactDecimal::display($current->liq_ioma_incluido) }}</dd></div><div><dt>Particulares incluidos</dt><dd>$ {{ App\Services\ExactDecimal::display($current->liq_particulares_incluido) }}</dd></div>@if(filled($current->liq_observaciones))<div class="wide"><dt>Observaciones</dt><dd>{{ $current->liq_observaciones }}</dd></div>@endif</dl>
            <section class="detail-context"><h3>Detalle conservado</h3>@forelse($current->detalles as $detail)<article class="history-entry"><strong>{{ $detail->fac->identificacion }}</strong><p>{{ $detail->com_contexto['patient'] ?? $detail->fac->fac_contexto['paciente'] ?? 'Institucional / sin contexto' }} · {{ $detail->com_periodo }}</p>@if($detail->com_base_neta !== null && $detail->com_contexto)<p>Base neta $ {{ App\Services\ExactDecimal::display($detail->com_base_neta) }} · {{ $detail->com_porcentaje }} % · referencia exacta $ {{ str_replace('.',',',$detail->com_contexto['reference']) }}</p><p>OP: {{ $detail->com_contexto['op'] }}</p><a class="btn btn-link text-button" href="{{ route('collections',['acreditacion'=>$detail->com_contexto['bank_id']]) }}">Ver acreditación</a>@endif @if(!empty($detail->com_contexto['reason']))<p>Motivo: {{ $detail->com_contexto['reason'] }}</p>@endif<p>{{ ['normal'=>'Normal','anticipada'=>'Anticipada','ajuste_saldo'=>'Ajuste de saldo'][$detail->com_tipo] }} · {{ $detail->com_contexto ? 'Acordado' : 'Esperado registrado' }} $ {{ App\Services\ExactDecimal::display($detail->com_monto_esperado) }} · Pagado $ {{ App\Services\ExactDecimal::display($detail->com_monto_pagado) }}</p><a class="btn btn-link text-button" href="{{ route('invoices',['comprobante'=>$detail->com_fac_id]) }}">Ver factura</a></article>@empty<p class="muted">Sin detalles asociados.</p>@endforelse</section>
            <section class="detail-context" aria-label="Comprobantes de rendición"><h3>Comprobantes privados</h3>@forelse($current->getMedia('original') as $media)<article class="history-entry"><strong>{{ $media->getCustomProperty('nombre_original') }}</strong><p class="muted">{{ $media->created_at->timezone(config('consultorio.timezone'))->format('d/m/Y H:i') }}</p><div class="row-actions"><a class="btn btn-link text-button" href="{{ $media->getUrl() }}" target="_blank" rel="noopener">Ver comprobante</a><a class="btn btn-link text-button" href="{{ $media->getUrl() }}?download=1">Descargar comprobante</a></div></article>@empty<p class="muted">Sin comprobantes adjuntos.</p>@endforelse
                @can('attach',$current)<form wire:submit="attach"><label><span>Adjuntar PDF, JPG o PNG · hasta 10 MiB</span><input class="form-control" type="file" wire:model="attachment" wire:key="settlement-upload-{{ $current->liq_id }}" accept=".pdf,.jpg,.jpeg,.png"></label>@error('attachment')<p class="error" role="alert">{{ $message }}</p>@enderror @foreach(['file','token'] as $field)@error('attachmentForm.'.$field)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach<p class="muted" wire:loading wire:target="attachment">Cargando comprobante…</p><button class="btn btn-outline-secondary" wire:loading.attr="disabled" wire:target="attachment,attach">Conservar comprobante</button></form>@endcan
            </section>
            <x-audit-timeline :logs="$history" :presenter="$presenter"/>
            <div class="modal-footer form-actions"><button type="button" class="btn btn-outline-secondary" wire:click="$set('showDetails',false)">Cerrar</button></div>
        </section></div>
    @endif
@include('livewire.commission-payment-form')
@include('livewire.commission-special-form')
</div>
